<?php
/**
 * "Polecane produkty": one calm product grid (8 products). The tall promo card with the newest
 * products, and the tabs, are optional (Customize > Landing page > Top of page), off by default.
 * Earlier: a tall promo card and the newest products on the left, a product grid
 * with tabs on the right. The card's product and texts: Customize > Landing page > Top of page
 * and featured products. Tabs only appear when they have real products: "Promocje" only for a
 * real saving against the 30-day lowest price, "Bestsellery" only for products that have sold.
 *
 * @package 2acetech
 */

defined( 'ABSPATH' ) || exit;

if ( ace_is_demo() ) {
	return;
}

$side  = (bool) get_theme_mod( 'ace_show_side', false );
$multi = (bool) get_theme_mod( 'ace_show_tabs', false );
$max   = $side ? 10 : 8;
$spot  = ace_pick_product( 'ace_spot_product' );
$card  = $side ? ace_pick_product( 'ace_show_product', $spot ? array( $spot->get_id() ) : array() ) : null;

$sale = array_values(
	array_filter(
		ace_get_products( 'sale', 20 ),
		static function ( $p ) {
			return function_exists( 'ace_saving' ) && ace_saving( $p );
		}
	)
);

// "Dla Ciebie": starred products first, filled up to 10 with a mix of every category.
$mine = array();
foreach ( array_merge( ace_get_products( 'featured', 10 ), ace_get_products( 'mix', 14 ) ) as $p ) {
	if ( is_object( $p ) && ! isset( $mine[ $p->get_id() ] ) && count( $mine ) < $max ) {
		$mine[ $p->get_id() ] = $p;
	}
}

$tabs = array_filter(
	array(
		'mix'    => array( ace_bento_text( 'ace_txt_tab_mix' ), array_values( $mine ) ),
		'latest' => array( ace_bento_text( 'ace_txt_tab_latest' ), ace_get_products( 'latest', 10 ) ),
		'sale'   => array( ace_bento_text( 'ace_txt_tab_sale' ), array_slice( $sale, 0, 10 ) ),
		'best'   => array( ace_bento_text( 'ace_txt_tab_best' ), ace_get_products( 'best', 10 ) ),
	),
	static function ( $t ) {
		return ! empty( $t[1] );
	}
);
if ( ! $tabs ) {
	return;
}
if ( ! $multi ) {
	$tabs = array_slice( $tabs, 0, 1, true );
}
foreach ( $tabs as $k => $t ) {
	$tabs[ $k ][1] = array_slice( $t[1], 0, $max );
}

$newest = $side ? array_slice( ace_get_products( 'latest', 4 ), 0, 4 ) : array();
$uid    = wp_unique_id( 'show-' );
?>
<section class="section showcase-wrap" data-reveal aria-labelledby="<?php echo esc_attr( $uid ); ?>-title">
	<div class="container showcase<?php echo ( $card || $newest ) ? '' : ' showcase--full'; ?>">
		<?php if ( $card || $newest ) : ?>
		<aside class="showcase__side">
			<?php
			if ( $card ) :
				$terms  = get_the_terms( $card->get_id(), 'product_cat' );
				$kicker = trim( (string) get_theme_mod( 'ace_show_kicker', '' ) );
				if ( '' === $kicker && $terms && ! is_wp_error( $terms ) ) {
					$kicker = $terms[0]->name;
				}
				$title = trim( (string) get_theme_mod( 'ace_show_title', '' ) );
				$text  = trim( (string) get_theme_mod( 'ace_show_text', '' ) );
				$cta   = trim( (string) get_theme_mod( 'ace_show_cta', '' ) );
				?>
				<a class="tallcard" href="<?php echo esc_url( $card->get_permalink() ); ?>">
					<?php if ( '' !== $kicker ) : ?>
						<span class="tallcard__kicker"><?php echo esc_html( $kicker ); ?></span>
					<?php endif; ?>
					<span class="tallcard__title"><?php echo esc_html( '' !== $title ? $title : $card->get_name() ); ?></span>
					<?php if ( '' !== $text ) : ?>
						<span class="tallcard__text"><?php echo esc_html( $text ); ?></span>
					<?php endif; ?>
					<span class="tallcard__img"><?php echo $card->get_image( 'woocommerce_single', array( 'loading' => 'lazy', 'alt' => '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
					<span class="tallcard__price"><?php echo ace_big_price( $card ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
					<span class="tallcard__cta"><?php echo esc_html( '' !== $cta ? $cta : ace_bento_text( 'ace_txt_card_cta' ) ); ?><?php echo ace_icon( 'arrow', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
				</a>
			<?php endif; ?>

			<?php if ( $newest ) : ?>
				<div class="showcase__newest">
					<h3 class="bento__title"><?php echo esc_html( ace_bento_text( 'ace_txt_newest' ) ); ?></h3>
					<div class="minis minis--stack">
						<?php
						foreach ( $newest as $p ) {
							ace_mini_item( $p );
						}
						?>
					</div>
				</div>
			<?php endif; ?>
		</aside>
		<?php endif; ?>

		<div class="showcase__main" data-tabs>
			<header class="showcase__head">
				<h2 class="section__title" id="<?php echo esc_attr( $uid ); ?>-title"><?php echo esc_html( ace_bento_text( 'ace_txt_show' ) ); ?></h2>
				<?php if ( count( $tabs ) > 1 ) : ?>
					<div class="tabs__list" role="tablist" aria-label="Grupy produktów">
						<?php $n = 0; foreach ( $tabs as $key => $tab ) : ?>
							<button class="tabs__tab" type="button" role="tab" id="<?php echo esc_attr( "$uid-tab-$key" ); ?>" aria-controls="<?php echo esc_attr( "$uid-panel-$key" ); ?>" aria-selected="<?php echo 0 === $n ? 'true' : 'false'; ?>" tabindex="<?php echo 0 === $n ? '0' : '-1'; ?>"><?php echo esc_html( $tab[0] ); ?></button>
							<?php $n++; endforeach; ?>
					</div>
				<?php else : ?>
					<a class="showcase__all" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>">Zobacz wszystkie<?php echo ace_icon( 'arrow', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></a>
				<?php endif; ?>
			</header>

			<?php $n = 0; foreach ( $tabs as $key => $tab ) : ?>
				<div class="tabs__panel" role="tabpanel" id="<?php echo esc_attr( "$uid-panel-$key" ); ?>" aria-labelledby="<?php echo esc_attr( count( $tabs ) > 1 ? "$uid-tab-$key" : "$uid-title" ); ?>" <?php echo 0 === $n ? '' : 'hidden'; ?>>
					<div class="showcase__grid">
						<?php foreach ( $tab[1] as $item ) : ?>
							<?php ace_product_card( $item ); ?>
						<?php endforeach; ?>
					</div>
				</div>
				<?php $n++; endforeach; ?>
		</div>
	</div>
</section>
