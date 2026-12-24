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
// Occasion tag from the 2ace-seasons plugin (Christmas, Valentine's Day...): shown on both coupons while a season is on.
$occasion = '';
if ( class_exists( 'ACEASEAS_Front' ) ) {
	$season = ACEASEAS_Front::current();
	$labels = array(
		'christmas'    => 'Święta',
		'newyear'      => 'Nowy Rok',
		'valentine'    => 'Walentynki',
		'easter'       => 'Wielkanoc',
		'halloween'    => 'Halloween',
		'blackfriday'  => 'Black Friday',
		'cybermonday'  => 'Cyber Monday',
		'independence' => '11 listopada',
		'constitution' => '3 maja',
		'mothers'      => 'Dzień Matki',
		'fathers'      => 'Dzień Ojca',
	);
	if ( $season && isset( $labels[ $season['id'] ] ) ) {
		$occasion = '<span class="surprise__occasion" aria-hidden="true">' . esc_html( $labels[ $season['id'] ] ) . '</span>';
	}
}
$gift_svg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13M5 12v8a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-8M7.5 8a2.5 2.5 0 0 1 0-5C10 3 12 8 12 8s2-5 4.5-5a2.5 2.5 0 0 1 0 5"/></svg>';
?>
<section class="section section--tight" data-reveal aria-label="<?php esc_attr_e( 'Daily surprise and free gift', '2acetech' ); ?>">
	<div class="container">
		<div class="surprise<?php echo ( $wheel && $gift ) ? ' surprise--two' : ''; ?>">
			<?php if ( $wheel ) : ?>
				<div class="surprise__tile surprise__tile--daily" data-acepu-tile="<?php echo (int) $wheel[0]; ?>">
					<span class="surprise__spark" aria-hidden="true"></span><span class="surprise__perf" aria-hidden="true"></span><?php echo $occasion; // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<span class="surprise__icon"><?php echo $gift_svg; // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
					<div class="surprise__body">
						<p class="surprise__kicker"><?php esc_html_e( 'Surprise of the day', '2acetech' ); ?></p>
						<h2 class="surprise__title"><span class="surprise__long"><?php esc_html_e( 'Spin the wheel and get your discount', '2acetech' ); ?></span><span class="surprise__short" aria-hidden="true">Koło rabatów</span></h2>
						<p class="surprise__meta surprise__new"><?php esc_html_e( 'Once a day · No account needed', '2acetech' ); ?></p>
						<p class="surprise__meta surprise__done"><?php esc_html_e( 'Today\'s surprise is yours. Come back tomorrow for the next one!', '2acetech' ); ?></p>
						<a class="btn btn--primary surprise__cta" href="#acepu-<?php echo (int) $wheel[0]; ?>">
							<span class="surprise__new"><span class="surprise__long"><?php esc_html_e( 'Check your surprise', '2acetech' ); ?></span><span class="surprise__short" aria-hidden="true">Zakręć</span></span>
							<span class="surprise__done"><span class="surprise__long"><?php esc_html_e( 'See your code', '2acetech' ); ?></span><span class="surprise__short" aria-hidden="true">Twój kod</span></span>
						</a>
					</div>
				</div>
			<?php endif; ?>
			<?php if ( $gift ) : ?>
				<div class="surprise__tile surprise__tile--gift" data-gift-min="<?php echo esc_attr( ace_gift_plain_price( $gift['min'], array( 'decimals' => 0 ) ) ); ?>">
					<?php // The gift stays a surprise until it lands in the cart: blurred photo, no name (not even in alt). ?>
					<a class="surprise__media surprise__media--secret" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>" tabindex="-1" aria-hidden="true">
						<?php echo $gift['product']->get_image( 'woocommerce_gallery_thumbnail', array( 'loading' => 'lazy', 'alt' => '', 'title' => '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<span class="surprise__secret">?</span>
					</a>
					<div class="surprise__body">
						<p class="surprise__kicker">Prezent gratis</p>
						<h2 class="surprise__title">
							<?php $min = ace_gift_plain_price( $gift['min'], array( 'decimals' => 0 ) ); ?>
							<span class="surprise__long"><?php echo esc_html( sprintf( 'Prezent-niespodzianka do zamówień od %s', $min ) ); ?></span>
							<span class="surprise__short" aria-hidden="true"><?php echo esc_html( sprintf( 'Prezent od %s', $min ) ); ?></span>
						</h2>
						<p class="surprise__meta">Co to będzie? Zobaczysz w koszyku – dodamy go automatycznie.</p>
						<a class="btn btn--dark surprise__cta" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>"><span class="surprise__long">Zobacz produkty</span><span class="surprise__short" aria-hidden="true">Odkryj</span></a>
					</div>
					<span class="surprise__spark" aria-hidden="true"></span><span class="surprise__perf" aria-hidden="true"></span><?php echo $occasion; // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<span class="surprise__deco" aria-hidden="true"><?php echo $gift_svg; // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
				</div>
			<?php endif; ?>
		</div>
	</div>
</section>
