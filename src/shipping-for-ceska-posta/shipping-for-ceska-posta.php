<?php
/**
 * Plugin Name: Odbavení balíků pro Českou Poštu
 * Plugin URI: https://github.com/gtom84/balikovna
 * Description: WooCommerce integration with Česká Pošta B2B API - submit parcels, track shipments, print shipping labels, and select pick-up points.
 * Version: 1.1.0
 * Author: gtom
 * Text Domain: shipping-for-ceska-posta
 * Domain Path: /languages
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * WC requires at least: 5.3
 * WC tested up to: 10.8.1
 * Requires Plugins: woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'SFCP_VERSION', '1.1.0' );
define( 'SFCP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SFCP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SFCP_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Check if WooCommerce is active.
 */
function sfcp_check_woocommerce() {
    if ( ! class_exists( 'WooCommerce' ) ) {
        add_action( 'admin_notices', function() {
            echo '<div class="error"><p>' .
                esc_html__( 'Česká Pošta Shipping requires WooCommerce to be installed and active.', 'shipping-for-ceska-posta' ) .
                '</p></div>';
        });
        return false;
    }
    return true;
}

/**
 * Initialize the plugin.
 */
function sfcp_init() {
    if ( ! sfcp_check_woocommerce() ) {
        return;
    }

    // Core Backend files
    require_once SFCP_PLUGIN_DIR . 'includes/class-sfcp-api-client.php';
    require_once SFCP_PLUGIN_DIR . 'includes/class-sfcp-settings.php';
    require_once SFCP_PLUGIN_DIR . 'includes/class-sfcp-order-handler.php';
    require_once SFCP_PLUGIN_DIR . 'includes/class-sfcp-label-printer.php';

    // New Frontend / Shipping Method integration files
    require_once SFCP_PLUGIN_DIR . 'includes/class-sfcp-shipping-method.php';
    require_once SFCP_PLUGIN_DIR . 'includes/class-sfcp-checkout.php';

    SFCP_Settings::instance();
    SFCP_Order_Handler::instance();
    SFCP_Label_Printer::instance();
    SFCP_Checkout::instance(); // Initialize checkout modifications
}
add_action( 'plugins_loaded', 'sfcp_init' );

/**
 * Register the Shipping Method into WooCommerce
 */
add_action( 'woocommerce_shipping_init', function() {
    require_once SFCP_PLUGIN_DIR . 'includes/class-sfcp-shipping-method.php';
} );

add_filter( 'woocommerce_shipping_methods', function( $methods ) {
    $methods['sfcp_balikovna'] = 'SFCP_Shipping_Method';
    return $methods;
} );

/**
 * Activation hook.
 */
function sfcp_activate() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'sfcp_shipments';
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

    add_option( 'sfcp_db_version', SFCP_VERSION );
}
register_activation_hook( __FILE__, 'sfcp_activate' );

/**
 * Add settings link on plugins page.
 */
function sfcp_settings_link( $links ) {
    $settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=sfcp-settings' ) ) . '">' .
        esc_html__( 'Settings', 'shipping-for-ceska-posta' ) . '</a>';
    array_unshift( $links, $settings_link );
    return $links;
}
add_filter( 'plugin_action_links_' . SFCP_PLUGIN_BASENAME, 'sfcp_settings_link' );

/**
 * Declare HPOS compatibility.
 */
add_action( 'before_woocommerce_init', function() {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
});