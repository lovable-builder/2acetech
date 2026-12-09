<?php
$out = array();
// WordPress asks for a theme mod with a placeholder object as the default (Customizer does this for unsaved settings).
$sentinel = new stdClass();
try {
	$v = get_theme_mod( 'ace_phone', $sentinel );
	$out['placeholder_object_ok'] = true;
	$out['placeholder_returned_untouched'] = ( $v === $sentinel );
} catch ( Throwable $e ) {
	$out['placeholder_object_ok'] = false;
	$out['error'] = $e->getMessage();
}
$out['plain_default_still_applies'] = ( '+48 608 180 946' === get_theme_mod( 'ace_phone' ) );
set_theme_mod( 'ace_phone', '+48 111 222 333' );
$out['own_value_wins'] = ( '+48 111 222 333' === get_theme_mod( 'ace_phone' ) );
remove_theme_mod( 'ace_phone' );
file_put_contents( '/playground/_thememod-result.json', json_encode( $out, JSON_PRETTY_PRINT ) );
