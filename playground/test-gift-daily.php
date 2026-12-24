<?php
// Test: free gift in the cart (theme) and the daily surprise wheel (2ACE Popups 1.3.0) and the home page tiles.
// Writes /playground/_gift-daily-result.json
$out = array();
try {
	/* ================= Free gift ================= */
	$mk = function ( $name, $price, $stock = 'instock' ) {
		$p = new WC_Product_Simple(); $p->set_name( $name ); $p->set_status( 'publish' ); $p->set_regular_price( $price ); $p->set_stock_status( $stock ); return $p->save();
	};
	$big   = $mk( 'Wentylator', '190' );
	$small = $mk( 'Lampka', '30' );
	$gift  = $mk( 'Brelok LED', '19' );
	$gone  = $mk( 'Brak', '9', 'outofstock' );
	$fields = apply_filters( 'woocommerce_get_settings_products', array(), 'ace_gift' );
	$ids    = array_column( $fields, 'id' );
	$out['g1: settings section with on/min/products'] = in_array( 'ace_gift_on', $ids, true ) && in_array( 'ace_gift_min', $ids, true ) && in_array( 'ace_gift_products', $ids, true );
	$out['g1: section listed'] = isset( apply_filters( 'woocommerce_get_sections_products', array() )['ace_gift'] );

	update_option( 'ace_gift_on', 'yes' ); update_option( 'ace_gift_min', 200 ); update_option( 'ace_gift_products', array( $gone, $gift ) );
	wc_load_cart();
	$cart = WC()->cart; $cart->empty_cart();
	$cart->add_to_cart( $small, 1 ); $cart->calculate_totals();
	$out['g2: below the value: no gift'] = '' === ace_gift_key( $cart );
	$st = ace_gift_state();
	$out['g2: message says how much is missing'] = false !== strpos( $st['text'], '170' ) && ! $st['done'] && $st['pct'] > 0;
	$out['g2: message is plain text (no &#36; or &nbsp; entities)'] = false === strpos( $st['text'], '&' );
	$out['g12: below the value: amount left given, the gift stays secret'] = false !== strpos( $st['left'], '170' ) && 0 === $st['id'] && '' === $st['name'] && '' === $st['img'];
	$cart->add_to_cart( $big, 1 ); $cart->calculate_totals();
	$key = ace_gift_key( $cart );
	$out['g3: above the value: gift added'] = '' !== $key && $gift === $cart->get_cart()[ $key ]['product_id'];
	$out['g3: never the out-of-stock product'] = $gone !== ( $cart->get_cart()[ $key ]['product_id'] ?? 0 );
	$out['g3: gift costs 0, totals unchanged'] = 0.0 === (float) $cart->get_cart()[ $key ]['line_total'] && 220.0 === (float) $cart->get_subtotal();
	$out['g3: one gift only'] = 1 === count( array_filter( $cart->get_cart(), function ( $i ) { return ! empty( $i['ace_gift'] ); } ) );
	$cart->calculate_totals();
	$out['g3: still one gift after another recalculation'] = 1 === count( array_filter( $cart->get_cart(), function ( $i ) { return ! empty( $i['ace_gift'] ); } ) );
	$st = ace_gift_state();
	$out['g3: message: gift in cart'] = $st['done'] && false !== strpos( $st['text'], 'Brelok' );
	$out['g12: in the cart: reveal data (id, name, photo), nothing left to add'] = $gift === $st['id'] && 'Brelok LED' === $st['name'] && '' !== $st['img'] && '' === $st['left'];
	$out['g3: quantity locked (classic and block)'] = '1' === ace_gift_item_qty( 'INPUT', $key, $cart->get_cart()[ $key ] ) && false === ace_gift_qty_editable( true, null, $cart->get_cart()[ $key ] );
	$cart->set_quantity( $key, 5 ); $cart->calculate_totals();
	$k2 = ace_gift_key( $cart );
	$out['g3: quantity forced back to 1'] = $k2 && 1 === (int) $cart->get_cart()[ $k2 ]['quantity'];
	$out['g3: totals after quantity change still 220'] = 220.0 === (float) $cart->get_subtotal();
	// A coupon brings the value under 200: the gift goes.
	$c = new WC_Coupon(); $c->set_code( 'minus30' ); $c->set_discount_type( 'fixed_cart' ); $c->set_amount( 30 ); $c->save();
	$cart->apply_coupon( 'minus30' ); $cart->calculate_totals();
	$out['g4: discount under the value removes the gift'] = '' === ace_gift_key( $cart );
	$out['g4: our removal is not a refusal'] = ! WC()->session->get( 'ace_gift_declined' );
	$cart->remove_coupon( 'minus30' ); $cart->calculate_totals();
	$k3 = ace_gift_key( $cart );
	$out['g4: back above: gift back'] = '' !== $k3;
	// The customer removes it.
	$cart->remove_cart_item( $k3 ); $cart->calculate_totals();
	$out['g5: removed by the customer stays removed'] = '' === ace_gift_key( $cart ) && WC()->session->get( 'ace_gift_declined' );
	$out['g5: no nagging message after refusal'] = '' === ace_gift_state()['text'];
	WC()->session->set( 'ace_gift_declined', false );
	// Off: no gift.
	update_option( 'ace_gift_on', 'no' ); $cart->calculate_totals();
	$out['g6: switched off: gift goes'] = '' === ace_gift_key( $cart );
	update_option( 'ace_gift_on', 'yes' );
	update_option( 'ace_gift_products', array( $gone ) ); WC()->session->set( 'ace_gift_pick', 0 ); $cart->calculate_totals();
	$out['g6: only out-of-stock gifts: nothing added, no message'] = '' === ace_gift_key( $cart ) && '' === ace_gift_state()['text'];
	update_option( 'ace_gift_products', array( $gift ) ); $cart->calculate_totals();
	// Order line note.
	$line = new WC_Order_Item_Product();
	ace_gift_order_line( $line, 'k', array( 'ace_gift' => 1 ) );
	$out['g7: order line marked as free gift'] = 'yes' === $line->get_meta( '_ace_gift' );
	$out['g7: cart shows Free instead of price'] = false !== strpos( ace_gift_item_price( '19 zł', array( 'ace_gift' => 1 ) ), 'gift-free' );
	// Product page line.
	delete_transient( 'ace_gift_ready' );
	ob_start(); ace_gift_product_line(); $pl = ob_get_clean();
	$out['g8: product page line with the value'] = false !== strpos( $pl, 'gift-line' ) && false !== strpos( $pl, '200' );
	ace_gift_pop_script();
	$out['g12: celebration script loads on every page while the offer runs'] = wp_script_is( 'ace-gift-pop', 'enqueued' ) && false !== strpos( str_replace( '\\/', '/', (string) wp_scripts()->get_data( 'ace-gift-pop', 'data' ) ), 'wc/store/v1/cart' );
	load_textdomain( 'ace-pl', get_template_directory() . '/languages/pl_PL.mo' );
	$out['g9: Polish'] = 'Prezent gratis' === __( 'Free gift', 'ace-pl' );
	$cart->add_to_cart( $big, 1 ); $cart->calculate_totals();
	$res  = rest_do_request( new WP_REST_Request( 'GET', '/wc/store/v1/cart' ) );
	$data = json_decode( wp_json_encode( $res->get_data() ), true );
	$ext  = $data['extensions']->ace_gift ?? ( $data['extensions']['ace_gift'] ?? null );
	$ext  = is_object( $ext ) ? (array) $ext : $ext;
	$giftline = array_filter( $data['items'] ?? array(), function ( $i ) { $e = is_object( $i['extensions'] ) ? (array) $i['extensions'] : $i['extensions']; $g = $e['ace_gift'] ?? null; $g = is_object( $g ) ? (array) $g : $g; return ! empty( $g['gift'] ); } );
	$out['g10: block cart data carries the gift message'] = is_array( $ext ) && ! empty( $ext['text'] ) && true === $ext['done'];
	$out['g12: Store API carries the reveal data'] = is_array( $ext ) && 'Brelok LED' === ( $ext['name'] ?? '' ) && $gift === ( $ext['id'] ?? 0 ) && ! empty( $ext['img'] );
	$out['g10: block cart line flagged as gift, quantity not editable'] = 1 === count( $giftline ) && false === array_values( $giftline )[0]['quantity_limits']['editable'];
	$cart->empty_cart();

	/* A product option (variation) as the gift. */
	$attr = new WC_Product_Attribute(); $attr->set_name( 'Kolor' ); $attr->set_options( array( 'Biały', 'Czarny' ) ); $attr->set_visible( true ); $attr->set_variation( true );
	$var = new WC_Product_Variable(); $var->set_name( 'Lampka z wariantami' ); $var->set_status( 'publish' ); $var->set_attributes( array( $attr ) ); $vpid = $var->save();
	$v1 = new WC_Product_Variation(); $v1->set_parent_id( $vpid ); $v1->set_attributes( array( 'kolor' => 'Biały' ) ); $v1->set_regular_price( '25' ); $v1->set_status( 'publish' ); $vid = $v1->save();
	$vany = new WC_Product_Variation(); $vany->set_parent_id( $vpid ); $vany->set_attributes( array( 'kolor' => '' ) ); $vany->set_regular_price( '25' ); $vany->set_status( 'publish' ); $vany_id = $vany->save();
	WC_Product_Variable::sync( $vpid );
	$fopts = array_column( ace_gift_fields( array(), 'ace_gift' ), 'options', 'id' )['ace_gift_products'];
	$out['g11: options list offers product options (variations)'] = isset( $fopts[ $vid ] ) && ! isset( $fopts[ $vany_id ] ) && ! isset( $fopts[ $vpid ] );
	update_option( 'ace_gift_products', array( $vid ) ); WC()->session->set( 'ace_gift_pick', 0 ); WC()->session->set( 'ace_gift_declined', false );
	$cart->add_to_cart( $big, 1 ); $cart->add_to_cart( $small, 1 ); $cart->calculate_totals();
	$vk = ace_gift_key( $cart );
	$out['g11: variation added as the gift, at 0, with its colour'] = $vk && $vid === $cart->get_cart()[ $vk ]['variation_id'] && 0.0 === (float) $cart->get_cart()[ $vk ]['line_total'] && 'Biały' === ( $cart->get_cart()[ $vk ]['variation']['attribute_kolor'] ?? '' );
	$cart->empty_cart(); update_option( 'ace_gift_products', array( $gift ) );

	/* ================= Daily surprise wheel ================= */
	wp_set_current_user( 0 );
	$pre = acepu_presets()['daily']['set'];
	$pid = wp_insert_post( array( 'post_type' => 'ace_popup', 'post_status' => 'publish', 'post_title' => 'Niespodzianka' ) );
	ACEPU_Store::save( $pid, ACEPU_Store::sanitize( array_merge( $pre, array( 'prizes' => array(
		array( 'label' => '-5%', 'kind' => 'percent', 'amount' => 5, 'weight' => 1 ),
		array( 'label' => '-10%', 'kind' => 'percent', 'amount' => 10, 'weight' => 1 ),
	) ) ) ) );
	$s = ACEPU_Store::get( $pid );
	$out['d1: preset is daily, with button, 1-day codes'] = 1 === (int) $s['daily'] && 1 === (int) $s['launcher'] && 1 === (int) $s['gen_days'];
	$h = ACEPU_Render::html( $pid, $s );
	$out['d1: come-back block rendered'] = false !== strpos( $h, 'data-acepu-back' ) && false !== strpos( $h, 'Wróć jutro' );
	$l = ACEPU_Render::launcher( $pid, $s );
	$out['d1: gift button links to the pop-up, hidden until the script allows'] = false !== strpos( $l, 'href="#acepu-' . $pid . '"' ) && false !== strpos( $l, ' hidden' ) && false !== strpos( $l, 'Niespodzianka dnia' );
	$spin = function () use ( $pid ) { $_SERVER['REMOTE_ADDR'] = '10.0.0.' . wp_rand( 1, 250 ); $r = new WP_REST_Request( 'POST', '/ace-popups/v1/spin' ); $r->set_param( 'popup', $pid ); return ACEPU_Front::rest_spin( $r )->get_data(); };
	$sign = function ( $token, $email ) use ( $pid ) { $r = new WP_REST_Request( 'POST', '/ace-popups/v1/signup' ); foreach ( array( 'popup' => $pid, 'spin' => $token, 'email' => $email, 'c1' => '1' ) as $k => $v ) { $r->set_param( $k, $v ); } return ACEPU_Front::rest_signup( $r )->get_data(); };
	$a = $spin(); $r1 = $sign( $a['token'], 'jan@example.com' );
	$out['d2: first win today: code and countdown end'] = ! empty( $r1['code'] ) && empty( $r1['again'] ) && $r1['next'] > time() && $r1['next'] <= time() + DAY_IN_SECONDS;
	$cpn = new WC_Coupon( $r1['code'] );
	$out['d2: code valid about one day'] = $cpn->get_date_expires() && $cpn->get_date_expires()->getTimestamp() <= time() + DAY_IN_SECONDS + 60;
	$b = $spin(); $r2 = $sign( $b['token'], 'jan@example.com' );
	$out['d3: second win the same day: same code'] = $r2['code'] === $r1['code'] && ! empty( $r2['again'] );
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'UPDATE ' . ACEPU_Store::leads_table() . ' SET created = %s WHERE popup_id = %d', wp_date( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ), $pid ) ); // phpcs:ignore
	$c = $spin(); $r3 = $sign( $c['token'], 'jan@example.com' );
	$out['d4: next day: a new code'] = ! empty( $r3['code'] ) && $r3['code'] !== $r1['code'] && empty( $r3['again'] );
	// A normal wheel still gives one gift ever.
	$n = $s; $n['daily'] = 0; ACEPU_Store::save( $pid, $n );
	$wpdb->query( $wpdb->prepare( 'UPDATE ' . ACEPU_Store::leads_table() . ' SET created = %s WHERE popup_id = %d', wp_date( 'Y-m-d H:i:s', time() - 3 * DAY_IN_SECONDS ), $pid ) ); // phpcs:ignore
	$d = $spin(); $r4 = $sign( $d['token'], 'jan@example.com' );
	$out['d5: normal wheel: once ever, no countdown'] = ! empty( $r4['again'] ) && ! isset( $r4['next'] );
	load_textdomain( 'acepu-pl', WP_PLUGIN_DIR . '/2ace-popups/languages/2ace-popups-pl_PL.mo' );
	$out['d6: plugin texts in Polish'] = 'Kolejna niespodzianka za' === __( 'Next surprise in', 'acepu-pl' ) && 'Użyj teraz' === __( 'Use it now', 'acepu-pl' );
	$out['d6: version 1.3.2'] = '1.3.2' === ACEPU_VERSION;
	$st_html = ACEPU_Render::html( 0, $s, array( 'static' => true ) );
	$out['d7: editor preview cannot block Publish (no required, fields disabled)'] = ! preg_match( '/\srequired[\s>\/]/', $st_html ) && false !== strpos( $st_html, 'type="email"' ) && ! preg_match( '/<input(?![^>]*disabled)[^>]*>/', $st_html );
	$out['d7: real pop-up keeps its required e-mail'] = false !== strpos( ACEPU_Render::html( $pid, $s ), 'required' );

	/* ================= Home page tiles ================= */
	$pt = new ReflectionMethod( 'ACEPU_Front', 'page_type' ); $pt->setAccessible( true );
	$n['daily'] = 1; $n['pages'] = array_merge( (array) $n['pages'], array( $pt->invoke( null ) ) ); ACEPU_Store::save( $pid, $n ); // Test runs outside a real page.
	$reset = function () { foreach ( array( 'done' => false, 'chosen' => array() ) as $k => $v ) { $rp = new ReflectionProperty( 'ACEPU_Front', $k ); $rp->setAccessible( true ); $rp->setValue( null, $v ); } };
	$reset();
	$w = acepu_daily_wheel();
	$out['h1: helper finds the published daily wheel'] = is_array( $w ) && $pid === $w[0];
	$out['h1: section listed in Customizer sections'] = isset( ace_home_sections()['surprise'] );
	update_option( 'ace_gift_on', 'yes' ); delete_transient( 'ace_gift_ready' );
	ob_start(); ace_render_home_section( 'surprise' ); $tiles = ob_get_clean();
	$out['h2: both tiles, side by side'] = false !== strpos( $tiles, 'surprise--two' ) && false !== strpos( $tiles, 'data-acepu-tile="' . $pid . '"' ) && false !== strpos( $tiles, 'href="#acepu-' . $pid . '"' ) && false !== strpos( $tiles, 'surprise__tile--gift' );
	$out['h2: gift tile shows the value'] = false !== strpos( $tiles, '200' );
	$gt = substr( $tiles, (int) strpos( $tiles, 'surprise__tile--gift' ) );
	$out['h2b: gift stays a secret: blurred photo, no name before the cart'] = false !== strpos( $gt, 'surprise__media--secret' ) && false === stripos( $gt, 'Brelok' ) && false !== strpos( $gt, 'Prezent-niespodzianka do zamówień od' );
	update_option( 'ace_gift_on', 'no' );
	ob_start(); ace_render_home_section( 'surprise' ); $one = ob_get_clean();
	$out['h3: gift off: only the wheel tile'] = false === strpos( $one, 'surprise__tile--gift' ) && false === strpos( $one, 'surprise--two' ) && false !== strpos( $one, 'data-acepu-tile' );
	wp_update_post( array( 'ID' => $pid, 'post_status' => 'draft' ) ); $reset();
	ob_start(); ace_render_home_section( 'surprise' ); $none = ob_get_clean();
	$out['h4: nothing switched on: section prints nothing'] = '' === trim( $none );
	$out['h5: Polish tile texts'] = 'Sprawdź niespodziankę' === __( 'Check your surprise', 'ace-pl' ) && 'Zobacz produkty' === __( 'Browse products', 'ace-pl' );
} catch ( Throwable $e ) { $out['ERROR'] = $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine(); }
file_put_contents( '/playground/_gift-daily-result.json', wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );
