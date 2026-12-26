<?php
/**
 * WooCommerce integration.
 *
 * @package 2acetech
 */

defined( 'ABSPATH' ) || exit;

/**
 * Declare WooCommerce support and the product gallery features.
 */
function ace_woocommerce_setup() {
	add_theme_support(
		'woocommerce',
		array(
			'thumbnail_image_width' => 600,
			'single_image_width'    => 900,
			'product_grid'          => array(
				'default_rows'    => 3,
				'min_rows'        => 1,
				'default_columns' => 4,
				'min_columns'     => 2,
				'max_columns'     => 5,
			),
		)
	);
	add_theme_support( 'wc-product-gallery-zoom' );
	add_theme_support( 'wc-product-gallery-lightbox' );
	add_theme_support( 'wc-product-gallery-slider' );
}
add_action( 'after_setup_theme', 'ace_woocommerce_setup' );

/**
 * Cart count and total in the header, refreshed by WooCommerce cart fragments.
 *
 * @param array $fragments Fragments.
 * @return array
 */
function ace_cart_fragments( $fragments ) {
	$fragments['span.cart-count'] = ace_cart_count_html();
	return $fragments;
}
add_filter( 'woocommerce_add_to_cart_fragments', 'ace_cart_fragments' );

/**
 * Cart count badge markup.
 *
 * @return string
 */
function ace_cart_count_html() {
	$count = ace_has_store() && WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
	return sprintf(
		'<span class="cart-count" data-count="%1$d"><span class="screen-reader-text">%2$s </span>%1$d</span>',
		$count,
		esc_html__( 'Items in cart:', '2acetech' )
	);
}

/**
 * The one variation of a "variable" product that has nothing to choose.
 *
 * Imports often come as a variable product with a single variation and no
 * option (the AliExpress "ship from" attribute is hidden). Such a product can
 * be added straight from a product list, so its card shows "Add to cart"
 * instead of "Select options".
 *
 * @param WC_Product|null $product Product.
 * @return int Variation ID, or 0 when the product has options to choose or is not purchasable.
 */
function ace_sole_variation_id( $product ) {
	if ( ! $product instanceof WC_Product || ! $product->is_type( 'variable' ) ) {
		return 0;
	}
	if ( $product->get_variation_attributes() ) {
		return 0; // There is something to choose.
	}
	$children = $product->get_children();
	if ( 1 !== count( $children ) ) {
		return 0;
	}
	$variation = wc_get_product( $children[0] );
	if ( ! $variation || ! $variation->is_purchasable() || ! $variation->is_in_stock() ) {
		return 0;
	}
	return (int) $variation->get_id();
}

/**
 * Loop button for such a product: an AJAX "add to cart" that sends the variation.
 *
 * @param array      $args    Button args (class, attributes, quantity).
 * @param WC_Product $product Product.
 * @return array
 */
function ace_loop_sole_variation_args( $args, $product ) {
	$variation_id = ace_sole_variation_id( $product );
	if ( $variation_id ) {
		$classes         = array_filter( preg_split( '/\s+/', (string) ( isset( $args['class'] ) ? $args['class'] : '' ) ) );
		$classes         = array_diff( $classes, array( 'product_type_variable' ) );
		$classes         = array_unique( array_merge( $classes, array( 'product_type_simple', 'add_to_cart_button', 'ajax_add_to_cart' ) ) );
		$args['class']   = implode( ' ', $classes );
		// WooCommerce's AJAX add-to-cart takes the variation's own ID as the product.
		$args['attributes']['data-product_id']   = $variation_id;
		$args['attributes']['data-variation_id'] = $variation_id;
		unset( $args['attributes']['aria-describedby'] ); // "multiple variants" does not apply.
		// phpcs:ignore WordPress.WP.I18n.TextDomainMismatch, WordPress.WP.I18n.MissingTranslatorsComment
		$args['attributes']['aria-label'] = sprintf( 'Dodaj do koszyka: „%s”', wp_strip_all_tags( $product->get_name() ) );
	}
	return $args;
}
add_filter( 'woocommerce_loop_add_to_cart_args', 'ace_loop_sole_variation_args', 20, 2 );

/**
 * No "multiple variants" hint for a button that simply adds the product.
 *
 * @param string          $text    Description for screen readers.
 * @param WC_Product|null $product Product.
 * @return string
 */
function ace_sole_variation_describedby( $text, $product = null ) {
	return ace_sole_variation_id( $product ) ? '' : $text;
}
add_filter( 'woocommerce_product_add_to_cart_aria_describedby', 'ace_sole_variation_describedby', 20, 2 );

/**
 * Without JavaScript the same button works as a plain link.
 *
 * @param string     $url     Add-to-cart URL.
 * @param WC_Product $product Product.
 * @return string
 */
function ace_sole_variation_url( $url, $product ) {
	$variation_id = ace_sole_variation_id( $product );
	return $variation_id ? add_query_arg(
		array(
			'add-to-cart'  => $product->get_id(),
			'variation_id' => $variation_id,
		),
		$product->get_permalink()
	) : $url;
}
add_filter( 'woocommerce_product_add_to_cart_url', 'ace_sole_variation_url', 20, 2 );

/**
 * Keep the product buttons in Polish. Some plugins (cart, dropshipping, bundle
 * builders) overwrite the button label with their own English text such as
 * "Add To Cart". When the label that arrives here is one of those English
 * defaults, swap it for WooCommerce's own translated label; a label that is
 * already Polish (or custom) is left alone.
 *
 * @param string          $text    Button label.
 * @param WC_Product|null $product Product.
 * @return string
 */
function ace_polish_cart_text( $text, $product = null ) {
	if ( ace_sole_variation_id( $product ) ) {
		// Nothing to choose: it is added straight from the list.
		// phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
		return __( 'Add to cart', 'woocommerce' );
	}
	$key = strtolower( trim( wp_strip_all_tags( (string) $text ) ) );
	$map = array(
		'add to cart'    => 'Add to cart',
		'add to basket'  => 'Add to cart',
		'buy now'        => 'Add to cart',
		'select options' => 'Select options',
		'choose options' => 'Select options',
		'read more'      => 'Read more',
		'view products'  => 'View products',
	);
	if ( ! isset( $map[ $key ] ) ) {
		return $text;
	}
	// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText,WordPress.WP.I18n.TextDomainMismatch
	$label = __( $map[ $key ], 'woocommerce' );
	if ( $product instanceof WC_Product && $product->is_type( 'variable' ) && 'Add to cart' === $map[ $key ] ) {
		// A variable product cannot be added from the list: it needs options first.
		// phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
		$label = __( 'Select options', 'woocommerce' );
	}
	return $label;
}
add_filter( 'woocommerce_product_add_to_cart_text', 'ace_polish_cart_text', PHP_INT_MAX, 2 );
add_filter( 'woocommerce_product_single_add_to_cart_text', 'ace_polish_cart_text', PHP_INT_MAX, 2 );

/**
 * Post/Redirect/Get for "Add to cart" on a product page.
 *
 * The product page form posts to its own URL and WooCommerce then shows the
 * page straight from that POST. Reloading it (or pressing Back) makes the
 * browser ask "Confirm Form Resubmission" and could add the product twice.
 * After WooCommerce has added the product (wp_loaded, priority 20) and queued
 * its notice in the session, send the visitor to a plain GET of the product
 * page; the notice is then shown there as an in-site card.
 */
function ace_add_to_cart_post_redirect_get() {
	if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification
	if ( empty( $_REQUEST['add-to-cart'] ) || ! empty( $_REQUEST['wc-ajax'] ) || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	$product_id = absint( wp_unslash( $_REQUEST['add-to-cart'] ) );
	// phpcs:enable WordPress.Security.NonceVerification
	$url = $product_id ? get_permalink( $product_id ) : '';
	if ( ! $url ) {
		$url = wp_get_referer() ? wp_get_referer() : home_url( '/' );
	}
	wp_safe_redirect( $url, 303 );
	exit;
}
add_action( 'wp_loaded', 'ace_add_to_cart_post_redirect_get', 21 );

/**
 * Safety net for plugins that rewrite the finished button HTML instead of the
 * label: fix the visible text of the loop button.
 *
 * @param string          $html    Button HTML.
 * @param WC_Product|null $product Product.
 * @return string
 */
function ace_polish_cart_link( $html, $product = null ) {
	return preg_replace_callback(
		'#(<a\b[^>]*\badd_to_cart_button\b[^>]*>)([^<]+)(</a>)#i',
		static function ( $m ) use ( $product ) {
			return $m[1] . esc_html( ace_polish_cart_text( $m[2], $product ) ) . $m[3];
		},
		$html
	);
}
add_filter( 'woocommerce_loop_add_to_cart_link', 'ace_polish_cart_link', PHP_INT_MAX, 2 );

/**
 * The theme prints its own wrapper in woocommerce.php, and the shop has no
 * sidebar, so drop WooCommerce's default wrapper and sidebar.
 */
remove_action( 'woocommerce_before_main_content', 'woocommerce_output_content_wrapper', 10 );
remove_action( 'woocommerce_after_main_content', 'woocommerce_output_content_wrapper_end', 10 );
remove_action( 'woocommerce_sidebar', 'woocommerce_get_sidebar', 10 );

/**
 * Four products per row on shop pages.
 *
 * @return int
 */
function ace_loop_columns() {
	return 4;
}
add_filter( 'loop_shop_columns', 'ace_loop_columns' );

/**
 * Related products: four across.
 *
 * @param array $args Args.
 * @return array
 */
function ace_related_args( $args ) {
	$args['posts_per_page'] = 4;
	$args['columns']        = 4;
	return $args;
}
add_filter( 'woocommerce_output_related_products_args', 'ace_related_args' );

/**
 * Keep WooCommerce's cart fragments script available on the front page, where
 * the header cart count lives, even if the cart is empty.
 */
function ace_keep_cart_fragments() {
	if ( ace_has_store() && wp_script_is( 'wc-cart-fragments', 'registered' ) ) {
		wp_enqueue_script( 'wc-cart-fragments' );
	}
}
add_action( 'wp_enqueue_scripts', 'ace_keep_cart_fragments', 20 );

/**
 * Which checkout step is this page? 1 cart, 2 details and payment, 3 done, 0 none.
 *
 * @return int
 */
function ace_checkout_step() {
	if ( ! function_exists( 'is_cart' ) ) {
		return 0;
	}
	if ( is_checkout() && is_wc_endpoint_url( 'order-received' ) ) {
		return 3;
	}
	if ( is_checkout() ) {
		return 2;
	}
	if ( is_cart() ) {
		return 1;
	}
	return 0;
}

/**
 * Step indicator shown on the cart, checkout and confirmation pages.
 */
function ace_checkout_steps() {
	$current = ace_checkout_step();
	if ( ! $current ) {
		return;
	}
	$steps = array(
		1 => __( 'Cart', '2acetech' ),
		2 => __( 'Details & payment', '2acetech' ),
		3 => __( 'Confirmation', '2acetech' ),
	);
	echo '<ol class="steps" aria-label="' . esc_attr__( 'Checkout progress', '2acetech' ) . '">';
	foreach ( $steps as $n => $label ) {
		$class = $n < $current ? 'is-done' : ( $n === $current ? 'is-current' : '' );
		printf(
			'<li class="%1$s"%2$s><span class="steps__n">%3$s</span><span class="steps__label">%4$s</span></li>',
			esc_attr( $class ),
			$n === $current ? ' aria-current="step"' : '',
			$n < $current ? '&#10003;' : (int) $n,
			esc_html( $label )
		);
	}
	echo '</ol>';
}

/**
 * Empty cart: our own design in place of the WooCommerce patterns (dots
 * separator, "Nowe w sklepie" grid with its own buttons). The block cart keeps
 * this markup and shows it whenever the cart is (or becomes) empty.
 *
 * @param string $html  Rendered block.
 * @param array  $block Block data.
 * @return string
 */
function ace_empty_cart_block( $html, $block ) {
	if ( empty( $block['blockName'] ) || 'woocommerce/empty-cart-block' !== $block['blockName'] ) {
		return $html;
	}

	$products = ace_get_products( 'best', 8 );
	if ( count( $products ) < 4 ) {
		$products = ace_get_products( 'featured', 8 );
	}
	if ( count( $products ) < 4 ) {
		$products = ace_get_products( 'mix', 8 );
	}
	$cats   = ace_category_list( 6 );
	$mascot = apply_filters( 'ace_footer_mascot_url', ACE_URI . '/assets/img/footer-panda.webp' );
	$shop   = ace_shop_url();

	ob_start();
	?>
	<div data-block-name="woocommerce/empty-cart-block" class="wp-block-woocommerce-empty-cart-block">
		<div class="ace-empty">
			<div class="ace-empty__hero">
				<div class="ace-empty__art" aria-hidden="true">
					<span class="ace-empty__glow"></span>
					<img class="ace-empty__img" src="<?php echo esc_url( $mascot ); ?>" alt="" width="135" height="200" loading="lazy" decoding="async">
				</div>
				<div class="ace-empty__copy">
					<h2 class="ace-empty__title">Twój koszyk jest pusty</h2>
					<p class="ace-empty__text">Nic straconego. Zajrzyj do sklepu i wybierz coś dla siebie.</p>
					<a class="ace-empty__btn" href="<?php echo esc_url( $shop ); ?>">Przejdź do sklepu</a>
					<?php if ( $cats ) : ?>
						<ul class="ace-empty__cats" aria-label="Kategorie">
							<?php foreach ( $cats as $cat ) : ?>
								<li><a href="<?php echo esc_url( is_wp_error( $cat['url'] ) ? $shop : $cat['url'] ); ?>"><?php echo esc_html( $cat['label'] ); ?></a></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			</div>
			<?php if ( $products ) : ?>
				<div class="ace-empty__picks">
					<div class="ace-empty__head">
						<h2 class="ace-empty__h">Może Cię zainteresować</h2>
						<a class="ace-empty__more" href="<?php echo esc_url( $shop ); ?>">Zobacz wszystkie</a>
					</div>
					<div class="ace-empty__grid">
						<?php foreach ( $products as $item ) : ?>
							<div class="ace-empty__item"><?php ace_product_card( $item ); ?></div>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>
		</div>
	</div>
	<?php
	return ob_get_clean();
}
add_filter( 'render_block', 'ace_empty_cart_block', 10, 2 );

/**
 * Styles for cart, checkout, confirmation and account pages.
 */
function ace_flow_assets() {
	if ( ! function_exists( 'is_cart' ) ) {
		return;
	}
	if ( is_cart() || is_checkout() || is_account_page() ) {
		wp_enqueue_style( 'ace-flow', ACE_URI . '/assets/css/flow.css', array( 'ace-woo' ), ace_ver( 'assets/css/flow.css' ) );
	}
}
add_action( 'wp_enqueue_scripts', 'ace_flow_assets', 30 );

/**
 * Order button label that states the obligation to pay (EU law).
 *
 * @return string
 */
function ace_place_order_label() {
	return __( 'Order with obligation to pay', '2acetech' );
}
add_filter( 'woocommerce_order_button_text', 'ace_place_order_label' );

/**
 * Same label for the block checkout, via WooCommerce's checkout filters.
 */
function ace_checkout_script() {
	if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
		return;
	}
	wp_enqueue_script( 'ace-checkout', ACE_URI . '/assets/js/checkout.js', array( 'wc-blocks-checkout' ), ace_ver( 'assets/js/checkout.js' ), true );
	wp_add_inline_script( 'ace-checkout', 'window.aceCheckout = ' . wp_json_encode( array( 'placeOrder' => ace_place_order_label() ) ) . ';', 'before' );
}
add_action( 'wp_enqueue_scripts', 'ace_checkout_script', 40 );

/**
 * Polish label for screen readers on the shop "add to cart" buttons (WooCommerce's own is English).
 *
 * @param array      $args    Button arguments.
 * @param WC_Product $product Product.
 * @return array
 */
function ace_loop_cart_label( $args, $product ) {
	if ( $product instanceof WC_Product && $product->is_purchasable() && $product->is_in_stock() && $product->is_type( 'simple' ) ) {
		$args['attributes']['aria-label'] = sprintf( 'Dodaj do koszyka: „%s”', wp_strip_all_tags( $product->get_name() ) );
	}
	return $args;
}
add_filter( 'woocommerce_loop_add_to_cart_args', 'ace_loop_cart_label', 10, 2 );
