<?php
/**
 * Plugin Name:       2ACE Seasons
 * Description:       Give the shop a look for each occasion (Black Friday, Cyber Monday, Christmas, New Year, Valentine's, Easter, 3 May, Mother's and Father's Day, 11 November, Halloween). Switch an occasion on by hand or let it turn on and off by its dates: banner strip with countdown, accent colours, snow / confetti / leaves / hearts, and a costume mascot in the footer. Empties the shop cache itself.
 * Version:           1.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            2ACE sp. z o.o.
 * License:           GPL-2.0-or-later
 * Text Domain:       2ace-seasons
 *
 * @package 2ace-seasons
 */

defined( 'ABSPATH' ) || exit;

define( 'ACEASEAS_VERSION', '1.1.0' );
define( 'ACEASEAS_FILE', __FILE__ );
define( 'ACEASEAS_DIR', plugin_dir_path( __FILE__ ) );
define( 'ACEASEAS_URL', plugin_dir_url( __FILE__ ) );

require_once ACEASEAS_DIR . 'includes/packs.php';
require_once ACEASEAS_DIR . 'includes/class-front.php';
require_once ACEASEAS_DIR . 'includes/class-admin.php';

register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'aceseas_daily' );
		ACEASEAS_Front::purge_cache(); // The shop goes back to its normal look at once.
	}
);

add_action(
	'plugins_loaded',
	function () {
		ACEASEAS_Front::init();
		if ( is_admin() ) {
			ACEASEAS_Admin::init();
		}
	}
);
