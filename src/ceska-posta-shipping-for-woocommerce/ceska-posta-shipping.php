<?php
/**
 * Plugin Name: Česká Pošta Shipping for WooCommerce
 * Plugin URI: https://github.com/gtom84/balikovna
 * Description: WooCommerce integration with Česká Pošta B2B API - submit parcels, track shipments, print shipping labels, and select pick-up points.
 * Version: 1.1.0
 * Author: gtom
 * Text Domain: ceska-posta-shipping-for-woocommerce
 * Domain Path: /languages
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * WC requires at least: 5.3
 * WC tested up to: 10.8.1
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'CPS_VERSION', '1.1.0' );
define( 'CPS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CPS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'CPS_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Check if WooCommerce is active.
 */
function cps_check_woocommerce() {
    if ( ! class_exists( 'WooCommerce' ) ) {
        add_action( 'admin_notices', function() {
            echo '<div class="error"><p>' .
                esc_html__( 'Česká Pošta Shipping requires WooCommerce to be installed and active.', 'ceska-posta-shipping-for-woocommerce' ) .
                '</p></div>';
        });
        return false;
    }
    return true;
}

/**
 * Initialize the plugin.
 */
function cps_init() {
    if ( ! cps_check_woocommerce() ) {
        return;
    }

    // Core Backend files
    require_once CPS_PLUGIN_DIR . 'includes/class-cps-api-client.php';
    require_once CPS_PLUGIN_DIR . 'includes/class-cps-settings.php';
    require_once CPS_PLUGIN_DIR . 'includes/class-cps-order-handler.php';
    require_once CPS_PLUGIN_DIR . 'includes/class-cps-label-printer.php';

    // New Frontend / Shipping Method integration files
    require_once CPS_PLUGIN_DIR . 'includes/class-cps-shipping-method.php';
    require_once CPS_PLUGIN_DIR . 'includes/class-cps-checkout.php';

    CPS_Settings::instance();
    CPS_Order_Handler::instance();
    CPS_Label_Printer::instance();
    CPS_Checkout::instance(); // Initialize checkout modifications
}
add_action( 'plugins_loaded', 'cps_init' );

/**
 * Register the Shipping Method into WooCommerce
 */
add_action( 'woocommerce_shipping_init', function() {
    require_once CPS_PLUGIN_DIR . 'includes/class-cps-shipping-method.php';
} );

add_filter( 'woocommerce_shipping_methods', function( $methods ) {
    $methods['cps_balikovna'] = 'CPS_Shipping_Method';
    return $methods;
} );

/**
 * Activation hook.
 */
function cps_activate() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'cps_shipments';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table_name (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        order_id bigint(20) unsigned NOT NULL,
        parcel_code varchar(13) DEFAULT '',
        transaction_id varchar(100) DEFAULT '',
        prefix_parcel_code varchar(2) DEFAULT 'DR',
        status varchar(50) DEFAULT 'pending',
        label_data longtext DEFAULT NULL,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY order_id (order_id),
        KEY parcel_code (parcel_code)
    ) $charset_collate;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );

    add_option( 'cps_db_version', CPS_VERSION );
}
register_activation_hook( __FILE__, 'cps_activate' );

/**
 * Add settings link on plugins page.
 */
function cps_settings_link( $links ) {
    $settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=cps-settings' ) ) . '">' .
        esc_html__( 'Settings', 'ceska-posta-shipping-for-woocommerce' ) . '</a>';
    array_unshift( $links, $settings_link );
    return $links;
}
add_filter( 'plugin_action_links_' . CPS_PLUGIN_BASENAME, 'cps_settings_link' );

/**
 * Declare HPOS compatibility.
 */
add_action( 'before_woocommerce_init', function() {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
});