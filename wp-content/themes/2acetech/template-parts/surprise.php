<?php
/**
 * Home page tiles: daily surprise wheel (2ace-popups) and free gift (inc/free-gift.php).
 * Each tile shows only while its feature is really on; nothing at all when neither is.
 *
 * @package 2acetech
 */

defined( 'ABSPATH' ) || exit;

$wheel = function_exists( 'acepu_daily_wheel' ) ? acepu_daily_wheel() : null;

$gift = null;
if ( function_exists( 'ace_gift_settings' ) ) {
	$set = ace_gift_settings();
	if ( $set['on'] && ace_gift_pool_ready() ) {
		foreach ( $set['products'] as $gid ) {
			$p = wc_get_product( $gid );
			if ( ace_gift_can_give( $p ) ) {
				$gift = array( 'product' => $p, 'min' => $set['min'], 'count' => count( $set['products'] ) );
				break;
			}
		}
	}
}

// The top grid's ticket strip already shows one of them: don't repeat it here.
$shown = isset( $GLOBALS['ace_ticket'] ) ? $GLOBALS['ace_ticket'] : '';
if ( 'daily' === $shown ) {
	$wheel = null;
} elseif ( 'gift' === $shown ) {
	$gift = null;
}
if ( ! $wheel && ! $gift ) {
	return;
}
$gift_svg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13M5 12v8a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-8M7.5 8a2.5 2.5 0 0 1 0-5C10 3 12 8 12 8s2-5 4.5-5a2.5 2.5 0 0 1 0 5"/></svg>';
?>
<section class="section section--tight" data-reveal aria-label="<?php esc_attr_e( 'Daily surprise and free gift', '2acetech' ); ?>">
	<div class="container">
		<div class="surprise<?php echo ( $wheel && $gift ) ? ' surprise--two' : ''; ?>">
			<?php if ( $wheel ) : ?>
				<div class="surprise__tile surprise__tile--daily" data-acepu-tile="<?php echo (int) $wheel[0]; ?>">
					<span class="surprise__icon"><?php echo $gift_svg; // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
					<div class="surprise__body">
						<p class="surprise__kicker"><?php esc_html_e( 'Surprise of the day', '2acetech' ); ?></p>
						<h2 class="surprise__title"><?php esc_html_e( 'Spin the wheel and get your discount', '2acetech' ); ?></h2>
						<p class="surprise__meta surprise__new"><?php esc_html_e( 'Once a day · No account needed', '2acetech' ); ?></p>
						<p class="surprise__meta surprise__done"><?php esc_html_e( 'Today\'s surprise is yours. Come back tomorrow for the next one!', '2acetech' ); ?></p>
						<a class="btn btn--primary surprise__cta" href="#acepu-<?php echo (int) $wheel[0]; ?>">
							<span class="surprise__new"><?php esc_html_e( 'Check your surprise', '2acetech' ); ?></span>
							<span class="surprise__done"><?php esc_html_e( 'See your code', '2acetech' ); ?></span>
						</a>
					</div>
				</div>
			<?php endif; ?>
			<?php if ( $gift ) : ?>
				<div class="surprise__tile surprise__tile--gift">
					<a class="surprise__media" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>" tabindex="-1" aria-hidden="true">
						<?php echo $gift['product']->get_image( 'woocommerce_thumbnail', array( 'loading' => 'lazy' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					</a>
					<div class="surprise__body">
						<p class="surprise__kicker"><?php esc_html_e( 'Free gift', '2acetech' ); ?></p>
						<h2 class="surprise__title">
							<?php
							/* translators: %s: minimum order value. */
							echo esc_html( sprintf( __( 'A free gift with orders from %s', '2acetech' ), ace_gift_plain_price( $gift['min'], array( 'decimals' => 0 ) ) ) );
							?>
						</h2>
						<p class="surprise__meta">
							<?php
							echo esc_html(
								$gift['count'] > 1
									? __( 'We add one of our gifts to your cart automatically.', '2acetech' )
									/* translators: %s: gift product name. */
									: sprintf( __( 'We add %s to your cart automatically.', '2acetech' ), $gift['product']->get_name() )
							);
							?>
						</p>
						<a class="btn btn--dark surprise__cta" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>"><?php esc_html_e( 'Browse products', '2acetech' ); ?></a>
					</div>
				</div>
			<?php endif; ?>
		</div>
	</div>
</section>
