<?php
// Test for 2ACE Seller Hub 0.7 (several sellers in one shop) against a fake 2ACE Bridge API.
// Writes /playground/_hub-multi-result.json: every check is "PASS ..." or "FAIL ...".
$out   = array();
$calls = array();
$ok    = function ( string $name, bool $cond, $extra = '' ) use ( &$out ) {
	$out[] = ( $cond ? 'PASS ' : 'FAIL ' ) . $name . ( $cond || '' === $extra ? '' : '  -> ' . ( is_string( $extra ) ? $extra : wp_json_encode( $extra ) ) );
};

// ---- the fake 2ACE: one answer set per key (= per seller) ----
$state = array(
	'listings' => array(
		'key-one' => array( array( 'id' => 'L1', 'sku' => 'MUG', 'title' => 'Kubek', 'price_pln' => 29.9 ) ),
		'key-two' => array( array( 'id' => 'L2', 'sku' => 'LAMP', 'title' => 'Lampa', 'price_pln' => 99 ), array( 'id' => 'L3', 'sku' => 'MUG', 'title' => 'Kubek innego sprzedawcy', 'price_pln' => 10 ) ),
	),
	'stock'    => array( 'key-one' => array( 'MUG' => 5 ), 'key-two' => array( 'LAMP' => 7, 'MUG' => 3 ) ),
	'orders'   => array( 'key-one' => array(), 'key-two' => array() ),
	'pair'     => array(),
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
		$calls[] = array( $args['method'], $path, $key, $body );
		$r = function ( $code, $data ) {
			return array( 'headers' => array(), 'body' => wp_json_encode( $data ), 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null );
		};
		if ( '/pair' === $path ) {
			$state['pair'][] = $body['external_seller_id'];
			$n = count( $state['pair'] );
			return $r( 200, array( 'api_key' => 'key-pair-' . $n, 'connection_id' => 'c' . $n, 'org' => array( 'name' => 'Seller ' . $n ) ) );
		}
		if ( '/connection' === $path ) {
			return $r( 200, array( 'org_status' => 'active', 'fulfil_mode' => 'full' ) );
		}
		if ( '/listings' === $path ) {
			return $r( 200, array( 'items' => $state['listings'][ $key ] ?? array() ) );
		}
		if ( preg_match( '#^/listings/([^/]+)/(published|shop-event)$#', $path ) ) {
			return $r( 200, array( 'ok' => true ) );
		}
		if ( 0 === strpos( $path, '/stock' ) ) {
			parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $q );
			$items = array();
			foreach ( explode( ',', (string) ( $q['skus'] ?? '' ) ) as $sku ) {
				if ( isset( $state['stock'][ $key ][ $sku ] ) ) {
					$items[] = array( 'sku' => $sku, 'sellable' => $state['stock'][ $key ][ $sku ] );
				}
			}
			return $r( 200, array( 'items' => $items ) );
		}
		if ( 'POST' === $args['method'] && '/orders' === $path && '' === (string) ( $body['ship']['phone'] ?? '' ) ) {
			return $r( 422, array( 'error' => array( 'code' => 'ship_invalid', 'message' => 'The recipient phone number is required, the carrier needs it to deliver' ) ) );
		}
		if ( 'POST' === $args['method'] && '/orders' === $path ) {
			$ref = ( 'key-one' === $key ? 'O-A' : 'O-B' ) . count( $state['orders'][ $key ] );
			$state['orders'][ $key ][ $body['external_ref'] ] = array( 'external_ref' => $body['external_ref'], 'ref' => $ref, 'status' => 'allocated' );
			return $r( 201, array( 'ref' => $ref, 'status' => 'allocated' ) );
		}
		if ( preg_match( '#^/orders/([^/]+)/cancel$#', $path, $m ) ) {
			return $r( 200, array( 'ok' => true ) );
		}
		if ( 0 === strpos( $path, '/orders?' ) ) {
			return $r( 200, array( 'items' => array_values( $state['orders'][ $key ] ?? array() ) ) );
		}
		return $r( 404, array( 'error' => array( 'code' => 'not_found' ) ) );
	},
	10,
	3
);
$by = function ( string $method, string $prefix ) use ( &$calls ) {
	return array_values( array_filter( $calls, function ( $c ) use ( $method, $prefix ) { return $c[0] === $method && 0 === strpos( $c[1], $prefix ); } ) );
};

try {
	// 1. A shop that ran version 0.6 (one seller) moves to the list without pairing again.
	update_option( 'ace_hub_connection', array( 'key' => Ace_Hub_Vault::seal( 'key-one' ), 'org_name' => 'RIMFYA', 'paired_at' => time() ) );
	$old = new WC_Product_Simple();
	$old->set_name( 'Stary produkt' );
	$old->set_sku( 'OLD-1' );
	$old_id = $old->save();
	update_post_meta( $old_id, '_ace_hub_sku', 'OLD-1' );
	Ace_Hub_Vault::migrate();
	$ok( 'the old single seller becomes seller s1, with its key', 'key-one' === Ace_Hub_Vault::key( 's1' ) && 'RIMFYA' === ( Ace_Hub_Vault::get( 's1' )['org_name'] ?? '' ) && false === get_option( 'ace_hub_connection', false ) );
	$ok( 'its existing products are marked as its own', 's1' === get_post_meta( $old_id, '_ace_hub_conn', true ) );

	// 2. Adding a second seller: every pairing sends a new seller id (2ACE refuses the same id twice).
	$a = Ace_Hub_Vault::new_seller_id();
	$b = Ace_Hub_Vault::new_seller_id();
	$ok( 'each pairing uses a different seller id', $a !== $b && 0 === strpos( $a, 'wp' ) );
	$s2 = Ace_Hub_Vault::add( 'key-two', array( 'org_name' => '4 Squad' ) );
	$ok( 'the second seller is s2 and both keys are kept', 's2' === $s2 && array( 's1' => 'key-one', 's2' => 'key-two' ) === Ace_Hub_Vault::keys() );

	// 3. Publishing: each seller's listings, with that seller's key; a SKU of another seller is refused.
	list( $done, $errors ) = Ace_Hub_Publisher::run();
	$mug  = wc_get_product_id_by_sku( 'MUG' );
	$lamp = wc_get_product_id_by_sku( 'LAMP' );
	$ok( 'two listings published (one per seller)', 2 === $done, array( $done, $errors ) );
	$ok( 'each product belongs to its seller', 's1' === get_post_meta( $mug, '_ace_hub_conn', true ) && 's2' === get_post_meta( $lamp, '_ace_hub_conn', true ) );
	$ok( 'the same SKU from another seller is refused, the first seller keeps it', 1 === count( $errors ) && false !== strpos( $errors[0], '4 Squad' ) && false !== strpos( $errors[0], 'innego sprzedawcy' ) && 'Kubek' === wc_get_product( $mug )->get_name(), $errors );
	$pub = $by( 'POST', '/listings/' );
	$ok( 'publishing is confirmed to 2ACE with the right key', 2 === count( $pub ) && 'key-one' === $pub[0][2] && '/listings/L1/published' === $pub[0][1] && 'key-two' === $pub[1][2], $pub );
	$ok( 'stock at publishing comes from the right seller', 5 === wc_get_product( $mug )->get_stock_quantity() && 7 === wc_get_product( $lamp )->get_stock_quantity() );

	// 4. Stock sync asks each seller only for its own products.
	$state['stock']['key-one']['MUG']  = 2;
	$state['stock']['key-two']['LAMP'] = 9;
	$calls = array();
	Ace_Hub_Sync::stock();
	$st = $by( 'GET', '/stock' );
	$ok( 'stock sync: seller 1 asked for its products, seller 2 for its own', 2 === count( $st ) && 'key-one' === $st[0][2] && false !== strpos( $st[0][1], 'MUG' ) && false === strpos( $st[0][1], 'LAMP' ) && 'key-two' === $st[1][2] && false !== strpos( $st[1][1], 'LAMP' ) && false === strpos( $st[1][1], 'MUG' ), $st );
	$ok( 'stock updated per seller', 2 === wc_get_product( $mug )->get_stock_quantity() && 9 === wc_get_product( $lamp )->get_stock_quantity() );

	// 5. An order with products of both sellers becomes two warehouse orders.
	$order = wc_create_order();
	$order->add_product( wc_get_product( $mug ), 1 );
	$order->add_product( wc_get_product( $lamp ), 2 );
	$order->set_address( array( 'first_name' => 'Jan', 'last_name' => 'Kowalski', 'address_1' => 'Prosta 1', 'postcode' => '00-001', 'city' => 'Warszawa', 'country' => 'PL', 'phone' => '500100200' ), 'billing' );
	$order->save();
	$calls = array();
	$order->update_status( 'processing' );
	$oc = $by( 'POST', '/orders' );
	$ok( 'one warehouse order per seller, each with only its own lines and key', 2 === count( $oc ) && 'key-one' === $oc[0][2] && array( array( 'sku' => 'MUG', 'qty' => 1 ) ) === $oc[0][3]['lines'] && 'key-two' === $oc[1][2] && array( array( 'sku' => 'LAMP', 'qty' => 2 ) ) === $oc[1][3]['lines'], $oc );
	$o     = wc_get_order( $order->get_id() );
	$parts = Ace_Hub_Orders::parts( $o );
	$ok( 'the order remembers both parts', 'O-A0' === ( $parts['s1']['ref'] ?? '' ) && 'O-B0' === ( $parts['s2']['ref'] ?? '' ) && '1' === $o->get_meta( '_ace_open' ), $parts );
	$calls = array();
	Ace_Hub_Orders::push( $order->get_id() );
	$ok( 'paying again sends nothing twice', ! $by( 'POST', '/orders' ) );

	// 6. Tracking: the order is completed only when both parts have shipped.
	$ext = 'WC-' . $o->get_order_number();
	$state['orders']['key-one'][ $ext ]['status']   = 'shipped';
	$state['orders']['key-one'][ $ext ]['shipment'] = array( 'carrier' => 'InPost', 'tracking_numbers' => array( 'TR-1' ) );
	Ace_Hub_Orders::sync_status();
	$o = wc_get_order( $order->get_id() );
	$ok( 'one part shipped: the order stays in processing, tracking is saved', $o->has_status( 'processing' ) && 'TR-1' === ( Ace_Hub_Orders::parts( $o )['s1']['tracking'] ?? '' ), Ace_Hub_Orders::parts( $o ) );
	$state['orders']['key-two'][ $ext ]['status']   = 'shipped';
	$state['orders']['key-two'][ $ext ]['shipment'] = array( 'carrier' => 'DPD', 'tracking_numbers' => array( 'TR-2' ) );
	Ace_Hub_Orders::sync_status();
	$o = wc_get_order( $order->get_id() );
	$ok( 'both parts shipped: the order is completed, both tracking numbers kept', $o->has_status( 'completed' ) && 'TR-1, TR-2' === $o->get_meta( '_ace_tracking' ) && '0' === $o->get_meta( '_ace_open' ), array( $o->get_status(), $o->get_meta( '_ace_tracking' ) ) );

	// 7. Cancelling a shop order cancels each seller's part with its own key.
	$o2 = wc_create_order();
	$o2->add_product( wc_get_product( $mug ), 1 );
	$o2->add_product( wc_get_product( $lamp ), 1 );
	$o2->set_address( array( 'first_name' => 'Jan', 'last_name' => 'Kowalski', 'address_1' => 'Prosta 1', 'postcode' => '00-001', 'city' => 'Warszawa', 'country' => 'PL', 'phone' => '500100200' ), 'billing' );
	$o2->save();
	$o2->update_status( 'processing' );
	$calls = array();
	wc_get_order( $o2->get_id() )->update_status( 'cancelled' );
	$cc = $by( 'POST', '/orders/' );
	$ok( 'cancel goes to both sellers', 2 === count( $cc ) && array( 'key-one', 'key-two' ) === array( $cc[0][2], $cc[1][2] ), $cc );
	$ok( 'after cancelling nothing is left open', '0' === wc_get_order( $o2->get_id() )->get_meta( '_ace_open' ) );

	// 8. A change in the shop is reported with the key of the product's seller.
	$calls = array();
	wp_trash_post( $lamp );
	$ev = $by( 'POST', '/listings/' );
	$ok( 'trashing seller 2 product is reported with seller 2 key', 1 === count( $ev ) && '/listings/L2/shop-event' === $ev[0][1] && 'key-two' === $ev[0][2] && 'trashed' === $ev[0][3]['event'], $ev );
	wp_untrash_post( $lamp );

	// 9. An order made by version 0.6 is still followed (as the old seller's part).
	$o3 = wc_create_order();
	$o3->add_product( wc_get_product( $mug ), 1 );
	$o3->update_meta_data( '_ace_order_ref', 'O-OLD' );
	$o3->update_meta_data( '_ace_open', '1' );
	$o3->update_meta_data( '_ace_order_status', 'allocated' );
	$o3->save();
	$ok( 'an old order reads as seller s1 part', 'O-OLD' === ( Ace_Hub_Orders::parts( wc_get_order( $o3->get_id() ) )['s1']['ref'] ?? '' ) );

	// 10. Disconnecting one seller leaves the other working and takes the first one's products off sale.
	$mug_before = wc_get_product( $mug )->get_stock_quantity();
	Ace_Hub_Vault::forget( 's2' );
	$ok( 'disconnecting seller 2 keeps seller 1', array( 's1' => 'key-one' ) === Ace_Hub_Vault::keys() );
	$ok( 'seller 2 products stay but cannot be bought', 0 === wc_get_product( $lamp )->get_stock_quantity() && $mug_before === wc_get_product( $mug )->get_stock_quantity(), array( wc_get_product( $lamp )->get_stock_quantity(), $mug_before, wc_get_product( $mug )->get_stock_quantity() ) );
	$o4 = wc_create_order();
	$o4->add_product( wc_get_product( $lamp ), 1 );
	$o4->save();
	$calls = array();
	$o4->update_status( 'processing' );
	$p4 = Ace_Hub_Orders::parts( wc_get_order( $o4->get_id() ) );
	$ok( 'an order for a disconnected seller is not sent and is listed as a problem', ! $by( 'POST', '/orders' ) && ! empty( $p4['s2']['error'] ) && false !== strpos( wp_json_encode( Ace_Hub_Orders::problems(), JSON_UNESCAPED_UNICODE ), 'nie jest już połączony' ), $p4 );
	// 10b. A refused order says exactly why, in the order note and on the problems list.
	$o5 = wc_create_order();
	$o5->add_product( wc_get_product( $mug ), 1 );
	$o5->set_address( array( 'first_name' => 'Jan', 'last_name' => 'Kowalski', 'address_1' => 'Prosta 1', 'postcode' => '00-001', 'city' => 'Warszawa', 'country' => 'PL' ), 'billing' );
	$o5->save();
	$o5->update_status( 'processing' );
	$p5 = Ace_Hub_Orders::parts( wc_get_order( $o5->get_id() ) );
	$ok( 'a refused order shows the reason from 2ACE', false !== strpos( (string) ( $p5['s1']['error'] ?? '' ), 'Adres dostawy nie nadaje się na etykietę: The recipient phone number is required' ), $p5 );

	// 11. The admin page: the list of sellers with the form to add one, and one seller's own page.
	require_once ABSPATH . 'wp-admin/includes/template.php'; // loaded by WordPress on every admin screen
	wp_set_current_user( 1 );
	Ace_Hub_Vault::add( 'key-two', array( 'org_name' => '4 Squad' ) );
	ob_start();
	( new Ace_Hub_Admin() )->page();
	$h = ob_get_clean();
	$ok( 'admin list shows every seller and the form to add another', false !== strpos( $h, 'RIMFYA' ) && false !== strpos( $h, '4 Squad' ) && false !== strpos( $h, 'Dodaj sprzedawcę' ) && false !== strpos( $h, 'Połącz sprzedawcę' ), substr( wp_strip_all_tags( $h ), 0, 300 ) );
	$_GET['seller'] = 's1';
	ob_start();
	( new Ace_Hub_Admin() )->page();
	$h = ob_get_clean();
	unset( $_GET['seller'] );
	$ok( 'one seller page shows its products and a disconnect button for that seller only', false !== strpos( $h, 'Wszyscy sprzedawcy' ) && false !== strpos( $h, 'Rozłącz tego sprzedawcę' ) && false !== strpos( $h, 'name="seller" value="s1"' ), substr( wp_strip_all_tags( $h ), 0, 300 ) );
} catch ( Throwable $e ) {
	$out[] = 'FAIL exception: ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine();
}
$fails = count( array_filter( $out, function ( $l ) { return 0 === strpos( $l, 'FAIL' ); } ) );
$out[] = sprintf( '%d passed, %d failed', count( $out ) - $fails, $fails );
file_put_contents( '/playground/_hub-multi-result.json', wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );
