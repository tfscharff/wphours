# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

Library Hours — a single-file WordPress plugin (`library-hours.php`) that lets library
staff edit hours in wp-admin and displays them on the front end via shortcodes. No build step, no
package manager — it's plain PHP + vanilla JS, deployed by zipping the plugin and
uploading it through wp-admin (see README.md).

## Tests

A dependency-free stub-harness suite covers the PHP data layer (time/date validation, the
`libhours_sanitize*()` family, `libhours_get()`/`default()`, `libhours_resolve()` precedence),
the REST callbacks (called directly with stub request objects) and the shortcode output. The shared
JS resolver (`libhoursResolve()`/`libhoursSchedule()`) has Node tests that run the plugin's real JS. The
editor and the widget/calendar rendering are not covered; verify those in a browser or a real
WordPress install.

- `tests/run.php` loads `tests/stubs.php` (defines `ABSPATH` and stubs the WordPress functions the
  plugin uses), requires the plugin, then requires `tests/cases.php` (the cases and a tiny `ok()`
  helper), which ends by requiring `tests/upgrade.php` (migration, switching off an earlier copy,
  and every name kept from earlier versions). `tests/upgrade.php` also runs `tests/both-loaded.php`
  in its own process: it loads this plugin together with the earlier release taken from git tag
  `v1.3.1`, in both load orders, and checks nothing is registered or rendered twice (it prints
  SKIP if git or the tag is not available).
- Run: `C:\Users\thoma\bin\php\php.exe tests/run.php` (exits non-zero on any failure).
- Lint: `C:\Users\thoma\bin\php\php.exe -l library-hours.php` (and on every PHP file in `tests/`).
- If the plugin starts calling a new WordPress function at load time or in a tested function, add a
  stub to `tests/stubs.php`.
- `tests/` must stay out of the release zip (the zip holds only the plugin file, README and LICENSE).
- Cases marked `CURRENT BEHAVIOUR` pin down quirks as they are today (for example a block that
  closes before it opens is accepted and stored); update them deliberately if the behaviour changes.
- JS tests: `node --test "tests/js/*.test.mjs"` (Node's built-in runner, no npm packages; the quoted
  glob is needed because Node 22 does not accept a bare directory). `tests/js/resolver.test.mjs`
  runs `php tests/js-bridge.php` (so `php` must be on PATH, or set `PHP` to its full path), which
  prints the resolver source from `libhours_resolve_js()` plus the PHP resolver's answer for every
  fixture in `tests/fixtures.php`; the test evaluates that source with `node:vm`. The same fixtures
  are asserted in `tests/cases.php`, so PHP and JS are checked against each other. When you change
  resolution, add the case to `tests/fixtures.php`.
- The editor's holiday/special-date helpers (`libhours_exc_js()`: `libhoursDateList`, `libhoursExcExpand`,
  `libhoursExcRuns`) are tested the same way in `tests/js/exc.test.mjs`. The editor shows each run of
  consecutive identical dates as one From/To row and stores one exception per date, so the stored
  shape, REST API and front end are unchanged.
- `tests/js/compat.test.mjs` checks `libhoursCompat()` from `libhours_compat_js()` against the
  PHP class mapping (`libhours_compat_classes()`), using stand-in elements.

## Architecture

Everything lives in `library-hours.php`, organized top-to-bottom into five sections (see the
`/* --- */` banner comments), followed by two upgrade sections described after them:

1. **Data layer** — `libhours_default()`, `libhours_get()`, and the `libhours_sanitize_*()`
   family. Hours are stored as **one WordPress option** (`LIBHOURS_OPTION` =
   `libhours_data`), no custom DB tables. The stored shape is:
   - `weekly`: map of `"0"`–`"6"` (Sun–Sat) → array of `{open, close}` blocks (`"HH:MM"`, `24:00`
     = end of day) — the everyday schedule.
   - `exceptions`: map of `"YYYY-MM-DD"` → either `{closed:true, note}` or `[{open,close}]` —
     single-date overrides (holidays/special hours).
   - `ranges`: array of `{start, end, label, weekly}` — a full weekly schedule that applies only
     between two dates (e.g. term/seasonal hours).
   - `guest` (optional): a second, independent `{weekly, exceptions, ranges}` schedule — only
     persisted once staff actually set it.
   - **Resolution precedence** (`libhours_resolve()` in PHP, mirrored by `libhoursResolve()` in JS):
     exception for that date > last matching range (the most recently added wins when ranges overlap) > weekly default.
   - All writes go through `libhours_sanitize()` (and the schedule/weekly/exceptions/ranges
     sanitizers it calls) — this is the only path that persists data, so any new field must be
     added there or it will be silently dropped.

2. **REST API** (`library-hours/v1/hours`) — GET is public (`__return_true`) and returns the raw
   option; POST requires `current_user_can('edit_pages')` and calls
   `libhours_sanitize()` before `update_option()`. This is the only way data is read or written;
   the admin editor and both front-end shortcodes all talk to it via `fetch()`.

3. **Admin editor** (`admin_menu` → `libhours_admin_page()`) — a single wp-admin page under
   "Library Hours" (`edit_pages` capability). The HTML/CSS/JS is emitted from PHP **heredocs**:
   `libhours_editor_markup()` uses a **nowdoc** (`<<<'HTML'`) so `$` in the embedded JS is never
   interpolated by PHP. The editor is a small hand-rolled SPA (no framework) that:
   - lets staff pick which calendar to edit (`library` vs `guest`, the latter created lazily as a
     clone of the library weekly hours on first switch),
   - edits weekly hours / date ranges / exceptions client-side in JS state (`sched`, `work`),
   - POSTs the full config back to the REST endpoint on every save (`doSave()`).
   Config for this JS is passed via an inline `window.LIBHOURS_ADMIN = {root, nonce}` script tag built
   with `wp_json_encode()` — keep injecting config this way rather than interpolating PHP directly
   into JS.

4. **Front-end widget** (`[library_hours]` shortcode) — compact "open now" card + 7-day list,
   rendered client-side after fetching the REST endpoint (cache-busted with an hourly timestamp
   query param). Supports a Library/Guest tab toggle when a `guest` schedule exists.

5. **Full calendar page** (`[library_hours_full]` shortcode) — month-grid calendar view with
   prev/next navigation, same data source and resolution logic.

Sections 3–5 each duplicate a small shared JS resolver via `libhours_resolve_js()` (returned as a
nowdoc and interpolated into each script with PHP heredoc string interpolation) — `libhoursResolve()`
and `libhoursSchedule()`. If you change the exception/range/weekly precedence, update
`libhours_resolve()` (PHP) and this shared JS snippet together; they must stay in sync since PHP
resolves server-side rendering paths (none currently) while JS resolves entirely client-side.

**Upgrade from earlier versions** and **Names used by earlier versions** (the last two sections).
Releases up to 1.3.1 used another folder and file name, option name, function prefix, REST
namespace, admin page slug, CSS classes, element ids, CSS custom properties and JS globals. Those
two sections are the only places the old names may appear (a test in `tests/upgrade.php` enforces
this); everything above them uses only the `libhours` names.
- On every load (`plugins_loaded`, because an upload-over does not fire activation):
  `libhours_migrate()` copies the old option into `libhours_data` once, leaving the old one in
  place; `libhours_switch_off_old_copy()` deactivates any active plugin whose file is the old main
  file name and queues a one-time admin notice. If the old copy's code was already loaded in that
  request (`libhours_old_copy_loaded()`), this plugin skips its admin menu, the old REST namespace
  and the old function names, so nothing is registered twice.
- The compatibility section keeps every old name working as an alias: reads and writes of the old
  option name use `libhours_data`; the old REST namespace answers with the same handlers
  (`libhours_rest_endpoints()`); the old admin page address redirects; the old PHP constant and
  functions call the new ones; `libhours_compat_markup()` (PHP) and `libhoursCompat()` (JS) add
  the old class names and element ids beside the new ones, and the old CSS custom properties and JS
  config globals are mapped to the new ones. The plugin's own styles target only the new names.
  When adding a new front-end class under the `libhours` / `libhours__` / `libhours-full__`
  prefixes, it gets an old alias automatically; do not add new names to the compatibility section.
- The shortcode tags `[library_hours]` and `[library_hours_full]` never carried the prefix and are
  unchanged.

## Release workflow

Every code change to this plugin ships as a versioned release, not just a commit — same process
used for the wprooms (Reserve a Room) sister repo:

1. Bump `Version:` in the `library-hours.php` plugin header using SemVer (patch for bug fixes,
   minor for backward-compatible features, major for breaking changes).
2. Add a dated entry to the `## Changelog` section in `README.md`.
3. Commit and push to `main`.
4. Cut a GitHub release: `gh release create vX.Y.Z` with a zip of the plugin as the asset. The
   zip's top-level folder must be `library-hours/` containing `library-hours.php` (plus
   README/LICENSE) — WordPress's Plugins → Add New → Upload Plugin requires that exact layout, not
   a bare `.php` file or files at the zip root. Do this automatically for future changes; only
   check in if the version-bump category is ambiguous.

## Conventions to preserve

- **Nowdoc vs heredoc**: markup/CSS/JS with no PHP variables uses `<<<'HTML'` (nowdoc, no
  interpolation). Scripts that need a PHP value injected (e.g. `libhours_widget_script()`
  interpolating `$resolve`) use `<<<HTML` (heredoc) — be deliberate about which one a block needs
  when editing, since accidentally using a heredoc where a nowdoc is expected will make PHP try to
  interpolate `$` inside the embedded JS.
- Time values are always `"HH:MM"` 24-hour strings, with `"24:00"` as a valid "end of day" sentinel
  (see `libhours_valid_time()`); don't use `Date`/strtotime parsing that would reject `24:00`.
- All user-facing config passed into inline `<script>` blocks goes through `wp_json_encode()`
  (never raw string concatenation) to avoid injection.
- Everything is vanilla PHP/JS with no dependencies, transpilation, or minification — keep new code
  consistent with that (ES5-style function syntax is used throughout the front-end JS, no
  arrow functions/`const`/`let`).
