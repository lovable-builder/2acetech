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
<?php
// Left column: real bestsellers (sold at least once). Until 3 products have sold, the same
// rail shows recommended products under "Polecamy": a bestseller heading over products nobody
// has bought would be a false claim.
$side_items = function_exists( 'ace_get_products' ) ? ace_get_products( 'best', 10 ) : array();
$side_best  = count( $side_items ) >= 3;
if ( ! $side_best ) {
	$side_items = function_exists( 'ace_get_products' ) ? ace_get_products( 'featured', 10 ) : array();
	if ( count( $side_items ) < 4 && function_exists( 'ace_get_products' ) ) {
		$side_items = ace_get_products( 'mix', 10 ); // Too few starred products: a mix of every category.
	}
}
$side_title = $side_best ? 'Bestsellery' : 'Polecamy';
$side_uid   = wp_unique_id( 'sbest-' );
$side_url   = function_exists( 'ace_shop_url' ) ? ace_shop_url() : home_url( '/' );
if ( $side_best ) {
	$side_url = add_query_arg( 'orderby', 'popularity', $side_url );
}
// Picture under a single coupon: the panda mascot (the season's one while a season is on,
// through the same filter as the footer) and a greeting for the occasion.
$art_greet = array(
	'christmas'    => array( 'Wesołych Świąt!', 'Ciepłych i spokojnych dni życzy zespół 2ACE Tech' ),
	'newyear'      => array( 'Szczęśliwego Nowego Roku!', 'Samych dobrych zakupów w nowym roku' ),
	'valentine'    => array( 'Szczęśliwych Walentynek!', 'Znajdź prezent dla swojej drugiej połówki' ),
	'easter'       => array( 'Wesołych Świąt Wielkanocnych!', 'Smacznego jajka życzy zespół 2ACE Tech' ),
	'halloween'    => array( 'Halloween w 2ACE Tech', 'Cukierek albo… niespodzianka dnia!' ),
	'blackfriday'  => array( 'Black Friday w 2ACE Tech', 'Sprawdź swój rabat dnia powyżej' ),
	'cybermonday'  => array( 'Cyber Monday w 2ACE Tech', 'Sprawdź swój rabat dnia powyżej' ),
	'independence' => array( 'Święto Niepodległości', 'Biało-czerwone pozdrowienia od zespołu 2ACE Tech' ),
	'constitution' => array( 'Święto Konstytucji 3 Maja', 'Majówkowe pozdrowienia od zespołu 2ACE Tech' ),
	'mothers'      => array( 'Wszystkiego najlepszego, Mamo!', 'Znajdź prezent na Dzień Matki' ),
	'fathers'      => array( 'Wszystkiego najlepszego, Tato!', 'Znajdź prezent na Dzień Ojca' ),
);
$art_key  = ( ! empty( $season ) && isset( $art_greet[ $season['id'] ] ) ) ? $season['id'] : '';
$art_text = $art_key ? $art_greet[ $art_key ] : array( 'Miło Cię widzieć!', 'Codziennie nowa niespodzianka od zespołu 2ACE Tech' );
$art_img  = apply_filters( 'ace_footer_mascot_url', ACE_URI . '/assets/img/footer-panda.webp' );
?>
<section class="section section--tight<?php echo $side_items ? ' sbest' : ''; ?>" data-reveal aria-label="<?php esc_attr_e( 'Daily surprise and free gift', '2acetech' ); ?>">
	<div class="container<?php echo $side_items ? ' sbest__grid' : ''; ?>">
		<?php if ( $side_items ) : ?>
			<div class="sbest__panel">
				<header class="section__head sbest__head">
					<h2 class="section__title" id="<?php echo esc_attr( $side_uid ); ?>"><?php echo esc_html( $side_title ); ?></h2>
					<a class="link-more" href="<?php echo esc_url( $side_url ); ?>">Zobacz wszystkie<?php echo ace_icon( 'arrow', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></a>
					<div class="rail-nav">
						<button class="rail-nav__btn" type="button" data-rail-prev aria-label="Poprzednie produkty"><?php echo ace_icon( 'left', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></button>
						<button class="rail-nav__btn" type="button" data-rail-next aria-label="Następne produkty"><?php echo ace_icon( 'right', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></button>
					</div>
				</header>
				<div class="rail sbest__rail" data-rail tabindex="0" role="region" aria-labelledby="<?php echo esc_attr( $side_uid ); ?>">
					<?php foreach ( $side_items as $i => $item ) : ?>
						<div class="rail__item sbest__item">
							<?php if ( $side_best ) : ?><span class="sbest__rank" aria-hidden="true"><?php echo (int) $i + 1; ?></span><?php endif; ?>
							<?php ace_product_card( $item ); ?>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>
		<div class="surprise<?php echo ( $wheel && $gift ) ? ' surprise--two' : ''; ?><?php echo $side_items ? ' surprise--stack' : ''; ?>">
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
			<?php if ( $side_items ) : ?>
				<?php // Shown only while a single coupon is visible (CSS), so the column never looks half empty. ?>
				<div class="sbest__art" aria-hidden="true">
					<span class="sbest__art-glow"></span>
					<span class="sbest__art-confetti"><i></i><i></i><i></i><i></i><i></i><i></i></span>
					<span class="sbest__art-copy">
						<span class="sbest__art-title"><?php echo esc_html( $art_text[0] ); ?></span>
						<span class="sbest__art-text"><?php echo esc_html( $art_text[1] ); ?></span>
					</span>
					<img class="sbest__art-img" src="<?php echo esc_url( $art_img ); ?>" width="135" height="200" alt="" loading="lazy" decoding="async">
				</div>
			<?php endif; ?>
		</div>
	</div>
</section>
