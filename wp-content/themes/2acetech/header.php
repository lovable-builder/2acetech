<?php
/**
 * Site header: top bar, logo, search, account and cart, primary navigation.
 *
 * @package 2acetech
 */

defined( 'ABSPATH' ) || exit;

$phone   = get_theme_mod( 'ace_phone', '' );
$hours   = trim( (string) get_theme_mod( 'ace_hours', '' ) );
$email   = get_theme_mod( 'ace_email', 'info@2acetech.pl' );
$message = get_theme_mod( 'ace_topbar', __( 'Free courier delivery across Poland', '2acetech' ) );
$wish    = apply_filters( 'ace_wishlist_url', '' );
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="theme-color" content="#0b0b0d">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip-link screen-reader-text" href="#content"><?php esc_html_e( 'Skip to content', '2acetech' ); ?></a>

<div class="topbar">
	<div class="container topbar__inner">
		<p class="topbar__msg"><?php echo esc_html( $message ); ?></p>
		<ul class="topbar__links">
			<?php if ( $phone ) : ?>
				<li><a href="tel:<?php echo esc_attr( preg_replace( '/[^\d+]/', '', $phone ) ); ?>"><?php echo ace_icon( 'phone', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput ?><?php echo esc_html( $phone ); ?></a><?php if ( $hours ) : ?> <span class="topbar__hours"><?php echo esc_html( $hours ); ?></span><?php endif; ?></li>
			<?php endif; ?>
			<?php if ( $email ) : ?>
				<li><a href="mailto:<?php echo esc_attr( $email ); ?>"><?php echo ace_icon( 'mail', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput ?><?php echo esc_html( $email ); ?></a></li>
			<?php endif; ?>
		</ul>
	</div>
</div>

<header class="site-header" data-header>
	<div class="container header__row">
		<button class="icon-btn nav-toggle" type="button" aria-expanded="false" aria-controls="site-nav" data-nav-toggle>
			<span class="screen-reader-text"><?php esc_html_e( 'Menu', '2acetech' ); ?></span>
			<?php echo ace_icon( 'menu', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		</button>

		<div class="site-brand"><?php ace_logo(); ?></div>

		<?php get_search_form(); ?>

		<div class="header__actions">
			<?php if ( $wish ) : ?>
				<a class="icon-btn" href="<?php echo esc_url( $wish ); ?>">
					<span class="screen-reader-text"><?php esc_html_e( 'Wishlist', '2acetech' ); ?></span>
					<?php echo ace_icon( 'heart', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</a>
			<?php endif; ?>
			<a class="icon-btn" href="<?php echo esc_url( ace_account_url() ); ?>">
				<span class="screen-reader-text"><?php esc_html_e( 'My account', '2acetech' ); ?></span>
				<?php echo ace_icon( 'user', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			</a>
			<?php if ( ace_has_store() ) : ?>
				<a class="icon-btn cart-link" href="<?php echo esc_url( wc_get_cart_url() ); ?>">
					<span class="screen-reader-text"><?php esc_html_e( 'Cart', '2acetech' ); ?></span>
					<?php echo ace_icon( 'cart', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<?php echo ace_cart_count_html(); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</a>
			<?php endif; ?>
		</div>
	</div>

	<div class="header__nav" id="site-nav" data-nav>
		<?php
		// Up to 6 main categories sit directly in the bar on desktop; more than that stay in the "Shop by category" menu.
		$ace_tree   = ace_category_tree( 12 );
		$ace_inline = $ace_tree && count( $ace_tree ) <= 6;
		// AliExpress-style menu: category list on the left, subcategories and brands of the one you point at on the right.
		$ace_mega   = $ace_tree ? ace_mega_data() : array();
		?>
		<div class="container nav__row<?php echo $ace_inline ? ' nav__row--cats' : ''; ?><?php echo $ace_mega ? ' nav__row--mega' : ''; ?>"<?php echo $ace_mega ? ' data-mega' : ''; ?>>
			<div class="departments"<?php echo $ace_mega ? '' : ' data-departments'; ?>>
				<button class="departments__btn" type="button" aria-expanded="false" aria-controls="departments-panel" <?php echo $ace_mega ? 'data-mega-toggle' : 'data-departments-toggle'; ?>>
					<?php echo ace_icon( 'menu', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<span><?php esc_html_e( 'Shop by category', '2acetech' ); ?></span>
					<?php echo ace_icon( 'chevron', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</button>
				<?php if ( ! $ace_mega ) : ?>
				<nav class="departments__panel" id="departments-panel" aria-label="<?php esc_attr_e( 'Product categories', '2acetech' ); ?>" hidden>
					<?php
					if ( has_nav_menu( 'departments' ) ) {
						wp_nav_menu( array( 'theme_location' => 'departments', 'container' => false, 'menu_class' => 'menu', 'depth' => 1 ) );
					} else {
						echo '<ul class="menu">';
						$tree = ace_category_tree( 12 );
						if ( ! $tree ) {
							foreach ( ace_category_list( 12 ) as $cat ) {
								printf( '<li><a href="%s">%s%s</a></li>', esc_url( $cat['url'] ), esc_html( $cat['label'] ), ace_icon( 'right', 16 ) ); // phpcs:ignore WordPress.Security.EscapeOutput
							}
						}
						foreach ( $tree as $cat ) {
							printf( '<li class="%s"><a href="%s"><span>%s</span>%s</a>', $cat['children'] ? 'has-sub' : '', esc_url( $cat['url'] ), esc_html( $cat['label'] ), ace_icon( 'right', 16 ) ); // phpcs:ignore WordPress.Security.EscapeOutput
							if ( $cat['children'] ) {
								echo '<ul class="departments__sub">';
								/* translators: %s: category name. */
								printf( '<li class="menu__all"><a href="%s">%s</a></li>', esc_url( $cat['url'] ), esc_html( sprintf( __( 'All in %s', '2acetech' ), $cat['label'] ) ) );
								foreach ( $cat['children'] as $kid ) {
									printf( '<li><a href="%s"><span>%s</span><small>%d</small></a></li>', esc_url( $kid['url'] ), esc_html( $kid['label'] ), (int) $kid['count'] );
									foreach ( $kid['children'] as $grand ) {
										printf( '<li class="menu__sub2"><a href="%s"><span>%s</span><small>%d</small></a></li>', esc_url( $grand['url'] ), esc_html( $grand['label'] ), (int) $grand['count'] );
									}
								}
								echo '</ul>';
							}
							echo '</li>';
						}
						printf( '<li class="menu__all"><a href="%s">%s%s</a></li>', esc_url( ace_shop_url() ), esc_html__( 'All products', '2acetech' ), ace_icon( 'arrow', 16 ) ); // phpcs:ignore WordPress.Security.EscapeOutput
						echo '</ul>';
					}
					?>
				</nav>
				<?php endif; ?>
			</div>

			<?php if ( $ace_inline ) : ?>
				<ul class="catbar" aria-label="<?php esc_attr_e( 'Product categories', '2acetech' ); ?>">
					<?php foreach ( $ace_tree as $cat ) : ?>
						<li>
							<a href="<?php echo esc_url( $cat['url'] ); ?>"<?php echo $ace_mega ? ' data-mega-open="' . (int) $cat['term']->term_id . '"' : ''; ?>><?php echo esc_html( $cat['label'] ); ?><?php echo $cat['children'] ? ace_icon( 'chevron', 14 ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?></a>
							<?php if ( $cat['children'] && ! $ace_mega ) : ?>
								<ul class="catbar__sub">
									<li class="menu__all"><a href="<?php echo esc_url( $cat['url'] ); ?>"><?php echo esc_html( sprintf( /* translators: %s: category name. */ __( 'All in %s', '2acetech' ), $cat['label'] ) ); ?></a></li>
									<?php foreach ( $cat['children'] as $kid ) : ?>
										<li><a href="<?php echo esc_url( $kid['url'] ); ?>"><span><?php echo esc_html( $kid['label'] ); ?></span><small><?php echo (int) $kid['count']; ?></small></a></li>
										<?php foreach ( $kid['children'] as $grand ) : ?>
											<li class="menu__sub2"><a href="<?php echo esc_url( $grand['url'] ); ?>"><span><?php echo esc_html( $grand['label'] ); ?></span><small><?php echo (int) $grand['count']; ?></small></a></li>
										<?php endforeach; ?>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<nav class="primary-nav" aria-label="<?php esc_attr_e( 'Primary', '2acetech' ); ?>">
				<?php
				wp_nav_menu(
					array(
						'theme_location' => 'primary',
						'container'      => false,
						'menu_class'     => 'menu',
						'depth'          => 2,
						'fallback_cb'    => 'ace_primary_fallback',
					)
				);
				?>
			</nav>

			<?php if ( $ace_mega ) : ?>
				<div class="mega" id="departments-panel" role="region" aria-label="<?php esc_attr_e( 'Product categories', '2acetech' ); ?>" hidden>
					<?php ace_mega_render( $ace_mega ); ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
</header>
