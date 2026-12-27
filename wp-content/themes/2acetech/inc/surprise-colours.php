<?php
/**
 * Home page "Niespodzianka i prezent" section: the owner's own colours for the daily coupon
 * and the panda picture, set in Wygląd > Dostosuj. They apply when no occasion is on; while an
 * occasion (2ace-seasons) is on, its colours win. Empty = the built-in look (red coupon, white picture).
 *
 * @package 2acetech
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether white text reads better than black on a colour.
 *
 * @param string $hex #rrggbb.
 * @return bool
 */
function ace_sur_is_dark( $hex ) {
	$hex = ltrim( $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	$r = hexdec( substr( $hex, 0, 2 ) );
	$g = hexdec( substr( $hex, 2, 2 ) );
	$b = hexdec( substr( $hex, 4, 2 ) );
	return ( 0.299 * $r + 0.587 * $g + 0.114 * $b ) < 150;
}

/**
 * The two saved colours (empty when not set).
 *
 * @return array{coupon:string,scene:string}
 */
function ace_sur_colours() {
	return array(
		'coupon' => (string) sanitize_hex_color( get_theme_mod( 'ace_sur_coupon', '' ) ),
		'scene'  => (string) sanitize_hex_color( get_theme_mod( 'ace_sur_scene', '' ) ),
	);
}

/**
 * Customizer section.
 *
 * @param WP_Customize_Manager $wp Customizer.
 */
function ace_sur_customize( $wp ) {
	$wp->add_section(
		'ace_surprise',
		array(
			'title'       => 'Niespodzianka i prezent',
			'description' => 'Kupon „Niespodzianka dnia”, prezent gratis i obrazek z pandą na stronie głównej. Kolory poniżej działają, gdy nie trwa żadna okazja. W czasie okazji (menu Occasions) obowiązują jej kolory. Puste pole = wygląd domyślny (czerwony kupon, białe tło obrazka).',
			'panel'       => 'ace_home',
			'priority'    => 4,
		)
	);
	$fields = array(
		'ace_sur_coupon' => array( 'Kolor kuponu', 'Kupon „Niespodzianka dnia”. Kolor tekstu dobiera się sam.' ),
		'ace_sur_scene'  => array( 'Tło obrazka z pandą', 'Kafelek z pandą obok kuponów. Kolor tekstu dobiera się sam.' ),
	);
	foreach ( $fields as $id => $f ) {
		$wp->add_setting( $id, array( 'default' => '', 'sanitize_callback' => 'sanitize_hex_color' ) );
		$wp->add_control( new WP_Customize_Color_Control( $wp, $id, array( 'label' => $f[0], 'description' => $f[1], 'section' => 'ace_surprise' ) ) );
	}

	$links = array(
		admin_url( 'customize.php?autofocus[section]=ace_layout' )                             => 'Pokaż / ukryj sekcję lub zmień jej miejsce: Sekcje → „Daily surprise and free gift”',
		admin_url( 'admin.php?page=wc-settings&tab=products&section=ace_gift' )                => 'Prezent gratis (włącz, od jakiej kwoty, jakie produkty)',
		admin_url( 'admin.php?page=aceseas' )                                                   => 'Okazje (kolory w czasie świąt)',
		admin_url( 'edit.php?post_type=product' )                                               => 'Produkty obok kuponów: oznacz gwiazdką ★ w Produktach',
	);
	$html = '<ul style="margin:0;padding-left:18px">';
	foreach ( $links as $url => $text ) {
		$html .= '<li><a href="' . esc_url( $url ) . '" target="_top">' . esc_html( $text ) . '</a></li>';
	}
	$html .= '</ul>';
	$wp->add_setting( 'ace_sur_links', array( 'sanitize_callback' => '__return_empty_string' ) );
	$wp->add_control(
		'ace_sur_links',
		array(
			'label'       => 'Pozostałe ustawienia',
			'description' => $html,
			'section'     => 'ace_surprise',
			'type'        => 'hidden',
		)
	);
}
add_action( 'customize_register', 'ace_sur_customize', 20 );

/**
 * Body classes that switch the colour rules on: with an occasion, or with an own colour set.
 *
 * @param array $classes Body classes.
 * @return array
 */
function ace_sur_body_class( $classes ) {
	$c      = ace_sur_colours();
	$season = in_array( 'has-season', $classes, true );
	if ( $season || $c['coupon'] ) {
		$classes[] = 'ace-coupon-colour';
	}
	if ( $season || $c['scene'] ) {
		$classes[] = 'ace-scene-colour';
	}
	return $classes;
}
add_filter( 'body_class', 'ace_sur_body_class', 20 ); // After 2ace-seasons adds has-season.

/** Print the own colours as CSS variables. */
function ace_sur_vars() {
	$css = '';
	foreach ( ace_sur_colours() as $k => $hex ) {
		if ( $hex ) {
			$css .= sprintf( '--own-%1$s:%2$s;--own-%1$s-fg:%3$s;', $k, $hex, ace_sur_is_dark( $hex ) ? '#ffffff' : '#111111' );
		}
	}
	if ( $css ) {
		echo '<style id="ace-sur-vars">:root{' . esc_html( $css ) . '}</style>' . "\n";
	}
}
add_action( 'wp_head', 'ace_sur_vars', 20 );
