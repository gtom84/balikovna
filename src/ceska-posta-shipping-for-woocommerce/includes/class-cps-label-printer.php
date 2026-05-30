<?php
/**
 * Label Printer - handles label download endpoint.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CPS_Label_Printer {

    private static $instance = null;

    public static function instance() {
        if ( self::$instance === null ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_init', array( $this, 'handle_label_download' ) );
    }

    /**
     * Handle direct label download via URL parameter.
     * URL: admin.php?cps_download_label={order_id}&_wpnonce={nonce}
     */
    public function handle_label_download() {
        if ( ! isset( $_GET['cps_download_label'] ) ) {
            return;
        }

        $order_id = absint( $_GET['cps_download_label'] );

        if ( ! wp_verify_nonce( isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ) : '', 'cps_download_label_' . $order_id ) ) {
            wp_die( esc_html__( 'Security check failed.', 'ceska-posta-shipping-for-woocommerce' ) );
        }

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'ceska-posta-shipping-for-woocommerce' ) );
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'cps_shipments';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $shipment = $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM %i WHERE order_id = %d ORDER BY id DESC LIMIT 1", $table_name, $order_id )
        ); 

        if ( ! $shipment ) {
            wp_die( esc_html__( 'Shipment not found.', 'ceska-posta-shipping-for-woocommerce' ) );
        }

        $pdf_data = '';

        if ( ! empty( $shipment->label_data ) ) {
            // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
            $pdf_data = base64_decode( $shipment->label_data );
        } else {
            // Fetch from API
            $api         = new CPS_API_Client();
            $customer_id = get_option( 'cps_customer_id', '' );
            $id_form     = get_option( 'cps_id_form', 101 );

            $response = $api->get_parcel_printing( $customer_id, array( $shipment->parcel_code ), $id_form );

            if ( $response['success'] && isset( $response['data']['printingDataResult'] ) ) {
                $pdf_base64 = $response['data']['printingDataResult'];

                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->update(
                    $table_name,
                    array( 'label_data' => $pdf_base64 ),
                    array( 'id' => $shipment->id ),
                    array( '%s' ),
                    array( '%d' )
                );

                // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
                $pdf_data = base64_decode( $pdf_base64 );
            }
        }

        if ( empty( $pdf_data ) ) {
            wp_die( esc_html__( 'Label data not available.', 'ceska-posta-shipping-for-woocommerce' ) );
        }

        $filename = 'ceska-posta-label-' . $shipment->parcel_code . '.pdf';

        header( 'Content-Type: application/pdf' );
        header( 'Content-Disposition: inline; filename="' . $filename . '"' );
        header( 'Content-Length: ' . strlen( $pdf_data ) );
        header( 'Cache-Control: private, max-age=0, must-revalidate' );

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $pdf_data;
        exit;
    }
}
