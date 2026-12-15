<?php
// Shared form rate limit (inc/rate-limit.php): the counter, the limit and the legacy key format.
$out = array();
$ok  = static function ( $name, $condition ) use ( &$out ) {
	$out[ $name ] = (bool) $condition;
};

$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
delete_transient( ace_rate_key( 'newsletter' ) );

$ok( 'key keeps the format used before the helper existed', 'ace_contact_' . md5( '203.0.113.9' ) === ace_rate_key( 'contact' ) );
$ok( 'fresh visitor is not limited', ! ace_rate_exceeded( 'newsletter', 5 ) );
for ( $i = 0; $i < 4; $i++ ) {
	ace_rate_hit( 'newsletter' );
}
$ok( 'four submissions are still allowed', ! ace_rate_exceeded( 'newsletter', 5 ) );
ace_rate_hit( 'newsletter' );
$ok( 'the fifth submission uses up the allowance', ace_rate_exceeded( 'newsletter', 5 ) );
$ok( 'another bucket is counted separately', ! ace_rate_exceeded( 'contact', 5 ) );
$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
$ok( 'another visitor is counted separately', ! ace_rate_exceeded( 'newsletter', 5 ) );
$ok( 'newsletter handler is hooked for visitors', false !== has_action( 'admin_post_nopriv_ace_newsletter', 'ace_handle_newsletter' ) );

delete_transient( 'ace_newsletter_' . md5( '203.0.113.9' ) );
file_put_contents( '/playground/_ratelimit-result.json', wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
