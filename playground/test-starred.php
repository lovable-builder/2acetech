<?php
register_shutdown_function( function () { $e = error_get_last(); if ( $e && E_ERROR === $e['type'] ) { file_put_contents( '/playground/_starred-error.txt', print_r( $e, true ) ); } } );
require '/wordpress/wp-load.php';
$ids = array();
for ( $i = 1; $i <= 12; $i++ ) {
	$p = new WC_Product_Simple();
	$p->set_name( 'Test ' . $i );
	$p->set_regular_price( (string) ( 10 + $i ) );
	$p->set_status( 'publish' );
	$ids[] = $p->save();
}
// Star two products only.
foreach ( array( $ids[7], $ids[9] ) as $id ) { $p = wc_get_product( $id ); $p->set_featured( true ); $p->save(); }
$list  = ace_starred_first( 10 );
$first = array_map( function ( $p ) { return $p->get_id(); }, array_slice( $list, 0, 2 ) );
$all   = array_map( function ( $p ) { return $p->get_id(); }, $list );
sort( $first );
$want = array( $ids[7], $ids[9] ); sort( $want );
$out = array(
	'two_starred_first' => $first === $want,
	'filled_to_10'      => 10 === count( $list ),
	'no_duplicates'     => count( $all ) === count( array_unique( $all ) ),
);
// The rail in template-parts/surprise.php calls ace_starred_first( 10 ); it renders only with a coupon tile on.
file_put_contents( '/playground/_starred-result.json', wp_json_encode( $out ) );
