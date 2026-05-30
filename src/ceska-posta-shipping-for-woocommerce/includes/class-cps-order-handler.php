<?php
/**
 * WooCommerce Order Handler for Česká Pošta Shipping.
 *
 * Adds metabox to order page, handles AJAX actions for submitting,
 * tracking, and managing shipments.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CPS_Order_Handler {

    private static $instance = null;

    public static function instance() {
        if ( self::$instance === null ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Add metabox to order edit page
        add_action( 'add_meta_boxes', array( $this, 'add_order_metabox' ) );

        // AJAX handlers
        add_action( 'wp_ajax_cps_submit_parcel', array( $this, 'ajax_submit_parcel' ) );
        add_action( 'wp_ajax_cps_check_status', array( $this, 'ajax_check_status' ) );
        add_action( 'wp_ajax_cps_print_label', array( $this, 'ajax_print_label' ) );
        add_action( 'wp_ajax_cps_reset_shipment', array( $this, 'ajax_reset_shipment' ) );

        // Enqueue admin scripts
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );

        // Bulk actions (Legacy)
        add_filter( 'bulk_actions-edit-shop_order', array( $this, 'add_bulk_actions' ) );
        add_filter( 'handle_bulk_actions-edit-shop_order', array( $this, 'handle_bulk_actions' ), 10, 3 );

        // Bulk actions (HPOS)
        add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( $this, 'add_bulk_actions' ) );
        add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', array( $this, 'handle_bulk_actions' ), 10, 3 );
    }

    public function enqueue_scripts( $hook ) {
        $screen = get_current_screen();
        if ( ! $screen ) {
            return;
        }

        $is_order_page = in_array( $screen->id, array( 'shop_order', 'woocommerce_page_wc-orders' ), true )
            || ( isset( $screen->post_type ) && $screen->post_type === 'shop_order' );

        if ( ! $is_order_page && $hook !== 'woocommerce_page_cps-settings' ) {
            return;
        }

        wp_enqueue_style(
            'cps-admin-css',
            CPS_PLUGIN_URL . 'admin/css/admin.css',
            array(),
            CPS_VERSION
        );

        wp_enqueue_script(
            'cps-admin-js',
            CPS_PLUGIN_URL . 'admin/js/admin.js',
            array( 'jquery' ),
            CPS_VERSION,
            true
        );

        wp_localize_script( 'cps-admin-js', 'cps_ajax', array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'cps_nonce' ),
            'strings'  => array(
                'submitting'  => __( 'Submitting...', 'ceska-posta-shipping-for-woocommerce' ),
                'checking'    => __( 'Checking...', 'ceska-posta-shipping-for-woocommerce' ),
                'printing'    => __( 'Generating label...', 'ceska-posta-shipping-for-woocommerce' ),
                'success'     => __( 'Success!', 'ceska-posta-shipping-for-woocommerce' ),
                'error'       => __( 'Error', 'ceska-posta-shipping-for-woocommerce' ),
                'confirm'     => __( 'Submit this order to Česká Pošta?', 'ceska-posta-shipping-for-woocommerce' ),
            ),
        ) );
    }

    public function add_order_metabox() {
        $screens = array( 'shop_order', 'woocommerce_page_wc-orders' );
        foreach ( $screens as $screen ) {
            add_meta_box(
                'cps_shipping_metabox',
                __( 'Česká Pošta Shipping', 'ceska-posta-shipping-for-woocommerce' ),
                array( $this, 'render_metabox' ),
                $screen,
                'side',
                'high'
            );
        }
    }

    public function render_metabox( $post_or_order ) {
        if ( $post_or_order instanceof WP_Post ) {
            $order_id = $post_or_order->ID;
        } else {
            $order_id = $post_or_order->get_id();
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            echo '<p>' . esc_html__( 'Order not found.', 'ceska-posta-shipping-for-woocommerce' ) . '</p>';
            return;
        }

        $api = new CPS_API_Client();
        if ( ! $api->is_configured() ) {
            echo '<p style="color:red;">' .
                esc_html__( 'Please configure API credentials in ', 'ceska-posta-shipping-for-woocommerce' ) .
                '<a href="' . esc_url( admin_url( 'admin.php?page=cps-settings' ) ) . '">' .
                esc_html__( 'Settings', 'ceska-posta-shipping-for-woocommerce' ) . '</a></p>';
            return;
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'cps_shipments';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $shipment = $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM %i WHERE order_id = %d ORDER BY id DESC LIMIT 1", $table_name, $order_id )
        ); 

        $prefix = get_option( 'cps_prefix_parcel', 'DR' );
        ?>
        <div class="cps-metabox-content" data-order-id="<?php echo esc_attr( $order_id ); ?>">
            <?php if ( $shipment ) : ?>
                <div class="cps-shipment-info">
                    <p>
                        <strong><?php esc_html_e( 'Parcel Code:', 'ceska-posta-shipping-for-woocommerce' ); ?></strong><br>
                        <code><?php echo esc_html( $shipment->parcel_code ?: __( '(pending)', 'ceska-posta-shipping-for-woocommerce' ) ); ?></code>
                    </p>
                    <p>
                        <strong><?php esc_html_e( 'Status:', 'ceska-posta-shipping-for-woocommerce' ); ?></strong>
                        <span class="cps-status cps-status-<?php echo esc_attr( $shipment->status ); ?>">
                            <?php echo esc_html( ucfirst( $shipment->status ) ); ?>
                        </span>
                    </p>
                    <p>
                        <strong><?php esc_html_e( 'Submitted:', 'ceska-posta-shipping-for-woocommerce' ); ?></strong>
                        <?php echo esc_html( $shipment->created_at ); ?>
                    </p>

                    <div class="cps-actions">
                        <button type="button" class="button cps-check-status" data-order-id="<?php echo esc_attr( $order_id ); ?>">
                            <?php esc_html_e( 'Refresh Status', 'ceska-posta-shipping-for-woocommerce' ); ?>
                        </button>
                        <button type="button" class="button button-primary cps-print-label" data-order-id="<?php echo esc_attr( $order_id ); ?>">
                            <?php esc_html_e( 'Print Label', 'ceska-posta-shipping-for-woocommerce' ); ?>
                        </button>
                        <button type="button" class="button cps-reset-shipment" data-order-id="<?php echo esc_attr( $order_id ); ?>" style="color:#a00;">
                            <?php esc_html_e( 'Reset', 'ceska-posta-shipping-for-woocommerce' ); ?>
                        </button>
                    </div>
                    <div class="cps-status-detail" id="cps-status-detail-<?php echo esc_attr( $order_id ); ?>"></div>
                </div>
            <?php else : ?>
                <div class="cps-submit-form">
                    <p>
                        <label for="cps-prefix-<?php echo esc_attr( $order_id ); ?>">
                            <?php esc_html_e( 'Parcel Type:', 'ceska-posta-shipping-for-woocommerce' ); ?>
                        </label>
                        <select id="cps-prefix-<?php echo esc_attr( $order_id ); ?>" class="cps-prefix-select">
                            <option value="DR" <?php selected( $prefix, 'DR' ); ?>>DR - Balík Do ruky</option>
                            <option value="NB" <?php selected( $prefix, 'NB' ); ?>>NB - Balík Na poštu</option>
                            <option value="BA" <?php selected( $prefix, 'BA' ); ?>>BA - Balík Na adresu</option>
                            <option value="BB" <?php selected( $prefix, 'BB' ); ?>>BB - Balík Do balíkovny</option>
                            <option value="DV" <?php selected( $prefix, 'DV' ); ?>>DV - Cenný balík</option>
                            <option value="RR" <?php selected( $prefix, 'RR' ); ?>>RR - Doporučená zásilka</option>
                        </select>
                    </p>
                    <p>
                        <label for="cps-weight-<?php echo esc_attr( $order_id ); ?>">
                            <?php esc_html_e( 'Weight (kg):', 'ceska-posta-shipping-for-woocommerce' ); ?>
                        </label>
                        <input type="text" id="cps-weight-<?php echo esc_attr( $order_id ); ?>"
                               class="cps-weight-input" value="<?php echo esc_attr( $order->get_meta( '_cps_weight' ) ?: '1' ); ?>"
                               placeholder="1.000" style="width:80px;">
                    </p>
                    <?php if ( $order->get_payment_method() === 'cod' ) : ?>
                    <p>
                        <label for="cps-cod-<?php echo esc_attr( $order_id ); ?>">
                            <?php esc_html_e( 'COD Amount:', 'ceska-posta-shipping-for-woocommerce' ); ?>
                        </label>
                        <input type="text" id="cps-cod-<?php echo esc_attr( $order_id ); ?>"
                               class="cps-cod-input" value="<?php echo esc_attr( $order->get_total() ); ?>"
                               style="width:100px;">
                        <?php echo esc_html( $order->get_currency() ); ?>
                    </p>
                    <?php endif; ?>

                    <button type="button" class="button button-primary cps-submit-parcel" data-order-id="<?php echo esc_attr( $order_id ); ?>">
                        <?php esc_html_e( 'Submit to Česká Pošta', 'ceska-posta-shipping-for-woocommerce' ); ?>
                    </button>
                    <div class="cps-submit-result" id="cps-result-<?php echo esc_attr( $order_id ); ?>"></div>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    public function ajax_submit_parcel() {
        check_ajax_referer( 'cps_nonce', '_wpnonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'ceska-posta-shipping-for-woocommerce' ) );
        }

        $order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
        $prefix   = isset( $_POST['prefix'] ) ? sanitize_text_field( wp_unslash( $_POST['prefix'] ?? '' ) ) : 'DR';
        $weight   = isset( $_POST['weight'] ) ? sanitize_text_field( wp_unslash( $_POST['weight'] ?? '' ) ) : '1';
        $cod      = isset( $_POST['cod'] ) ? floatval( $_POST['cod'] ) : 0;

        if ( ! $order_id ) {
            wp_send_json_error( __( 'Invalid order ID.', 'ceska-posta-shipping-for-woocommerce' ) );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            wp_send_json_error( __( 'Order not found.', 'ceska-posta-shipping-for-woocommerce' ) );
        }

        $api = new CPS_API_Client();
        $parcel_data = $this->build_parcel_data( $order, $prefix, $weight, $cod );
        $response = $api->send_parcel_service( $parcel_data );
        $dev_mode = get_option( 'cps_dev_mode', '' ) === '1';

        if ( ! $response['success'] ) {
            $error_msg = isset( $response['error'] ) ? $response['error'] : '';
            if ( isset( $response['data'] ) && is_array( $response['data'] ) ) {
                foreach ( $response['data'] as $err ) {
                    if ( isset( $err['message'] ) ) {
                        $error_msg .= ' ' . $err['message'];
                    }
                }
            }
            wp_send_json_error( __( 'API Error: ', 'ceska-posta-shipping-for-woocommerce' ) . $error_msg );
        }

        $data = $response['data'];

        if ( isset( $data['responseHeader']['resultHeader']['responseCode'] ) ) {
            $resp_code = (int) $data['responseHeader']['resultHeader']['responseCode'];
            $resp_text = isset( $data['responseHeader']['resultHeader']['responseText'] ) ? $data['responseHeader']['resultHeader']['responseText'] : '';
            if ( $resp_code !== 1 ) {
                wp_send_json_error( __( 'API Error: ', 'ceska-posta-shipping-for-woocommerce' ) . $resp_text . ' (code: ' . $resp_code . ')' );
            }
        }

        $parcel_code = '';
        $label_data  = '';
        $status      = 'submitted';

        if ( isset( $data['responseHeader']['resultParcelData'] ) ) {
            $rpd = $data['responseHeader']['resultParcelData'];
            if ( isset( $rpd[0]['parcelCode'] ) ) {
                $parcel_code = $rpd[0]['parcelCode'];
            } elseif ( isset( $rpd['parcelCode'] ) ) {
                $parcel_code = $rpd['parcelCode'];
            }
        }

        if ( isset( $data['responseHeader']['responsePrintParams']['file'] ) ) {
            $label_data = $data['responseHeader']['responsePrintParams']['file'];
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'cps_shipments';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->insert( $table_name, array(
            'order_id'           => $order_id,
            'parcel_code'        => $parcel_code,
            'prefix_parcel_code' => $prefix,
            'status'             => $status,
            'label_data'         => $label_data,
        ), array( '%d', '%s', '%s', '%s', '%s' ) );

        $order->update_meta_data( '_cps_parcel_code', $parcel_code );
        $order->update_meta_data( '_cps_status', $status );
        $order->save();
        // translators: %s: Success message returned from the API.
        $order->add_order_note( sprintf( __( 'Česká Pošta: Parcel submitted. Code: %s', 'ceska-posta-shipping-for-woocommerce' ), $parcel_code ) );

        wp_send_json_success( array(
            'parcel_code' => $parcel_code,
            'status'      => $status,
            'has_label'   => ! empty( $label_data ),
            // translators: %s: Success message returned from the API.
            'message'     => sprintf( __( 'Parcel submitted successfully. Code: %s', 'ceska-posta-shipping-for-woocommerce' ), $parcel_code ),
        ) );
    }

    private function build_parcel_data( $order, $prefix, $weight, $cod ) {
        $customer_id = get_option( 'cps_customer_id', '' );
        $post_code   = get_option( 'cps_post_code', '' );

        $sender_address = array(
            'companyName'  => get_option( 'cps_sender_name', get_bloginfo( 'name' ) ),
            'street'       => get_option( 'cps_sender_street', '' ),
            'houseNumber'  => get_option( 'cps_sender_house', '' ),
            'city'         => get_option( 'cps_sender_city', '' ),
            'zipCode'      => get_option( 'cps_sender_zip', '' ),
        );

        $sender_contacts = array(
            'mobilNumber'  => get_option( 'cps_sender_phone', '' ),
            'emailAddress' => get_option( 'cps_sender_email', '' ),
        );

        $company = $order->get_shipping_company() ?: $order->get_billing_company();
        $street  = $order->get_shipping_address_1() ?: $order->get_billing_address_1();
        $city    = $order->get_shipping_city() ?: $order->get_billing_city();
        $zip     = $order->get_shipping_postcode() ?: $order->get_billing_postcode();
        $phone   = $order->get_billing_phone() ?: get_option( 'cps_sender_phone', '' );
        $email   = $order->get_billing_email();

        $normalized_zip = preg_replace( '/\s+/', '', (string) $zip );
        $nb_zip_code    = '';
        if ( $prefix === 'NB' && preg_match( '/^B?(\d{5})$/i', $normalized_zip, $matches ) ) {
            $nb_zip_code = $matches[1];
        }

        $house_number = '';
        if ( empty( $nb_zip_code ) && preg_match( '/^(.+?)\s+(\d+[a-zA-Z]?(?:\/\d+[a-zA-Z]?)?)$/', $street, $matches ) ) {
            $street       = $matches[1];
            $house_number = $matches[2];
        }

        if ( ! empty( $nb_zip_code ) ) {
            $street       = '';
            $house_number = '';
        } else {
            $street = mb_substr( $street, 0, 40 );
        }

        $parcel_address = array(
            'recordID'     => (string) $order->get_id(),
            'firstName'    => $order->get_shipping_first_name() ?: $order->get_billing_first_name(),
            'surname'      => $order->get_shipping_last_name() ?: $order->get_billing_last_name(),
            'address'      => array(
                'street'      => $street,
                'houseNumber' => $house_number,
                'city'        => $city,
                'zipCode'     => ! empty( $nb_zip_code ) ? $nb_zip_code : $normalized_zip,
            ),
            'mobilNumber'  => $phone,
            'emailAddress' => $email,
        );

        if ( ! empty( $company ) ) {
            $parcel_address['company'] = $company;
        }

        $parcel_params = array(
            'recordID'         => (string) $order->get_id(),
            'prefixParcelCode' => $prefix,
            'weight'           => $weight,
        );

        $order_total = (float) $order->get_total();
        if ( $order_total > 0 ) {
            $parcel_params['insuredValue'] = $order_total;
        }

        if ( $cod > 0 ) {
            $parcel_params['amount']   = $cod;
            $parcel_params['currency'] = $order->get_currency();
        }

        $location_number = get_option( 'cps_location_number', '' );
        $header_com = array(
            'transmissionDate' => gmdate( 'Y-m-d' ),
            'customerID'       => $customer_id,
            'postCode'         => $post_code,
        );

        if ( ! empty( $location_number ) ) {
            $header_com['locationNumber'] = (int) $location_number;
        }

        $request = array(
            'parcelServiceHeader' => array(
                'parcelServiceHeaderCom' => $header_com,
                'printParams' => array(
                    'idForm'          => (int) get_option( 'cps_id_form', 101 ),
                    'shiftHorizontal' => 0,
                    'shiftVertical'   => 0,
                ),
            ),
            'parcelServiceData' => array(
                'parcelParams'  => $parcel_params,
                'parcelAddress' => $parcel_address,
            ),
        );

        $size_prefixes = array( 'DR', 'BA', 'DV', 'NB' );
        if ( in_array( $prefix, $size_prefixes, true ) ) {
            $w = (float) $weight;
            if ( $w <= 2 ) {
                $size_code = 'S';
            } elseif ( $w <= 5 ) {
                $size_code = 'M';
            } elseif ( $w <= 15 ) {
                $size_code = 'L';
            } else {
                $size_code = 'XL';
            }
            $request['parcelServiceData']['parcelServices'] = array( $size_code );
        }

        if ( empty( $location_number ) ) {
            $request['parcelServiceHeader']['senderAddress']  = $sender_address;
            $request['parcelServiceHeader']['senderContacts'] = $sender_contacts;
        }

        if ( $cod > 0 ) {
            $request['parcelServiceHeader']['codAddress'] = $sender_address;
        }

        return $request;
    }

    public function ajax_check_status() {
        check_ajax_referer( 'cps_nonce', '_wpnonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'ceska-posta-shipping-for-woocommerce' ) );
        }

        $order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
        if ( ! $order_id ) {
            wp_send_json_error( __( 'Invalid order ID.', 'ceska-posta-shipping-for-woocommerce' ) );
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'cps_shipments';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $shipment = $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM %i WHERE order_id = %d ORDER BY id DESC LIMIT 1", $table_name, $order_id )
        );

        if ( ! $shipment || empty( $shipment->parcel_code ) ) {
            wp_send_json_error( __( 'Parcel code not available.', 'ceska-posta-shipping-for-woocommerce' ) );
        }

        $api      = new CPS_API_Client();
        $response = $api->get_parcel_status( array( $shipment->parcel_code ) );

        if ( ! $response['success'] ) {
            $response = $api->get_parcel_status_current( $shipment->parcel_code );
        }

        if ( ! $response['success'] ) {
            wp_send_json_error( __( 'Could not retrieve status.', 'ceska-posta-shipping-for-woocommerce' ) );
        }

        $data = $response['data'];
        $status_text = '';
        $statuses = array();

        if ( isset( $data['detail'] ) ) {
            foreach ( $data['detail'] as $detail ) {
                if ( isset( $detail['parcelStatuses'] ) ) {
                    foreach ( $detail['parcelStatuses'] as $ps ) {
                        $statuses[] = array(
                            'date' => isset( $ps['date'] ) ? $ps['date'] : '',
                            'text' => isset( $ps['text'] ) ? $ps['text'] : '',
                            'name' => isset( $ps['name'] ) ? $ps['name'] : '',
                        );
                    }
                }
            }
        }

        if ( ! empty( $statuses ) ) {
            $latest_status = end( $statuses );
            $status_text   = $latest_status['text'];
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->update(
                $table_name,
                array( 'status' => sanitize_text_field( $status_text ) ),
                array( 'id' => $shipment->id ),
                array( '%s' ),
                array( '%d' )
            );

            $order = wc_get_order( $order_id );
            if ( $order ) {
                $order->update_meta_data( '_cps_status', $status_text );
                $order->save();
            }
        }

        wp_send_json_success( array(
            'parcel_code'    => $shipment->parcel_code,
            'current_status' => $status_text,
            'statuses'       => $statuses,
        ) );
    }

    public function ajax_print_label() {
        check_ajax_referer( 'cps_nonce', '_wpnonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'ceska-posta-shipping-for-woocommerce' ) );
        }

        $order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
        if ( ! $order_id ) {
            wp_send_json_error( __( 'Invalid order ID.', 'ceska-posta-shipping-for-woocommerce' ) );
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'cps_shipments';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $shipment = $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM %i WHERE order_id = %d ORDER BY id DESC LIMIT 1", $table_name, $order_id )
        );

        if ( ! $shipment || empty( $shipment->parcel_code ) ) {
            wp_send_json_error( __( 'Parcel code not available.', 'ceska-posta-shipping-for-woocommerce' ) );
        }

        if ( ! empty( $shipment->label_data ) ) {
            wp_send_json_success( array( 'pdf_base64' => $shipment->label_data ) );
        }

        $api         = new CPS_API_Client();
        $customer_id = get_option( 'cps_customer_id', '' );
        $id_form     = get_option( 'cps_id_form', 101 );

        $response = $api->get_parcel_printing( $customer_id, array( $shipment->parcel_code ), $id_form );

        if ( ! $response['success'] ) {
            wp_send_json_error( __( 'Could not retrieve label.', 'ceska-posta-shipping-for-woocommerce' ) );
        }

        $data = $response['data'];
        $pdf_base64 = isset( $data['printingDataResult'] ) ? $data['printingDataResult'] : '';

        if ( ! empty( $pdf_base64 ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->update(
                $table_name,
                array( 'label_data' => $pdf_base64 ),
                array( 'id' => $shipment->id ),
                array( '%s' ),
                array( '%d' )
            );
        }

        wp_send_json_success( array( 'pdf_base64' => $pdf_base64 ) );
    }

    public function ajax_reset_shipment() {
        check_ajax_referer( 'cps_nonce', '_wpnonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'ceska-posta-shipping-for-woocommerce' ) );
        }

        $order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
        if ( ! $order_id ) {
            wp_send_json_error( __( 'Invalid order ID.', 'ceska-posta-shipping-for-woocommerce' ) );
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'cps_shipments';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->delete( $table_name, array( 'order_id' => $order_id ), array( '%d' ) );

        $order = wc_get_order( $order_id );
        if ( $order ) {
            $order->delete_meta_data( '_cps_parcel_code' );
            $order->delete_meta_data( '_cps_status' );
            $order->save();
            $order->add_order_note( __( 'Česká Pošta: Shipment record reset by admin.', 'ceska-posta-shipping-for-woocommerce' ) );
        }

        wp_send_json_success( __( 'Shipment record deleted.', 'ceska-posta-shipping-for-woocommerce' ) );
    }

    public function add_bulk_actions( $actions ) {
        $actions['cps_submit_parcels'] = __( 'Submit to Česká Pošta', 'ceska-posta-shipping-for-woocommerce' );
        return $actions;
    }

    public function handle_bulk_actions( $redirect_to, $action, $order_ids ) {
        if ( $action !== 'cps_submit_parcels' ) {
            return $redirect_to;
        }

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return $redirect_to;
        }

        $submitted = 0;
        $api       = new CPS_API_Client();
        global $wpdb;
        $table_name = $wpdb->prefix . 'cps_shipments';

        foreach ( $order_ids as $order_id ) {
            $order = wc_get_order( $order_id );
            if ( ! $order ) {
                continue;
            }

            $existing_code = $order->get_meta( '_cps_parcel_code' );
            if ( ! empty( $existing_code ) ) {
                continue;
            }

            $prefix = get_option( 'cps_prefix_parcel', 'DR' );
            $weight = '1';
            $cod    = ( $order->get_payment_method() === 'cod' ) ? $order->get_total() : 0;

            $parcel_data = $this->build_parcel_data( $order, $prefix, $weight, $cod );
            $response    = $api->send_parcel_service( $parcel_data );

            if ( $response['success'] && isset( $response['data'] ) ) {
                $data        = $response['data'];
                $parcel_code = '';
                $label_data  = '';

                if ( isset( $data['responseHeader']['resultParcelData'] ) ) {
                    $rpd = $data['responseHeader']['resultParcelData'];
                    if ( isset( $rpd[0]['parcelCode'] ) ) {
                        $parcel_code = $rpd[0]['parcelCode'];
                    } elseif ( isset( $rpd['parcelCode'] ) ) {
                        $parcel_code = $rpd['parcelCode'];
                    }
                }

                if ( isset( $data['responseHeader']['responsePrintParams']['file'] ) ) {
                    $label_data = $data['responseHeader']['responsePrintParams']['file'];
                }

                if ( ! empty( $parcel_code ) ) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                    $wpdb->insert( $table_name, array(
                        'order_id'           => $order_id,
                        'parcel_code'        => $parcel_code,
                        'prefix_parcel_code' => $prefix,
                        'status'             => 'submitted',
                        'label_data'         => $label_data,
                    ), array( '%d', '%s', '%s', '%s', '%s' ) );

                    $order->update_meta_data( '_cps_parcel_code', $parcel_code );
                    $order->update_meta_data( '_cps_status', 'submitted' );
                    $order->save();
                    // translators: %s: Success message returned from the API.
                    $order->add_order_note( sprintf( __( 'Česká Pošta: Bulk batch shipment submitted. Code: %s', 'ceska-posta-shipping-for-woocommerce' ), $parcel_code ) );
                    $submitted++;
                }
            }
        }

        return add_query_arg( 'cps_bulk_submitted_count', $submitted, $redirect_to );
    }
}