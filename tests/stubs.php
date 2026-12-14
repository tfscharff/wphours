<?php
/**
 * WordPress stubs shared by tests/run.php and tests/both-loaded.php: just enough of the functions
 * the plugin calls, recording what it registers in $GLOBALS['wph_*'].
 */

define( 'ABSPATH', __DIR__ );

$GLOBALS['wph_options']      = array();
$GLOBALS['wph_site_options'] = array();
$GLOBALS['wph_actions']      = array();  // hook => list of callbacks
$GLOBALS['wph_filters']      = array();  // hook => list of [callback, accepted args]
$GLOBALS['wph_shortcodes']   = array();  // tag => callback
$GLOBALS['wph_routes']       = array();  // list of [namespace, route, args]
$GLOBALS['wph_menus']        = array();
$GLOBALS['wph_caps']         = array( 'edit_pages' => true );
$GLOBALS['wph_multisite']    = false;
$GLOBALS['wph_deactivated']  = array();  // list of plugin lists passed to deactivate_plugins()

class WP_Error {
	public $code; public $message; public $data;
	public function __construct( $code = '', $message = '', $data = array() ) { $this->code = $code; $this->message = $message; $this->data = $data; }
}

class WP_REST_Request {
	private $json;
	public function __construct( $json = null ) { $this->json = $json; }
	public function get_json_params() { return $this->json; }
}

function add_action( $hook, $cb, $priority = 10, $args = 1 ) { $GLOBALS['wph_actions'][ $hook ][] = $cb; }
function add_filter( $hook, $cb, $priority = 10, $args = 1 ) { $GLOBALS['wph_filters'][ $hook ][] = array( $cb, $args ); }
function wph_filter( $hook, $value, $extra = array() ) {
	if ( empty( $GLOBALS['wph_filters'][ $hook ] ) ) { return $value; }
	foreach ( $GLOBALS['wph_filters'][ $hook ] as $f ) {
		$value = call_user_func_array( $f[0], array_slice( array_merge( array( $value ), $extra ), 0, $f[1] ) );
	}
	return $value;
}
/** Run every callback registered for an action (the tests fire hooks by hand). */
function wph_do( $hook ) {
	if ( empty( $GLOBALS['wph_actions'][ $hook ] ) ) { return; }
	foreach ( $GLOBALS['wph_actions'][ $hook ] as $cb ) { call_user_func( $cb ); }
}
function add_shortcode( $tag, $cb ) { $GLOBALS['wph_shortcodes'][ $tag ] = $cb; }
function add_menu_page() { $GLOBALS['wph_menus'][] = func_get_args(); }
function register_rest_route( $ns, $route, $args ) { $GLOBALS['wph_routes'][] = array( $ns, $route, $args ); }
function rest_ensure_response( $d ) { return $d; }
function rest_url( $p = '' ) { return 'https://example.test/wp-json/' . $p; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function wp_safe_redirect( $to ) { $GLOBALS['wph_redirect'] = $to; return true; }
function wp_create_nonce( $a ) { return 'nonce123'; }
function get_option( $k, $default = false ) {
	$pre = wph_filter( "pre_option_$k", false, array( $k, $default ) );
	if ( false !== $pre ) { return $pre; }
	return array_key_exists( $k, $GLOBALS['wph_options'] ) ? $GLOBALS['wph_options'][ $k ] : $default;
}
function add_option( $k, $v = '' ) {
	if ( array_key_exists( $k, $GLOBALS['wph_options'] ) ) { return false; }
	$GLOBALS['wph_options'][ $k ] = $v;
	return true;
}
function update_option( $k, $v, $autoload = null ) {
	$old = get_option( $k );
	$v   = wph_filter( "pre_update_option_$k", $v, array( $old, $k ) );
	if ( $v === $old ) { return false; }
	$GLOBALS['wph_options'][ $k ] = $v;
	return true;
}
function delete_option( $k ) { unset( $GLOBALS['wph_options'][ $k ] ); return true; }
function is_multisite() { return $GLOBALS['wph_multisite']; }
function get_site_option( $k, $default = false ) { return array_key_exists( $k, $GLOBALS['wph_site_options'] ) ? $GLOBALS['wph_site_options'][ $k ] : $default; }
function deactivate_plugins( $plugins, $silent = false, $network_wide = null ) {
	$plugins = (array) $plugins;
	$GLOBALS['wph_deactivated'][] = $plugins;
	$GLOBALS['wph_options']['active_plugins'] = array_values( array_diff( (array) get_option( 'active_plugins', array() ), $plugins ) );
	$net = (array) get_site_option( 'active_sitewide_plugins', array() );
	foreach ( $plugins as $p ) { unset( $net[ $p ] ); }
	$GLOBALS['wph_site_options']['active_sitewide_plugins'] = $net;
}
function current_user_can( $cap ) { return ! empty( $GLOBALS['wph_caps'][ $cap ] ); }
function __return_true() { return true; }
function get_bloginfo( $show = '' ) { return 'name' === $show ? 'Example Site' : ''; }
function shortcode_atts( $pairs, $atts, $tag = '' ) {
	$atts = (array) $atts;
	$out  = array();
	foreach ( $pairs as $k => $v ) { $out[ $k ] = array_key_exists( $k, $atts ) ? $atts[ $k ] : $v; }
	return $out;
}
function wp_json_encode( $d ) { return json_encode( $d ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8', false ); }
function esc_url_raw( $s, $protocols = null ) { return preg_match( '#^https?://#i', $s ) ? $s : ''; }
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }
