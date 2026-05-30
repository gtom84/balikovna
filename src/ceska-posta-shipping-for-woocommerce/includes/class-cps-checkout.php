<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CPS_Checkout {

    private static $instance = null;

    public static function instance() {
        if ( is_null( self::$instance ) ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct() {
        // Render Map widget HTML skeleton below shipping options
        add_action( 'woocommerce_review_order_after_shipping', array( $this, 'render_balikovna_map' ) );

        // FIX #6: Enqueue script via WP asset pipeline instead of raw inline <script>
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_checkout_scripts' ) );

        // Validate checkout selection
        add_action( 'woocommerce_checkout_process', array( $this, 'validate_checkout_fields' ) );

        // Save selection to order metadata (HPOS safe!)
        add_action( 'woocommerce_checkout_create_order', array( $this, 'save_balikovna_meta' ), 10, 2 );

        // Display selected point in WP Admin order details
        add_action( 'woocommerce_admin_order_data_after_shipping_address', array( $this, 'display_point_in_admin' ) );
    }

    public function enqueue_checkout_scripts() {
        if ( ! is_checkout() ) {
            return;
        }

        wp_enqueue_script(
            'cps-balikovna-checkout',
            CPS_PLUGIN_URL . 'assets/js/cps-checkout.js',
            array( 'jquery', 'wc-checkout' ),
            CPS_VERSION,
            true
        );

        wp_localize_script(
            'cps-balikovna-checkout',
            'cpsBalikovna',
            array(
                'pickerOrigin'   => 'https://b2c.cpost.cz',
                'methodId'       => 'cps_balikovna',
                'labelSelected'  => __( 'Vybrané výdejní místo:', 'ceska-posta-shipping-for-woocommerce' ),
                'requiredFields' => array( 'id', 'name', 'address', 'municipality_name', 'zip' ),
            )
        );
    }

    public function render_balikovna_map() {

        wp_nonce_field( 'cps_balikovna_checkout', 'cps_balikovna_nonce' );
        ?>
        <div id="cps_balikovna_container" style="display:none; margin: 20px 0; padding: 15px; border: 2px solid #ddd; background: #fdfdfd; border-radius: 4px;">
            <h3 style="margin-top:0;"><?php esc_html_e( 'Vyberte pobočku Balíkovny', 'ceska-posta-shipping-for-woocommerce' ); ?></h3>
            <iframe id="cps_balikovna_iframe"
                    src="https://b2c.cpost.cz/locations/?type=BALIKOVNY"
                    style="width:100%; height:550px; border:1px solid #ccc; background: #fff;"
                    allow="geolocation">
            </iframe>
            <div id="cps_balikovna_selected" style="margin-top:12px; font-weight:600; color: #111;"></div>
            <input type="hidden" id="cps_balikovna_point_id" name="cps_balikovna_point_id" value="">
        </div>
        <?php
    }

    /**
     * Prevents order submission if Balikovna is the chosen method but no
     * pickup point was selected, or if the nonce is invalid.
     */
    public function validate_checkout_fields() {
        $chosen_methods = WC()->session->get( 'chosen_shipping_methods' );

        if ( empty( $chosen_methods ) || ! is_array( $chosen_methods ) ) {
            return;
        }

        $is_balikovna = false;
        foreach ( $chosen_methods as $method ) {

            if ( strpos( $method, 'cps_balikovna:' ) === 0 ) {
                $is_balikovna = true;
                break;
            }
        }

        if ( ! $is_balikovna ) {
            return;
        }

        $nonce = sanitize_text_field( wp_unslash( $_POST['cps_balikovna_nonce'] ?? '' ) );

        if (
            empty( sanitize_text_field( wp_unslash( $_POST['cps_balikovna_point_id'] ?? '' ) ) ) ||
            empty( $nonce ) ||
            ! wp_verify_nonce( $nonce, 'cps_balikovna_checkout' )
        ) {
            wc_add_notice(
                __( 'Prosím, vyberte si pobočku Balíkovny ze zobrazené mapy.', 'ceska-posta-shipping-for-woocommerce' ),
                'error'
            );
        }
    }

    /**
     * HPOS-safe meta save: works with both legacy postmeta and the HPOS order
     * tables introduced in WooCommerce 7.1.
     */
    public function save_balikovna_meta( $order, $data ) {
        $nonce = sanitize_text_field( wp_unslash( $_POST['cps_balikovna_nonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'cps_balikovna_checkout' ) ) {
            return;
        }
        
        if ( ! empty( $_POST['cps_balikovna_point_id'] ) ) {
            $point_id = sanitize_text_field( wp_unslash( $_POST['cps_balikovna_point_id'] ?? '' ) );
            $order->update_meta_data( '_balikovna_point', $point_id );
        }
    }

    /**
     * Renders the selected pickup point code inside the WP Admin order edit screen.
     */
    public function display_point_in_admin( $order ) {
        $point = $order->get_meta( '_balikovna_point' );
        if ( $point ) {
            echo '<p style="border-top:1px dashed #ccc; padding-top:10px;"><strong>' .
                 esc_html__( 'Kód vybrané Balíkovny:', 'ceska-posta-shipping-for-woocommerce' ) .
                 '</strong> <mark>' . esc_html( $point ) . '</mark></p>';
        }
    }
}