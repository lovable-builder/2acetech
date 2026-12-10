<?php
// Runs the real save handler with a posted form (the way the Occasions screen sends it) and records what was stored.
require_once ABSPATH . 'wp-admin/includes/admin.php';
wp_set_current_user( 1 );
$case = isset( $GLOBALS['aceseas_case'] ) ? $GLOBALS['aceseas_case'] : 'auto';
delete_option( 'aceseas_settings' );
$_REQUEST['_wpnonce'] = $_POST['_wpnonce'] = wp_create_nonce( 'aceseas_save' );
$_REQUEST['_wp_http_referer'] = '/wp-admin/admin.php?page=aceseas';
// The form posts every occasion, with its mascot radio ("preset" by default), exactly like the real page.
$packs = array();
foreach ( array_keys( aceseas_presets() ) as $id ) {
	$packs[ $id ] = array( 'enabled' => '1', 'text' => aceseas_presets()[ $id ]['text'], 'effect' => aceseas_presets()[ $id ]['effect'], 'mascot_mode' => 'preset', 'decor_on' => '1', 'mascot' => '' );
}
$_POST['action'] = 'aceseas_save';
$_POST['mode']   = ( 'manual' === $case ) ? 'manual' : ( 'off' === $case ? 'off' : 'auto' );
$_POST['manual'] = 'christmas';
$_POST['packs']  = $packs;
if ( 'dates' === $case ) {
	$_POST['packs']['halloween']['custom_start'] = '2026-12-01';
	$_POST['packs']['halloween']['custom_end']   = '2026-12-31';
}
add_filter( 'wp_redirect', function () { return false; } ); // Do not leave the script, but the handler still calls exit.
register_shutdown_function( function () use ( $case ) {
	$s = get_option( 'aceseas_settings' );
	file_put_contents( '/playground/_seasons-save-' . $case . '.json', json_encode( array( 'stored_mode' => $s['mode'] ?? null, 'stored_manual' => $s['manual'] ?? null, 'effective_mode' => aceseas_settings()['mode'], 'active' => ( aceseas_active( '2026-12-10' )['id'] ?? '' ) ) ) );
} );
ACEASEAS_Admin::save();
