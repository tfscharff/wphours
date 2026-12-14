// Tests for libhoursCompat, which keeps the class names and config globals of earlier versions on
// the front-end widget and calendar. The source comes from libhours_compat_js() via
// tests/js-bridge.php, evaluated with node:vm against a few stand-in elements.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';

const bridge = fileURLToPath(new URL('../js-bridge.php', import.meta.url));
const { compatJs, compatCases } = JSON.parse(execFileSync(process.env.PHP || 'php', [bridge], { encoding: 'utf8', maxBuffer: 1 << 24 }));

/** A stand-in element: a class attribute and child elements. */
function el(cls, children = []) {
	const e = {
		attrs: cls === null ? {} : { class: cls },
		children,
		getAttribute(n) { return n in this.attrs ? this.attrs[n] : null; },
		setAttribute(n, v) { this.attrs[n] = String(v); },
		querySelectorAll() {
			const out = [];
			const walk = (x) => x.children.forEach((c) => { if ('class' in c.attrs) out.push(c); walk(c); });
			walk(this);
			return out;
		},
	};
	return e;
}

function run(window) {
	const ctx = vm.createContext({ window });
	vm.runInContext(compatJs + '\nthis.libhoursCompat=libhoursCompat;', ctx);
	return ctx;
}

test('the plugin supplies libhoursCompat', () => {
	assert.equal(typeof run({}).libhoursCompat, 'function');
});

test('JS adds the same old class names as PHP', () => {
	const ctx = run({});
	for (const c of compatCases) {
		const e = el(c.names.join(' '));
		ctx.libhoursCompat(e);
		assert.equal(e.getAttribute('class'), c.names.concat(c.old).join(' '), c.names.join(' '));
	}
});

test('the root and every element inside get the old names; others are left alone', () => {
	const ctx = run({});
	const row = el('libhours__row is-today');
	const plain = el('num');
	const none = el(null);
	const root = el('libhours is-open', [el('libhours__head', [row]), plain, none]);
	ctx.libhoursCompat(root);
	assert.equal(root.getAttribute('class'), 'libhours is-open mcw-hours');
	assert.equal(root.children[0].getAttribute('class'), 'libhours__head mcw-hours__head');
	assert.equal(row.getAttribute('class'), 'libhours__row is-today mcw-hours__row');
	assert.equal(plain.getAttribute('class'), 'num');
	assert.equal(none.getAttribute('class'), null);
});

test('running it twice adds nothing more', () => {
	const ctx = run({});
	const root = el('libhours-full', [el('libhours-cal')]);
	ctx.libhoursCompat(root);
	ctx.libhoursCompat(root);
	assert.equal(root.getAttribute('class'), 'libhours-full mcw-hours-full');
	assert.equal(root.children[0].getAttribute('class'), 'libhours-cal mcw-cal');
});

test('old config globals point at the new ones', () => {
	const cfg = { url: 'u' };
	const full = { url: 'f' };
	const w = { LIBHOURS_CFG: cfg, LIBHOURS_FULL: full };
	run(w);
	assert.equal(w.MCW_HOURS_CFG, cfg);
	assert.equal(w.MCW_HOURS_FULL, full);
	const empty = {};
	run(empty);
	assert.equal('MCW_HOURS_CFG' in empty, false);
});
