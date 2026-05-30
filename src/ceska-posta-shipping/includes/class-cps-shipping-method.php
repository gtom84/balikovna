<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CPS_Shipping_Method extends WC_Shipping_Method {

    public function __construct( $instance_id = 0 ) {
        $this->id                 = 'cps_balikovna';
        $this->instance_id        = absint( $instance_id );
        $this->method_title       = __( 'Balíkovna Česká pošta', 'ceska-posta-shipping' );
        $this->method_description = __( 'Doručení na pobočku Balíkovny s výběrem na mapě.', 'ceska-posta-shipping' );
        $this->supports           = array( 'shipping-zones', 'instance-settings', 'instance-settings-modal' );
        
        $this->init();
    }

    public function init() {
        $this->init_form_fields();
        $this->init_settings();

        $this->title = $this->get_option( 'title', __( 'Balíkovna (Výdejní místo)', 'ceska-posta-shipping' ) );
        $this->cost  = $this->get_option( 'cost', '69' );

        add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
    }

    public function init_form_fields() {
        $this->form_fields = array(
            'title' => array(
                'title'       => __( 'Název', 'ceska-posta-shipping' ),
                'type'        => 'text',
                'description' => __( 'Zobrazí se zákazníkovi v pokladně.', 'ceska-posta-shipping' ),
                'default'     => __( 'Balíkovna (Výdejní místo)', 'ceska-posta-shipping' ),
                'desc_tip'    => true,
            ),
            'cost' => array(
                'title'       => __( 'Cena', 'ceska-posta-shipping' ),
                'type'        => 'number',
                'description' => __( 'Cena dopravy v Kč bez DPH (či dle nastavení daní)', 'ceska-posta-shipping' ),
                'default'     => '69',
                'custom_attributes' => array(
                    'step' => '0.01',
                    'min'  => '0'
                ),
            ),
        );
    }

    public function calculate_shipping( $package = array() ) {
        $rate = array(
            'id'    => $this->get_rate_id(),
            'label' => $this->title,
            'cost'  => $this->cost,
        );
        $this->add_rate( $rate );
    }
}