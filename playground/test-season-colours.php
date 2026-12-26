<?php
register_shutdown_function( function () { $e = error_get_last(); if ( $e ) { file_put_contents( '/playground/_season-colours-error.txt', print_r( $e, true ) ); } } );
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
wp_set_current_user( 1 );
ob_start();
ACEASEAS_Admin::page();
$html = ob_get_clean();
$out  = array(
	'coupon_field' => false !== strpos( $html, '[coupon]' ),
	'scene_field'  => false !== strpos( $html, '[scene]' ),
	'christmas_coupon_value' => false !== strpos( $html, 'value="#17693a"' ),
);
// Save path: a changed coupon colour is stored, then printed as a CSS variable.
$_POST = array();
$s = aceseas_settings();
$s['mode'] = 'manual'; $s['manual'] = 'christmas';
$s['packs']['christmas']['coupon'] = '#123456';
update_option( 'aceseas_settings', $s );
$p = aceseas_pack( 'christmas' );
$out['pack_override'] = '#123456' === $p['coupon'];
$out['dark_check'] = ACEASEAS_Front::is_dark( '#123456' ) && ! ACEASEAS_Front::is_dark( '#fde8f0' );
ob_start(); ACEASEAS_Front::css_vars(); $css = ob_get_clean();
$out['css_var'] = false !== strpos( $css, '--season-coupon:#123456;--season-coupon-fg:#ffffff;' ) && false !== strpos( $css, '--season-scene:#14532d' );
file_put_contents( '/playground/_season-colours-result.json', wp_json_encode( $out ) );
