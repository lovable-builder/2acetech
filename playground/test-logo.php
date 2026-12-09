<?php
ob_start(); ace_logo(); $h = ob_get_clean();
$out = array(
	'uses_panda' => false !== strpos( $h, 'assets/img/logo-panda.jpg' ),
	'mascot_class' => false !== strpos( $h, 'custom-logo-link--mascot' ),
	'size_attrs' => (bool) preg_match( '/width="540" height="360"/', $h ),
	'html' => $h,
);
file_put_contents( '/playground/_logo-result.json', json_encode( $out, JSON_PRETTY_PRINT ) );
