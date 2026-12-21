<?php
/**
 * Plugin Name:       2ACE Seller Hub
 * Description:       Connects this shop to 2ACE fulfilment (2ace.pl) for any number of sellers, each with its own one-time pairing code. Products and stock from 2ACE, publishing of listings 2ACE approved, stock sync, and orders that contain 2ACE products (each seller's part goes to the warehouse, tracking comes back). It never touches products or orders that are not from 2ACE.
 * Version:           0.9.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            2ACE sp. z o.o.
 * License:           GPL-2.0-or-later
 * Text Domain:       2ace-seller-hub
 *
 * @package 2ace-seller-hub
 */

defined( 'ABSPATH' ) || exit;

define( 'ACE_HUB_VERSION', '0.9.1' );
if ( ! defined( 'ACE_HUB_API' ) ) {
	// The Bridge API of 2ACE (contract: docs/bridge/contract.md). Public address, not a secret.
	define( 'ACE_HUB_API', 'https://hvbcmilcjragrcezwzlo.supabase.co/functions/v1/bridge-api/v1' );
}

require_once __DIR__ . '/includes/class-vault.php';
require_once __DIR__ . '/includes/class-client.php';
require_once __DIR__ . '/includes/class-ain.php';
require_once __DIR__ . '/includes/class-events.php';
require_once __DIR__ . '/includes/class-publisher.php';
require_once __DIR__ . '/includes/class-orders.php';
require_once __DIR__ . '/includes/class-returns.php';
require_once __DIR__ . '/includes/class-sync.php';
require_once __DIR__ . '/includes/class-admin.php';

// Watches products that came from a 2ACE listing (deleted, trashed, unpublished, restored, edited) and tells 2ACE. Other products are not touched.
Ace_Hub_Events::hooks();
// Paid shop orders that contain 2ACE products go to the warehouse; orders without them are never touched.
Ace_Hub_Orders::hooks();
// The AIN (2ACE Item Number) on products and order lines in wp-admin; it is never put in the WooCommerce SKU.
Ace_Hub_Ain::hooks();
// Every 5 minutes: messages to 2ACE, order status and tracking, stock, and (if switched on) publishing approved listings.
add_filter( 'cron_schedules', array( 'Ace_Hub_Sync', 'schedules' ) );
add_action( Ace_Hub_Sync::CRON, array( 'Ace_Hub_Sync', 'tick' ) );
// On every request, not only in wp-admin: an update through the host's tools deactivates the plugin, which clears the job,
// and it must come back without anyone opening wp-admin. Cheap: one look at the cron list.
add_action( 'init', array( 'Ace_Hub_Sync', 'ensure_cron' ) );
register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( Ace_Hub_Sync::CRON );
} );

// Only the admin screen is registered. Nothing runs on the storefront.
if ( is_admin() ) {
	( new Ace_Hub_Admin() )->hooks();
}
