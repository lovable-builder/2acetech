<?php
// Test: the shipping and return numbers in the published pages and fixed strings agree with the single
// source in code (inc/merchant-data.php). Fails the moment someone changes one and not the other.
// Writes /playground/_policy-facts-result.json
$out  = array();
$ship = ace_merchant_shipping();
$ret  = ace_merchant_returns();
$h    = (int) $ship['handling_max'];
$tmin = (int) $ship['transit_min'];
$tmax = (int) $ship['transit_max'];
$days = (int) $ret['days'];
$read = static function ( $path ) {
	$f = get_template_directory() . '/' . $path;
	return is_readable( $f ) ? (string) file_get_contents( $f ) : '';
};
$has  = static function ( $text, $needle ) {
	return false !== strpos( $text, $needle );
};

$delivery = $read( 'legal/dostawa-i-platnosc.html' );
$out['delivery page: free delivery'] = 0 === (int) $ship['rate'] ? $has( $delivery, '0 zł (bezpłatnie)' ) : null;
$out['delivery page: dispatch up to N working days']     = $has( $delivery, "do {$h} dni roboczych od zawarcia umowy" );
$out['delivery page: transit MIN-MAX working days']      = $has( $delivery, "{$tmin}–{$tmax} dni roboczych od nadania" );
$out['delivery page: total working days']                = $has( $delivery, '<strong>' . ( $h + $tmax ) . ' dni roboczych</strong>' );

$returns = $read( 'legal/zwroty-i-odstapienie.html' );
$out['returns page: N days']                             = $has( $returns, "masz {$days} dni" );
$terms = $read( 'legal/regulamin-sklepu.html' );
$out['terms: withdrawal in N days']                      = $has( $terms, "<strong>{$days} dni</strong> odstąpić" );

$out['trust bar (home.php): dispatch days']              = $has( $read( 'inc/home.php' ), "Dispatch within {$h} working days" ) && $has( $read( 'inc/home.php' ), "Then {$tmin}–{$tmax} working days by courier" );
$out['product page perks: dispatch days']                = $has( $read( 'inc/product.php' ), "Dispatch within {$h} working days" );
$out['withdrawal page: N days']                          = $has( $read( 'template-withdrawal.php' ), "You have {$days} days from receiving" );

// The Polish translations must carry the same numbers.
$po = $read( 'languages/pl_PL.po' );
$out['pl_PL.po: dispatch days']                          = $has( $po, "msgid \"Dispatch within {$h} working days\"" ) && $has( $po, "dni roboczych" );
$out['pl_PL.po: transit days']                           = 1 === preg_match( '/msgid "Then ' . $tmin . '–' . $tmax . ' working days by courier"\nmsgstr "[^"]*' . $tmin . '–' . $tmax . '[^"]*"/u', $po );
$out['pl_PL.po: withdrawal days']                        = 1 === preg_match( '/msgid ""\n"You have ' . $days . ' days from receiving[^\n]*\n[^\n]*\nmsgstr ""\n"Masz ' . $days . ' dni/u', $po );

// The pop-up preset is built from the same numbers.
if ( function_exists( 'acepu_presets' ) ) {
	$p = acepu_presets();
	$out['pop-up preset: transit days'] = $has( $p['shipping']['set']['text'], "{$tmin}–{$tmax} dni roboczych" );
	add_filter( 'ace_merchant_shipping', function ( $s ) { $s['transit_max'] = 9; return $s; } );
	$p = acepu_presets();
	$out['pop-up preset follows the filter'] = $has( $p['shipping']['set']['text'], "{$tmin}–9 dni roboczych" );
} else {
	$out['pop-up preset: transit days'] = 'popups plugin not loaded';
}
file_put_contents( '/playground/_policy-facts-result.json', wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
