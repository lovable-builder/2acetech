<?php
/**
 * What visitors see: colours, banner strip, countdown, falling effect, footer mascot.
 *
 * @package 2ace-seasons
 */

defined( 'ABSPATH' ) || exit;

class ACEASEAS_Front {

	/** @var array|null|false Cached active pack (false = not resolved yet). */
	private static $current = false;

	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'css_vars' ), 20 );
		add_action( 'wp_body_open', array( __CLASS__, 'bar' ), 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_filter( 'ace_footer_mascot_url', array( __CLASS__, 'mascot' ) );
		add_action( 'aceseas_daily', array( __CLASS__, 'daily' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	/**
	 * The pack to show on this request. Admins can preview with ?ace_season=id (or =off).
	 *
	 * @return array|null
	 */
	public static function current() {
		if ( false !== self::$current ) {
			return self::$current;
		}
		self::$current = null;
		// phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $_GET['ace_season'] ) && current_user_can( 'manage_options' ) ) {
			$want = sanitize_key( wp_unslash( $_GET['ace_season'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
			if ( 'off' === $want ) {
				return self::$current;
			}
			$pack = aceseas_pack( $want );
			if ( $pack ) {
				$pack['active_range'] = aceseas_range_for( $pack, aceseas_today() );
				$pack['preview']      = true;
				self::$current        = $pack;
				return self::$current;
			}
		}
		self::$current = aceseas_active();
		return self::$current;
	}

	/** Colours: override the theme's tokens. */
	public static function css_vars() {
		$p = self::current();
		if ( ! $p ) {
			return;
		}
		$accent = sanitize_hex_color( $p['accent'] );
		$dark   = sanitize_hex_color( $p['accent_dark'] );
		if ( ! $accent || ! $dark ) {
			return;
		}
		$soft  = self::tint( $accent, 0.92 );
		$extra = '';
		// Home page coupon and panda picture colours (theme 2acetech), with a readable text colour for each.
		foreach ( array( 'coupon', 'scene' ) as $k ) {
			$c = isset( $p[ $k ] ) ? sanitize_hex_color( $p[ $k ] ) : '';
			if ( $c ) {
				$extra .= sprintf( '--season-%1$s:%2$s;--season-%1$s-fg:%3$s;', $k, $c, self::is_dark( $c ) ? '#ffffff' : '#111111' );
			}
		}
		printf(
			'<style id="aceseas-vars">:root{--accent:%1$s;--accent-dark:%2$s;--accent-soft:%3$s;%4$s}</style>' . "\n",
			esc_html( $accent ),
			esc_html( $dark ),
			esc_html( $soft ),
			esc_html( $extra )
		);
	}

	/**
	 * Whether white text reads better than black on a colour.
	 *
	 * @param string $hex #rrggbb.
	 * @return bool
	 */
	public static function is_dark( $hex ) {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$lum = 0;
		foreach ( array( 0 => 0.2126, 2 => 0.7152, 4 => 0.0722 ) as $i => $w ) {
			$c    = hexdec( substr( $hex, $i, 2 ) ) / 255;
			$c    = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
			$lum += $w * $c;
		}
		return $lum < 0.4;
	}

	/**
	 * Mix a colour with white.
	 *
	 * @param string $hex   #rrggbb.
	 * @param float  $ratio 0 = colour, 1 = white.
	 * @return string
	 */
	public static function tint( $hex, $ratio ) {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$out = '#';
		foreach ( array( 0, 2, 4 ) as $i ) {
			$c    = hexdec( substr( $hex, $i, 2 ) );
			$out .= str_pad( dechex( (int) round( $c + ( 255 - $c ) * $ratio ) ), 2, '0', STR_PAD_LEFT );
		}
		return $out;
	}

	/**
	 * @param array $classes Body classes.
	 * @return array
	 */
	public static function body_class( $classes ) {
		$p = self::current();
		if ( $p ) {
			$classes[] = 'has-season';
			$classes[] = 'season-' . sanitize_html_class( $p['id'] );
		}
		return $classes;
	}

	/** The announcement strip above the shop's own top bar. */
	public static function bar() {
		$p = self::current();
		if ( ! $p || '' === trim( (string) $p['text'] ) ) {
			return;
		}
		$bg = sanitize_hex_color( $p['bar_bg'] ) ? $p['bar_bg'] : '#000000';
		$fg = sanitize_hex_color( $p['bar_fg'] ) ? $p['bar_fg'] : '#ffffff';

		$end_ms = 0;
		if ( ! empty( $p['countdown'] ) && ! empty( $p['active_range'] ) ) {
			try {
				$dt     = new DateTimeImmutable( $p['active_range'][1] . ' 23:59:59', new DateTimeZone( 'Europe/Warsaw' ) );
				$end_ms = $dt->getTimestamp() * 1000;
			} catch ( Exception $e ) {
				$end_ms = 0;
			}
		}

		$text = esc_html( $p['text'] );
		if ( ! empty( $p['link'] ) ) {
			$text = '<a href="' . esc_url( $p['link'] ) . '">' . $text . '</a>';
		}
		printf(
			'<div class="aceseas-bar" style="background:%1$s;color:%2$s" role="region" aria-label="%3$s"><div class="aceseas-bar__inner"><span class="aceseas-bar__text">%4$s</span>%5$s</div></div>' . "\n",
			esc_attr( $bg ),
			esc_attr( $fg ),
			esc_attr( $p['name'] ),
			$text, // phpcs:ignore WordPress.Security.EscapeOutput -- built from esc_html / esc_url above.
			$end_ms ? '<span class="aceseas-bar__count" data-end="' . esc_attr( (string) $end_ms ) . '" aria-live="off"></span>' : ''
		);
	}

	public static function assets() {
		$p = self::current();
		if ( ! $p ) {
			return;
		}
		wp_enqueue_style( 'aceseas', ACEASEAS_URL . 'assets/seasons.css', array(), ACEASEAS_VERSION );
		wp_enqueue_script( 'aceseas', ACEASEAS_URL . 'assets/seasons.js', array(), ACEASEAS_VERSION, true );
		$effect = in_array( $p['effect'], array( 'snow', 'confetti', 'leaves', 'hearts' ), true ) ? $p['effect'] : 'none';
		$decor = array();
		if ( ! empty( $p['decor_on'] ) && ! empty( $p['art']['decor'] ) ) {
			foreach ( $p['art']['decor'] as $item ) {
				$decor[] = array(
					'src'  => $item['url'],
					'side' => $item['side'],
					'pos'  => $item['pos'],
					'w'    => (int) $item['w'],
					'anim' => $item['anim'],
				);
			}
		}
		wp_add_inline_script( 'aceseas', 'window.ACESEAS=' . wp_json_encode( array( 'effect' => $effect, 'accent' => $p['accent'], 'decor' => $decor ) ) . ';', 'before' );
	}

	/**
	 * Footer mascot: the pack's picture, when it has one.
	 *
	 * @param string $url Default URL.
	 * @return string
	 */
	public static function mascot( $url ) {
		$p = self::current();
		if ( ! $p ) {
			return $url;
		}
		if ( 'custom' === $p['mascot_mode'] && ! empty( $p['mascot'] ) ) {
			$u = wp_get_attachment_url( (int) $p['mascot'] );
			if ( $u ) {
				return $u;
			}
		}
		if ( 'preset' === $p['mascot_mode'] && ! empty( $p['art']['mascot'] ) ) {
			return $p['art']['mascot'];
		}
		return $url;
	}

	/** Make sure the nightly check is scheduled (00:10 Warsaw time). */
	public static function schedule() {
		if ( ! wp_next_scheduled( 'aceseas_daily' ) ) {
			$next = new DateTimeImmutable( 'tomorrow 00:10', new DateTimeZone( 'Europe/Warsaw' ) );
			wp_schedule_event( $next->getTimestamp(), 'daily', 'aceseas_daily' );
		}
	}

	/** Cached pages hold the old look: when the active occasion changed overnight, empty the cache. */
	public static function daily() {
		$p    = aceseas_active();
		$now  = $p ? $p['id'] : '';
		$last = get_option( 'aceseas_last', null );
		if ( $now !== $last ) {
			update_option( 'aceseas_last', $now, false );
			self::purge_cache();
		}
	}

	/** Empty the page caches we know about (LiteSpeed is on this shop). */
	public static function purge_cache() {
		do_action( 'litespeed_purge_all' );
	}
}
