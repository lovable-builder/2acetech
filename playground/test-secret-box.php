<?php
// Test: API keys (Product Cleaner) and the Google service account (Photo Editor) are sealed in wp_options,
// old plain values are moved on first load, and everything still reads back as before.
// Writes /playground/_secret-box-result.json
global $wpdb;
$out = array();
$ok  = static function ( $name, $condition ) use ( &$out ) {
	$out[ $name ] = (bool) $condition;
};
$plain_in_db = static function ( $needle ) use ( $wpdb ) {
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE %s", '%' . $wpdb->esc_like( $needle ) . '%' ) );
};
$raw_option = static function ( $name ) use ( $wpdb ) {
	wp_cache_delete( $name, 'options' );
	wp_cache_delete( 'alloptions', 'options' );
	return maybe_unserialize( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ) );
};

try {
	// ---- the box itself
	$ok( 'sodium is available in this PHP', ACE_Secret_Box::available() );
	$s = ACE_Secret_Box::seal( 'sk-test-secret-1' );
	$ok( 'sealed value is marked and hides the secret', ACE_Secret_Box::is_sealed( $s ) && false === strpos( $s, 'secret' ) );
	$ok( 'opens back to the secret', 'sk-test-secret-1' === ACE_Secret_Box::open( $s ) );
	$ok( 'two seals of the same value differ (random nonce)', ACE_Secret_Box::seal( 'sk-test-secret-1' ) !== $s );
	$ok( 'sealing a sealed value does nothing', $s === ACE_Secret_Box::seal( $s ) );
	$ok( 'plain (old) values pass through open()', 'old-plain' === ACE_Secret_Box::open( 'old-plain' ) );
	$ok( 'empty stays empty', '' === ACE_Secret_Box::seal( '' ) && '' === ACE_Secret_Box::open( '' ) && '' === ACE_Secret_Box::open( null ) );
	$tampered = substr( $s, 0, -3 ) . ( 'AAA' === substr( $s, -3 ) ? 'BBB' : 'AAA' );
	$ok( 'a damaged value opens to empty, not to garbage', '' === ACE_Secret_Box::open( $tampered ) );
	$ok( 'garbage after the prefix opens to empty', '' === ACE_Secret_Box::open( 'ace1:%%%' ) && '' === ACE_Secret_Box::open( 'ace1:' . base64_encode( 'short' ) ) );
	$a = file_get_contents( WP_PLUGIN_DIR . '/2ace-photo-editor/includes/class-secret-box.php' );
	$b = file_get_contents( WP_PLUGIN_DIR . '/2ace-product-cleaner/includes/class-secret-box.php' );
	$ok( 'both plugins ship the identical file', $a && $a === $b );

	// ---- Product Cleaner: a plain value saved by version 1.7.0 or older
	update_option( 'ace_pc_settings', array( 'provider' => 'deepseek', 'keys' => array( 'deepseek' => 'sk-test-secret-DS', 'anthropic' => 'sk-ant-secret-AN' ), 'model' => 'm1', 'auto' => 1, 'category' => 'Oświetlenie', 'sku_prefix' => '2AC-' ) );
	$ok( 'before: keys are plain in the database', 1 === $plain_in_db( 'secret-DS' ) && 1 === $plain_in_db( 'secret-AN' ) );
	$o = ACE_PC_Settings::get();
	$ok( 'cleaner: reads the same values as before', 'sk-test-secret-DS' === $o['api_key'] && 'sk-ant-secret-AN' === $o['keys']['anthropic'] && 'm1' === $o['model'] && 1 === (int) $o['auto'] && 'Oświetlenie' === $o['category'] && '2AC-' === $o['sku_prefix'] );
	$raw = $raw_option( 'ace_pc_settings' );
	$ok( 'cleaner: moved on first load, both keys sealed', ACE_Secret_Box::is_sealed( $raw['keys']['deepseek'] ) && ACE_Secret_Box::is_sealed( $raw['keys']['anthropic'] ) );
	$ok( 'cleaner: other settings untouched in the database', 'm1' === $raw['model'] && 'deepseek' === $raw['provider'] && ! isset( $raw['api_key'] ) );
	$ok( 'cleaner: no key left in any option', 0 === $plain_in_db( 'secret-' ) );
	$ok( 'cleaner: the move is logged without the key', false !== strpos( implode( "\n", get_option( 'ace_pc_log', array() ) ), 'moved to encrypted' ) && 0 === $plain_in_db( 'secret-DS' ) );
	$before = $raw['keys']['deepseek'];
	ACE_PC_Settings::migrate();
	$ok( 'cleaner: migration is idempotent', $before === $raw_option( 'ace_pc_settings' )['keys']['deepseek'] );

	// The settings form: empty key box keeps the key, a typed key replaces only that provider's key.
	$r = ACE_PC_Settings::sanitize( array( 'provider' => 'anthropic', 'api_key' => '', 'model' => '', 'auto' => '1', 'category' => 'X', 'sku_prefix' => 'Y-' ) );
	$ok( 'form: empty box keeps both keys (sealed)', ACE_Secret_Box::is_sealed( $r['keys']['deepseek'] ) && 'sk-ant-secret-AN' === ACE_Secret_Box::open( $r['keys']['anthropic'] ) );
	$r = ACE_PC_Settings::sanitize( array( 'provider' => 'anthropic', 'api_key' => 'sk-ant-NEW', 'auto' => '1' ) );
	$ok( 'form: typed key replaces that provider only', 'sk-ant-NEW' === ACE_Secret_Box::open( $r['keys']['anthropic'] ) && 'sk-test-secret-DS' === ACE_Secret_Box::open( $r['keys']['deepseek'] ) );
	$ok( 'form: result holds no plain key', false === strpos( serialize( $r ), 'sk-ant-NEW' ) && false === strpos( serialize( $r ), 'secret-DS' ) );
	$r2 = ACE_PC_Settings::sanitize( $r );
	$ok( 'form: second run of the callback (first save) keeps the keys', 'sk-ant-NEW' === ACE_Secret_Box::open( $r2['keys']['anthropic'] ) && 'anthropic' === $r2['provider'] );

	// Through WordPress, with the setting registered as in wp-admin.
	delete_option( 'ace_pc_settings' );
	ACE_PC_Settings::register();
	update_option( 'ace_pc_settings', array( 'provider' => 'deepseek', 'api_key' => 'sk-test-secret-FIRST', 'auto' => 1 ) );
	$ok( 'first ever save through the form keeps the key', 'sk-test-secret-FIRST' === ACE_PC_Settings::get()['api_key'] );
	$ok( 'first ever save: sealed in the database', 0 === $plain_in_db( 'secret-FIRST' ) );
	update_option( 'ace_pc_settings', array( 'provider' => 'anthropic', 'api_key' => 'sk-ant-secret-SECOND', 'auto' => 0 ) );
	$o = ACE_PC_Settings::get();
	$ok( 'a later save through the form adds a key and keeps the other', 'sk-ant-secret-SECOND' === $o['api_key'] && 'sk-test-secret-FIRST' === $o['keys']['deepseek'] && 0 === $plain_in_db( 'secret-' ) );

	// ---- Photo Editor
	$sa = wp_json_encode( array( 'type' => 'service_account', 'project_id' => 'proj-1', 'private_key_id' => 'k1', 'private_key' => "-----BEGIN PRIVATE KEY-----\nTOPSECRETKEYBODY\n-----END PRIVATE KEY-----\n", 'client_email' => 'sa@proj-1.iam.gserviceaccount.com', 'client_id' => '1' ) );
	update_option( 'ace_pe_settings', array( 'sa' => $sa, 'model' => 'gemini-3-pro-image', 'location' => 'europe-west4', 'daily_limit' => 25 ), false );
	$ok( 'editor before: service account is plain in the database', 1 === $plain_in_db( 'TOPSECRETKEYBODY' ) );
	$c = ACE_PE_Google::credentials();
	$ok( 'editor: credentials read as before', is_array( $c ) && 'proj-1' === $c['project_id'] && false !== strpos( $c['private_key'], 'TOPSECRETKEYBODY' ) );
	$st = ACE_PE_Google::settings();
	$ok( 'editor: other settings unchanged', 'europe-west4' === $st['location'] && 25 === (int) $st['daily_limit'] && $sa === $st['sa'] );
	$raw = $raw_option( 'ace_pe_settings' );
	$ok( 'editor: moved on first load, sealed', ACE_Secret_Box::is_sealed( $raw['sa'] ) && 'europe-west4' === $raw['location'] );
	$ok( 'editor: no private key left in any option', 0 === $plain_in_db( 'TOPSECRETKEYBODY' ) && 0 === $plain_in_db( 'BEGIN PRIVATE KEY' ) );
	$sealed_before = $raw['sa'];
	ACE_PE_Google::settings();
	$ok( 'editor: reading again does not re-seal', $sealed_before === $raw_option( 'ace_pe_settings' )['sa'] );
	$st['daily_limit'] = 30;
	ACE_PE_Google::save( $st );
	$raw = $raw_option( 'ace_pe_settings' );
	$ok( 'editor: save() seals and keeps the JSON intact', ACE_Secret_Box::is_sealed( $raw['sa'] ) && $sa === ACE_Secret_Box::open( $raw['sa'] ) && 30 === (int) $raw['daily_limit'] );
	$st['sa'] = '';
	ACE_PE_Google::save( $st );
	$ok( 'editor: removing the connection leaves it empty', '' === $raw_option( 'ace_pe_settings' )['sa'] && null === ACE_PE_Google::credentials() );
} catch ( Throwable $e ) {
	$out['ERROR'] = get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine();
}
file_put_contents( '/playground/_secret-box-result.json', wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
