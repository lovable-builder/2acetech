<?php
/**
 * Built-in occasion packs and the date logic that decides which one is on.
 *
 * @package 2ace-seasons
 */

defined( 'ABSPATH' ) || exit;

/**
 * Easter Sunday for a year (Gregorian computus, no PHP calendar extension needed).
 *
 * @param int $year Year.
 * @return string Y-m-d.
 */
function aceseas_easter( $year ) {
	$a = $year % 19;
	$b = intdiv( $year, 100 );
	$c = $year % 100;
	$d = intdiv( $b, 4 );
	$e = $b % 4;
	$f = intdiv( $b + 8, 25 );
	$g = intdiv( $b - $f + 1, 3 );
	$h = ( 19 * $a + $b - $d - $g + 15 ) % 30;
	$i = intdiv( $c, 4 );
	$k = $c % 4;
	$l = ( 32 + 2 * $e + 2 * $i - $h - $k ) % 7;
	$m = intdiv( $a + 11 * $h + 22 * $l, 451 );
	$month = intdiv( $h + $l - 7 * $m + 114, 31 );
	$day   = ( ( $h + $l - 7 * $m + 114 ) % 31 ) + 1;
	return sprintf( '%04d-%02d-%02d', $year, $month, $day );
}

/**
 * Black Friday: the Friday after the 4th Thursday of November.
 *
 * @param int $year Year.
 * @return string Y-m-d.
 */
function aceseas_black_friday( $year ) {
	$d = new DateTimeImmutable( $year . '-11-01', new DateTimeZone( 'UTC' ) );
	$thursdays = 0;
	while ( true ) {
		if ( 4 === (int) $d->format( 'N' ) ) {
			++$thursdays;
			if ( 4 === $thursdays ) {
				break;
			}
		}
		$d = $d->modify( '+1 day' );
	}
	return $d->modify( '+1 day' )->format( 'Y-m-d' );
}

/**
 * Add days to a Y-m-d date.
 *
 * @param string $ymd  Date.
 * @param int    $days Days (may be negative).
 * @return string
 */
function aceseas_shift( $ymd, $days ) {
	$d = new DateTimeImmutable( $ymd, new DateTimeZone( 'UTC' ) );
	return $d->modify( sprintf( '%+d days', $days ) )->format( 'Y-m-d' );
}

/**
 * The built-in packs, in priority order (the first match wins when dates overlap).
 * 'range' is a callable (year) => array( start Y-m-d, end Y-m-d ), the pack may start in that year.
 *
 * @return array
 */
function aceseas_presets() {
	return array(
		'cybermonday'  => array(
			'name'    => 'Cyber Monday',
			'range'   => static function ( $y ) { $b = aceseas_black_friday( $y ); return array( aceseas_shift( $b, 3 ), aceseas_shift( $b, 3 ) ); },
			'accent'  => '#00a3ff', 'accent_dark' => '#0077c2', 'bar_bg' => '#06121f', 'bar_fg' => '#ffffff',
			'coupon'  => '#0077c2', 'scene' => '#06121f',
			'text'    => 'Cyber Monday w 2ACE Tech: sprawdź aktualne oferty',
			'effect'  => 'none', 'countdown' => 1,
		),
		'blackfriday'  => array(
			'name'    => 'Black Friday',
			'range'   => static function ( $y ) { $b = aceseas_black_friday( $y ); return array( aceseas_shift( $b, -4 ), aceseas_shift( $b, 2 ) ); },
			'accent'  => '#f5b400', 'accent_dark' => '#c48f00', 'bar_bg' => '#000000', 'bar_fg' => '#f5b400',
			'coupon'  => '#16161c', 'scene' => '#0b0b10',
			'text'    => 'Black Friday w 2ACE Tech: sprawdź aktualne oferty',
			'effect'  => 'none', 'countdown' => 1,
		),
		'independence' => array(
			'name'    => 'Independence Day (11 Nov)',
			'range'   => static function ( $y ) { return array( $y . '-11-06', $y . '-11-11' ); },
			'accent'  => '#dc143c', 'accent_dark' => '#a50f2d', 'bar_bg' => '#dc143c', 'bar_fg' => '#ffffff',
			'coupon'  => '#dc143c', 'scene' => '#fdecef',
			'text'    => 'Wesołego Święta Niepodległości!',
			'effect'  => 'confetti', 'countdown' => 0,
		),
		'halloween'    => array(
			'name'    => 'Halloween',
			'range'   => static function ( $y ) { return array( $y . '-10-24', $y . '-11-01' ); },
			'accent'  => '#ff7a00', 'accent_dark' => '#c25d00', 'bar_bg' => '#1a0b2e', 'bar_fg' => '#ff9a33',
			'coupon'  => '#2d1250', 'scene' => '#2d1250',
			'text'    => 'Halloween w 2ACE Tech',
			'effect'  => 'leaves', 'countdown' => 0,
		),
		'newyear'      => array(
			'name'    => 'New Year',
			'range'   => static function ( $y ) { return array( $y . '-12-27', ( $y + 1 ) . '-01-06' ); },
			'accent'  => '#d4a017', 'accent_dark' => '#a67c00', 'bar_bg' => '#0b0b0d', 'bar_fg' => '#f5d46b',
			'coupon'  => '#16161c', 'scene' => '#0b0b10',
			'text'    => 'Szczęśliwego Nowego Roku od 2ACE Tech!',
			'effect'  => 'confetti', 'countdown' => 0,
		),
		'christmas'    => array(
			'name'    => 'Christmas',
			'range'   => static function ( $y ) { return array( $y . '-12-01', $y . '-12-26' ); },
			'accent'  => '#d71920', 'accent_dark' => '#a50f15', 'bar_bg' => '#14532d', 'bar_fg' => '#ffffff',
			'coupon'  => '#17693a', 'scene' => '#14532d',
			'text'    => 'Prezenty na święta: sprawdź nasze propozycje',
			'effect'  => 'snow', 'countdown' => 0,
		),
		'valentine'    => array(
			'name'    => "Valentine's Day",
			'range'   => static function ( $y ) { return array( $y . '-02-07', $y . '-02-14' ); },
			'accent'  => '#e11d63', 'accent_dark' => '#b0144b', 'bar_bg' => '#4a0d24', 'bar_fg' => '#ffd1e0',
			'coupon'  => '#e11d63', 'scene' => '#fde8f0',
			'text'    => 'Walentynki: pomysły na prezent',
			'effect'  => 'hearts', 'countdown' => 0,
		),
		'easter'       => array(
			'name'    => 'Easter',
			'range'   => static function ( $y ) { $e = aceseas_easter( $y ); return array( aceseas_shift( $e, -7 ), aceseas_shift( $e, 1 ) ); },
			'accent'  => '#3fa34d', 'accent_dark' => '#2c7a37', 'bar_bg' => '#fef3c7', 'bar_fg' => '#3b2f00',
			'coupon'  => '#3fa34d', 'scene' => '#fef3c7',
			'text'    => 'Wesołych Świąt Wielkanocnych!',
			'effect'  => 'none', 'countdown' => 0,
		),
		'constitution' => array(
			'name'    => 'Constitution Day (3 May)',
			'range'   => static function ( $y ) { return array( $y . '-04-29', $y . '-05-03' ); },
			'accent'  => '#dc143c', 'accent_dark' => '#a50f2d', 'bar_bg' => '#ffffff', 'bar_fg' => '#dc143c',
			'coupon'  => '#dc143c', 'scene' => '#fdecef',
			'text'    => 'Wesołego Święta Konstytucji 3 Maja!',
			'effect'  => 'none', 'countdown' => 0,
		),
		'mothers'      => array(
			'name'    => "Mother's Day",
			'range'   => static function ( $y ) { return array( $y . '-05-20', $y . '-05-26' ); },
			'accent'  => '#e11d63', 'accent_dark' => '#b0144b', 'bar_bg' => '#fff0f5', 'bar_fg' => '#9b1043',
			'coupon'  => '#e11d63', 'scene' => '#fff0f5',
			'text'    => 'Dzień Matki: pomysły na prezent',
			'effect'  => 'hearts', 'countdown' => 0,
		),
		'fathers'      => array(
			'name'    => "Father's Day",
			'range'   => static function ( $y ) { return array( $y . '-06-16', $y . '-06-23' ); },
			'accent'  => '#1d4ed8', 'accent_dark' => '#1e3a8a', 'bar_bg' => '#0b1530', 'bar_fg' => '#cfe0ff',
			'coupon'  => '#1d4ed8', 'scene' => '#0b1530',
			'text'    => 'Dzień Ojca: pomysły na prezent',
			'effect'  => 'none', 'countdown' => 0,
		),
	);
}

/**
 * Built-in artwork per occasion (files in assets/art). Entries whose file is missing are skipped.
 * decor item: file, side (left | right | both = mirrored on the other side), pos (bottom | top), w = widest it may be in px, anim (bob | sway | '').
 *
 * @return array
 */
function aceseas_art() {
	$d = static function ( $file, $side, $pos, $w, $anim = '' ) {
		return array( 'file' => $file, 'side' => $side, 'pos' => $pos, 'w' => $w, 'anim' => $anim );
	};
	$ind = array(
		'mascot' => 'independence-mascot.webp',
		'decor'  => array(
			$d( 'independence-flag.webp', 'both', 'bottom', 210 ),
			$d( 'independence-hang.webp', 'both', 'top', 280 ),
		),
	);
	return array(
		'christmas'    => array( 'mascot' => 'christmas-mascot.webp', 'decor' => array( $d( 'christmas-tree.webp', 'left', 'bottom', 230 ), $d( 'christmas-gifts.webp', 'right', 'bottom', 200, 'bob' ), $d( 'christmas-hang.webp', 'both', 'top', 150, 'sway' ) ) ),
		'halloween'    => array( 'mascot' => 'halloween-mascot.webp', 'decor' => array( $d( 'halloween-skeleton.webp', 'left', 'bottom', 210, 'bob' ), $d( 'halloween-ghostkid.webp', 'right', 'bottom', 190, 'bob' ), $d( 'halloween-hang.webp', 'both', 'top', 120, 'sway' ) ) ),
		'newyear'      => array( 'mascot' => 'newyear-mascot.webp', 'decor' => array( $d( 'newyear-party.webp', 'left', 'bottom', 190 ), $d( 'newyear-balloons.webp', 'right', 'bottom', 190, 'bob' ), $d( 'newyear-hang.webp', 'both', 'top', 150, 'sway' ) ) ),
		'independence' => $ind,
		'constitution' => $ind,
		'valentine'    => array( 'mascot' => 'valentine-mascot.webp', 'decor' => array( $d( 'valentine-balloons.webp', 'left', 'bottom', 190, 'bob' ), $d( 'valentine-gift.webp', 'right', 'bottom', 180 ), $d( 'valentine-hang.webp', 'both', 'top', 140, 'sway' ) ) ),
		'easter'       => array( 'mascot' => 'easter-mascot.webp', 'decor' => array( $d( 'easter-basket.webp', 'left', 'bottom', 190 ), $d( 'easter-bunny.webp', 'right', 'bottom', 200, 'bob' ), $d( 'easter-hang.webp', 'both', 'top', 150, 'sway' ) ) ),
		'mothers'      => array( 'mascot' => 'mothers-mascot.webp', 'decor' => array( $d( 'mothers-bouquet.webp', 'left', 'bottom', 190 ), $d( 'mothers-gift.webp', 'right', 'bottom', 180 ), $d( 'mothers-hang.webp', 'both', 'top', 280 ) ) ),
		'fathers'      => array( 'mascot' => 'fathers-mascot.webp', 'decor' => array( $d( 'fathers-gift.webp', 'left', 'bottom', 190 ), $d( 'fathers-trophy.webp', 'right', 'bottom', 170 ), $d( 'fathers-hang.webp', 'both', 'top', 280 ) ) ),
		'blackfriday'  => array( 'mascot' => 'blackfriday-mascot.webp', 'decor' => array( $d( 'blackfriday-bags.webp', 'left', 'bottom', 200 ), $d( 'blackfriday-balloons.webp', 'right', 'bottom', 190, 'bob' ), $d( 'blackfriday-hang.webp', 'both', 'top', 140, 'sway' ) ) ),
		'cybermonday'  => array( 'mascot' => 'cybermonday-mascot.webp', 'decor' => array( $d( 'cybermonday-laptop.webp', 'left', 'bottom', 220 ), $d( 'cybermonday-orb.webp', 'right', 'bottom', 190, 'bob' ) ) ),
	);
}

/**
 * The built-in art of a pack that really exists on disk.
 *
 * @param string $id Pack id.
 * @return array { mascot: url|'', decor: list with url }
 */
function aceseas_art_for( $id ) {
	$all = aceseas_art();
	$out = array( 'mascot' => '', 'decor' => array() );
	if ( ! isset( $all[ $id ] ) ) {
		return $out;
	}
	$dir = ACEASEAS_DIR . 'assets/art/';
	if ( ! empty( $all[ $id ]['mascot'] ) && file_exists( $dir . $all[ $id ]['mascot'] ) ) {
		$out['mascot'] = ACEASEAS_URL . 'assets/art/' . $all[ $id ]['mascot'];
	}
	foreach ( $all[ $id ]['decor'] as $item ) {
		if ( file_exists( $dir . $item['file'] ) ) {
			$item['url']     = ACEASEAS_URL . 'assets/art/' . $item['file'];
			$out['decor'][] = $item;
		}
	}
	return $out;
}

/**
 * Settings merged with defaults.
 *
 * @return array
 */
function aceseas_settings() {
	$s = get_option( 'aceseas_settings', array() );
	$s = is_array( $s ) ? $s : array();
	$s = wp_parse_args( $s, array( 'mode' => 'off', 'manual' => '', 'packs' => array() ) );
	if ( ! in_array( $s['mode'], array( 'auto', 'manual', 'off' ), true ) ) {
		$s['mode'] = 'off';
	}
	if ( ! is_array( $s['packs'] ) ) {
		$s['packs'] = array();
	}
	return $s;
}

/**
 * A pack with the user's changes applied.
 *
 * @param string $id Pack id.
 * @return array|null
 */
function aceseas_pack( $id ) {
	$presets = aceseas_presets();
	if ( ! isset( $presets[ $id ] ) ) {
		return null;
	}
	$s    = aceseas_settings();
	$mine = isset( $s['packs'][ $id ] ) && is_array( $s['packs'][ $id ] ) ? $s['packs'][ $id ] : array();
	$pack = $presets[ $id ];
	$pack['id']      = $id;
	$pack['enabled'] = isset( $mine['enabled'] ) ? (bool) $mine['enabled'] : true;
	foreach ( array( 'accent', 'accent_dark', 'bar_bg', 'bar_fg', 'coupon', 'scene', 'effect' ) as $k ) {
		if ( isset( $mine[ $k ] ) && '' !== $mine[ $k ] ) {
			$pack[ $k ] = $mine[ $k ];
		}
	}
	if ( array_key_exists( 'text', $mine ) ) {
		$pack['text'] = (string) $mine['text']; // May be empty on purpose: no strip.
	}
	$pack['countdown'] = isset( $mine['countdown'] ) ? (int) $mine['countdown'] : (int) $pack['countdown'];
	$pack['link']      = isset( $mine['link'] ) ? $mine['link'] : '';
	$pack['mascot']    = isset( $mine['mascot'] ) ? (int) $mine['mascot'] : 0;
	$art               = aceseas_art_for( $id );
	$pack['art']       = $art;
	$mode              = isset( $mine['mascot_mode'] ) ? $mine['mascot_mode'] : '';
	if ( ! in_array( $mode, array( 'preset', 'default', 'custom' ), true ) ) {
		$mode = $pack['mascot'] ? 'custom' : 'preset';
	}
	if ( 'custom' === $mode && ! $pack['mascot'] ) {
		$mode = 'preset';
	}
	$pack['mascot_mode'] = $mode;
	$pack['decor_on']    = isset( $mine['decor_on'] ) ? (bool) $mine['decor_on'] : true;
	$pack['custom_start'] = isset( $mine['custom_start'] ) ? $mine['custom_start'] : '';
	$pack['custom_end']   = isset( $mine['custom_end'] ) ? $mine['custom_end'] : '';
	return $pack;
}

/**
 * The date ranges of a pack that could cover a given day (this year and last year, for New Year).
 *
 * @param array $pack  Pack.
 * @param int   $year  Year of "today".
 * @return array List of array( start, end ).
 */
function aceseas_ranges( $pack, $year ) {
	if ( $pack['custom_start'] && $pack['custom_end'] ) {
		return array( array( $pack['custom_start'], $pack['custom_end'] ) );
	}
	return array( call_user_func( $pack['range'], $year - 1 ), call_user_func( $pack['range'], $year ) );
}

/**
 * Today in the shop's time zone.
 *
 * @return string Y-m-d.
 */
function aceseas_today() {
	return wp_date( 'Y-m-d', null, new DateTimeZone( 'Europe/Warsaw' ) );
}

/**
 * The range of a pack that covers $today, or null.
 *
 * @param array  $pack  Pack.
 * @param string $today Y-m-d.
 * @return array|null array( start, end )
 */
function aceseas_range_for( $pack, $today ) {
	$year = (int) substr( $today, 0, 4 );
	foreach ( aceseas_ranges( $pack, $year ) as $r ) {
		if ( $today >= $r[0] && $today <= $r[1] ) {
			return $r;
		}
	}
	return null;
}

/**
 * The pack that is on right now.
 *
 * @param string|null $today Y-m-d (tests).
 * @return array|null Pack plus 'range' key replaced by 'active_range'.
 */
function aceseas_active( $today = null ) {
	$s = aceseas_settings();
	if ( 'off' === $s['mode'] ) {
		return null;
	}
	$today = $today ? $today : aceseas_today();

	if ( 'manual' === $s['mode'] ) {
		$pack = aceseas_pack( $s['manual'] );
		if ( ! $pack ) {
			return null;
		}
		$pack['active_range'] = aceseas_range_for( $pack, $today );
		return $pack;
	}

	foreach ( array_keys( aceseas_presets() ) as $id ) {
		$pack = aceseas_pack( $id );
		if ( ! $pack || ! $pack['enabled'] ) {
			continue;
		}
		$r = aceseas_range_for( $pack, $today );
		if ( $r ) {
			$pack['active_range'] = $r;
			return $pack;
		}
	}
	return null;
}
