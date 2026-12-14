<?php
/**
 * Upgrade from earlier versions: copying the saved hours, switching off an earlier copy of the
 * plugin, and the names used by earlier versions. Required at the end of tests/cases.php.
 */

$new_opt = LIBHOURS_OPTION;
$old_opt = LIBHOURS_OLD_OPTION;
$hours_a = array( 'libraryName' => 'A', 'weekly' => wk( array( 1 => array( blk( '08:00', '17:00' ) ) ) ), 'exceptions' => array(), 'ranges' => array() );
$hours_b = array( 'libraryName' => 'B', 'weekly' => wk(), 'exceptions' => array(), 'ranges' => array() );

/* ---------------- the old prefix stays in the upgrade and compatibility sections ---------------- */

$src = file_get_contents( dirname( __DIR__ ) . '/library-hours.php' );
$cut = strpos( $src, ' *  Upgrade from earlier versions' );
ok( false !== $cut && false === stripos( substr( $src, 0, $cut ), 'mcw' ), 'old prefix appears only in the upgrade and compatibility sections at the end of the file' );
ok( 'libhours_data' === LIBHOURS_OPTION && 'mcw_library_hours' === LIBHOURS_OLD_OPTION, 'new and old option names' );

/* ---------------- migration ---------------- */

$GLOBALS['wph_options'] = array( $old_opt => $hours_a );
ok( true === libhours_migrate(), 'migrate: old option only, copied' );
ok( $hours_a === $GLOBALS['wph_options'][ $new_opt ], 'migrate: new option holds the old value' );
ok( $hours_a === $GLOBALS['wph_options'][ $old_opt ], 'migrate: old option left in place' );
ok( 'A' === libhours_get()['libraryName'], 'migrate: libhours_get() returns the carried-over hours' );
ok( false === libhours_migrate() && $hours_a === $GLOBALS['wph_options'][ $new_opt ], 'migrate: second run changes nothing' );

$GLOBALS['wph_options'] = array( $old_opt => $hours_a, $new_opt => $hours_b );
ok( false === libhours_migrate(), 'migrate: both present, nothing copied' );
ok( $hours_b === $GLOBALS['wph_options'][ $new_opt ] && $hours_a === $GLOBALS['wph_options'][ $old_opt ], 'migrate: both present, both kept as they were' );

$GLOBALS['wph_options'] = array();
ok( false === libhours_migrate() && array() === $GLOBALS['wph_options'], 'migrate: neither present, nothing stored' );
ok( libhours_default()['weekly'] === libhours_get()['weekly'], 'migrate: neither present, defaults shown' );

/* ---------------- old option name reads and writes the current option ---------------- */

$GLOBALS['wph_options'] = array( $old_opt => $hours_a, $new_opt => $hours_b );
ok( $hours_b === get_option( $old_opt ), 'old option name reads the current hours' );
update_option( $old_opt, $hours_a );
ok( $hours_a === $GLOBALS['wph_options'][ $new_opt ], 'old option name writes go to the current option' );
$GLOBALS['wph_options'] = array( $old_opt => $hours_a );
ok( $hours_a === get_option( $old_opt ), 'old option name reads its own value before migration' );

/* ---------------- switching off an earlier copy ---------------- */

$GLOBALS['wph_options']     = array( 'active_plugins' => array( 'library-hours/library-hours.php', 'mcw-library-hours/mcw-library-hours.php', 'other/other.php' ) );
$GLOBALS['wph_deactivated'] = array();
$off = libhours_switch_off_old_copy();
ok( array( 'mcw-library-hours/mcw-library-hours.php' ) === $off && array( $off ) === $GLOBALS['wph_deactivated'], 'old copy: deactivated by its old path' );
ok( array( 'library-hours/library-hours.php', 'other/other.php' ) === get_option( 'active_plugins' ), 'old copy: this plugin and others stay active' );
ok( 1 === get_option( 'libhours_old_copy_notice' ), 'old copy: notice queued' );
$GLOBALS['wph_caps'] = array( 'edit_pages' => true, 'activate_plugins' => true );
ob_start(); libhours_old_copy_notice(); $n1 = ob_get_clean();
ob_start(); libhours_old_copy_notice(); $n2 = ob_get_clean();
ok( false !== strpos( $n1, 'switched off' ) && false !== strpos( $n1, 'can delete' ) && '' === $n2, 'old copy: notice shown once' );

$GLOBALS['wph_options']['libhours_old_copy_notice'] = 1;
$GLOBALS['wph_caps'] = array( 'edit_pages' => true );
ob_start(); libhours_old_copy_notice(); $n3 = ob_get_clean();
ok( '' === $n3 && 1 === get_option( 'libhours_old_copy_notice' ), 'old copy: notice waits for someone who can manage plugins' );
$GLOBALS['wph_caps'] = array( 'edit_pages' => true, 'activate_plugins' => true );

$GLOBALS['wph_options']     = array( 'active_plugins' => array( 'mcw-library-hours-1/mcw-library-hours.php' ) );
$GLOBALS['wph_deactivated'] = array();
ok( array( 'mcw-library-hours-1/mcw-library-hours.php' ) === libhours_switch_off_old_copy(), 'old copy: found in a renamed folder too' );

$GLOBALS['wph_multisite']    = true;
$GLOBALS['wph_options']      = array( 'active_plugins' => array( 'library-hours/library-hours.php' ) );
$GLOBALS['wph_site_options'] = array( 'active_sitewide_plugins' => array( 'mcw-library-hours/mcw-library-hours.php' => 1 ) );
$GLOBALS['wph_deactivated']  = array();
ok( array( 'mcw-library-hours/mcw-library-hours.php' ) === libhours_switch_off_old_copy() && array() === get_site_option( 'active_sitewide_plugins' ), 'old copy: network-activated copy switched off' );
$GLOBALS['wph_multisite']    = false;
$GLOBALS['wph_site_options'] = array();

$GLOBALS['wph_options']     = array( 'active_plugins' => array( 'library-hours/library-hours.php' ) );
$GLOBALS['wph_deactivated'] = array();
ok( array() === libhours_switch_off_old_copy() && array() === $GLOBALS['wph_deactivated'] && false === get_option( 'libhours_old_copy_notice' ), 'old copy: none active, nothing done' );

/* ---------------- plugins_loaded runs it all ---------------- */

$GLOBALS['wph_options']     = array( $old_opt => $hours_a, 'active_plugins' => array( 'library-hours/library-hours.php', 'mcw-library-hours/mcw-library-hours.php' ) );
$GLOBALS['wph_deactivated'] = array();
ok( ! function_exists( 'mcw_hours_get' ), 'before plugins_loaded no old function names exist' );
wph_do( 'plugins_loaded' );
ok( $hours_a === $GLOBALS['wph_options'][ $new_opt ] && 1 === count( $GLOBALS['wph_deactivated'] ), 'plugins_loaded: hours copied and old copy switched off' );
ok( false === libhours_old_copy_loaded(), 'plugins_loaded: no earlier copy loaded in this process' );

/* ---------------- PHP names ---------------- */

ok( defined( 'MCW_HOURS_OPTION' ) && $old_opt === MCW_HOURS_OPTION && $hours_a === get_option( MCW_HOURS_OPTION ), 'old option constant still names the hours' );
$fns = array( 'default', 'get', 'valid_time', 'valid_date', 'sanitize_weekly', 'sanitize_exceptions', 'sanitize_ranges', 'sanitize_schedule', 'sanitize', 'regular', 'guest', 'resolve', 'admin_page', 'editor_markup', 'resolve_js', 'limit_js', 'exc_js', 'shortcode', 'widget_markup', 'widget_script', 'full_shortcode', 'full_markup', 'full_script' );
$missing = array();
foreach ( $fns as $f ) { if ( ! function_exists( 'mcw_hours_' . $f ) ) { $missing[] = $f; } }
ok( array() === $missing, 'every old function name exists' . ( $missing ? ': missing ' . implode( ', ', $missing ) : '' ) );
ok( libhours_get() === mcw_hours_get() && libhours_resolve( $hours_a, '2026-10-26' ) === mcw_hours_resolve( $hours_a, '2026-10-26' ), 'old data functions give the same answers' );
ok( libhours_sanitize( $hours_a ) === mcw_hours_sanitize( $hours_a ) && libhours_resolve_js() === mcw_hours_resolve_js(), 'old sanitize and JS functions give the same answers' );
ok( libhours_shortcode( array() ) === mcw_hours_shortcode( array() ) && libhours_full_shortcode( array() ) === mcw_hours_full_shortcode( array() ), 'old shortcode functions render the same' );
libhours_compat_functions(); // A second call must not redeclare anything.
ok( true, 'compat functions can be set up twice without an error' );

/* ---------------- shortcodes ---------------- */

ok( 'libhours_shortcode' === $GLOBALS['wph_shortcodes']['library_hours'] && 'libhours_full_shortcode' === $GLOBALS['wph_shortcodes']['library_hours_full'], 'shortcode tags are unchanged ([library_hours], [library_hours_full])' );

/* ---------------- REST ---------------- */

$GLOBALS['wph_routes'] = array();
wph_do( 'rest_api_init' );
ok( 2 === count( $GLOBALS['wph_routes'] ) && 'library-hours/v1' === $GLOBALS['wph_routes'][0][0] && 'mcw-hours/v1' === $GLOBALS['wph_routes'][1][0] && '/hours' === $GLOBALS['wph_routes'][1][1], 'old REST namespace registered beside the new one' );
$new_defs = $GLOBALS['wph_routes'][0][2];
$old_defs = $GLOBALS['wph_routes'][1][2];
$GLOBALS['wph_options'] = array( $new_opt => $hours_b );
ok( call_user_func( $new_defs[0]['callback'] ) === call_user_func( $old_defs[0]['callback'] ), 'old REST route GET answers the same as the new one' );
call_user_func( $old_defs[1]['callback'], new WP_REST_Request( $hours_a ) );
ok( 'A' === get_option( $new_opt )['libraryName'], 'old REST route POST saves to the current option' );
$GLOBALS['wph_caps'] = array();
ok( false === call_user_func( $old_defs[1]['permission_callback'] ) && true === call_user_func( $old_defs[0]['permission_callback'] ), 'old REST route: GET public, POST needs edit_pages' );
$GLOBALS['wph_caps'] = array( 'edit_pages' => true, 'activate_plugins' => true );

/* ---------------- admin page address ---------------- */

$_GET['page'] = 'mcw-library-hours';
ok( 'https://example.test/wp-admin/admin.php?page=library-hours' === libhours_compat_admin_url(), 'old admin page address redirects to the new one' );
$_GET['page'] = 'library-hours';
ok( '' === libhours_compat_admin_url(), 'new admin page address is left alone' );
unset( $_GET['page'] );
ok( '' === libhours_compat_admin_url(), 'other admin pages are left alone' );

/* ---------------- CSS classes, ids and custom properties ---------------- */

$own = libhours_widget_markup() . libhours_full_markup() . libhours_editor_markup()
	. str_replace( libhours_compat_js(), '', libhours_widget_script() . libhours_full_script() );
ok( false === stripos( $own, 'mcw' ), "the plugin's own markup, styles and scripts use only the new names" );
ok( array( 'mcw-cal', 'mcw-hours__row' ) === libhours_compat_classes( array( 'libhours-cal', 'x', 'libhours__row', 'is-today' ) ), 'compat classes: exact and prefixed names mapped, others ignored' );
ok( array( 'mcw-hours-full', 'mcw-hf__note' ) === libhours_compat_classes( array( 'libhours-full', 'libhours-full__note' ) ), 'compat classes: full calendar names' );
ok( array() === libhours_compat_classes( array( 'libhours', 'mcw-hours' ) ), 'compat classes: an old name already present is not added twice' );

$h = libhours_shortcode( array() );
ok( false !== strpos( $h, '<div id="mcw-hours" class="libhours mcw-hours" aria-live="polite">' ), 'widget: new and old class on the root, old id kept' );
ok( false !== strpos( $h, 'class="libhours__note mcw-hours__note"' ), 'widget: old element class kept beside the new one' );
ok( false !== strpos( $h, '--libhours-accent:var(--mcw-accent,#00539b)' ), 'widget: old CSS custom properties still apply' );
ok( false !== strpos( $h, 'function libhoursCompat(' ) && false !== strpos( $h, 'libhoursCompat(mount);' ), 'widget: rendered markup gets the old class names too' );
ok( false !== strpos( $h, 'window.MCW_HOURS_CFG=window.LIBHOURS_CFG' ), 'widget: old config global kept' );
$h = libhours_full_shortcode( array() );
ok( false !== strpos( $h, '<div id="mcw-hours-full" class="libhours-full mcw-hours-full" aria-live="polite"><p class="libhours-full__note mcw-hf__note">' ), 'full calendar: old id and classes kept' );
ok( false !== strpos( $h, 'window.MCW_HOURS_FULL=window.LIBHOURS_FULL' ) && false !== strpos( $h, 'libhoursCompat(mount);' ), 'full calendar: old config global and rendered classes kept' );

/* ---------------- an earlier copy loaded in the same request ---------------- */

libhours_old_copy_loaded( true );
$GLOBALS['wph_routes'] = array();
$GLOBALS['wph_menus']  = array();
wph_do( 'rest_api_init' );
wph_do( 'admin_menu' );
ok( 1 === count( $GLOBALS['wph_routes'] ) && 'library-hours/v1' === $GLOBALS['wph_routes'][0][0], 'earlier copy loaded: old REST namespace left to it' );
ok( array() === $GLOBALS['wph_menus'], 'earlier copy loaded: no second admin menu' );
$_GET['page'] = 'mcw-library-hours';
ok( '' === libhours_compat_admin_url(), 'earlier copy loaded: its admin page is not redirected' );
unset( $_GET['page'] );
libhours_old_copy_loaded( false );

/* ---------------- both copies loaded for real, in a separate process ---------------- */

$out  = array();
$code = 0;
exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/both-loaded.php' ) . ' 2>&1', $out, $code );
foreach ( $out as $line ) { echo '  both-loaded: ' . $line . "\n"; }
ok( 0 === $code, 'both-loaded.php: the earlier release and this one load together without a fatal error or doubled output' );
