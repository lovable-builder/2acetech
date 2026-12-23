<?php
/**
 * "Lowest price in the 30 days before the discount" (Omnibus Directive, art. 6a of the Polish price act).
 *
 * - Every price a product or variation sells at is logged in the meta _ace_price_log ([time, price] pairs, 400 days
 *   kept), whenever it is saved (by hand, by import, by the scheduled-sale job) and once for every product the first
 *   time an administrator opens wp-admin after this file goes live.
 * - When a product is on sale, the lowest logged price in the 30 days before the sale started is shown next to the
 *   price. Before there is any log for that window, the regular price is shown: it is the price before the reduction.
 *
 * @package 2acetech
 */

defined( 'ABSPATH' ) || exit;

const ACE_OMNIBUS_DAYS = 30;

/**
 * Adds the current selling price to the log when it changed.
 *
 * @param WC_Product $product Simple product or variation (variable parents have no own price).
 */
function ace_omnibus_log( $product ) {
	if ( ! $product instanceof WC_Product || $product->is_type( 'variable' ) || $product->is_type( 'grouped' ) ) {
		return;
	}
	$price = $product->get_price( 'edit' );
	if ( '' === (string) $price ) {
		return;
	}
	$price = round( (float) $price, 2 );
	$log   = (array) get_post_meta( $product->get_id(), '_ace_price_log', true );
	$log   = array_values( array_filter( $log, 'is_array' ) );
	$last  = end( $log );
	if ( $last && abs( (float) $last[1] - $price ) < 0.005 ) {
		return;
	}
	$log[]  = array( time(), $price );
	$cutoff = time() - 400 * DAY_IN_SECONDS;
	while ( count( $log ) > 1 && $log[1][0] < $cutoff ) {
		array_shift( $log ); // Keep the entry that was in force at the cut-off.
	}
	update_post_meta( $product->get_id(), '_ace_price_log', $log );
}
add_action( 'woocommerce_after_product_object_save', 'ace_omnibus_log' );

/** First run: log the current price of every product and variation, once. */
function ace_omnibus_seed() {
	if ( get_option( 'ace_omnibus_seeded' ) || ! function_exists( 'wc_get_products' ) || ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	update_option( 'ace_omnibus_seeded', time(), false );
	foreach ( wc_get_products( array( 'limit' => -1, 'status' => array( 'publish', 'private', 'draft' ), 'type' => array( 'simple', 'external', 'variation' ) ) ) as $p ) {
		ace_omnibus_log( $p );
	}
	foreach ( wc_get_products( array( 'limit' => -1, 'status' => array( 'publish', 'private', 'draft' ), 'type' => 'variable', 'return' => 'ids' ) ) as $id ) {
		foreach ( wc_get_product( $id )->get_children() as $vid ) {
			$v = wc_get_product( $vid );
			if ( $v ) {
				ace_omnibus_log( $v );
			}
		}
	}
}
add_action( 'admin_init', 'ace_omnibus_seed' );

/**
 * When the current reduction started: the scheduled start date, else the time the log first shows the sale price
 * after a higher price.
 *
 * @param WC_Product $product On-sale simple product or variation.
 * @return int Timestamp.
 */
function ace_omnibus_sale_start( $product ) {
	$from = $product->get_date_on_sale_from( 'edit' );
	if ( $from ) {
		return $from->getTimestamp();
	}
	$log   = array_values( array_filter( (array) $product->get_meta( '_ace_price_log' ), 'is_array' ) );
	$sale  = round( (float) $product->get_sale_price( 'edit' ), 2 );
	$start = time();
	for ( $i = count( $log ) - 1; $i >= 0; $i-- ) {
		if ( (float) $log[ $i ][1] <= $sale + 0.005 ) {
			$start = (int) $log[ $i ][0];
		} else {
			break;
		}
	}
	return $start;
}

/**
 * The lowest price in the 30 days before the reduction started, or null when the product is not on sale.
 *
 * @param WC_Product $product Simple product or variation.
 * @return float|null
 */
function ace_omnibus_lowest( $product ) {
	if ( ! $product instanceof WC_Product || $product->is_type( 'variable' ) || ! $product->is_on_sale( 'edit' ) ) {
		return null;
	}
	$start  = ace_omnibus_sale_start( $product );
	$from   = $start - ACE_OMNIBUS_DAYS * DAY_IN_SECONDS;
	$log    = array_values( array_filter( (array) $product->get_meta( '_ace_price_log' ), 'is_array' ) );
	$prices = array();
	foreach ( $log as $i => $e ) {
		$next = isset( $log[ $i + 1 ] ) ? (int) $log[ $i + 1 ][0] : PHP_INT_MAX;
		if ( (int) $e[0] < $start && $next > $from ) { // In force at some moment of the window.
			$prices[] = (float) $e[1];
		}
	}
	if ( ! $prices ) {
		$regular = (float) $product->get_regular_price( 'edit' );
		return $regular > 0 ? $regular : null;
	}
	return min( $prices );
}

/**
 * The line shown next to a discounted price.
 *
 * @param float $amount Lowest price.
 * @return string HTML.
 */
function ace_omnibus_html( $amount ) {
	/* translators: %s: price */
	return '<span class="omnibus">' . sprintf( esc_html__( 'Lowest price in the 30 days before the discount: %s', '2acetech' ), wp_strip_all_tags( wc_price( $amount ) ) ) . '</span>';
}

/**
 * Adds the line to the price of an on-sale product, everywhere the crossed-out price is shown.
 *
 * @param string     $html    Price HTML.
 * @param WC_Product $product Product.
 * @return string
 */
function ace_omnibus_price_html( $html, $product ) {
	if ( ! $product instanceof WC_Product || false !== strpos( $html, 'class="omnibus"' ) ) {
		return $html;
	}
	$lowest = ace_omnibus_display_lowest( $product );
	return null === $lowest ? $html : $html . ' ' . ace_omnibus_html( $lowest );
}

/**
 * The 30-day lowest price that belongs to the price shown for a product: its own, or for a
 * product with options the one of the option the "from" price belongs to.
 *
 * @param WC_Product $product Product.
 * @return float|null Null when there is no reduction to explain.
 */
function ace_omnibus_display_lowest( $product ) {
	if ( ! $product->is_type( 'variable' ) ) {
		return ace_omnibus_lowest( $product );
	}
	$lowest = null;
	$min    = null;
	foreach ( $product->get_visible_children() as $vid ) {
		$v = wc_get_product( $vid );
		if ( ! $v || '' === (string) $v->get_price() ) {
			continue;
		}
		if ( null === $min || (float) $v->get_price() < $min ) {
			$min    = (float) $v->get_price();
			$lowest = ace_omnibus_lowest( $v );
		}
	}
	return $lowest;
}
add_filter( 'woocommerce_get_price_html', 'ace_omnibus_price_html', 30, 2 );
