// Tests for the editor's holiday/special-date helpers: libhoursDateList (From/To -> dates),
// libhoursExcExpand (editor entries -> stored exceptions map) and libhoursExcRuns (stored map -> runs of
// consecutive identical dates for the editor list). The source comes from libhours_exc_js() via
// tests/js-bridge.php, evaluated with node:vm.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';

// Run in a zone with daylight saving so a local-time step would show up as a skipped or repeated day.
process.env.TZ = 'America/New_York';

const bridge = fileURLToPath(new URL('../js-bridge.php', import.meta.url));
const { excJs } = JSON.parse(execFileSync(process.env.PHP || 'php', [bridge], { encoding: 'utf8', maxBuffer: 1 << 24 }));
const ctx = vm.createContext({});
vm.runInContext(excJs + '\nthis.libhoursDateList=libhoursDateList;this.libhoursExcExpand=libhoursExcExpand;this.libhoursExcRuns=libhoursExcRuns;', ctx);
const plain = (v) => JSON.parse(JSON.stringify(v));
const list = (a, b) => plain(ctx.libhoursDateList(a, b));
const expand = (e) => plain(ctx.libhoursExcExpand(e));
const runs = (m) => plain(ctx.libhoursExcRuns(m));

test('the plugin supplies the helpers', () => {
	assert.equal(typeof ctx.libhoursDateList, 'function');
	assert.equal(typeof ctx.libhoursExcExpand, 'function');
	assert.equal(typeof ctx.libhoursExcRuns, 'function');
});

test('single day: To empty or equal to From', () => {
	assert.deepEqual(list('2026-12-25', ''), { error: '', days: 1, dates: ['2026-12-25'] });
	assert.deepEqual(list('2026-12-25', '2026-12-25'), { error: '', days: 1, dates: ['2026-12-25'] });
});

test('month end', () => {
	assert.deepEqual(list('2026-04-29', '2026-05-02').dates, ['2026-04-29', '2026-04-30', '2026-05-01', '2026-05-02']);
});

test('year end', () => {
	const r = list('2026-12-24', '2027-01-01');
	assert.equal(r.days, 9);
	assert.deepEqual(r.dates, ['2026-12-24', '2026-12-25', '2026-12-26', '2026-12-27', '2026-12-28', '2026-12-29', '2026-12-30', '2026-12-31', '2027-01-01']);
});

test('leap day', () => {
	assert.deepEqual(list('2028-02-27', '2028-03-01').dates, ['2028-02-27', '2028-02-28', '2028-02-29', '2028-03-01']);
	assert.deepEqual(list('2027-02-27', '2027-03-01').dates, ['2027-02-27', '2027-02-28', '2027-03-01']);
});

test('daylight-saving changes neither skip nor repeat a date', () => {
	assert.deepEqual(list('2026-03-07', '2026-03-09').dates, ['2026-03-07', '2026-03-08', '2026-03-09']);
	assert.deepEqual(list('2026-10-31', '2026-11-02').dates, ['2026-10-31', '2026-11-01', '2026-11-02']);
});

test('To before From is refused', () => {
	assert.deepEqual(list('2026-12-05', '2026-12-01'), { error: 'order', days: 0, dates: [] });
});

test('366 days is allowed, 367 is refused', () => {
	assert.equal(list('2027-01-01', '2028-01-01').days, 366);
	assert.equal(list('2027-01-01', '2028-01-01').error, '');
	const r = list('2027-01-01', '2028-01-02');
	assert.equal(r.error, 'long');
	assert.equal(r.days, 367);
	assert.deepEqual(r.dates, []);
});

test('missing or impossible dates are refused', () => {
	assert.equal(list('', '').error, 'invalid');
	assert.equal(list('', '2026-12-01').error, 'invalid');
	assert.equal(list('2026-02-30', '').error, 'invalid');
	assert.equal(list('2026-12-01', '2026-13-01').error, 'invalid');
});

test('expand writes one exception per date and counts replaced dates', () => {
	const closed = { closed: true, note: 'Winter break' };
	const r = expand([
		{ from: '2026-12-25', to: '', value: { closed: true, note: 'Christmas' } },
		{ from: '2026-12-24', to: '2026-12-26', value: closed },
	]);
	assert.deepEqual(r.map, { '2026-12-24': closed, '2026-12-25': closed, '2026-12-26': closed });
	assert.equal(r.replaced, 1);
});

test('expand skips entries with errors or no From date', () => {
	const r = expand([
		{ from: '', to: '', value: { closed: true } },
		{ from: '2026-12-05', to: '2026-12-01', value: { closed: true } },
	]);
	assert.deepEqual(r, { map: {}, replaced: 0 });
});

test('grouping: identical consecutive closed days form one run', () => {
	const c = { closed: true, note: 'Winter break' };
	assert.deepEqual(runs({ '2026-12-31': c, '2026-12-30': c, '2027-01-01': c }), [
		{ start: '2026-12-30', end: '2027-01-01', value: c },
	]);
});

test('grouping: a single date is its own run', () => {
	const c = { closed: true, note: 'Thanksgiving' };
	assert.deepEqual(runs({ '2026-11-26': c }), [{ start: '2026-11-26', end: '2026-11-26', value: c }]);
});

test('grouping: a gap breaks a run', () => {
	const c = { closed: true };
	assert.deepEqual(runs({ '2026-12-24': c, '2026-12-25': c, '2026-12-27': c }), [
		{ start: '2026-12-24', end: '2026-12-25', value: c },
		{ start: '2026-12-27', end: '2026-12-27', value: c },
	]);
});

test('grouping: differing notes break a run', () => {
	const a = { closed: true, note: 'Christmas Eve' };
	const b = { closed: true, note: 'Christmas' };
	const n = { closed: true };
	assert.equal(runs({ '2026-12-24': a, '2026-12-25': b }).length, 2);
	assert.equal(runs({ '2026-12-24': n, '2026-12-25': b }).length, 2);
});

test('grouping: differing hours break a run, identical hours join', () => {
	const h1 = [{ open: '10:00', close: '16:00' }];
	const h2 = [{ open: '10:00', close: '14:00' }];
	assert.deepEqual(runs({ '2026-12-21': h1, '2026-12-22': h1, '2026-12-23': h2 }), [
		{ start: '2026-12-21', end: '2026-12-22', value: h1 },
		{ start: '2026-12-23', end: '2026-12-23', value: h2 },
	]);
});

test('grouping: closed and special hours never join', () => {
	const c = { closed: true };
	const h = [{ open: '10:00', close: '16:00' }];
	assert.deepEqual(runs({ '2026-12-23': h, '2026-12-24': c, '2026-12-25': c }), [
		{ start: '2026-12-23', end: '2026-12-23', value: h },
		{ start: '2026-12-24', end: '2026-12-25', value: c },
	]);
});

test('grouping: runs cross month and year ends and skip unusable entries', () => {
	const c = { closed: true };
	assert.deepEqual(runs({ '2027-01-01': c, '2026-12-31': c, 'junk': c, '2026-12-30': null, '2026-12-29': [] }), [
		{ start: '2026-12-31', end: '2027-01-01', value: c },
	]);
});

test('expand then group round-trips a range', () => {
	const c = { closed: true, note: 'Winter break' };
	const r = expand([{ from: '2026-12-24', to: '2027-01-01', value: c }]);
	assert.deepEqual(runs(r.map), [{ start: '2026-12-24', end: '2027-01-01', value: c }]);
});
