<?php
/**
 * Category row: round tiles with the name underneath (like Amazon's "shop by category" strip).
 * Every main category shows its drawing from the category catalogue (inc/category-catalog.php),
 * unless Customize > Category row is set to photos. When there are more categories than fit,
 * the row becomes a carousel: arrows, swipe, and a slow automatic slide that stops while the
 * visitor points at it, touches it or has asked the system for less motion.
 *
 * @package 2acetech
 */

defined( 'ABSPATH' ) || exit;

$cats = ace_category_list( 24 );
if ( ! $cats ) {
	return;
}
?>
<section class="section section--tight" data-reveal aria-labelledby="cats-title">
	<div class="container">
		<header class="section__head">
			<h2 class="section__title" id="cats-title"><?php echo esc_html( ace_text( 'ace_title_categories' ) ); ?></h2>
			<a class="link-more" href="<?php echo esc_url( ace_shop_url() ); ?>"><?php esc_html_e( 'All products', '2acetech' ); ?><?php echo ace_icon( 'arrow', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></a>
			<div class="rail-nav catrow-nav">
				<button class="rail-nav__btn" type="button" data-rail-prev aria-label="<?php esc_attr_e( 'Previous categories', '2acetech' ); ?>"><?php echo ace_icon( 'left', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></button>
				<button class="rail-nav__btn" type="button" data-rail-next aria-label="<?php esc_attr_e( 'Next categories', '2acetech' ); ?>"><?php echo ace_icon( 'right', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></button>
			</div>
		</header>

		<ul class="catrow" data-rail data-rail-auto aria-label="<?php echo esc_attr( ace_text( 'ace_title_categories' ) ); ?>">
			<?php foreach ( $cats as $cat ) : ?>
				<li>
					<a class="catrow__item" href="<?php echo esc_url( $cat['url'] ); ?>">
						<span class="catrow__img">
							<?php
							if ( $cat['thumb'] ) {
								echo $cat['thumb']; // phpcs:ignore WordPress.Security.EscapeOutput
							} elseif ( $cat['art'] ) {
								echo ace_art( $cat['art'] ); // phpcs:ignore WordPress.Security.EscapeOutput
							} else {
								echo '<span class="catrow__initial" aria-hidden="true">' . esc_html( mb_substr( $cat['label'], 0, 1 ) ) . '</span>';
							}
							?>
						</span>
						<span class="catrow__name"><?php echo esc_html( $cat['label'] ); ?></span>
						<?php if ( $cat['count'] ) : ?>
							<span class="catrow__count">
								<?php
								/* translators: %d: number of products. */
								echo esc_html( sprintf( _n( '%d product', '%d products', $cat['count'], '2acetech' ), $cat['count'] ) );
								?>
							</span>
						<?php endif; ?>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
</section>
