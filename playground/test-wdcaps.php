<?php
// Withdrawal declarations hold personal data: only shop managers and administrators may read or edit them.
$out = array();
$ok  = static function ( $name, $condition ) use ( &$out ) {
	$out[ $name ] = (bool) $condition;
};

$pid = wp_insert_post( array( 'post_type' => 'ace_withdrawal', 'post_status' => 'private', 'post_title' => 'Test', 'post_content' => 'Jan Kowalski, jan@example.com' ) );
$ok( 'declaration created', $pid && ! is_wp_error( $pid ) );

$as = static function ( $role ) {
	$uid = wp_insert_user( array( 'user_login' => 'wdcap_' . $role, 'user_pass' => wp_generate_password(), 'user_email' => $role . '@example.invalid', 'role' => $role ) );
	wp_set_current_user( $uid );
	return $uid;
};

foreach ( array( 'administrator' => true, 'shop_manager' => true, 'editor' => false, 'author' => false, 'contributor' => false, 'customer' => false ) as $role => $allowed ) {
	$as( $role );
	$ok( "$role can read: " . ( $allowed ? 'yes' : 'no' ), current_user_can( 'read_post', $pid ) === $allowed );
	$ok( "$role can edit: " . ( $allowed ? 'yes' : 'no' ), current_user_can( 'edit_post', $pid ) === $allowed );
	$ok( "$role can delete: " . ( $allowed ? 'yes' : 'no' ), current_user_can( 'delete_post', $pid ) === $allowed );
	$ok( "$role cannot create by hand", ! current_user_can( get_post_type_object( 'ace_withdrawal' )->cap->create_posts ) );
	// Regression: the withdrawal capabilities once turned manage_woocommerce itself into "edit one post" (do_not_allow),
	// which locked administrators out of WooCommerce Settings, the Seller Hub and every 2ACE admin page.
	$manage = in_array( $role, array( 'administrator', 'shop_manager' ), true );
	$ok( "$role manage_woocommerce is " . ( $manage ? 'allowed' : 'denied' ), current_user_can( 'manage_woocommerce' ) === $manage );
	$ok( "$role manage_woocommerce maps to itself", array( 'manage_woocommerce' ) === map_meta_cap( 'manage_woocommerce', get_current_user_id() ) );
}
wp_set_current_user( 0 );
file_put_contents( '/playground/_wdcaps-result.json', wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
