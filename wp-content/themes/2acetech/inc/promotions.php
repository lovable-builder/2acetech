<?php
/**
 * Promotions: honest saving badges, the daily deal, and the [ace_promotions] page.
 *
 * - Saving: a reduction is announced only against the lowest price of the 30 days before it
 *   (Omnibus, inc/omnibus.php). A product whose price is not below that shows no saving at all.
 * - Daily deal ("Okazja dnia"): a product ticked "Daily deal" whose WooCommerce sale really ends within
 *   48 hours. The countdown runs to that real end date; nothing is invented.
 * - [ace_promotions]: the coupons marked "Show on the Promotions page" that can still be used, and every
 *   product on sale, biggest saving first.
 *
 * @package 2acetech
 */

defined( 'ABSPATH' ) || exit;

/**
 * Saving against the 30-day lowest price, for a simple product or variation.
 *
 * @param WC_Product $product Product.
 * @return float|null Amount in zł, or null when there is no real reduction.
 */
function ace_saving_one( $product ) {
	if ( ! function_exists( 'ace_omnibus_lowest' ) ) {
		return null;
	}
	$lowest = ace_omnibus_lowest( $product );
	$price  = (float) $product->get_price( 'edit' );
	if ( null === $lowest || $price <= 0 ) {
		return null;
	}
	$saving = round( (float) $lowest - $price, 2 );
	return $saving >= 0.01 ? $saving : null;
}

/**
 * Saving for any product. For a variable product it is the biggest saving of its variations.
 *
 * @param WC_Product $product Product.
 * @return array|null array( amount, is_up_to, percent ) or null.
 */
function ace_saving( $product ) {
	if ( ! $product instanceof WC_Product || ! $product->is_on_sale() ) {
		return null;
	}
	if ( $product->is_type( 'variable' ) ) {
		$best = null;
		$base = 0;
		$many = 0;
		foreach ( $product->get_visible_children() as $vid ) {
			$v = wc_get_product( $vid );
			$s = $v ? ace_saving_one( $v ) : null;
			if ( null === $s ) {
				continue;
			}
			++$many;
			if ( null === $best || $s > $best ) {
				$best = $s;
				$base = $s + (float) $v->get_price( 'edit' );
			}
		}
		return null === $best ? null : array( $best, $many > 0 && count( $product->get_visible_children() ) > 1, $base > 0 ? (int) floor( $best / $base * 100 ) : 0 );
	}
	$s = ace_saving_one( $product );
	if ( null === $s ) {
		return null;
	}
	$base = $s + (float) $product->get_price( 'edit' );
	return array( $s, false, $base > 0 ? (int) floor( $s / $base * 100 ) : 0 );
}

/**
 * A price for a badge: whole złoty when the amount is whole.
 *
 * @param float $amount Amount.
 * @return string Plain text.
 */
function ace_saving_amount( $amount ) {
	$decimals = abs( $amount - round( $amount ) ) < 0.005 ? 0 : 2;
	return wp_strip_all_tags( wc_price( $amount, array( 'decimals' => $decimals ) ) );
}

/**
 * Text of the card badge, e.g. "−45 zł" or "up to −45 zł".
 *
 * @param WC_Product $product Product.
 * @return string Empty when there is no real saving.
 */
function ace_saving_badge( $product ) {
	$s = ace_saving( $product );
	if ( ! $s ) {
		return '';
	}
	$amount = '−' . ace_saving_amount( $s[0] );
	/* translators: %s: amount saved, e.g. "−45 zł". */
	return $s[1] ? sprintf( __( 'up to %s', '2acetech' ), $amount ) : $amount;
}

/** "You save X zł (Y%)" under the price on the product page. */
function ace_single_saving() {
	global $product;
	$s = ace_saving( $product );
	if ( ! $s ) {
		return;
	}
	$text = $s[1]
		/* translators: 1: amount saved, 2: percent. */
		? __( 'You save up to %1$s (%2$s%%)', '2acetech' )
		/* translators: 1: amount saved, 2: percent. */
		: __( 'You save %1$s (%2$s%%)', '2acetech' );
	printf( '<p class="saving">%s</p>', esc_html( sprintf( $text, ace_saving_amount( $s[0] ), number_format_i18n( $s[2] ) ) ) );
}
add_action( 'woocommerce_single_product_summary', 'ace_single_saving', 11 );

/* ---------------------------------------------------------------- Daily deal */

/** Tick box under the sale price, beside "Deal of the week". */
function ace_daily_field() {
	woocommerce_wp_checkbox(
		array(
			'id'          => '_ace_daily',
			'label'       => __( 'Daily deal', '2acetech' ),
			'description' => __( 'Show this product as the "Daily deal" on the homepage. It needs a sale price and a sale end date (Schedule) within the next 48 hours; the countdown runs to that date.', '2acetech' ),
		)
	);
}
add_action( 'woocommerce_product_options_pricing', 'ace_daily_field' );

/**
 * Save the tick box. WooCommerce has already checked the nonce and rights.
 *
 * @param WC_Product $product Product being saved.
 */
function ace_daily_save( $product ) {
	$product->update_meta_data( '_ace_daily', isset( $_POST['_ace_daily'] ) ? 'yes' : 'no' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
}
add_action( 'woocommerce_admin_process_product_object', 'ace_daily_save' );

/**
 * The daily deal that can be shown right now: ticked, visible, in stock, on sale, with a real
 * sale end date in the next 48 hours. Soonest ending first.
 *
 * @return WC_Product|null
 */
function ace_daily_product() {
	if ( ! function_exists( 'ace_has_store' ) || ! ace_has_store() ) {
		return null;
	}
	$ids = get_posts(
		array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => 20,
			'fields'         => 'ids',
			'meta_key'       => '_ace_daily', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => 'yes', // phpcs:ignore WordPress.DB.SlowDBQuery
			'no_found_rows'  => true,
		)
	);
	$best = null;
	$end  = PHP_INT_MAX;
	foreach ( $ids as $id ) {
		$p = wc_get_product( $id );
		if ( ! $p || ! $p->is_visible() || ! $p->is_in_stock() || ! $p->is_on_sale() ) {
			continue;
		}
		$to = ace_daily_end( $p );
		if ( $to && $to < $end ) {
			$best = $p;
			$end  = $to;
		}
	}
	return $best;
}

/**
 * When the product's sale ends, if that is within the next 48 hours. For a variable product, the
 * soonest end among its on-sale variations.
 *
 * @param WC_Product $product Product.
 * @return int|null Timestamp.
 */
function ace_daily_end( $product ) {
	$items = $product->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $product->get_visible_children() ) ) : array( $product );
	$soon  = null;
	foreach ( $items as $p ) {
		if ( ! $p->is_on_sale() ) {
			continue;
		}
		$to = $p->get_date_on_sale_to();
		$ts = $to ? $to->getTimestamp() : 0;
		if ( $ts > time() && $ts <= time() + 2 * DAY_IN_SECONDS && ( null === $soon || $ts < $soon ) ) {
			$soon = $ts;
		}
	}
	return $soon;
}

/* ------------------------------------------------------------ Promotions page */

/** "Show on the Promotions page" tick box on the coupon screen. */
function ace_coupon_public_field() {
	woocommerce_wp_checkbox(
		array(
			'id'          => '_ace_public',
			'label'       => __( 'Show on the Promotions page', '2acetech' ),
			'description' => __( 'List this code publicly on the Promotions page while it can still be used. The coupon description is shown as its text.', '2acetech' ),
		)
	);
}
add_action( 'woocommerce_coupon_options', 'ace_coupon_public_field' );

/**
 * Save it. WooCommerce has already checked the nonce and rights.
 *
 * @param int $post_id Coupon id.
 */
function ace_coupon_public_save( $post_id ) {
	update_post_meta( $post_id, '_ace_public', isset( $_POST['_ace_public'] ) ? 'yes' : 'no' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
}
add_action( 'woocommerce_coupon_options_save', 'ace_coupon_public_save' );

/**
 * Public coupons that can be used now: published, not expired, not used up, not limited to e-mail addresses.
 *
 * @return WC_Coupon[]
 */
function ace_public_coupons() {
	if ( ! class_exists( 'WC_Coupon' ) ) {
		return array();
	}
	$ids = get_posts(
		array(
			'post_type'      => 'shop_coupon',
			'post_status'    => 'publish',
			'posts_per_page' => 20,
			'fields'         => 'ids',
			'meta_key'       => '_ace_public', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => 'yes', // phpcs:ignore WordPress.DB.SlowDBQuery
			'no_found_rows'  => true,
		)
	);
	$out = array();
	foreach ( $ids as $id ) {
		$c = new WC_Coupon( $id );
		$x = $c->get_date_expires();
		if ( $x && $x->getTimestamp() < time() ) {
			continue;
		}
		if ( $c->get_usage_limit() && $c->get_usage_count() >= $c->get_usage_limit() ) {
			continue;
		}
		if ( $c->get_email_restrictions() ) {
			continue; // Personal codes are not for a public list.
		}
		$out[] = $c;
	}
	return $out;
}

/**
 * What a coupon gives, in a few words.
 *
 * @param WC_Coupon $c Coupon.
 * @return string
 */
function ace_coupon_value( $c ) {
	$amount = (float) $c->get_amount();
	if ( 'percent' === $c->get_discount_type() ) {
		/* translators: %s: percent. */
		$v = sprintf( __( '−%s%%', '2acetech' ), number_format_i18n( $amount, abs( $amount - round( $amount ) ) < 0.005 ? 0 : 1 ) );
	} elseif ( $amount > 0 ) {
		$v = '−' . ace_saving_amount( $amount );
	} else {
		$v = '';
	}
	if ( 'fixed_product' === $c->get_discount_type() && $v ) {
		/* translators: %s: amount off. */
		$v = sprintf( __( '%s per product', '2acetech' ), $v );
	}
	return $v;
}

/**
 * On-sale products with a real saving, biggest saving first.
 *
 * @return WC_Product[]
 */
function ace_promo_products() {
	if ( ! function_exists( 'wc_get_product_ids_on_sale' ) ) {
		return array();
	}
	$rows = array();
	foreach ( wc_get_product_ids_on_sale() as $id ) {
		$p = wc_get_product( $id );
		if ( ! $p || $p->is_type( 'variation' ) || 'publish' !== $p->get_status() || ! $p->is_visible() ) {
			continue;
		}
		$s = ace_saving( $p );
		if ( ! $s ) {
			continue;
		}
		$rows[ $id ] = array( $p, $p->is_in_stock() ? 1 : 0, $s[0] );
	}
	// Variations are on the list as their own ids: add their parents.
	foreach ( wc_get_product_ids_on_sale() as $id ) {
		$p = wc_get_product( $id );
		if ( $p && $p->is_type( 'variation' ) && ! isset( $rows[ $p->get_parent_id() ] ) ) {
			$parent = wc_get_product( $p->get_parent_id() );
			$s      = $parent ? ace_saving( $parent ) : null;
			if ( $s && 'publish' === $parent->get_status() && $parent->is_visible() ) {
				$rows[ $parent->get_id() ] = array( $parent, $parent->is_in_stock() ? 1 : 0, $s[0] );
			}
		}
	}
	uasort(
		$rows,
		static function ( $a, $b ) {
			return array( $b[1], $b[2] ) <=> array( $a[1], $a[2] );
		}
	);
	return array_column( array_values( $rows ), 0 );
}

/**
 * [ace_promotions]: public codes, then every product with a real saving.
 *
 * @return string
 */
function ace_promotions_shortcode() {
	$coupons  = ace_public_coupons();
	$products = ace_promo_products();
	ob_start();
	echo '<div class="promo-page">';

	if ( $coupons ) {
		printf( '<h2 class="promo-page__title">%s</h2>', esc_html__( 'Discount codes', '2acetech' ) );
		echo '<ul class="codes">';
		foreach ( $coupons as $c ) {
			$value = ace_coupon_value( $c );
			$min   = (float) $c->get_minimum_amount();
			$x     = $c->get_date_expires();
			echo '<li class="code">';
			if ( $value ) {
				printf( '<span class="code__value">%s</span>', esc_html( $value ) );
			}
			if ( $c->get_free_shipping() ) {
				printf( '<span class="code__value">%s</span>', esc_html__( 'Free delivery', '2acetech' ) );
			}
			if ( $c->get_description() ) {
				printf( '<p class="code__text">%s</p>', esc_html( $c->get_description() ) );
			}
			printf(
				'<p class="code__code"><span>%1$s</span> <button type="button" class="code__copy" data-copy="%2$s">%2$s</button></p>',
				esc_html__( 'Code:', '2acetech' ),
				esc_attr( strtoupper( $c->get_code() ) )
			);
			$terms = array();
			if ( $min > 0 ) {
				/* translators: %s: minimum order value. */
				$terms[] = sprintf( __( 'Minimum order %s', '2acetech' ), ace_saving_amount( $min ) );
			}
			if ( $x ) {
				/* translators: %s: date. */
				$terms[] = sprintf( __( 'Valid until %s', '2acetech' ), wp_date( get_option( 'date_format' ), $x->getTimestamp() ) );
			}
			if ( $c->get_exclude_sale_items() ) {
				$terms[] = __( 'Not valid on products already on sale', '2acetech' );
			}
			if ( $c->get_individual_use() ) {
				$terms[] = __( 'Cannot be combined with other codes', '2acetech' );
			}
			if ( $terms ) {
				printf( '<p class="code__terms">%s</p>', esc_html( implode( ' · ', $terms ) ) );
			}
			echo '</li>';
		}
		echo '</ul>';
	}

	printf( '<h2 class="promo-page__title">%s</h2>', esc_html__( 'Products on sale', '2acetech' ) );
	if ( $products ) {
		printf( '<p class="promo-page__note">%s</p>', esc_html__( 'Each saving is counted from the lowest price of the 30 days before the discount.', '2acetech' ) );
		echo '<div class="grid grid--4">';
		foreach ( $products as $p ) {
			ace_product_card( $p );
		}
		echo '</div>';
	} else {
		printf(
			'<p class="promo-page__empty">%1$s <a href="%2$s">%3$s</a></p>',
			esc_html__( 'There are no products on sale right now.', '2acetech' ),
			esc_url( function_exists( 'ace_shop_url' ) ? ace_shop_url() : home_url( '/' ) ),
			esc_html__( 'See all products', '2acetech' )
		);
	}
	echo '</div>';
	return ob_get_clean();
}
add_shortcode( 'ace_promotions', 'ace_promotions_shortcode' );

/** Tap a code to copy it. Tiny, only on pages that use the shortcode. */
function ace_promotions_script() {
	global $post;
	if ( ! is_singular() || ! $post || ! has_shortcode( $post->post_content, 'ace_promotions' ) ) {
		return;
	}
	$done = esc_js( __( 'Copied', '2acetech' ) );
	echo "<script>document.addEventListener('click',function(e){var b=e.target.closest('[data-copy]');if(!b||!navigator.clipboard)return;navigator.clipboard.writeText(b.dataset.copy).then(function(){var t=b.textContent;b.textContent='{$done}';setTimeout(function(){b.textContent=t;},1500);});});</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput
}
add_action( 'wp_footer', 'ace_promotions_script' );

/**
 * Link to the Promotions page (slug "promocje"), if it exists.
 *
 * @return string URL or ''.
 */
function ace_promotions_url() {
	$page = get_page_by_path( 'promocje' );
	return $page && 'publish' === $page->post_status ? get_permalink( $page ) : '';
}
