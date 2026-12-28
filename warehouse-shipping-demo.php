<?php
/**
 * Plugin Name: Warehouse Shipping Demo
 * Description: Demonstration of WooCommerce shipping for mixed pallet, parcel and long freight orders.
 * Version: 1.0.0
 * Author: Phe Ledwell, WinuSoft Web Development
 * Author URI: https://winusoft.co.uk
 * Requires Plugins: woocommerce
 * Requires PHP: 8.0
 * Text Domain: warehouse-shipping-demo
 */

defined( 'ABSPATH' ) || exit;

// This demo has its own option keys and shipping classes. Use a test store.

define( 'WSD_SHIPPING_FILE', __FILE__ );
define( 'WSD_SHIPPING_PATH', plugin_dir_path( __FILE__ ) );

add_action( 'before_woocommerce_init', static function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, false );
	}
} );

require_once WSD_SHIPPING_PATH . 'includes/class-wsd-working-days.php';

register_activation_hook( __FILE__, array( 'WSD_Working_Days', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WSD_Working_Days', 'deactivate' ) );

add_action( 'plugins_loaded', static function () {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}

	require_once WSD_SHIPPING_PATH . 'includes/class-wsd-shipping-calculator.php';
	require_once WSD_SHIPPING_PATH . 'includes/class-wsd-settings.php';
	require_once WSD_SHIPPING_PATH . 'includes/class-wsd-delivery.php';
	require_once WSD_SHIPPING_PATH . 'includes/class-wsd-shipping-method.php';
	require_once WSD_SHIPPING_PATH . 'includes/class-wsd-plugin.php';

	WSD_Plugin::init();
} );
