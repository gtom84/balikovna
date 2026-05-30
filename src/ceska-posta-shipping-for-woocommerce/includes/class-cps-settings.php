<?php
/**
 * Settings page for Česká Pošta Shipping.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CPS_Settings {

    private static $instance = null;

    public static function instance() {
        if ( self::$instance === null ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'wp_ajax_cps_test_connection', array( $this, 'ajax_cps_test_connection' ) );
    }

    public function add_menu_page() {
        add_submenu_page(
            'woocommerce',
            __( 'Česká Pošta Shipping', 'ceska-posta-shipping-for-woocommerce' ),
            __( 'Česká Pošta', 'ceska-posta-shipping-for-woocommerce' ),
            'manage_woocommerce',
            'cps-settings',
            array( $this, 'render_settings_page' )
        );
    }

    /**
     * AJAX handler for testing the Česká Pošta API connection.
     */
    public function ajax_cps_test_connection() {
        // Verify the nonce to prevent CSRF attacks
        check_ajax_referer( 'cps_test_connection', '_wpnonce' );

        // Ensure the user has the right permissions
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( __( 'Unauthorized action.', 'ceska-posta-shipping-for-woocommerce' ) );
        }

        // Initialize the client
        $client = new CPS_API_Client();

        // Check if the user has actually saved their credentials
        if ( ! $client->is_configured() ) {
            wp_send_json_error( __( 'Please enter and save your API Token and Secret Key before testing.', 'ceska-posta-shipping-for-woocommerce' ) );
        }

        // Attempt the connection test
        $result = $client->test_connection();

        // Return the appropriate JSON response based on the result
        if ( $result['success'] ) {
            wp_send_json_success( $result['message'] );
        } else {
            wp_send_json_error( $result['message'] );
        }
    }

    public function register_settings() {
        // API Settings
        add_settings_section(
            'cps_api_section',
            __( 'API Configuration', 'ceska-posta-shipping-for-woocommerce' ),
            function() {
                echo '<p>' . esc_html__( 'Enter your Česká Pošta B2B API credentials. These are generated in the POL User application.', 'ceska-posta-shipping-for-woocommerce' ) . '</p>';
            },
            'cps-settings'
        );

        $fields = array(
            'cps_environment'   => array(
                'label' => __( 'Environment', 'ceska-posta-shipping-for-woocommerce' ),
                'type'  => 'select',
                'options' => array(
                    'test'       => __( 'Test (b2b-test.postaonline.cz)', 'ceska-posta-shipping-for-woocommerce' ),
                    'production' => __( 'Production (b2b.postaonline.cz)', 'ceska-posta-shipping-for-woocommerce' ),
                ),
            ),
            'cps_api_token'     => array(
                'label' => __( 'API Token', 'ceska-posta-shipping-for-woocommerce' ),
                'type'  => 'text',
            ),
            'cps_secret_key'    => array(
                'label' => __( 'Secret Key (Base64)', 'ceska-posta-shipping-for-woocommerce' ),
                'type'  => 'password',
            ),
            'cps_id_contract'   => array(
                'label' => __( 'ID Contract (CČK)', 'ceska-posta-shipping-for-woocommerce' ),
                'type'  => 'text',
            ),
            'cps_customer_id'   => array(
                'label' => __( 'Customer ID (Technologické číslo)', 'ceska-posta-shipping-for-woocommerce' ),
                'type'  => 'text',
            ),
            'cps_post_code'     => array(
                'label' => __( 'Post Office Code (PSČ podací pošty)', 'ceska-posta-shipping-for-woocommerce' ),
                'type'  => 'text',
            ),
            'cps_prefix_parcel' => array(
                'label' => __( 'Default Parcel Type Prefix', 'ceska-posta-shipping-for-woocommerce' ),
                'type'  => 'select',
                'options' => array(
                    'DR' => 'DR - Balík Do ruky',
                    'NB' => 'NB - Balík Na poštu / Do balíkovny',
                ),
            ),
            'cps_location_number' => array(
                'label' => __( 'Location Number (Číslo podacího místa)', 'ceska-posta-shipping-for-woocommerce' ),
                'type'  => 'text',
            ),
            'cps_id_form'       => array(
                'label' => __( 'Label Format (idForm)', 'ceska-posta-shipping-for-woocommerce' ),
                'type'  => 'select',
                'options' => array(
                    '101' => '101 - Harmonized label (standalone)',
                    '102' => '102 - Harmonized label (standalone, portrait)',
                    '20'  => '20 - Address label 4x A4',
                    '100' => '100 - Harmonized label 4x A4',
                    '103' => '103 - Address label A6 4x',
                    '200' => '200 - Zebra 105x148',
                    '201' => '201 - Zebra 100x150',
                    '202' => '202 - Zebra 100x125',
                ),
            ),
            'cps_dev_mode'      => array(
                'label' => __( 'Dev Mode (show full API request/response)', 'ceska-posta-shipping-for-woocommerce' ),
                'type'  => 'checkbox',
            ),
        );

        // Sender settings
        add_settings_section(
            'cps_sender_section',
            __( 'Sender Information', 'ceska-posta-shipping-for-woocommerce' ),
            function() {
                echo '<p>' . esc_html__( 'Default sender details for shipping labels.', 'ceska-posta-shipping-for-woocommerce' ) . '</p>';
            },
            'cps-settings'
        );

        $sender_fields = array(
            'cps_sender_name'    => array(
                'label'   => __( 'Company/Sender Name', 'ceska-posta-shipping-for-woocommerce' ),
                'type'    => 'text',
                'section' => 'cps_sender_section',
            ),
            'cps_sender_street'  => array(
                'label'   => __( 'Street', 'ceska-posta-shipping-for-woocommerce' ),
                'type'    => 'text',
                'section' => 'cps_sender_section',
            ),
            'cps_sender_house'   => array(
                'label'   => __( 'House Number', 'ceska-posta-shipping-for-woocommerce' ),
                'type'    => 'text',
                'section' => 'cps_sender_section',
            ),
            'cps_sender_city'    => array(
                'label'   => __( 'City', 'ceska-posta-shipping-for-woocommerce' ),
                'type'    => 'text',
                'section' => 'cps_sender_section',
            ),
            'cps_sender_zip'     => array(
                'label'   => __( 'ZIP Code', 'ceska-posta-shipping-for-woocommerce' ),
                'type'    => 'text',
                'section' => 'cps_sender_section',
            ),
            'cps_sender_phone'   => array(
                'label'   => __( 'Phone', 'ceska-posta-shipping-for-woocommerce' ),
                'type'    => 'text',
                'section' => 'cps_sender_section',
            ),
            'cps_sender_email'   => array(
                'label'   => __( 'Email', 'ceska-posta-shipping-for-woocommerce' ),
                'type'    => 'text',
                'section' => 'cps_sender_section',
            ),
        );

        $all_fields = array_merge( $fields, $sender_fields );

        foreach ( $all_fields as $key => $field ) {
            $section = isset( $field['section'] ) ? $field['section'] : 'cps_api_section';

            register_setting( 'cps_settings_group', $key, array(
                'sanitize_callback' => 'sanitize_text_field',
            ) );

            add_settings_field(
                $key,
                $field['label'],
                array( $this, 'render_field' ),
                'cps-settings',
                $section,
                array_merge( $field, array( 'key' => $key ) )
            );
        }
    }

    public function render_field( $args ) {
        $key   = $args['key'];
        $type  = $args['type'];
        $value = get_option( $key, '' );

        switch ( $type ) {
            case 'select':
                echo '<select name="' . esc_attr( $key ) . '" id="' . esc_attr( $key ) . '" class="regular-text">';
                foreach ( $args['options'] as $opt_value => $opt_label ) {
                    echo '<option value="' . esc_attr( $opt_value ) . '" ' . selected( $value, $opt_value, false ) . '>';
                    echo esc_html( $opt_label );
                    echo '</option>';
                }
                echo '</select>';
                break;
            case 'password':
                echo '<input type="password" name="' . esc_attr( $key ) . '" id="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" class="regular-text" autocomplete="off" />';
                break;
            case 'checkbox':
                echo '<input type="checkbox" name="' . esc_attr( $key ) . '" id="' . esc_attr( $key ) . '" value="1" ' . checked( $value, '1', false ) . ' />';
                break;
            default:
                echo '<input type="text" name="' . esc_attr( $key ) . '" id="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" class="regular-text" />';
                break;
        }
    }

    public function render_settings_page() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__( 'Česká Pošta Shipping Settings', 'ceska-posta-shipping-for-woocommerce' ); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields( 'cps_settings_group' );
                do_settings_sections( 'cps-settings' );
                submit_button();
                ?>
            </form>

            <hr>
            <h2><?php echo esc_html__( 'Test Connection', 'ceska-posta-shipping-for-woocommerce' ); ?></h2>
            <p>
                <button type="button" class="button" id="cps-test-connection">
                    <?php echo esc_html__( 'Test API Connection', 'ceska-posta-shipping-for-woocommerce' ); ?>
                </button>
                <span id="cps-test-result"></span>
            </p>
        </div>

        <script>
        jQuery(document).ready(function($) {
            $('#cps-test-connection').on('click', function() {
                var $btn = $(this);
                var $result = $('#cps-test-result');
                $btn.prop('disabled', true);
                $result.text('<?php echo esc_js( __( 'Testing...', 'ceska-posta-shipping-for-woocommerce' ) ); ?>');

                $.post(ajaxurl, {
                    action: 'cps_test_connection',
                    _wpnonce: '<?php echo esc_js( wp_create_nonce( 'cps_test_connection' ) ); ?>'
                }, function(response) {
                    $btn.prop('disabled', false);
                    if (response.success) {
                        $result.html('<span style="color:green">' + response.data + '</span>');
                    } else {
                        $result.html('<span style="color:red">' + response.data + '</span>');
                    }
                });
            });
        });
        </script>
        <?php
    }
}
