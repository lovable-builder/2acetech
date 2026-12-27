<?php
/**
 * Site footer.
 *
 * @package 2acetech
 */

defined( 'ABSPATH' ) || exit;

$address = get_theme_mod( 'ace_address', '' );
$phone   = get_theme_mod( 'ace_phone', '' );
$email   = get_theme_mod( 'ace_email', 'info@2acetech.pl' );
$social  = array(
	'facebook'  => array( get_theme_mod( 'ace_facebook', '' ), 'Facebook' ),
	'instagram' => array( get_theme_mod( 'ace_instagram', '' ), 'Instagram' ),
	'x'         => array( get_theme_mod( 'ace_x', '' ), 'X' ),
	'youtube'   => array( get_theme_mod( 'ace_youtube', '' ), 'YouTube' ),
	'tiktok'    => array( get_theme_mod( 'ace_tiktok', '' ), 'TikTok' ),
);
?>
<?php
// Newsletter card in the footer, unless the page already shows the big newsletter band.
$nl_band = is_front_page() && function_exists( 'ace_home_order' ) && in_array( 'newsletter', ace_home_order(), true );
$nl_code = trim( (string) get_theme_mod( 'ace_newsletter_shortcode', '' ) );
$nl_stat = isset( $_GET['subscribed'] ) ? sanitize_key( wp_unslash( $_GET['subscribed'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

// Payment methods: only the ones really switched on in WooCommerce, shown as logos.
// Logo files: assets/img/pay/ (official marks shipped with WooCommerce and WooCommerce Stripe).
// Each: file, width, height (at 30 px tall), label. A method without a logo is not shown (no text names).
$pay      = array(); // Logos.
$pay_text = array(); // Methods with no logo.
if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
	$logos = array(
		'applepay'   => array( 'applepay.svg', 45, 30, 'Apple Pay' ),
		'googlepay'  => array( 'googlepay.svg', 43, 30, 'Google Pay' ),
		'blik'       => array( 'blik.svg', 48, 30, 'BLIK' ),
		'p24'        => array( 'p24.svg', 30, 30, 'Przelewy24' ),
		'visa'       => array( 'visa.svg', 48, 30, 'Visa' ),
		'mastercard' => array( 'mastercard.svg', 48, 30, 'Mastercard' ),
	);
	$on = array();
	foreach ( WC()->payment_gateways()->payment_gateways() as $gw ) {
		if ( 'yes' !== $gw->enabled ) {
			continue;
		}
		switch ( $gw->id ) {
			case 'stripe': // Cards; Apple Pay and Google Pay come with Stripe's express checkout.
				$st = get_option( 'woocommerce_stripe_settings', array() );
				if ( is_array( $st ) && ( 'yes' === ( $st['express_checkout'] ?? '' ) || 'yes' === ( $st['payment_request'] ?? '' ) ) ) {
					$on[] = 'applepay';
					$on[] = 'googlepay';
				}
				$on[] = 'visa';
				$on[] = 'mastercard';
				break;
			case 'stripe_blik':
				$on[] = 'blik';
				break;
			case 'stripe_p24':
				$on[] = 'p24';
				break;
			case 'woocommerce_payments': // WooPayments cards.
			case 'stripe_card':
				$on[] = 'visa';
				$on[] = 'mastercard';
				break;
			case 'woocommerce_payments_apple_pay':
			case 'stripe_applepay':
				$on[] = 'applepay';
				break;
			case 'woocommerce_payments_google_pay':
			case 'stripe_googlepay':
				$on[] = 'googlepay';
				break;
			case 'woocommerce_payments_blik':
				$on[] = 'blik';
				break;
			case 'woocommerce_payments_p24':
				$on[] = 'p24';
				break;
			// Owner's choice: logos only, never method names. Link and anything without a logo is not shown.
		}
	}
	foreach ( array_keys( $logos ) as $k ) { // Fixed order.
		if ( in_array( $k, $on, true ) ) {
			$pay[] = $logos[ $k ];
		}
	}
}
$has_social = (bool) array_filter( wp_list_pluck( $social, 0 ) );
$mascot     = file_exists( ACE_DIR . '/assets/img/footer-panda.webp' );
?>
<footer class="site-footer site-footer--light">
	<div class="container footer__top">
		<?php
		if ( has_custom_logo() ) {
			echo str_replace( 'custom-logo-link', 'footer-logo', get_custom_logo() ); // phpcs:ignore WordPress.Security.EscapeOutput
		} else {
			echo ace_bundled_logo( 'logo.png', 'footer-logo' ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		?>
		<?php if ( $has_social ) : ?>
			<div class="footer__social">
				<span>Obserwuj nas</span>
				<ul class="social">
					<?php foreach ( $social as $key => $item ) : ?>
						<?php if ( $item[0] ) : ?>
							<li><a class="social--<?php echo esc_attr( $key ); ?>" href="<?php echo esc_url( $item[0] ); ?>" rel="noopener" target="_blank"><span class="screen-reader-text"><?php echo esc_html( $item[1] ); ?></span><?php echo ace_icon( $key, 18 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></a></li>
						<?php endif; ?>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>
	</div>

	<div class="container footer__grid<?php echo $mascot ? ' footer__grid--mascot' : ''; ?>">
		<nav class="footer__col" aria-labelledby="footer-shop">
			<h2 id="footer-shop">Sklep</h2>
			<?php
			wp_nav_menu(
				array(
					'theme_location' => 'footer-shop',
					'container'      => false,
					'menu_class'     => 'menu',
					'depth'          => 1,
					'fallback_cb'    => static function () {
						ace_footer_fallback( 'shop' );
					},
				)
			);
			?>
		</nav>

		<nav class="footer__col" aria-labelledby="footer-help">
			<h2 id="footer-help">Obsługa klienta</h2>
			<?php
			wp_nav_menu(
				array(
					'theme_location' => 'footer-help',
					'container'      => false,
					'menu_class'     => 'menu',
					'depth'          => 1,
					'fallback_cb'    => static function () {
						ace_footer_fallback( 'help' );
					},
				)
			);
			?>
		</nav>

		<div class="footer__col">
			<h2>Kontakt</h2>
			<ul class="footer__contact">
				<?php if ( $phone ) : ?>
					<li><?php echo ace_icon( 'phone', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput ?><a href="tel:<?php echo esc_attr( preg_replace( '/[^\d+]/', '', $phone ) ); ?>"><?php echo esc_html( $phone ); ?></a></li>
				<?php endif; ?>
				<?php if ( $email ) : ?>
					<li><?php echo ace_icon( 'mail', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput ?><a href="mailto:<?php echo esc_attr( $email ); ?>"><?php echo esc_html( $email ); ?></a></li>
				<?php endif; ?>
				<?php if ( $address ) : ?>
					<li><?php echo ace_icon( 'pin', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span><?php echo esc_html( $address ); ?></span></li>
				<?php endif; ?>
			</ul>
			<p class="footer__tagline"><?php echo esc_html( ace_text( 'ace_footer_tagline' ) ); ?></p>
			<?php if ( is_active_sidebar( 'footer-widgets' ) ) : ?>
				<div class="footer__widgets"><?php dynamic_sidebar( 'footer-widgets' ); ?></div>
			<?php endif; ?>
		</div>

		<div class="footer__side">
			<?php if ( ! $nl_band ) : ?>
				<div class="footer__nl" id="newsletter">
					<p class="footer__nl-head"><?php echo ace_icon( 'mail', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span><strong>Nowości i promocje</strong><span>Premiery i okazje prosto na Twój e-mail.</span></span></p>
					<?php if ( $nl_code ) : ?>
						<?php echo do_shortcode( wp_kses_post( $nl_code ) ); ?>
					<?php else : ?>
						<form class="footer__nl-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="ace_newsletter">
							<?php wp_nonce_field( 'ace_newsletter', 'ace_nl_nonce' ); ?>
							<div class="hp" aria-hidden="true"><label>Website <input type="text" name="ace_website" tabindex="-1" autocomplete="off"></label></div>
							<label class="screen-reader-text" for="ace-fnl-email">Adres e-mail</label>
							<input id="ace-fnl-email" type="email" name="ace_email" required placeholder="Twój adres e-mail" autocomplete="email">
							<button type="submit">Zapisuję się</button>
						</form>
						<?php if ( 'ok' === $nl_stat ) : ?>
							<p class="footer__nl-msg" role="status">Dziękujemy, jesteś na liście.</p>
						<?php elseif ( $nl_stat ) : ?>
							<p class="footer__nl-msg is-error" role="alert">Podaj poprawny adres e-mail i spróbuj ponownie.</p>
						<?php else : ?>
							<p class="footer__nl-note">Z subskrypcji możesz zrezygnować w każdej chwili.</p>
						<?php endif; ?>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php if ( $pay || $pay_text ) : ?>
				<div class="footer__pay">
					<p class="footer__pay-head"><?php echo ace_icon( 'lock', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>Bezpieczne płatności</p>
					<ul class="footer__pay-logos">
						<?php foreach ( $pay as $l ) : ?>
							<li><img src="<?php echo esc_url( ACE_URI . '/assets/img/pay/' . $l[0] ); ?>" width="<?php echo (int) $l[1]; ?>" height="<?php echo (int) $l[2]; ?>" alt="<?php echo esc_attr( $l[3] ); ?>" title="<?php echo esc_attr( $l[3] ); ?>" loading="lazy" decoding="async"></li>
						<?php endforeach; ?>
						<?php foreach ( $pay_text as $name ) : ?>
							<li class="footer__pay-text"><?php echo esc_html( $name ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>
		</div>

		<?php if ( $mascot ) : ?>
			<img class="footer__mascot" src="<?php echo esc_url( apply_filters( 'ace_footer_mascot_url', ACE_URI . '/assets/img/footer-panda.webp' ) ); ?>" width="131" height="195" alt="" loading="lazy" decoding="async">
		<?php endif; ?>
	</div>

	<div class="footer__bar">
		<div class="container footer__bar-inner">
			<p>&copy; <?php echo esc_html( gmdate( 'Y' ) ); ?> <?php echo esc_html( rtrim( '' !== trim( (string) get_theme_mod( 'ace_seller', '' ) ) ? trim( (string) get_theme_mod( 'ace_seller', '' ) ) : get_bloginfo( 'name' ), '.' ) ); ?>. Wszelkie prawa zastrzeżone.</p>
			<p class="footer__legal">
				<?php
				echo implode( '', ace_footer_legal_links() ); // phpcs:ignore WordPress.Security.EscapeOutput
				?>
			</p>
		</div>
		<?php
		$seller    = trim( (string) get_theme_mod( 'ace_seller', '' ) );
		$seller_id = trim( (string) get_theme_mod( 'ace_seller_id', '' ) );
		if ( $seller ) :
			$line = array_filter( array( $seller, $address, $seller_id ) );
			?>
			<div class="container"><p class="footer__seller"><?php echo esc_html( implode( ' · ', $line ) ); ?></p></div>
		<?php endif; ?>
	</div>
</footer>

<button class="to-top" type="button" data-to-top aria-label="<?php esc_attr_e( 'Back to top', '2acetech' ); ?>" hidden>
	<?php echo ace_icon( 'up', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
</button>

<?php wp_footer(); ?>
</body>
</html>
