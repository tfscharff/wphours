<?php
/**
 * The request right after this version is activated while the earlier release is still active:
 * WordPress loads both plugin files. Loads this plugin and the earlier release (taken from the git
 * tag v1.3.1) in either order, fires the hooks, and checks for doubled output.
 * Run by tests/upgrade.php in its own process; exits non-zero on any failure.
 * Run by hand: php tests/both-loaded.php [old-first]
 */

require __DIR__ . '/stubs.php';

$repo = dirname( __DIR__ );
$old  = sys_get_temp_dir() . '/libhours-earlier-' . getmypid() . '.php';
$src  = shell_exec( 'git -C ' . escapeshellarg( $repo ) . ' show v1.3.1:mcw-library-hours.php 2>' . ( '\\' === DIRECTORY_SEPARATOR ? 'NUL' : '/dev/null' ) );
if ( ! is_string( $src ) || false === strpos( $src, 'Plugin Name:' ) ) {
	echo "SKIP: could not read the earlier release from git tag v1.3.1\n";
	exit( 0 );
}
file_put_contents( $old, $src );

$fails = 0;
function check( $cond, $msg ) {
	global $fails;
	echo ( $cond ? 'PASS: ' : 'FAIL: ' ) . $msg . "\n";
	if ( ! $cond ) { $fails++; }
}

$saved = array( 'libraryName' => 'Saved', 'weekly' => array(), 'exceptions' => array(), 'ranges' => array() );
$GLOBALS['wph_options'] = array(
	'mcw_library_hours' => $saved,
	'active_plugins'    => array( 'library-hours/library-hours.php', 'mcw-library-hours/mcw-library-hours.php' ),
);
$GLOBALS['wph_caps'] = array( 'edit_pages' => true, 'activate_plugins' => true );

$old_first = isset( $argv[1] ) && 'old-first' === $argv[1];
$order     = $old_first ? 'earlier release loaded first' : 'this version loaded first';
if ( $old_first ) { require $old; }
require $repo . '/library-hours.php';
if ( ! $old_first ) { require $old; }
unlink( $old );

wph_do( 'plugins_loaded' );
check( libhours_old_copy_loaded(), "$order: earlier copy detected" );
check( array( 'library-hours/library-hours.php' ) === get_option( 'active_plugins' ), "$order: earlier copy switched off" );
check( $saved === $GLOBALS['wph_options']['libhours_data'], "$order: saved hours copied" );

wph_do( 'rest_api_init' );
$ns = array();
foreach ( $GLOBALS['wph_routes'] as $r ) { $ns[] = $r[0] . $r[1]; }
sort( $ns );
check( array( 'library-hours/v1/hours', 'mcw-hours/v1/hours' ) === $ns, "$order: each REST route registered once" );

wph_do( 'admin_menu' );
check( 1 === count( $GLOBALS['wph_menus'] ), "$order: one admin menu" );

check( 2 === count( $GLOBALS['wph_shortcodes'] ), "$order: two shortcode tags, one handler each" );
$html = call_user_func( $GLOBALS['wph_shortcodes']['library_hours'], array() );
check( 1 === substr_count( $html, 'aria-live="polite"' ) && 1 === substr_count( $html, '<script>window.' ), "$order: [library_hours] renders one widget" );
$html = call_user_func( $GLOBALS['wph_shortcodes']['library_hours_full'], array() );
check( 1 === substr_count( $html, 'aria-live="polite"' ), "$order: [library_hours_full] renders one calendar" );

ob_start();
wph_do( 'admin_notices' );
$notice = ob_get_clean();
check( 1 === substr_count( $notice, 'switched off' ), "$order: one notice that the earlier copy was switched off" );

echo "\n" . ( $fails ? "$fails failed\n" : "all passed\n" );
if ( $fails ) { exit( 1 ); }

// Run the other load order once, in its own process.
if ( ! $old_first ) {
	passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' old-first', $code );
	exit( $code );
}
