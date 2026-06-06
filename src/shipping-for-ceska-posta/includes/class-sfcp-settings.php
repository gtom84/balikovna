<?php
/**
 * Settings page for Česká Pošta Shipping.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SFCP_Settings {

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
        add_action( 'wp_ajax_sfcp_test_connection', array( $this, 'ajax_sfcp_test_connection' ) );
        add_action(
            'admin_enqueue_scripts',
            array( $this, 'enqueue_admin_assets' )
        );
    }

    public function add_menu_page() {
        add_submenu_page(
            'woocommerce',
            __( 'Česká Pošta Shipping', 'shipping-for-ceska-posta' ),
            __( 'Česká Pošta', 'shipping-for-ceska-posta' ),
            'manage_woocommerce',
            'sfcp-settings',
            array( $this, 'render_settings_page' )
        );
    }

    /**
     * AJAX handler for testing the Česká Pošta API connection.
     */
    public function ajax_sfcp_test_connection() {
        // Verify the nonce to prevent CSRF attacks
        check_ajax_referer( 'sfcp_test_connection', '_wpnonce' );

        // Ensure the user has the right permissions
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( __( 'Unauthorized action.', 'shipping-for-ceska-posta' ) );
        }

        // Initialize the client
        $client = new SFCP_API_Client();

        // Check if the user has actually saved their credentials
        if ( ! $client->is_configured() ) {
            wp_send_json_error( __( 'Please enter and save your API Token and Secret Key before testing.', 'shipping-for-ceska-posta' ) );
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
            'sfcp_api_section',
            __( 'API Configuration', 'shipping-for-ceska-posta' ),
            function() {
                echo '<p>' . esc_html__( 'Enter your Česká Pošta B2B API credentials. These are generated in the POL User application.', 'shipping-for-ceska-posta' ) . '</p>';
            },
            'sfcp-settings'
        );

        $fields = array(
            'sfcp_environment'   => array(
                'label' => __( 'Environment', 'shipping-for-ceska-posta' ),
                'type'  => 'select',
                'options' => array(
                    'test'       => __( 'Test (b2b-test.postaonline.cz)', 'shipping-for-ceska-posta' ),
                    'production' => __( 'Production (b2b.postaonline.cz)', 'shipping-for-ceska-posta' ),
                ),
            ),
            'sfcp_api_token'     => array(
                'label' => __( 'API Token', 'shipping-for-ceska-posta' ),
                'type'  => 'text',
            ),
            'sfcp_secret_key'    => array(
                'label' => __( 'Secret Key (Base64)', 'shipping-for-ceska-posta' ),
                'type'  => 'password',
            ),
            'sfcp_id_contract'   => array(
                'label' => __( 'ID Contract (CČK)', 'shipping-for-ceska-posta' ),
                'type'  => 'text',
            ),
            'sfcp_customer_id'   => array(
                'label' => __( 'Customer ID (Technologické číslo)', 'shipping-for-ceska-posta' ),
                'type'  => 'text',
            ),
            'sfcp_post_code'     => array(
                'label' => __( 'Post Office Code (PSČ podací pošty)', 'shipping-for-ceska-posta' ),
                'type'  => 'text',
            ),
            'sfcp_prefix_parcel' => array(
                'label' => __( 'Default Parcel Type Prefix', 'shipping-for-ceska-posta' ),
                'type'  => 'select',
                'options' => array(
                    'DR' => 'DR - Balík Do ruky',
                    'NB' => 'NB - Balík Na poštu / Do balíkovny',
                ),
            ),
            'sfcp_location_number' => array(
                'label' => __( 'Location Number (Číslo podacího místa)', 'shipping-for-ceska-posta' ),
                'type'  => 'text',
            ),
            'sfcp_id_form'       => array(
                'label' => __( 'Label Format (idForm)', 'shipping-for-ceska-posta' ),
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
            'sfcp_dev_mode'      => array(
                'label' => __( 'Dev Mode (show full API request/response)', 'shipping-for-ceska-posta' ),
                'type'  => 'checkbox',
            ),
        );

        // Sender settings
        add_settings_section(
            'sfcp_sender_section',
            __( 'Sender Information', 'shipping-for-ceska-posta' ),
            function() {
                echo '<p>' . esc_html__( 'Default sender details for shipping labels.', 'shipping-for-ceska-posta' ) . '</p>';
            },
            'sfcp-settings'
        );

        $sender_fields = array(
            'sfcp_sender_name'    => array(
                'label'   => __( 'Company/Sender Name', 'shipping-for-ceska-posta' ),
                'type'    => 'text',
                'section' => 'sfcp_sender_section',
            ),
            'sfcp_sender_street'  => array(
                'label'   => __( 'Street', 'shipping-for-ceska-posta' ),
                'type'    => 'text',
                'section' => 'sfcp_sender_section',
            ),
            'sfcp_sender_house'   => array(
                'label'   => __( 'House Number', 'shipping-for-ceska-posta' ),
                'type'    => 'text',
                'section' => 'sfcp_sender_section',
            ),
            'sfcp_sender_city'    => array(
                'label'   => __( 'City', 'shipping-for-ceska-posta' ),
                'type'    => 'text',
                'section' => 'sfcp_sender_section',
            ),
            'sfcp_sender_zip'     => array(
                'label'   => __( 'ZIP Code', 'shipping-for-ceska-posta' ),
                'type'    => 'text',
                'section' => 'sfcp_sender_section',
            ),
            'sfcp_sender_phone'   => array(
                'label'   => __( 'Phone', 'shipping-for-ceska-posta' ),
                'type'    => 'text',
                'section' => 'sfcp_sender_section',
            ),
            'sfcp_sender_email'   => array(
                'label'   => __( 'Email', 'shipping-for-ceska-posta' ),
                'type'    => 'text',
                'section' => 'sfcp_sender_section',
            ),
        );

        $all_fields = array_merge( $fields, $sender_fields );

        foreach ( $all_fields as $key => $field ) {
            $section = isset( $field['section'] ) ? $field['section'] : 'sfcp_api_section';

            register_setting( 'sfcp_settings_group', $key, array(
                'sanitize_callback' => 'sanitize_text_field',
            ) );

            add_settings_field(
                $key,
                $field['label'],
                array( $this, 'render_field' ),
                'sfcp-settings',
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

    public function enqueue_admin_assets( $hook ) {

    if ( 'woocommerce_page_sfcp-settings' !== $hook ) {
        return;
    }

    wp_enqueue_script(
        'sfcp-admin-settings',
        plugin_dir_url( SFCP_PLUGIN_FILE ) . 'assets/js/admin-settings.js',
        array( 'jquery' ),
        SFCP_VERSION,
        true
    );

    wp_localize_script(
        'sfcp-admin-settings',
        'sfcpAdmin',
        array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'sfcp_test_connection' ),
            'testing'  => __( 'Testing...', 'shipping-for-ceska-posta' ),
        )
    );
    }

    public function render_settings_page() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__( 'Česká Pošta Shipping Settings', 'shipping-for-ceska-posta' ); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields( 'sfcp_settings_group' );
                do_settings_sections( 'sfcp-settings' );
                submit_button();
                ?>
            </form>

            <hr>
            <h2><?php echo esc_html__( 'Test Connection', 'shipping-for-ceska-posta' ); ?></h2>
            <p>
                <button type="button" class="button" id="sfcp-test-connection">
                    <?php echo esc_html__( 'Test API Connection', 'shipping-for-ceska-posta' ); ?>
                </button>
                <span id="sfcp-test-result"></span>
            </p>
        </div>

        <?php
    }
}
