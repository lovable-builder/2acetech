<?php
/**
 * "Polecane produkty". Two layouts (Customize > Landing page > Top of page):
 *
 * - bento (default): a tall feature card on the left, product cards beside it, and under them a
 *   wide band where a banner joins 3 products of one category. Design audit 2026-12-24,
 *   section 7. No product appears twice in the section.
 * - grid: one calm full-width grid of 8 products, tabs optional.
 *
 * Tabs only appear when they have real products: "Promocje" only for a real saving against the
 * 30-day lowest price, "Bestsellery" only for products that have sold.
 *
 * @package 2acetech
 */

defined( 'ABSPATH' ) || exit;

if ( ace_is_demo() ) {
	return;
}

$uid    = wp_unique_id( 'show-' );
$layout = 'grid' === get_theme_mod( 'ace_showcase_layout', 'bento' ) ? 'grid' : 'bento';
$shop   = wc_get_page_permalink( 'shop' );

/* Bento ------------------------------------------------------------------- */

if ( 'bento' === $layout ) {
	$bento = ace_showcase_bento();
	if ( $bento ) {
		$card = $bento['card'];
		$band = $bento['band'];
		$cls  = 'bento-show' . ( $card ? '' : ' bento-show--notall' ) . ( $band ? '' : ' bento-show--noband' );
		?>
<section class="section showcase-wrap showcase-wrap--bento" data-reveal aria-labelledby="<?php echo esc_attr( $uid ); ?>-title">
	<div class="container">
		<header class="showcase__head">
			<h2 class="section__title" id="<?php echo esc_attr( $uid ); ?>-title"><?php echo esc_html( ace_bento_text( 'ace_txt_show' ) ); ?></h2>
			<a class="showcase__all" href="<?php echo esc_url( $shop ); ?>">Zobacz wszystkie<?php echo ace_icon( 'arrow', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></a>
		</header>
		<div class="<?php echo esc_attr( $cls ); ?>" data-grid-n="<?php echo (int) count( $bento['grid'] ); ?>">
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
				$pic   = absint( get_theme_mod( 'ace_show_image', 0 ) );
				$img   = $pic ? wp_get_attachment_image( $pic, 'large', false, array( 'loading' => 'lazy', 'alt' => '' ) ) : '';
				if ( '' === $img ) {
					$img = $card->get_image( 'woocommerce_single', array( 'loading' => 'lazy', 'alt' => '' ) );
				}
				?>
				<a class="tallcard tallcard--calm" href="<?php echo esc_url( $card->get_permalink() ); ?>">
					<span class="tallcard__copy">
						<?php if ( '' !== $kicker ) : ?>
							<span class="tallcard__kicker"><?php echo esc_html( $kicker ); ?></span>
						<?php endif; ?>
						<span class="tallcard__title"><?php echo esc_html( '' !== $title ? $title : $card->get_name() ); ?></span>
						<?php if ( '' !== $text ) : ?>
							<span class="tallcard__text"><?php echo esc_html( $text ); ?></span>
						<?php endif; ?>
					</span>
					<span class="tallcard__img"><?php echo $img; // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
					<span class="tallcard__foot">
						<span class="tallcard__price"><?php echo ace_big_price( $card ); // phpcs:ignore WordPress.Security.EscapeOutput ?><?php echo ace_card_omnibus( $card ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
						<span class="tallcard__cta"><?php echo esc_html( '' !== $cta ? $cta : 'Zobacz produkt' ); ?><?php echo ace_icon( 'arrow', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
					</span>
				</a>
			<?php endif; ?>

			<?php
			foreach ( $bento['grid'] as $item ) {
				ace_product_card( $item );
			}
			?>

			<?php
			if ( $band ) :
				$photo = absint( get_theme_mod( 'ace_band_image', 0 ) );
				$photo = $photo ? wp_get_attachment_image( $photo, 'large', false, array( 'loading' => 'lazy', 'alt' => '' ) ) : '';
				$logo  = absint( get_theme_mod( 'ace_band_logo', 0 ) );
				$logo  = $logo ? wp_get_attachment_image( $logo, 'medium', false, array( 'loading' => 'lazy', 'alt' => '' ) ) : '';
				?>
				<div class="bento-band bento-band--n<?php echo (int) count( $band['items'] ); ?><?php echo $photo ? ' bento-band--photo' : ''; ?>">
					<a class="bento-band__banner" href="<?php echo esc_url( $band['url'] ); ?>">
						<?php if ( $photo ) : ?>
							<span class="bento-band__photo"><?php echo $photo; // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
						<?php endif; ?>
						<span class="bento-band__copy">
							<?php if ( $logo ) : ?>
								<span class="bento-band__logo"><?php echo $logo; // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
							<?php elseif ( '' !== $band['kicker'] ) : ?>
								<span class="bento-band__kicker"><?php echo esc_html( $band['kicker'] ); ?></span>
							<?php endif; ?>
							<span class="bento-band__title"><?php echo esc_html( $band['title'] ); ?></span>
							<span class="bento-band__cta"><?php echo esc_html( $band['cta'] ); ?><?php echo ace_icon( 'arrow', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
						</span>
					</a>
					<?php foreach ( $band['items'] as $item ) : ?>
						<a class="bento-band__item" href="<?php echo esc_url( $item->get_permalink() ); ?>">
							<span class="bento-band__img"><?php echo $item->get_image( 'woocommerce_thumbnail', array( 'loading' => 'lazy', 'alt' => '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
							<span class="bento-band__name"><?php echo esc_html( $item->get_name() ); ?></span>
							<?php echo ace_card_rating( $item ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							<span class="bento-band__price"><?php echo ace_big_price( $item ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
							<?php echo ace_card_omnibus( $item ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						</a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
</section>
		<?php
		return;
	}
	// Too few products for the bento: the plain grid below.
}

/* Grid -------------------------------------------------------------------- */

$multi = (bool) get_theme_mod( 'ace_show_tabs', false );
$max   = 8;

$sale = array_values(
	array_filter(
		ace_get_products( 'sale', 20 ),
		static function ( $p ) {
			return function_exists( 'ace_saving' ) && ace_saving( $p );
		}
	)
);

// "Dla Ciebie": starred products first, filled up with a mix of every category.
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
?>
<section class="section showcase-wrap" data-reveal aria-labelledby="<?php echo esc_attr( $uid ); ?>-title">
	<div class="container showcase showcase--full">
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
					<a class="showcase__all" href="<?php echo esc_url( $shop ); ?>">Zobacz wszystkie<?php echo ace_icon( 'arrow', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></a>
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
