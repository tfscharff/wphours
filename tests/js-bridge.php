<?php
/**
 * Bridge for the JS tests: loads the plugin with minimal stubs and prints JSON with
 *   js     the real resolver source from libhours_resolve_js()
 *   limitJs / excJs  the calendar limit and the editor's holiday-date helpers
 *   compatJs / compatCases  libhoursCompat() and the old class names PHP adds for sample lists
 *   cases  every shared fixture with what the PHP resolver returns for it
 * Run: php tests/js-bridge.php (tests/js/resolver.test.mjs calls it itself).
 */

define( 'ABSPATH', __DIR__ );
function add_action() {}
function add_filter() {}
function add_shortcode() {}

require dirname( __DIR__ ) . '/library-hours.php';
require __DIR__ . '/fixtures.php';

$cases = array();
foreach ( wphf_cases() as $c ) {
	$cases[] = array(
		'name'     => $c[0],
		'schedule' => $c[1],
		'date'     => $c[2],
		'expected' => array( 'blocks' => $c[3], 'note' => $c[4] ),
		'php'      => libhours_resolve( $c[1], $c[2] ),
	);
}
// Old class names PHP adds for each list, so tests/js/compat.test.mjs can check the JS adds the same.
$compat = array();
foreach ( array(
	array( 'libhours', 'is-open' ),
	array( 'libhours__row', 'is-today' ),
	array( 'libhours__tab', 'is-on' ),
	array( 'libhours-full' ),
	array( 'libhours-full__nav', 'libhours-full__key', 'k-today' ),
	array( 'libhours-cal' ),
	array( 'day', 'closed', 'today' ),
	array( 'libhoursx', 'libhours-calendar', 'xlibhours__a' ),
) as $names ) {
	$compat[] = array( 'names' => $names, 'old' => libhours_compat_classes( $names ) );
}
echo json_encode( array( 'js' => libhours_resolve_js(), 'limitJs' => libhours_limit_js(), 'excJs' => libhours_exc_js(), 'compatJs' => libhours_compat_js(), 'compatCases' => $compat, 'cases' => $cases ) );
