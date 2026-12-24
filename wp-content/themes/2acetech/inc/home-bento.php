<?php
/**
 * Home page layout helpers: the grid at the top of the page (banner, featured product, round
 * categories, daily surprise ticket, this week's picks), the featured-products section with tabs,
 * and the price display used by the product cards.
 *
 * Every product shown here is a real product of the shop. Nothing is called a bestseller unless it
 * has really been sold ("best" products), and the picks are the ones the owner starred.
 *
 * @package 2acetech
 */

defined( 'ABSPATH' ) || exit;

/** Whether the top of the home page uses the grid layout (Customize > Landing page > Top of page). */
function ace_bento_on() {
	return 'bento' === get_theme_mod( 'ace_top_layout', 'bento' );
}

/**
 * Published products for a Customizer dropdown.
 *
 * @return array id => name, with "automatic" first.
 */
function ace_product_choices() {
	$out = array( 0 => __( 'Automatycznie (produkt wyróżniony gwiazdką)', '2acetech' ) );
	if ( ! function_exists( 'wc_get_products' ) ) {
		return $out;
	}
	foreach ( wc_get_products( array( 'status' => 'publish', 'limit' => 300, 'orderby' => 'title', 'order' => 'ASC' ) ) as $p ) {
		$out[ $p->get_id() ] = wp_strip_all_tags( $p->get_name() );
	}
	return $out;
}

/**
 * A product chosen in a setting, else a starred one, else one on sale, else the newest.
 *
 * @param string $mod     Theme mod holding a product id.
 * @param int[]  $exclude Product ids not to use.
 * @return WC_Product|null
 */
function ace_pick_product( $mod, $exclude = array() ) {
	if ( ! function_exists( 'wc_get_product' ) || ace_is_demo() ) {
		return null;
	}
	$id = absint( get_theme_mod( $mod, 0 ) );
	if ( $id ) {
		$p = wc_get_product( $id );
		if ( $p && 'publish' === $p->get_status() ) {
			return $p;
		}
	}
	foreach ( array( 'featured', 'sale', 'latest' ) as $type ) {
		foreach ( ace_query_products( $type, 6 ) as $p ) {
			if ( ! in_array( $p->get_id(), $exclude, true ) && $p->get_image_id() ) {
				return $p;
			}
		}
	}
	return null;
}

/**
 * This week's picks: starred products, else a mix of categories.
 *
 * @param int   $n       How many.
 * @param int[] $exclude Product ids not to use.
 * @return WC_Product[]
 */
function ace_week_picks( $n = 4, $exclude = array() ) {
	if ( ace_is_demo() ) {
		return array();
	}
	$list = ace_query_products( 'featured', $n + count( $exclude ) );
	if ( count( $list ) < $n ) {
		$list = array_merge( $list, ace_mix_products( $n + count( $exclude ) ) );
	}
	$out  = array();
	$seen = $exclude;
	foreach ( $list as $p ) {
		if ( ! in_array( $p->get_id(), $seen, true ) ) {
			$out[]  = $p;
			$seen[] = $p->get_id();
		}
	}
	return array_slice( $out, 0, $n );
}

/**
 * Big price: whole złoty large, grosze and currency small and raised (e.g. 159 ¹⁰ zł).
 * Red when the product has a real saving against its 30-day lowest price.
 *
 * @param WC_Product $product Product.
 * @return string HTML, '' without a price.
 */
function ace_big_price( $product ) {
	if ( '' === (string) $product->get_price() ) {
		return '';
	}
	$from = false;
	if ( $product->is_type( 'variable' ) ) {
		$amount = (float) $product->get_variation_price( 'min', true );
		$from   = $amount !== (float) $product->get_variation_price( 'max', true );
	} else {
		$amount = (float) wc_get_price_to_display( $product );
	}
	$sale  = function_exists( 'ace_saving' ) && ace_saving( $product );
	$dec   = wc_get_price_decimal_separator();
	$num   = number_format( $amount, max( 0, wc_get_price_decimals() ), $dec, wc_get_price_thousand_separator() );
	$parts = explode( $dec, $num, 2 );
	$sym   = html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );
	$plain = ( $from ? __( 'od', '2acetech' ) . ' ' : '' ) . html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );

	$out  = '<span class="bigprice' . ( $sale ? ' bigprice--sale' : '' ) . '">';
	$out .= '<span class="screen-reader-text">' . esc_html( $plain ) . '</span>';
	$out .= '<span class="bigprice__show" aria-hidden="true">';
	if ( $from ) {
		$out .= '<span class="bigprice__from">' . esc_html__( 'od', '2acetech' ) . '</span>';
	}
	$out .= '<span class="bigprice__int">' . esc_html( $parts[0] ) . '</span>';
	$out .= '<span class="bigprice__tail"><span class="bigprice__dec">' . esc_html( isset( $parts[1] ) ? $dec . $parts[1] : '' ) . '</span><span class="bigprice__cur">' . esc_html( $sym ) . '</span></span>';
	$out .= '</span></span>';
	return $out;
}

/**
 * The "Special offer | 40 zł cheaper" pill, only for a real saving against the 30-day lowest price.
 *
 * @param WC_Product $product Product.
 * @return string HTML or ''.
 */
function ace_deal_pill( $product ) {
	$s = function_exists( 'ace_saving' ) ? ace_saving( $product ) : null;
	if ( ! $s ) {
		return '';
	}
	$amount = ace_saving_amount( $s[0] );
	/* translators: %s: amount saved. */
	$text = $s[1] ? sprintf( __( 'do %s taniej', '2acetech' ), $amount ) : sprintf( __( '%s taniej', '2acetech' ), $amount );
	return '<p class="dealpill"><span class="dealpill__tag">' . esc_html__( 'Promocja', '2acetech' ) . '</span><span class="dealpill__amt">' . esc_html( $text ) . '</span></p>';
}

/**
 * The 30-day lowest price line for a product on sale (Omnibus), or ''.
 *
 * @param WC_Product $product Product.
 * @return string HTML.
 */
function ace_card_omnibus( $product ) {
	if ( ! $product->is_on_sale() || ! function_exists( 'ace_omnibus_display_lowest' ) ) {
		return '';
	}
	$lowest = ace_omnibus_display_lowest( $product );
	return null === $lowest ? '' : ace_omnibus_html( $lowest );
}

/**
 * Stars with the number of reviews, only when the product has real reviews.
 *
 * @param WC_Product $product Product.
 * @return string HTML or ''.
 */
function ace_card_rating( $product ) {
	$count = (int) $product->get_review_count();
	if ( $count < 1 ) {
		return '';
	}
	return '<span class="prating">' . ace_stars( (float) $product->get_average_rating() ) . '<span class="prating__n">(' . (int) $count . ')</span></span>';
}

/**
 * A compact product row (picture, name, stars, price) for the lists.
 *
 * @param WC_Product $product Product.
 */
function ace_mini_item( $product ) {
	$url = $product->get_permalink();
	?>
	<article class="mini">
		<a class="mini__img" href="<?php echo esc_url( $url ); ?>" tabindex="-1" aria-hidden="true"><?php echo $product->get_image( 'woocommerce_thumbnail', array( 'loading' => 'lazy', 'alt' => '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></a>
		<div class="mini__body">
			<h3 class="mini__name"><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $product->get_name() ); ?></a></h3>
			<?php echo ace_card_rating( $product ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<?php echo ace_big_price( $product ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<?php echo ace_card_omnibus( $product ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		</div>
	</article>
	<?php
}

/**
 * The ticket strip (daily surprise, else free gift) for the top grid. Remembers which one it
 * printed so the tiles section further down does not repeat it.
 */
function ace_ticket() {
	$wheel = function_exists( 'acepu_daily_wheel' ) ? acepu_daily_wheel() : null;
	$svg   = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13M5 12v8a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-8M7.5 8a2.5 2.5 0 0 1 0-5C10 3 12 8 12 8s2-5 4.5-5a2.5 2.5 0 0 1 0 5"/></svg>';
	if ( $wheel ) {
		$GLOBALS['ace_ticket'] = 'daily';
		?>
		<div class="ticket ticket--daily" data-acepu-tile="<?php echo (int) $wheel[0]; ?>">
			<span class="ticket__icon"><?php echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
			<div class="ticket__copy">
				<p class="ticket__kicker"><?php esc_html_e( 'Niespodzianka dnia', '2acetech' ); ?></p>
				<p class="ticket__title"><span class="surprise__new"><?php esc_html_e( 'Zgarnij rabat dnia', '2acetech' ); ?></span><span class="surprise__done"><?php esc_html_e( 'Niespodzianka odebrana!', '2acetech' ); ?></span></p>
				<p class="ticket__meta"><span class="surprise__new"><?php esc_html_e( 'Codziennie nowa szansa · Bez rejestracji', '2acetech' ); ?></span><span class="surprise__done"><?php esc_html_e( 'Kolejna czeka na Ciebie jutro.', '2acetech' ); ?></span></p>
			</div>
			<a class="ticket__btn" href="#acepu-<?php echo (int) $wheel[0]; ?>"><span class="surprise__new"><?php esc_html_e( 'Sprawdź', '2acetech' ); ?></span><span class="surprise__done"><?php esc_html_e( 'Pokaż mój kod', '2acetech' ); ?></span></a>
		</div>
		<?php
		return true;
	}
	if ( function_exists( 'ace_gift_settings' ) ) {
		$set = ace_gift_settings();
		if ( $set['on'] && ace_gift_pool_ready() ) {
			$GLOBALS['ace_ticket'] = 'gift';
			?>
			<div class="ticket ticket--gift">
				<span class="ticket__icon"><?php echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
				<div class="ticket__copy">
					<p class="ticket__kicker"><?php esc_html_e( 'Prezent gratis', '2acetech' ); ?></p>
					<p class="ticket__title">
						<?php
						/* translators: %s: minimum order value. */
						echo esc_html( sprintf( __( 'Prezent gratis do zamówień od %s', '2acetech' ), ace_gift_plain_price( $set['min'], array( 'decimals' => 0 ) ) ) );
						?>
					</p>
					<p class="ticket__meta"><?php esc_html_e( 'Sam trafi do Twojego koszyka.', '2acetech' ); ?></p>
				</div>
				<a class="ticket__btn" href="<?php echo esc_url( ace_shop_url() ); ?>"><?php esc_html_e( 'Zobacz produkty', '2acetech' ); ?></a>
			</div>
			<?php
			return true;
		}
	}
	return false;
}

/**
 * Headings and tab names of the new home sections, editable in Customize > Landing page >
 * Top of page and featured products. An empty field goes back to the default.
 *
 * @return string[] Setting id => default text.
 */
function ace_bento_text_defaults() {
	return array(
		'ace_txt_cats'       => 'Popularne kategorie',
		'ace_txt_picks'      => 'Polecamy w tym tygodniu',
		'ace_txt_more'       => 'Zobacz więcej',
		'ace_txt_show'       => 'Polecane produkty',
		'ace_txt_newest'     => 'Najnowsze produkty',
		'ace_txt_tab_mix'    => 'Dla Ciebie',
		'ace_txt_tab_latest' => 'Nowości',
		'ace_txt_tab_sale'   => 'Promocje',
		'ace_txt_tab_best'   => 'Bestsellery',
		'ace_txt_card_cta'   => 'Zobacz produkt',
	);
}

/**
 * One of those texts.
 *
 * @param string $key Setting id.
 * @return string
 */
function ace_bento_text( $key ) {
	$d   = ace_bento_text_defaults();
	$val = trim( (string) get_theme_mod( $key, '' ) );
	return '' !== $val ? $val : ( isset( $d[ $key ] ) ? $d[ $key ] : '' );
}

/* Customizer ---------------------------------------------------------------- */

add_action(
	'customize_register',
	static function ( $wp ) {
		$wp->add_section(
			'ace_bento',
			array(
				'title'       => __( 'Góra strony i polecane produkty', '2acetech' ),
				'description' => __( 'Kafelki na górze strony głównej i sekcja polecanych produktów z zakładkami. Puste pole = nazwa i kategoria produktu.', '2acetech' ),
				'panel'       => 'ace_home',
				'priority'    => 5,
			)
		);
		$choices = ace_product_choices();
		$absint  = static function ( $v ) {
			return absint( $v );
		};
		ace_cz_field(
			$wp,
			'ace_bento',
			'ace_top_layout',
			__( 'Układ góry strony', '2acetech' ),
			'bento',
			array(
				'type'     => 'radio',
				'choices'  => array(
					'bento' => __( 'Kafelki: baner, polecany produkt, kategorie, niespodzianka dnia, polecane', '2acetech' ),
					'wide'  => __( 'Tylko baner na całą szerokość', '2acetech' ),
				),
				'sanitize' => static function ( $v ) {
					return 'wide' === $v ? 'wide' : 'bento';
				},
			)
		);
		ace_cz_field( $wp, 'ace_bento', 'ace_spot_product', __( 'Polecany produkt obok banera', '2acetech' ), 0, array( 'type' => 'select', 'choices' => $choices, 'sanitize' => $absint ) );
		ace_cz_field( $wp, 'ace_bento', 'ace_chero_auto', __( 'Baner: przewijaj slajdy automatycznie', '2acetech' ), false, array( 'type' => 'checkbox' ) );
		ace_cz_field( $wp, 'ace_bento', 'ace_show_side', __( 'Polecane produkty: pokaż dużą kartę i najnowsze po lewej', '2acetech' ), false, array( 'type' => 'checkbox' ) );
		ace_cz_field( $wp, 'ace_bento', 'ace_show_tabs', __( 'Polecane produkty: pokaż zakładki (Nowości, Promocje…)', '2acetech' ), false, array( 'type' => 'checkbox' ) );
		ace_cz_field( $wp, 'ace_bento', 'ace_show_product', __( 'Produkt na dużej karcie (sekcja polecanych produktów)', '2acetech' ), 0, array( 'type' => 'select', 'choices' => $choices, 'sanitize' => $absint ) );
		ace_cz_field( $wp, 'ace_bento', 'ace_show_kicker', __( 'Duża karta: napis nad nagłówkiem', '2acetech' ), '' );
		ace_cz_field( $wp, 'ace_bento', 'ace_show_title', __( 'Duża karta: nagłówek', '2acetech' ), '' );
		ace_cz_field( $wp, 'ace_bento', 'ace_show_text', __( 'Duża karta: krótki opis', '2acetech' ), '' );
		ace_cz_field( $wp, 'ace_bento', 'ace_show_cta', __( 'Duża karta: napis na przycisku', '2acetech' ), '' );
		ace_cz_field( $wp, 'ace_bento', 'ace_txt_cats', 'Nagłówek: kategorie (góra strony)', '', array( 'description' => 'Puste pole = „' . ace_bento_text_defaults()['ace_txt_cats'] . '”' ) );
		ace_cz_field( $wp, 'ace_bento', 'ace_txt_picks', 'Nagłówek: polecane w tym tygodniu', '', array( 'description' => 'Puste pole = „' . ace_bento_text_defaults()['ace_txt_picks'] . '”' ) );
		ace_cz_field( $wp, 'ace_bento', 'ace_txt_more', 'Link „zobacz więcej”', '', array( 'description' => 'Puste pole = „' . ace_bento_text_defaults()['ace_txt_more'] . '”' ) );
		ace_cz_field( $wp, 'ace_bento', 'ace_txt_show', 'Nagłówek: sekcja z zakładkami', '', array( 'description' => 'Puste pole = „' . ace_bento_text_defaults()['ace_txt_show'] . '”' ) );
		ace_cz_field( $wp, 'ace_bento', 'ace_txt_newest', 'Nagłówek: najnowsze produkty', '', array( 'description' => 'Puste pole = „' . ace_bento_text_defaults()['ace_txt_newest'] . '”' ) );
		ace_cz_field( $wp, 'ace_bento', 'ace_txt_tab_mix', 'Zakładka 1 (produkty z gwiazdką i mix)', '', array( 'description' => 'Puste pole = „' . ace_bento_text_defaults()['ace_txt_tab_mix'] . '”' ) );
		ace_cz_field( $wp, 'ace_bento', 'ace_txt_tab_latest', 'Zakładka 2 (nowości)', '', array( 'description' => 'Puste pole = „' . ace_bento_text_defaults()['ace_txt_tab_latest'] . '”' ) );
		ace_cz_field( $wp, 'ace_bento', 'ace_txt_tab_sale', 'Zakładka 3 (prawdziwe promocje)', '', array( 'description' => 'Puste pole = „' . ace_bento_text_defaults()['ace_txt_tab_sale'] . '”' ) );
		ace_cz_field( $wp, 'ace_bento', 'ace_txt_tab_best', 'Zakładka 4 (sprzedane produkty)', '', array( 'description' => 'Puste pole = „' . ace_bento_text_defaults()['ace_txt_tab_best'] . '”' ) );
		ace_cz_field( $wp, 'ace_bento', 'ace_txt_card_cta', 'Duża karta: domyślny napis na przycisku', '', array( 'description' => 'Puste pole = „' . ace_bento_text_defaults()['ace_txt_card_cta'] . '”' ) );
	},
	20
);
