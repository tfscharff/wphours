// Tests for libhoursClampMonth, the one-year forward limit on the visitor calendar.
// The source comes from libhours_limit_js() via tests/js-bridge.php, evaluated with node:vm.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';

const bridge = fileURLToPath(new URL('../js-bridge.php', import.meta.url));
const { limitJs } = JSON.parse(execFileSync(process.env.PHP || 'php', [bridge], { encoding: 'utf8', maxBuffer: 1 << 24 }));
const ctx = vm.createContext({});
vm.runInContext(limitJs + '\nthis.libhoursClampMonth=libhoursClampMonth;', ctx);
// Months are 0-11 like Date#getMonth. Args: view year, view month, today year, today month.
const clamp = (y, m, ty, tm) => JSON.parse(JSON.stringify(ctx.libhoursClampMonth(y, m, ty, tm)));

test('the plugin supplies libhoursClampMonth', () => {
	assert.equal(typeof ctx.libhoursClampMonth, 'function');
});

test('the current month and months inside the year are unchanged', () => {
	assert.deepEqual(clamp(2026, 11, 2026, 11), { y: 2026, m: 11 });
	assert.deepEqual(clamp(2027, 5, 2026, 11), { y: 2027, m: 5 });
});

test('the exact boundary month (same month next year) is allowed', () => {
	assert.deepEqual(clamp(2027, 11, 2026, 11), { y: 2027, m: 11 });
	assert.deepEqual(clamp(2027, 2, 2026, 2), { y: 2027, m: 2 });
});

test('one month past the boundary is clamped back to it', () => {
	assert.deepEqual(clamp(2028, 0, 2026, 11), { y: 2027, m: 11 });
	assert.deepEqual(clamp(2027, 3, 2026, 2), { y: 2027, m: 2 });
});

test('December to January: stepping past December carries into the next year, then clamps', () => {
	// today = Jan 2026: limit is Jan 2027; month index 12 (Dec + 1) normalises to Jan 2027
	assert.deepEqual(clamp(2026, 12, 2026, 0), { y: 2027, m: 0 });
	assert.deepEqual(clamp(2026, 13, 2026, 0), { y: 2027, m: 0 });
	// today = Dec 2026: Jan 2027 is inside the year
	assert.deepEqual(clamp(2026, 12, 2026, 11), { y: 2027, m: 0 });
});

test('far-future values are clamped', () => {
	assert.deepEqual(clamp(2099, 6, 2026, 5), { y: 2027, m: 5 });
});

test('going backwards is not limited', () => {
	assert.deepEqual(clamp(2020, 0, 2026, 5), { y: 2020, m: 0 });
	assert.deepEqual(clamp(2026, -1, 2026, 0), { y: 2025, m: 11 });
});
