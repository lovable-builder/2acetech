<?php
register_shutdown_function( function () { $e = error_get_last(); if ( $e && E_ERROR === $e['type'] ) { file_put_contents( '/playground/_surcol-error.txt', print_r( $e, true ) ); } } );
require '/wordpress/wp-load.php';
$r = array();
// No colours set: no classes, no vars.
$r['none_no_class'] = ! in_array( 'ace-coupon-colour', ace_sur_body_class( array() ), true );
ob_start(); ace_sur_vars(); $r['none_no_vars'] = '' === trim( ob_get_clean() );
// Own colours.
set_theme_mod( 'ace_sur_coupon', '#1d4ed8' );
set_theme_mod( 'ace_sur_scene', '#fef3c7' );
$cls = ace_sur_body_class( array() );
$r['coupon_class'] = in_array( 'ace-coupon-colour', $cls, true );
$r['scene_class']  = in_array( 'ace-scene-colour', $cls, true );
ob_start(); ace_sur_vars(); $v = ob_get_clean();
$r['vars'] = false !== strpos( $v, '--own-coupon:#1d4ed8;--own-coupon-fg:#ffffff' ) && false !== strpos( $v, '--own-scene:#fef3c7;--own-scene-fg:#111111' );
// With an occasion on, classes come from has-season.
remove_theme_mod( 'ace_sur_coupon' ); remove_theme_mod( 'ace_sur_scene' );
$cls = ace_sur_body_class( array( 'has-season' ) );
$r['season_classes'] = in_array( 'ace-coupon-colour', $cls, true ) && in_array( 'ace-scene-colour', $cls, true );
// Customizer registers the section and both pickers.
require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';
$wp = new WP_Customize_Manager();
do_action( 'customize_register', $wp );
$r['section'] = (bool) $wp->get_section( 'ace_surprise' );
$r['pickers'] = $wp->get_control( 'ace_sur_coupon' ) instanceof WP_Customize_Color_Control && (bool) $wp->get_control( 'ace_sur_scene' );
// Bad value is refused.
$r['sanitize'] = null === sanitize_hex_color( 'red;}body{display:none' );
file_put_contents( '/playground/_surcol-result.json', wp_json_encode( $r ) );
