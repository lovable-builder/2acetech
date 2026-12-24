<?php
/**
 * Top of the home page as a grid: the banner (category carousel or occasion banner) on the left,
 * a featured product and the round category icons on the right; below them the daily surprise
 * ticket and this week's picks. Customize > Landing page > Top of page and featured products.
 *
 * @package 2acetech
 */

defined( 'ABSPATH' ) || exit;

$spot  = ace_pick_product( 'ace_spot_product' );
$cats  = ace_category_list( 8 );
$picks = ace_week_picks( 4, $spot ? array( $spot->get_id() ) : array() );
?>
<section class="bento-wrap" aria-label="<?php esc_attr_e( 'Wyróżnione', '2acetech' ); ?>">
	<div class="container bento<?php echo $spot ? '' : ' bento--nospot'; ?>">
		<div class="bento__hero">
			<?php
			if ( ace_category_hero_active() ) {
				get_template_part( 'template-parts/category-hero' );
			} elseif ( ace_active_banner() ) {
				get_template_part( 'template-parts/banner' );
			}
			?>
		</div>

		<?php if ( $spot ) : ?>
			<a class="bento__spot" href="<?php echo esc_url( $spot->get_permalink() ); ?>">
				<?php
				$terms = get_the_terms( $spot->get_id(), 'product_cat' );
				if ( $terms && ! is_wp_error( $terms ) ) :
					?>
					<span class="spot__kicker"><?php echo esc_html( $terms[0]->name ); ?></span>
				<?php endif; ?>
				<span class="spot__name"><?php echo esc_html( $spot->get_name() ); ?></span>
				<span class="spot__img"><?php echo $spot->get_image( 'woocommerce_single', array( 'loading' => 'eager', 'alt' => '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
				<span class="spot__price"><?php echo ace_big_price( $spot ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
				<?php echo ace_deal_pill( $spot ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<?php echo ace_card_omnibus( $spot ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			</a>
		<?php endif; ?>

		<?php if ( $cats ) : ?>
			<nav class="bento__cats" aria-labelledby="bento-cats-title">
				<h2 class="bento__title" id="bento-cats-title"><?php echo esc_html( ace_bento_text( 'ace_txt_cats' ) ); ?></h2>
				<ul class="bcats">
					<?php foreach ( $cats as $cat ) : ?>
						<li>
							<a class="bcats__item" href="<?php echo esc_url( $cat['url'] ); ?>">
								<span class="bcats__img">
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
								<span class="bcats__name"><?php echo esc_html( $cat['label'] ); ?></span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</nav>
		<?php endif; ?>

		<div class="bento__ticket"><?php ace_ticket(); ?></div>

		<?php if ( $picks ) : ?>
			<div class="bento__picks">
				<header class="bento__head">
					<h2 class="bento__title"><?php echo esc_html( ace_bento_text( 'ace_txt_picks' ) ); ?></h2>
					<a class="link-more" href="<?php echo esc_url( ace_shop_url() ); ?>"><?php echo esc_html( ace_bento_text( 'ace_txt_more' ) ); ?></a>
				</header>
				<div class="minis">
					<?php
					foreach ( $picks as $p ) {
						ace_mini_item( $p );
					}
					?>
				</div>
			</div>
		<?php endif; ?>
	</div>
</section>
