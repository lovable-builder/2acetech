<?php
/**
 * Daily deal ("Okazja dnia"): one product whose sale really ends within 48 hours (inc/promotions.php).
 * Prints nothing when there is none.
 *
 * @package 2acetech
 */

defined( 'ABSPATH' ) || exit;

$daily = function_exists( 'ace_daily_product' ) ? ace_daily_product() : null;
if ( ! $daily ) {
	return;
}
$end    = ace_daily_end( $daily );
$saving = ace_saving( $daily );
$uid    = wp_unique_id( 'daily-' );
?>
<section class="section section--tight" data-reveal aria-labelledby="<?php echo esc_attr( $uid ); ?>">
	<div class="container">
		<article class="daily">
			<a class="daily__media" href="<?php echo esc_url( $daily->get_permalink() ); ?>" tabindex="-1" aria-hidden="true">
				<?php echo $daily->get_image( 'woocommerce_single', array( 'loading' => 'lazy' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			</a>
			<div class="daily__body">
				<p class="daily__label"><span class="badge badge--sale"><?php esc_html_e( 'Daily deal', '2acetech' ); ?></span>
					<?php if ( $saving ) : ?>
						<span class="daily__saving"><?php echo esc_html( ace_saving_badge( $daily ) ); ?></span>
					<?php endif; ?>
				</p>
				<h2 class="daily__name" id="<?php echo esc_attr( $uid ); ?>"><a href="<?php echo esc_url( $daily->get_permalink() ); ?>"><?php echo esc_html( $daily->get_name() ); ?></a></h2>
				<p class="daily__price"><?php echo wp_kses_post( $daily->get_price_html() ); ?></p>
				<p class="daily__hurry"><?php esc_html_e( 'The price ends in:', '2acetech' ); ?></p>
				<div class="countdown daily__countdown" data-countdown="<?php echo esc_attr( gmdate( 'c', $end ) ); ?>" role="timer" aria-live="off">
					<div><b data-cd="d">00</b><span><?php esc_html_e( 'days', '2acetech' ); ?></span></div>
					<div><b data-cd="h">00</b><span><?php esc_html_e( 'hrs', '2acetech' ); ?></span></div>
					<div><b data-cd="m">00</b><span><?php esc_html_e( 'min', '2acetech' ); ?></span></div>
					<div><b data-cd="s">00</b><span><?php esc_html_e( 'sec', '2acetech' ); ?></span></div>
				</div>
				<p class="daily__ended" data-cd-ended hidden><?php esc_html_e( 'This deal has ended.', '2acetech' ); ?></p>
				<a class="button daily__cta" href="<?php echo esc_url( $daily->get_permalink() ); ?>"><?php esc_html_e( 'See the deal', '2acetech' ); ?></a>
			</div>
		</article>
	</div>
</section>
