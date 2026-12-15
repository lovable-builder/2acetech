<?php
// Test: the Product Cleaner admin AJAX handlers: nonce, capability, and the batch handlers on a small shop.
// Writes /playground/_cleaner-ajax-result.json
$out = array();

class Ace_Test_Die extends Exception {}
add_filter( 'wp_die_ajax_handler', function () { return function ( $msg ) { throw new Ace_Test_Die( is_scalar( $msg ) ? (string) $msg : 'die' ); }; } );
add_filter( 'wp_doing_ajax', '__return_true' );

/** Run a handler and return its JSON answer (or the die message). */
$call = static function ( $handler, $post = array(), $nonce = true ) {
	$_POST    = $post;
	$_REQUEST = $post;
	if ( $nonce ) {
		$_REQUEST['_ajax_nonce'] = wp_create_nonce( 'ace_pc' );
	}
	ob_start();
	$res = null;
	try {
		call_user_func( array( 'ACE_PC_Settings', $handler ) );
	} catch ( Ace_Test_Die $e ) {
		$res = $e->getMessage();
	}
	$body = ob_get_clean();
	$j    = json_decode( $body, true );
	return is_array( $j ) ? $j : array( 'die' => $res, 'raw' => $body );
};

try {
	$editor = wp_insert_user( array( 'user_login' => 'ed', 'user_pass' => 'x', 'user_email' => 'ed@example.com', 'role' => 'editor' ) );
	$admin  = 1;
	$mk = function ( $n ) { $p = new WC_Product_Simple(); $p->set_name( $n ); $p->set_status( 'publish' ); $p->set_regular_price( '10' ); return $p->save(); };
	for ( $i = 1; $i <= 3; $i++ ) { $mk( 'Produkt ' . $i ); }

	foreach ( array( 'ajax_clean', 'ajax_test', 'ajax_recat', 'ajax_sales', 'ajax_brands' ) as $h ) {
		wp_set_current_user( $admin );
		$r = $call( $h, array(), false );
		$out[ "$h: no nonce is refused" ] = isset( $r['die'] ) && ! isset( $r['success'] );
		wp_set_current_user( $editor );
		$r = $call( $h );
		$out[ "$h: editor is refused" ] = isset( $r['success'] ) && false === $r['success'] && 'Not allowed' === $r['data'];
	}

	wp_set_current_user( $admin );
	update_option( 'ace_pc_settings', array( 'provider' => 'deepseek', 'keys' => array(), 'model' => '', 'auto' => 1, 'category' => 'Oświetlenie', 'sku_prefix' => '2AC-' ) );
	$r = $call( 'ajax_sales', array( 'offset' => 0 ) );
	$out['sales: batch answers'] = array( $r['success'] ?? null, $r['data']['changed'] ?? null, $r['data']['next'] ?? null, $r['data']['done'] ?? null );
	$r = $call( 'ajax_sales', array( 'offset' => 20 ) );
	$out['sales: offset past the end is done'] = true === ( $r['data']['done'] ?? null );
	$r = $call( 'ajax_clean', array( 'id' => 0 ) );
	$out['clean: unknown product gives an error, not a crash'] = isset( $r['success'] ) && false === $r['success'];
	$r = $call( 'ajax_test' );
	$out['test: without key gives an error answer'] = isset( $r['success'] ) && false === $r['success'];
} catch ( Throwable $e ) {
	$out['ERROR'] = get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine();
}
file_put_contents( '/playground/_cleaner-ajax-result.json', wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
