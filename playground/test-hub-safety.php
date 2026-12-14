<?php
// Focused regressions for order retry safety, listing fingerprints, and accepted returns.
// Writes a unique result file and refuses to replace an existing one.
$result_file = '/playground/_hub-v12-regression-result.json';
$out         = array();
$calls       = array();
$return_try  = array();
$ok          = static function ( string $name, bool $condition, $extra = '' ) use ( &$out ) {
	$out[] = ( $condition ? 'PASS ' : 'FAIL ' ) . $name . ( $condition || '' === $extra ? '' : ' -> ' . ( is_string( $extra ) ? $extra : wp_json_encode( $extra ) ) );
};

if ( file_exists( $result_file ) ) {
	throw new RuntimeException( 'Refusing to overwrite an existing regression result file.' );
}

$reply = static function ( int $code, array $body ) {
	return array(
		'headers'  => array(),
		'body'     => wp_json_encode( $body ),
		'response' => array( 'code' => $code, 'message' => '' ),
		'cookies'  => array(),
		'filename' => null,
	);
};
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) use ( &$calls, &$return_try, $reply ) {
		if ( 0 !== strpos( $url, ACE_HUB_API ) ) {
			return $pre;
		}
		$path = substr( $url, strlen( ACE_HUB_API ) );
		$key  = isset( $args['headers']['Authorization'] ) ? substr( $args['headers']['Authorization'], 7 ) : '';
		$body = isset( $args['body'] ) ? json_decode( $args['body'], true ) : null;
		$calls[] = array( $args['method'], $path, $key, $body, $args['headers'] );
		if ( '/returns' === $path ) {
			$return_try[ $key ] = ( $return_try[ $key ] ?? 0 ) + 1;
			if ( 'key-two' === $key && 1 === $return_try[ $key ] ) {
				return $reply( 503, array( 'error' => array( 'code' => 'temporarily_unavailable' ) ) );
			}
			if ( 'key-three' === $key ) {
				if ( '' === ( $body['buyer']['line2'] ?? '' ) ) {
					return $reply( 422, array( 'error' => array( 'code' => 'ship_invalid', 'message' => 'Missing line2' ) ) );
				}
				return $reply( 200, array( 'ref' => 'RET-RECEIVED', 'status' => 'received' ) );
			}
			return $reply( 201, array( 'ref' => 'RET-' . $key, 'status' => 'announced' ) );
		}
		if ( 0 === strpos( $path, '/listings/' ) ) {
			return $reply( 200, array( 'ok' => true ) );
		}
		return $reply( 404, array( 'error' => array( 'code' => 'not_found' ) ) );
	},
	10,
	3
);

$by = static function ( string $method, string $path ) use ( &$calls ): array {
	return array_values(
		array_filter(
			$calls,
			static function ( $call ) use ( $method, $path ) {
				return $call[0] === $method && 0 === strpos( $call[1], $path );
			}
		)
	);
};

try {
	$s1 = Ace_Hub_Vault::add( 'key-one', array( 'org_name' => 'Seller One' ) );
	$s2 = Ace_Hub_Vault::add( 'key-two', array( 'org_name' => 'Seller Two' ) );
	$product = static function ( string $sku, string $seller, string $listing ) {
		$p = new WC_Product_Simple();
		$p->set_name( 'Test ' . $sku );
		$p->set_sku( $sku );
		$p->set_regular_price( '10.00' );
		$p->set_status( 'publish' );
		$id = $p->save();
		update_post_meta( $id, '_ace_hub_sku', $sku );
		update_post_meta( $id, '_ace_hub_conn', $seller );
		update_post_meta( $id, '_ace_hub_listing', $listing );
		Ace_Hub_Events::remember( (int) $id );
		return wc_get_product( $id );
	};
	$p1 = $product( 'REG-1', $s1, 'LIST-1' );
	$p2 = $product( 'REG-2', $s2, 'LIST-2' );
	$initial_fingerprint = json_decode( (string) get_post_meta( $p1->get_id(), '_ace_hub_fp', true ), true );

	// Stock-only changes cannot emit an edit, even if a view-context price getter is filtered.
	$view_filter = static function ( $value ) {
		return '999.99';
	};
	add_filter( 'woocommerce_product_get_regular_price', $view_filter, 999 );
	$calls = array();
	$p1->set_manage_stock( true );
	$p1->set_stock_quantity( 3 );
	$p1->save();
	$p1 = wc_get_product( $p1->get_id() );
	$p1->set_stock_status( 'outofstock' );
	$p1->save();
	$stock_fingerprint = Ace_Hub_Events::fingerprint( $p1->get_id() );
	$stock_events = array_filter(
		$by( 'POST', '/listings/' ),
		static function ( $call ) {
			return 'edited' === ( $call[3]['event'] ?? '' );
		}
	);
	$ok(
		'stock quantity/status changes do not create an edit event',
		0 === count( $stock_events ),
		array(
			'events' => $stock_events,
			'old'    => $initial_fingerprint,
			'fp'     => $stock_fingerprint,
			'fields' => array( get_post( $p1->get_id() )->post_title, get_post( $p1->get_id() )->post_excerpt, get_post_meta( $p1->get_id(), '_thumbnail_id', true ), get_post_meta( $p1->get_id(), '_product_image_gallery', true ) ),
		)
	);

	$p1 = wc_get_product( $p1->get_id() );
	$p1->set_regular_price( '12.50' );
	$p1->save();
	$commercial_events = array_filter(
		$by( 'POST', '/listings/' ),
		static function ( $call ) {
			return 'edited' === ( $call[3]['event'] ?? '' );
		}
	);
	$ok( 'a persisted commercial price edit still creates an edit event', 1 === count( $commercial_events ) && false !== strpos( (string) $commercial_events[0][3]['note'], 'cena' ), $commercial_events );
	remove_filter( 'woocommerce_product_get_regular_price', $view_filter, 999 );

	// A completed order retry must not call the API or clear the useful failure state.
	$completed = wc_create_order();
	$completed->add_product( $p1, 1 );
	$completed->set_billing_email( 'buyer@example.test' );
	$completed->update_meta_data(
		'_ace_parts',
		array( $s1 => array( 'error' => 'useful saved failure', 'status' => 'error', 'open' => false ) )
	);
	$completed->update_meta_data( '_ace_order_error', 'keep this error' );
	$completed->save();
	$completed->update_status( 'completed' );
	$calls = array();
	$retry = Ace_Hub_Orders::retry( (int) $completed->get_id() );
	Ace_Hub_Orders::push( (int) $completed->get_id() );
	$after = wc_get_order( $completed->get_id() );
	$ok(
		'completed order retry is refused without API calls or clearing errors',
		false === $retry
			&& ! $by( 'POST', '/orders' )
			&& 'useful saved failure' === ( Ace_Hub_Orders::parts( $after )[ $s1 ]['error'] ?? '' )
			&& 'keep this error' === $after->get_meta( '_ace_order_error' ),
		array( $retry, $after->get_meta( '_ace_order_error' ), Ace_Hub_Orders::parts( $after ) )
	);

	// An accepted declaration spanning two sellers is split by seller and safely retries only the unfinished one.
	$order = wc_create_order();
	$item_one = $order->add_product( $p1, 1 );
	$item_two = $order->add_product( $p2, 2 );
	$order->set_address(
		array(
			'first_name' => 'Jan',
			'last_name'  => 'Kowalski',
			'address_1'  => 'Prosta 1',
			'postcode'   => '00-001',
			'city'       => 'Warszawa',
			'country'    => 'PL',
			'phone'      => '500100200',
			'email'      => 'buyer@example.test',
		),
		'billing'
	);
	$order->set_billing_email( 'buyer@example.test' );
	$order->update_meta_data(
		'_ace_parts',
		array(
			$s1 => array( 'ref' => 'O-ONE', 'status' => 'shipped', 'open' => false ),
			$s2 => array( 'ref' => 'O-TWO', 'status' => 'shipped', 'open' => false ),
		)
	);
	$order->save();
	$order->update_status( 'completed' );
	$order = wc_get_order( $order->get_id() );
	$order_number = (string) $order->get_order_number();
	$withdrawal_id = wp_insert_post(
		array(
			'post_type'    => 'ace_withdrawal',
			'post_status'  => 'publish',
			'post_title'   => 'Private declaration title',
			'post_content' => "Name: Jan Kowalski\nOrder number: {$order_number}\nEmail: buyer@example.test\nGoods covered: The whole order",
			'meta_input'   => array(
				'_ace_wd_email'        => 'buyer@example.test',
				'_ace_wd_order_number' => $order_number,
				'_ace_wd_order_id'     => (int) $order->get_id(),
			),
		)
	);
	$calls  = array();
	$result = Ace_Hub_Returns::accept(
		(int) $withdrawal_id,
		array( (int) $item_one => '1', (int) $item_two => '2' )
	);
	$return_calls = $by( 'POST', '/returns' );
	$state        = get_post_meta( $withdrawal_id, Ace_Hub_Returns::STATE, true );
	$ok(
		'partial return acceptance stays pending and persists each seller outcome',
		empty( $result['complete'] )
			&& 2 === count( $return_calls )
			&& 'key-one' === $return_calls[0][2]
			&& 'key-two' === $return_calls[1][2]
			&& 'return:WD-' . $withdrawal_id === ( $return_calls[0][4]['Idempotency-Key'] ?? '' )
			&& 'WD-' . $withdrawal_id === ( $return_calls[0][3]['external_ref'] ?? '' )
			&& 'WC-' . $order_number === ( $return_calls[0][3]['order_external_ref'] ?? '' )
			&& 'buyer@example.test' === ( $return_calls[0][3]['buyer']['email'] ?? '' )
			&& array( array( 'sku' => 'REG-1', 'qty' => 1 ) ) === $return_calls[0][3]['lines']
			&& array( array( 'sku' => 'REG-2', 'qty' => 2 ) ) === $return_calls[1][3]['lines']
			&& 'succeeded' === ( $state['sellers'][ $s1 ]['status'] ?? '' )
			&& 'pending' === ( $state['sellers'][ $s2 ]['status'] ?? '' ),
		array( $result, $state )
	);
	$first_attempt_payload = $return_calls[1][3];
	$first_attempt_key     = $return_calls[1][4]['Idempotency-Key'] ?? '';
	$calls                  = array();
	$retried                = Ace_Hub_Returns::accept( (int) $withdrawal_id, array() );
	$retry_calls            = $by( 'POST', '/returns' );
	$final_state            = get_post_meta( $withdrawal_id, Ace_Hub_Returns::STATE, true );
	$ok(
		'return retry sends the identical payload only to the unfinished seller and waits for all success',
		! empty( $retried['complete'] )
			&& 1 === count( $retry_calls )
			&& 'key-two' === $retry_calls[0][2]
			&& $first_attempt_payload === $retry_calls[0][3]
			&& $first_attempt_key === ( $retry_calls[0][4]['Idempotency-Key'] ?? '' )
			&& 'complete' === ( $final_state['status'] ?? '' )
			&& 'succeeded' === ( $final_state['sellers'][ $s1 ]['status'] ?? '' )
			&& 'succeeded' === ( $final_state['sellers'][ $s2 ]['status'] ?? '' ),
		array( $retried, $retry_calls, $final_state )
	);

	// A declaration with a mismatched email cannot be accepted, even when its order ID is supplied.
	$bad_id = wp_insert_post(
		array(
			'post_type'    => 'ace_withdrawal',
			'post_status'  => 'publish',
			'post_title'   => 'Unmatched declaration',
			'post_content' => "Order number: {$order_number}\nEmail: other@example.test",
			'meta_input'   => array(
				'_ace_wd_email'        => 'other@example.test',
				'_ace_wd_order_number' => $order_number,
				'_ace_wd_order_id'     => (int) $order->get_id(),
			),
		)
	);
	$calls = array();
	$bad   = Ace_Hub_Returns::accept( (int) $bad_id, array( (int) $item_one => '1' ) );
	$ok( 'mismatched declaration order/email is stopped before any Bridge request', empty( $bad['complete'] ) && ! $by( 'POST', '/returns' ) && '' === get_post_meta( $bad_id, Ace_Hub_Returns::STATE, true ), $bad );

	$legacy_id = wp_insert_post(
		array(
			'post_type'    => 'ace_withdrawal',
			'post_status'  => 'publish',
			'post_title'   => 'Declaration without cached order ID',
			'post_content' => "Order number: {$order_number}\nEmail: buyer@example.test",
			'meta_input'   => array( '_ace_wd_email' => 'buyer@example.test' ),
		)
	);
	$legacy = Ace_Hub_Returns::accept( (int) $legacy_id, array() );
	$ok(
		'declarations without a cached order ID are resolved by exact number and email',
		false === strpos( (string) $legacy['message'], 'Nie znaleziono jednoznacznego zamówienia' )
			&& false !== strpos( (string) $legacy['message'], 'Wybierz co najmniej jedną pozycję' )
			&& ! $by( 'POST', '/returns' ),
		$legacy
	);

	$html_id = wp_insert_post(
		array(
			'post_type'    => 'ace_withdrawal',
			'post_status'  => 'publish',
			'post_title'   => 'HTML-formatted declaration',
			'post_content' => "<p>Imię i nazwisko: Jan Kowalski<br />\nNumer zamówienia: #{$order_number}<br />\nE-mail: buyer@example.test</p>",
		)
	);
	$html_resolved = Ace_Hub_Returns::accept( (int) $html_id, array() );
	$ok(
		'HTML-formatted declarations without meta are resolved by order number and email',
		false === strpos( (string) $html_resolved['message'], 'Nie można jednoznacznie odczytać' )
			&& false !== strpos( (string) $html_resolved['message'], 'Wybierz co najmniej jedną pozycję' )
			&& ! $by( 'POST', '/returns' ),
		$html_resolved
	);

	$missing_num_id = wp_insert_post(
		array(
			'post_type'    => 'ace_withdrawal',
			'post_status'  => 'publish',
			'post_title'   => 'Declaration missing order number',
			'post_content' => "Email: buyer@example.test",
		)
	);
	$missing_num = Ace_Hub_Returns::accept( (int) $missing_num_id, array() );
	$ok(
		'missing order number does not fall back to reading the email label',
		false !== strpos( (string) $missing_num['message'], 'Nie można jednoznacznie odczytać' )
			&& ! $by( 'POST', '/returns' ),
		$missing_num
	);

	$ui_order = wc_create_order();
	$ui_order->add_product( $p1, 1 );
	$ui_order->set_address(
		array(
			'first_name' => 'Ewa',
			'last_name'  => 'Nowak',
			'address_1'  => 'Polna 2',
			'postcode'   => '00-002',
			'city'       => 'Warszawa',
			'country'    => 'PL',
			'phone'      => '500100201',
			'email'      => 'ui@example.test',
		),
		'billing'
	);
	$ui_order->set_billing_email( 'ui@example.test' );
	$ui_order->update_meta_data( '_ace_parts', array( $s1 => array( 'ref' => 'O-UI', 'status' => 'shipped', 'open' => false ) ) );
	$ui_order->save();
	$ui_order->update_status( 'completed' );
	$ui_order = wc_get_order( $ui_order->get_id() );
	$ui_number = (string) $ui_order->get_order_number();
	$ui_wd = wp_insert_post(
		array(
			'post_type'    => 'ace_withdrawal',
			'post_status'  => 'publish',
			'post_title'   => 'Private UI declaration title',
			'post_content' => "Order number: {$ui_number}\nEmail: ui@example.test",
			'meta_input'   => array(
				'_ace_wd_email'        => 'ui@example.test',
				'_ace_wd_order_number' => $ui_number,
				'_ace_wd_order_id'     => (int) $ui_order->get_id(),
			),
		)
	);
	require_once ABSPATH . 'wp-admin/includes/template.php';
	wp_set_current_user( 1 );
	ob_start();
	( new Ace_Hub_Admin() )->page();
	$admin_html = ob_get_clean();
	$ok(
		'shop admin has an explicit per-line acceptance form without displaying buyer PII',
		false !== strpos( $admin_html, 'Zaakceptuj i przekaż wybrane pozycje do 2ACE' )
			&& false !== strpos( $admin_html, 'name="lines[' )
			&& false === strpos( $admin_html, 'ui@example.test' )
			&& false === strpos( $admin_html, 'Private UI declaration title' )
			&& ! $by( 'POST', '/returns' ),
		substr( wp_strip_all_tags( $admin_html ), -1200 )
	);

	$s3 = Ace_Hub_Vault::add( 'key-three', array( 'org_name' => 'Seller Three' ) );
	$p3 = $product( 'REG-3', $s3, 'LIST-3' );
	$retry_order = wc_create_order();
	$retry_item  = $retry_order->add_product( $p3, 1 );
	$retry_order->set_address(
		array(
			'first_name' => 'Anna',
			'last_name'  => 'Nowak',
			'address_1'  => 'Polna',
			'address_2'  => '',
			'postcode'   => '00-003',
			'city'       => 'Warszawa',
			'country'    => 'PL',
			'phone'      => '500100202',
			'email'      => 'retry@example.test',
		),
		'billing'
	);
	$retry_order->set_billing_email( 'retry@example.test' );
	$retry_order->update_meta_data( '_ace_parts', array( $s3 => array( 'ref' => 'O-THREE', 'status' => 'shipped', 'open' => false ) ) );
	$retry_order->save();
	$retry_order->update_status( 'completed' );
	$retry_order  = wc_get_order( $retry_order->get_id() );
	$retry_number = (string) $retry_order->get_order_number();
	$retry_wd     = wp_insert_post(
		array(
			'post_type'    => 'ace_withdrawal',
			'post_status'  => 'publish',
			'post_title'   => 'Retry line2 declaration',
			'post_content' => "Order number: {$retry_number}\nEmail: retry@example.test",
			'meta_input'   => array(
				'_ace_wd_email'        => 'retry@example.test',
				'_ace_wd_order_number' => $retry_number,
				'_ace_wd_order_id'     => (int) $retry_order->get_id(),
			),
		)
	);
	$first_try = Ace_Hub_Returns::accept( (int) $retry_wd, array( (int) $retry_item => '1' ) );
	$retry_order->set_billing_address_2( '12/4' );
	$retry_order->save();
	$calls      = array();
	$second_try = Ace_Hub_Returns::accept( (int) $retry_wd, array() );
	$retry_reqs = $by( 'POST', '/returns' );
	$ok(
		'return retry refreshes buyer address including line2 and accepts already-received status',
		empty( $first_try['complete'] )
			&& ! empty( $second_try['complete'] )
			&& 2 === count( $retry_reqs )
			&& '12/4' === ( $retry_reqs[1][3]['buyer']['line2'] ?? '' )
			&& 'RET-RECEIVED' === ( $second_try['state']['sellers'][ $s3 ]['ref'] ?? '' ),
		array( $first_try, $second_try, $retry_reqs )
	);

	$dashboard = wp_json_encode( Ace_Hub_Returns::dashboard(), JSON_UNESCAPED_UNICODE );
	$ok( 'return admin summary omits buyer email and declaration title', false === strpos( $dashboard, 'buyer@example.test' ) && false === strpos( $dashboard, 'Private declaration title' ), $dashboard );
} catch ( Throwable $e ) {
	$out[] = 'FAIL exception: ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine();
}

$fails = count( array_filter( $out, static function ( $line ) { return 0 === strpos( $line, 'FAIL' ); } ) );
$out[] = sprintf( '%d passed, %d failed', count( $out ) - $fails, $fails );
file_put_contents( $result_file, wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );
