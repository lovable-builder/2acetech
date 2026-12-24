<?php
/**
 * Free gift ("Prezent gratis"): above an order value, a gift product is added to the cart for free.
 *
 * Settings: WooCommerce > Settings > Products > Free gift. One gift per order, no code. With several gift
 * products, one in-stock product is picked at random for the cart and kept for that cart. The order value
 * counts the products after discounts, without delivery and without the gift. Below the value the gift goes
 * away again; a customer who removes the gift is not given it back in that visit.
 * The gift is a real order line at 0 zł marked "Free gift", so the warehouse packs it and stock goes down.
 *
 * @package 2acetech
 */

defined( 'ABSPATH' ) || exit;

/** Settings with defaults. */
function ace_gift_settings() {
	return array(
		'on'       => 'yes' === get_option( 'ace_gift_on', 'no' ),
		'min'      => max( 0, (float) get_option( 'ace_gift_min', 200 ) ),
		'products' => array_values( array_filter( array_map( 'absint', (array) get_option( 'ace_gift_products', array() ) ) ) ),
	);
}

/* ------------------------------------------------------------------ Settings */

/**
 * "Free gift" section under WooCommerce > Settings > Products.
 *
 * @param array $sections Sections.
 * @return array
 */
function ace_gift_section( $sections ) {
	$sections['ace_gift'] = __( 'Free gift', '2acetech' );
	return $sections;
}
add_filter( 'woocommerce_get_sections_products', 'ace_gift_section' );

/**
 * The fields of that section.
 *
 * @param array  $settings Settings.
 * @param string $section  Current section.
 * @return array
 */
function ace_gift_fields( $settings, $section ) {
	if ( 'ace_gift' !== $section ) {
		return $settings;
	}
	$opts = array();
	// Simple products and every option of products with options (e.g. "Lamp - white").
	foreach ( wc_get_products( array( 'limit' => -1, 'status' => 'publish', 'type' => array( 'simple', 'variable' ), 'orderby' => 'title', 'order' => 'ASC' ) ) as $p ) {
		$list = $p->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $p->get_children() ) ) : array( $p );
		foreach ( $list as $item ) {
			if ( $item->is_type( 'variation' ) && in_array( '', $item->get_variation_attributes(), true ) ) {
				continue; // Option set to "any": no single item to pack.
			}
			$opts[ $item->get_id() ] = wp_strip_all_tags( $item->get_name() ) . ( $item->is_in_stock() ? '' : ' (' . __( 'out of stock', '2acetech' ) . ')' );
		}
	}
	return array(
		array(
			'title' => __( 'Free gift', '2acetech' ),
			'type'  => 'title',
			'desc'  => __( 'Above the order value below, a gift product is added to the cart for free, one per order, with no code. The order value counts the products after discounts, without delivery. Pick products the shop owns: the gift is packed and sent like any order line, at 0 zł.', '2acetech' ),
			'id'    => 'ace_gift_title',
		),
		array(
			'title'   => __( 'Turn on', '2acetech' ),
			'desc'    => __( 'Give a free gift above the order value', '2acetech' ),
			'id'      => 'ace_gift_on',
			'type'    => 'checkbox',
			'default' => 'no',
		),
		array(
			'title'             => __( 'From order value (zł)', '2acetech' ),
			'id'                => 'ace_gift_min',
			'type'              => 'number',
			'default'           => '200',
			'custom_attributes' => array( 'min' => 0, 'step' => 1 ),
		),
		array(
			'title'   => __( 'Gift products', '2acetech' ),
			'desc'    => __( 'With several products, the cart gets one of them at random (only products in stock). For a product with options, pick the exact option (e.g. colour).', '2acetech' ),
			'id'      => 'ace_gift_products',
			'type'    => 'multiselect',
			'class'   => 'wc-enhanced-select',
			'options' => $opts,
			'default' => array(),
		),
		array( 'type' => 'sectionend', 'id' => 'ace_gift_title' ),
	);
}
add_filter( 'woocommerce_get_settings_products', 'ace_gift_fields', 10, 2 );

/* ---------------------------------------------------------------------- Cart */

/**
 * The cart key of the gift line, or ''.
 *
 * @param WC_Cart $cart Cart.
 * @return string
 */
function ace_gift_key( $cart ) {
	foreach ( $cart->get_cart() as $key => $item ) {
		if ( ! empty( $item['ace_gift'] ) ) {
			return $key;
		}
	}
	return '';
}

/**
 * Order value that counts for the gift: products after discounts (with VAT, as the customer sees prices),
 * without the gift and without delivery.
 *
 * @param WC_Cart $cart Cart (totals already calculated).
 * @return float
 */
function ace_gift_value( $cart ) {
	$sum = 0.0;
	foreach ( $cart->get_cart() as $item ) {
		if ( empty( $item['ace_gift'] ) ) {
			$sum += (float) ( $item['line_total'] ?? 0 ) + (float) ( $item['line_tax'] ?? 0 );
		}
	}
	return round( $sum, 2 );
}

/**
 * Whether a product can be the gift: a simple product or one option (variation) of a product with
 * options, published, in stock, with every option chosen (a variation set to "any" cannot be packed).
 *
 * @param WC_Product|false $p   Product.
 * @param bool             $buy Also require it to be purchasable (for the cart).
 * @return bool
 */
function ace_gift_can_give( $p, $buy = false ) {
	if ( ! $p || ! $p->is_type( array( 'simple', 'variation' ) ) || 'publish' !== get_post_status( $p->get_id() ) || ! $p->is_in_stock() ) {
		return false;
	}
	if ( $p->is_type( 'variation' ) ) {
		if ( 'publish' !== get_post_status( $p->get_parent_id() ) || in_array( '', $p->get_variation_attributes(), true ) ) {
			return false;
		}
	}
	return ! $buy || $p->is_purchasable();
}

/**
 * The gift product for this cart: the one already picked, else a random in-stock one from the list.
 *
 * @return int Product id or 0.
 */
function ace_gift_pick() {
	$set  = ace_gift_settings();
	$ok   = static function ( $id ) {
		return ace_gift_can_give( wc_get_product( $id ), true );
	};
	$kept = WC()->session ? (int) WC()->session->get( 'ace_gift_pick' ) : 0;
	if ( $kept && in_array( $kept, $set['products'], true ) && $ok( $kept ) ) {
		return $kept;
	}
	$pool = array_values( array_filter( $set['products'], $ok ) );
	if ( ! $pool ) {
		return 0;
	}
	$pick = $pool[ random_int( 0, count( $pool ) - 1 ) ];
	if ( WC()->session ) {
		WC()->session->set( 'ace_gift_pick', $pick );
	}
	return $pick;
}

/** Gift lines cost nothing and stay at one piece. */
function ace_gift_price( $cart ) {
	if ( is_admin() && ! wp_doing_ajax() ) {
		return;
	}
	foreach ( $cart->get_cart() as $key => $item ) {
		if ( ! empty( $item['ace_gift'] ) ) {
			$item['data']->set_price( 0 );
			if ( 1 !== (int) $item['quantity'] ) {
				$cart->cart_contents[ $key ]['quantity'] = 1;
			}
		}
	}
}
add_action( 'woocommerce_before_calculate_totals', 'ace_gift_price', 5 );

/**
 * After the totals: add the gift when the cart qualifies, take it away when it no longer does.
 *
 * @param WC_Cart $cart Cart.
 */
function ace_gift_sync( $cart ) {
	static $busy = false;
	if ( $busy || ( is_admin() && ! wp_doing_ajax() ) || ! WC()->session ) {
		return;
	}
	$set  = ace_gift_settings();
	$key  = ace_gift_key( $cart );
	$want = $set['on'] && $set['products'] && ! WC()->session->get( 'ace_gift_declined' ) && ace_gift_value( $cart ) >= $set['min'] && ace_gift_value( $cart ) > 0;

	$busy = true;
	if ( $want && ! $key ) {
		$pid = ace_gift_pick();
		if ( $pid ) {
			$gp = wc_get_product( $pid );
			if ( $gp && $gp->is_type( 'variation' ) ) {
				$cart->add_to_cart( $gp->get_parent_id(), 1, $pid, $gp->get_variation_attributes(), array( 'ace_gift' => 1 ) );
			} else {
				$cart->add_to_cart( $pid, 1, 0, array(), array( 'ace_gift' => 1 ) );
			}
			$cart->calculate_totals();
		}
	} elseif ( ! $want && $key ) {
		$GLOBALS['ace_gift_internal'] = true; // Removed by us, not by the customer.
		$cart->remove_cart_item( $key );
		$GLOBALS['ace_gift_internal'] = false;
		$cart->calculate_totals();
	}
	$busy = false;
}
add_action( 'woocommerce_after_calculate_totals', 'ace_gift_sync', 20 );

/**
 * A customer who removes the gift keeps it removed for this visit.
 *
 * @param string  $key  Cart item key.
 * @param WC_Cart $cart Cart.
 */
function ace_gift_removed( $key, $cart ) {
	$item = $cart->removed_cart_contents[ $key ] ?? null;
	if ( $item && ! empty( $item['ace_gift'] ) && WC()->session && empty( $GLOBALS['ace_gift_internal'] ) ) {
		WC()->session->set( 'ace_gift_declined', true );
	}
}
add_action( 'woocommerce_cart_item_removed', 'ace_gift_removed', 10, 2 );

/** The cart page "undo" link must not bring the gift back as a paid product. */
function ace_gift_no_restore( $key, $cart ) {
	if ( ! empty( $cart->cart_contents[ $key ]['ace_gift'] ) ) {
		$GLOBALS['ace_gift_internal'] = true;
		$cart->remove_cart_item( $key );
		$GLOBALS['ace_gift_internal'] = false;
	}
}
add_action( 'woocommerce_cart_item_restored', 'ace_gift_no_restore', 10, 2 );

/**
 * The gift line shows "Free gift" and "Free" instead of a price; its quantity cannot be changed.
 */
function ace_gift_item_data( $data, $item ) {
	if ( ! empty( $item['ace_gift'] ) ) {
		$data[] = array( 'name' => __( 'Free gift', '2acetech' ), 'value' => __( 'added to your order for free', '2acetech' ) );
	}
	return $data;
}
add_filter( 'woocommerce_get_item_data', 'ace_gift_item_data', 10, 2 );

function ace_gift_item_price( $html, $item ) {
	return empty( $item['ace_gift'] ) ? $html : '<span class="gift-free">' . esc_html__( 'Free', '2acetech' ) . '</span>';
}
add_filter( 'woocommerce_cart_item_price', 'ace_gift_item_price', 10, 2 );
add_filter( 'woocommerce_cart_item_subtotal', 'ace_gift_item_price', 10, 2 );

function ace_gift_item_qty( $html, $key, $item ) {
	return empty( $item['ace_gift'] ) ? $html : '1';
}
add_filter( 'woocommerce_cart_item_quantity', 'ace_gift_item_qty', 10, 3 );

/** Keep the gift flag when the cart comes back from the session. */
function ace_gift_from_session( $item, $values ) {
	if ( ! empty( $values['ace_gift'] ) ) {
		$item['ace_gift'] = 1;
	}
	return $item;
}
add_filter( 'woocommerce_get_cart_item_from_session', 'ace_gift_from_session', 10, 2 );

/**
 * The order line keeps a visible "Free gift" note, for the customer, the e-mails and the warehouse.
 */
function ace_gift_order_line( $line, $key, $values ) {
	if ( ! empty( $values['ace_gift'] ) ) {
		$line->add_meta_data( __( 'Free gift', '2acetech' ), __( 'yes', '2acetech' ), true );
		$line->add_meta_data( '_ace_gift', 'yes', true );
	}
}
add_action( 'woocommerce_checkout_create_order_line_item', 'ace_gift_order_line', 10, 3 );

/* --------------------------------------------------------------- Messages */

/**
 * A price as plain text (wc_price gives HTML entities such as &#36; and &nbsp;).
 *
 * @param float $amount Amount.
 * @param array $args   wc_price arguments.
 * @return string
 */
function ace_gift_plain_price( $amount, $args = array() ) {
	return trim( str_replace( "\xc2\xa0", ' ', html_entity_decode( wp_strip_all_tags( wc_price( $amount, $args ) ), ENT_QUOTES, 'UTF-8' ) ) );
}

/**
 * What the cart should say about the gift.
 *
 * @return array text (plain, '' = nothing to say), done (gift is in the cart), pct (progress 0-100),
 *               left (amount still missing), id/name/img (the gift, only once it is in the cart).
 */
function ace_gift_state() {
	$none = array( 'text' => '', 'done' => false, 'pct' => 0, 'left' => '', 'id' => 0, 'name' => '', 'img' => '' );
	$set  = ace_gift_settings();
	if ( ! $set['on'] || ! $set['products'] || ! WC()->cart || WC()->cart->is_empty() ) {
		return $none;
	}
	$key = ace_gift_key( WC()->cart );
	if ( $key ) {
		$gp   = WC()->cart->get_cart()[ $key ]['data'];
		$name = html_entity_decode( wp_strip_all_tags( $gp->get_name() ), ENT_QUOTES, 'UTF-8' );
		$img  = $gp->get_image_id() ? wp_get_attachment_image_url( $gp->get_image_id(), 'woocommerce_thumbnail' ) : '';
		// id, name and photo feed the reveal pop-up the moment the gift lands in the cart.
		return array(
			/* translators: %s: gift product name. */
			'text' => sprintf( __( 'Free gift in your cart: %s', '2acetech' ), $name ),
			'done' => true,
			'pct'  => 100,
			'left' => '',
			'id'   => (int) $gp->get_id(),
			'name' => $name,
			'img'  => $img ? $img : wc_placeholder_img_src( 'woocommerce_thumbnail' ),
		);
	}
	if ( ( WC()->session && WC()->session->get( 'ace_gift_declined' ) ) || ! ace_gift_pick() ) {
		return $none;
	}
	$value   = ace_gift_value( WC()->cart );
	$missing = $set['min'] - $value;
	if ( $missing <= 0 ) {
		return $none;
	}
	$pct = $set['min'] > 0 ? (int) max( 4, min( 100, round( $value / $set['min'] * 100 ) ) ) : 100;
	/* translators: %s: amount still missing. */
	return array_merge( $none, array( 'text' => sprintf( __( 'Add products worth %s more and get a free gift!', '2acetech' ), ace_gift_plain_price( $missing ) ), 'pct' => $pct, 'left' => ace_gift_plain_price( $missing ) ) );
}

/** The message as HTML (classic cart, mini cart, checkout table). */
function ace_gift_message() {
	$st = ace_gift_state();
	if ( '' === $st['text'] ) {
		return '';
	}
	if ( $st['done'] ) {
		return '<p class="gift-note gift-note--done">' . esc_html( $st['text'] ) . '</p>';
	}
	return '<div class="gift-note"><p>' . esc_html( $st['text'] ) . '</p><span class="gift-note__bar" aria-hidden="true"><span style="width:' . (int) $st['pct'] . '%"></span></span></div>';
}

function ace_gift_print_message() {
	echo ace_gift_message(); // phpcs:ignore WordPress.Security.EscapeOutput
}
add_action( 'woocommerce_before_cart_table', 'ace_gift_print_message' );
add_action( 'woocommerce_review_order_before_cart_contents', 'ace_gift_checkout_row' );
add_action( 'woocommerce_widget_shopping_cart_before_buttons', 'ace_gift_print_message' );

/** Checkout review table: the message as a full-width row. */
function ace_gift_checkout_row() {
	$m = ace_gift_message();
	if ( $m ) {
		echo '<tr class="gift-row"><td colspan="2">' . $m . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}

/* ------------------------------------------------- Block cart and checkout */

/** The Store API carries the gift state (cart) and a gift flag (cart lines) for the block pages. */
function ace_gift_store_api() {
	if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
		return;
	}
	woocommerce_store_api_register_endpoint_data(
		array(
			'endpoint'        => 'cart',
			'namespace'       => 'ace_gift',
			'data_callback'   => 'ace_gift_state',
			'schema_callback' => static function () {
				return array(
					'text' => array( 'type' => 'string', 'readonly' => true ),
					'done' => array( 'type' => 'boolean', 'readonly' => true ),
					'pct'  => array( 'type' => 'integer', 'readonly' => true ),
					'left' => array( 'type' => 'string', 'readonly' => true ),
					'id'   => array( 'type' => 'integer', 'readonly' => true ),
					'name' => array( 'type' => 'string', 'readonly' => true ),
					'img'  => array( 'type' => 'string', 'readonly' => true ),
				);
			},
			'schema_type'     => ARRAY_A,
		)
	);
	woocommerce_store_api_register_endpoint_data(
		array(
			'endpoint'        => 'cart-item',
			'namespace'       => 'ace_gift',
			'data_callback'   => static function ( $item ) {
				return array( 'gift' => ! empty( $item['ace_gift'] ) );
			},
			'schema_callback' => static function () {
				return array( 'gift' => array( 'type' => 'boolean', 'readonly' => true ) );
			},
			'schema_type'     => ARRAY_A,
		)
	);
}
// WooCommerce Blocks usually loads before the theme: register at once then, else when it loads.
if ( did_action( 'woocommerce_blocks_loaded' ) ) {
	ace_gift_store_api();
} else {
	add_action( 'woocommerce_blocks_loaded', 'ace_gift_store_api' );
}

/** In the block cart the gift's quantity cannot be changed either. */
function ace_gift_qty_editable( $editable, $product, $item ) {
	return empty( $item['ace_gift'] ) ? $editable : false;
}
add_filter( 'woocommerce_store_api_product_quantity_editable', 'ace_gift_qty_editable', 10, 3 );

/** The small script that shows the message above the block cart and checkout, and keeps it current. */
function ace_gift_script() {
	if ( ! function_exists( 'is_cart' ) || ! ( is_cart() || is_checkout() ) || ! ace_gift_settings()['on'] ) {
		return;
	}
	wp_enqueue_script( 'ace-gift', ACE_URI . '/assets/js/gift.js', array(), ace_ver( 'assets/js/gift.js' ), true );
}
add_action( 'wp_enqueue_scripts', 'ace_gift_script' );

/**
 * On every page: a progress card after each add to cart, and a celebration with confetti
 * that reveals the gift the moment the cart reaches the value. Reads the cart from the Store API,
 * and only when the visitor has something in the cart.
 */
function ace_gift_pop_script() {
	$set = ace_gift_settings();
	if ( ! $set['on'] || ! $set['products'] || ! function_exists( 'wc_get_cart_url' ) || ! ace_gift_pool_ready() ) {
		return;
	}
	wp_enqueue_script( 'ace-gift-pop', ACE_URI . '/assets/js/gift-pop.js', array(), ace_ver( 'assets/js/gift-pop.js' ), array( 'strategy' => 'defer', 'in_footer' => true ) );
	wp_localize_script(
		'ace-gift-pop',
		'aceGiftPop',
		array(
			'api'  => esc_url_raw( rest_url( 'wc/store/v1/cart' ) ),
			'cart' => esc_url_raw( wc_get_cart_url() ),
		)
	);
}
add_action( 'wp_enqueue_scripts', 'ace_gift_pop_script' );

/** On product pages: a short line under the price while the gift offer runs. */
function ace_gift_product_line() {
	$set = ace_gift_settings();
	if ( ! $set['on'] || ! $set['products'] || ! ace_gift_pool_ready() ) {
		return;
	}
	/* translators: %s: order value. */
	printf( '<p class="gift-line">%s</p>', esc_html( sprintf( __( 'Free gift with orders from %s', '2acetech' ), ace_gift_plain_price( $set['min'], array( 'decimals' => 0 ) ) ) ) );
}
add_action( 'woocommerce_single_product_summary', 'ace_gift_product_line', 12 );

/** Whether at least one gift product can be given now (cached for a few minutes). */
function ace_gift_pool_ready() {
	$ready = get_transient( 'ace_gift_ready' );
	if ( false === $ready ) {
		$ready = 'no';
		foreach ( ace_gift_settings()['products'] as $id ) {
			if ( ace_gift_can_give( wc_get_product( $id ) ) ) {
				$ready = 'yes';
				break;
			}
		}
		set_transient( 'ace_gift_ready', $ready, 5 * MINUTE_IN_SECONDS );
	}
	return 'yes' === $ready;
}
add_action( 'update_option_ace_gift_products', static function () { delete_transient( 'ace_gift_ready' ); } );
add_action( 'woocommerce_product_set_stock_status', static function () { delete_transient( 'ace_gift_ready' ); } );
add_action( 'woocommerce_variation_set_stock_status', static function () { delete_transient( 'ace_gift_ready' ); } );
