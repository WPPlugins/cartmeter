<?php
/**
 * Plugin Name:          CartMeter – Shipping Progress Bar for WooCommerce
 * Plugin URI:           https://wordpress.org/plugins/cartmeter/
 * Description:          Shows shoppers how much more to spend for free shipping. The bar fills up as they add products, on every page, the cart, checkout and the mini cart.
 * Version:              1.0.5
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Plugin Nest
 * Author URI:           https://profiles.wordpress.org/pluginnest/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          cartmeter
 * Domain Path:          /languages
 * WC requires at least: 8.5
 * WC tested up to:      11.4
 *
 * @package FreeShippingProgressBar
 */

defined( 'ABSPATH' ) || exit;

define( 'FSPBAR_VERSION', '1.0.5' );
define( 'FSPBAR_FILE', __FILE__ );
define( 'FSPBAR_DIR', plugin_dir_path( __FILE__ ) );
define( 'FSPBAR_URL', plugin_dir_url( __FILE__ ) );

require_once FSPBAR_DIR . 'includes/class-plugin.php';

// Tell WooCommerce we work with its order tables (HPOS) and with the block cart and checkout.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', FSPBAR_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', FSPBAR_FILE, true );
		}
	}
);

add_action( 'plugins_loaded', array( \FreeShippingProgressBar\Plugin::class, 'instance' ) );
