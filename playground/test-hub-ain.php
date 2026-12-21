<?php
// Test for 2ACE Seller Hub 0.9.0 (still true in 0.9.1): the AIN (2ACE Item Number) names the product; it is never the WooCommerce SKU.
// Writes /playground/_hub-ain-result.json: every check is "PASS ..." or "FAIL ...".
$out   = array();
$calls = array();
$ok    = function ( string $name, bool $cond, $extra = '' ) use ( &$out ) {
	$out[] = ( $cond ? 'PASS ' : 'FAIL ' ) . $name . ( $cond || '' === $extra ? '' : '  -> ' . ( is_string( $extra ) ? $extra : wp_json_encode( $extra ) ) );
};

// ---- a fake 2ACE ----
$state = array(
	'products' => array( // ain => sku, for seller key-a
		'2A-000101' => 'CUP',
		'2A-000102' => 'BOWL',
		'2A-000103' => '2A-000103', // a test product made before the SKU was required: its 2ACE SKU is its AIN
	),
	'listings' => array( array( 'id' => 'L1', 'sku' => 'CUP', 'ain' => '2A-000101', 'internal_code' => '2A-000101', 'title' => 'Kubek', 'price_pln' => 20 ) ),
	'stock'    => array( '2A-000101' => 4, '2A-000102' => 6, '2A-000103' => 1 ),
	'orders'   => array(),
);
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) use ( &$calls, &$state ) {
		if ( 0 !== strpos( $url, ACE_HUB_API ) ) {
			return $pre;
		}
		$path = substr( $url, strlen( ACE_HUB_API ) );
		$key  = isset( $args['headers']['Authorization'] ) ? substr( $args['headers']['Authorization'], 7 ) : '';
		$body = isset( $args['body'] ) ? json_decode( $args['body'], true ) : null;
		$calls[] = array( $args['method'], $path, $key, $body, (string) ( $args['headers']['Idempotency-Key'] ?? '' ) );
		$r = function ( $code, $data ) {
			return array( 'headers' => array(), 'body' => wp_json_encode( $data ), 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null );
		};
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $q );
		if ( 0 === strpos( $path, '/products' ) ) {
			$items = array();
			foreach ( $state['products'] as $ain => $sku ) {
				$items[] = array( 'sku' => $sku, 'ain' => $ain, 'internal_code' => $ain, 'name' => 'P ' . $sku );
			}
			return $r( 200, array( 'items' => $items, 'next_cursor' => null ) );
		}
		if ( '/listings' === $path ) {
			return $r( 200, array( 'items' => $state['listings'] ) );
		}
		if ( preg_match( '#^/listings/([^/]+)/(published|shop-event)$#', $path ) ) {
			return $r( 200, array( 'ok' => true ) );
		}
		if ( 0 === strpos( $path, '/stock' ) ) {
			$items = array();
			foreach ( explode( ',', (string) ( $q['skus'] ?? '' ) ) as $code ) {
				foreach ( $state['products'] as $ain => $sku ) {
					if ( $code === $ain || $code === $sku ) {
						$items[] = array( 'sku' => $sku, 'ain' => $ain, 'sellable' => $state['stock'][ $ain ] );
					}
				}
			}
			return $r( 200, array( 'items' => $items ) );
		}
		if ( 'POST' === $args['method'] && '/orders' === $path ) {
			$state['orders'][ $body['external_ref'] ] = array( 'external_ref' => $body['external_ref'], 'ref' => 'O-1', 'status' => 'allocated' );
			return $r( 201, array( 'ref' => 'O-1', 'status' => 'allocated' ) );
		}
		if ( 'POST' === $args['method'] && ( '/returns' === $path || '/refunds' === $path ) ) {
			return $r( 201, array( 'ref' => 'R-1', 'external_ref' => $body['external_ref'], 'duplicate' => false ) );
		}
		if ( 'POST' === $args['method'] && preg_match( '#^/orders/([^/]+)/prices$#', $path ) ) {
			return $r( 200, array( 'priced' => count( $body['lines'] ), 'already_priced' => 0 ) );
		}
		if ( 0 === strpos( $path, '/orders?' ) ) {
			return $r( 200, array( 'items' => array_values( $state['orders'] ) ) );
		}
		return $r( 404, array( 'error' => array( 'code' => 'not_found' ) ) );
	},
	10,
	3
);
$by = function ( string $method, string $prefix ) use ( &$calls ) {
	return array_values( array_filter( $calls, function ( $c ) use ( $method, $prefix ) { return $c[0] === $method && 0 === strpos( $c[1], $prefix ); } ) );
};
$mk = function ( string $name, string $wc_sku, string $hub_sku, string $seller, string $ain = '' ) {
	$p = new WC_Product_Simple();
	$p->set_name( $name );
	$p->set_sku( $wc_sku );
	$p->set_regular_price( '10' );
	$p->set_status( 'publish' );
	$id = $p->save();
	update_post_meta( $id, '_ace_hub_sku', $hub_sku );
	update_post_meta( $id, '_ace_hub_conn', $seller );
	if ( '' !== $ain ) {
		update_post_meta( $id, '_ace_ain', $ain );
	}
	return (int) $id;
};

try {
	$s = Ace_Hub_Vault::add( 'key-a', array( 'org_name' => 'Seller A' ) );
	$ok( 'the plugin is version 0.9.1', '0.9.1' === ACE_HUB_VERSION );
	$ok( 'AIN shape check', Ace_Hub_Ain::valid( '2A-000101' ) && ! Ace_Hub_Ain::valid( '5901234123457' ) && ! Ace_Hub_Ain::valid( 'CUP' ) );

	// 1. Publishing keeps the seller SKU as the WooCommerce SKU and stores the AIN apart.
	list( $done, $errors ) = Ace_Hub_Publisher::run();
	$cup = Ace_Hub_Ain::product_id( $s, '2A-000101' );
	$ok( 'publishing links the product by AIN', 1 === $done && $cup > 0 && '2A-000101' === get_post_meta( $cup, '_ace_ain', true ), array( $done, $errors ) );
	$ok( 'the WooCommerce SKU is the seller SKU, never the AIN', 'CUP' === wc_get_product( $cup )->get_sku() );
	$ok( 'stock at publishing is asked by AIN', 4 === wc_get_product( $cup )->get_stock_quantity() && (bool) array_filter( $by( 'GET', '/stock' ), function ( $c ) { return false !== strpos( $c[1], '2A-000101' ); } ) );

	// 2. The seller changes the SKU in 2ACE: publishing again updates the same product (found by AIN), not a new one.
	$state['products']['2A-000101'] = 'CUP-NEW';
	$state['listings'][0]['sku']     = 'CUP-NEW';
	Ace_Hub_Publisher::run();
	$ok( 'a renamed SKU updates the same product', Ace_Hub_Ain::product_id( $s, '2A-000101' ) === $cup && 'CUP-NEW' === wc_get_product( $cup )->get_sku() && 'CUP-NEW' === get_post_meta( $cup, '_ace_hub_sku', true ) && 0 === wc_get_product_id_by_sku( 'CUP' ) );

	// 3. Catch-up for products made before 0.9.0.
	$bowl  = $mk( 'Miska', '2A-000102', '2A-000102', $s );          // old product: its WooCommerce SKU was the AIN
	$plate = $mk( 'Talerz', '2A-000103', '2A-000103', $s );         // the 2ACE SKU itself is still the AIN
	$other = $mk( 'Cudzy', 'FOREIGN', 'FOREIGN', $s );              // not known in 2ACE
	$plain = $mk( 'Zwykły', 'SHOP-1', '', '' );                     // not a 2ACE product at all
	$n = Ace_Hub_Ain::refresh( true );
	$ok( 'catch-up stores the AIN of older products', '2A-000102' === get_post_meta( $bowl, '_ace_ain', true ) && '2A-000103' === get_post_meta( $plate, '_ace_ain', true ), $n );
	$ok( 'an AIN in the WooCommerce SKU is replaced by the seller SKU', 'BOWL' === wc_get_product( $bowl )->get_sku() && 'BOWL' === get_post_meta( $bowl, '_ace_hub_sku', true ) );
	$ok( 'when the seller has no own SKU yet, the AIN is taken out of the WooCommerce SKU', '' === wc_get_product( $plate )->get_sku() );
	$ok( 'products unknown to 2ACE and shop products are left alone', 'FOREIGN' === wc_get_product( $other )->get_sku() && '' === get_post_meta( $other, '_ace_ain', true ) && 'SHOP-1' === wc_get_product( $plain )->get_sku() );
	$ok( 'the catch-up runs at most hourly', 0 === Ace_Hub_Ain::refresh() );
	$no_ain_in_sku = true;
	foreach ( wc_get_products( array( 'limit' => -1, 'return' => 'objects' ) ) as $p ) {
		$no_ain_in_sku = $no_ain_in_sku && ! Ace_Hub_Ain::valid( (string) $p->get_sku() );
	}
	$ok( 'no shop product has an AIN as its SKU', $no_ain_in_sku );

	// 4. Orders, prices and refunds name the product by AIN.
	$order = wc_create_order();
	$order->add_product( wc_get_product( $cup ), 2 );
	$order->add_product( wc_get_product( $bowl ), 1 );
	$order->set_address( array( 'first_name' => 'Jan', 'last_name' => 'Kowalski', 'address_1' => 'Prosta 1', 'postcode' => '00-001', 'city' => 'Warszawa', 'country' => 'PL', 'phone' => '500100200', 'email' => 'buyer@example.test' ), 'billing' );
	$order->set_billing_email( 'buyer@example.test' );
	$order->set_currency( 'PLN' );
	$order->calculate_totals();
	$order->save();
	$calls = array();
	$order->update_status( 'processing' );
	$oc   = $by( 'POST', '/orders' );
	$sent = $oc ? $oc[0][3]['lines'] : array();
	$ok( 'order lines carry the AIN and not the SKU', 2 === count( $sent ) && '2A-000101' === ( $sent[0]['ain'] ?? '' ) && 2 === $sent[0]['qty'] && ! isset( $sent[0]['sku'] ) && '2A-000102' === ( $sent[1]['ain'] ?? '' ), $sent );
	$calls = array();
	delete_option( Ace_Hub_Orders::PRICES );
	Ace_Hub_Orders::backfill_prices();
	$pc = $by( 'POST', '/orders/' );
	$ok( 'late prices name the product by AIN', $pc && '2A-000101' === ( $pc[0][3]['lines'][0]['ain'] ?? '' ), $pc );

	// 5. A line from a product without an AIN still goes by SKU (older plugins and products).
	$ok( 'a line without an AIN is sent by SKU', array( 'sku' => 'X-1' ) === Ace_Hub_Ain::line( 'X-1', '' ) && array( 'ain' => '2A-000101' ) === Ace_Hub_Ain::line( 'X-1', '2A-000101' ) );

	// 6. The AIN is kept on the order item and shown in wp-admin.
	$item = new WC_Order_Item_Product();
	$item->set_product_id( $cup );
	Ace_Hub_Ain::stamp_item( $item );
	$ok( 'a new order item keeps the AIN', '2A-000101' === $item->get_meta( '_ace_ain' ) );
	$items = array_values( wc_get_order( $order->get_id() )->get_items() );
	ob_start();
	Ace_Hub_Ain::item_display( $items[0]->get_id(), $items[0] );
	$html = ob_get_clean();
	$ok( 'the order line in wp-admin shows the AIN', false !== strpos( $html, 'AIN' ) && false !== strpos( $html, '2A-000101' ), $html );
	$GLOBALS['post'] = get_post( $cup );
	ob_start();
	Ace_Hub_Ain::product_field();
	$html = ob_get_clean();
	$ok( 'the product edit screen shows the AIN', false !== strpos( $html, '2A-000101' ), $html );

	// 7. Returns carry the AIN to 2ACE and keep the SKU for the shop's own screens.
	$o = wc_get_order( $order->get_id() );
	$o->update_meta_data( '_ace_parts', array( $s => array( 'ref' => 'O-1', 'status' => 'shipped', 'open' => false ) ) );
	$o->save();
	$o->update_status( 'completed' );
	$o     = wc_get_order( $order->get_id() );
	$items = array_values( $o->get_items() );
	$wd    = wp_insert_post( array( 'post_type' => 'ace_withdrawal', 'post_status' => 'publish', 'post_title' => 'x', 'post_content' => 'x', 'meta_input' => array( '_ace_wd_email' => 'buyer@example.test', '_ace_wd_order_number' => (string) $o->get_order_number(), '_ace_wd_order_id' => (int) $o->get_id() ) ) );
	$calls = array();
	$res   = Ace_Hub_Returns::accept( (int) $wd, array( (int) $items[0]->get_id() => '1' ) );
	$rc    = $by( 'POST', '/returns' );
	$st    = get_post_meta( $wd, Ace_Hub_Returns::STATE, true );
	$ok( 'the return line sent to 2ACE names the product by AIN', $rc && array( array( 'ain' => '2A-000101', 'qty' => 1 ) ) === $rc[0][3]['lines'], array( $res, $rc ) );
	$ok( 'the return kept in the shop has both SKU and AIN', 'CUP-NEW' === ( $st['sellers'][ $s ]['lines'][0]['sku'] ?? '' ) && '2A-000101' === ( $st['sellers'][ $s ]['lines'][0]['ain'] ?? '' ), $st );

	// 8. Stock sync still works.
	$state['stock']['2A-000101'] = 9;
	Ace_Hub_Sync::stock();
	$ok( 'stock sync still updates the product', 9 === wc_get_product( $cup )->get_stock_quantity() );
} catch ( Throwable $e ) {
	$out[] = 'FAIL exception: ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine();
}
$pass = count( array_filter( $out, function ( $l ) { return 0 === strpos( $l, 'PASS' ); } ) );
$out[] = $pass . ' passed, ' . ( count( $out ) - $pass ) . ' failed';
file_put_contents( '/playground/_hub-ain-result.json', wp_json_encode( $out, JSON_PRETTY_PRINT ) );
