<?php
/**
 * Plugin Name:       2ACE Seller Hub
 * Description:       Connects this shop to 2ACE fulfilment (2ace.pl) with a one-time pairing code. Pairing, connection check and a read-only list of products and stock from 2ACE, and a button that creates a DRAFT shop listing linked by SKU. It does not change products, orders or the storefront.
 * Version:           0.5.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            2ACE sp. z o.o.
 * License:           GPL-2.0-or-later
 * Text Domain:       2ace-seller-hub
 *
 * @package 2ace-seller-hub
 */

defined( 'ABSPATH' ) || exit;

define( 'ACE_HUB_VERSION', '0.5.0' );
if ( ! defined( 'ACE_HUB_API' ) ) {
	// The Bridge API of 2ACE (contract: docs/bridge/contract.md). Public address, not a secret.
	define( 'ACE_HUB_API', 'https://hvbcmilcjragrcezwzlo.supabase.co/functions/v1/bridge-api/v1' );
}

require_once __DIR__ . '/includes/class-vault.php';
require_once __DIR__ . '/includes/class-client.php';
require_once __DIR__ . '/includes/class-events.php';
require_once __DIR__ . '/includes/class-publisher.php';
require_once __DIR__ . '/includes/class-admin.php';

// Automatic publishing is a WP-Cron job that exists only when the owner switches it on (WooCommerce > 2ACE Fulfilment).
// Watches products that came from a 2ACE listing (deleted, trashed, unpublished, restored) and tells 2ACE. Other products are not touched.
Ace_Hub_Events::hooks();
add_filter( 'cron_schedules', array( 'Ace_Hub_Publisher', 'schedules' ) );
add_action( Ace_Hub_Publisher::CRON, array( 'Ace_Hub_Publisher', 'cron' ) );
register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( Ace_Hub_Publisher::CRON );
} );

// Only the admin screen is registered. Nothing runs on the storefront.
if ( is_admin() ) {
	( new Ace_Hub_Admin() )->hooks();
}
