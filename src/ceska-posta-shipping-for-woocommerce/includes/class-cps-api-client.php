<?php
/**
 * Česká Pošta B2B API Client
 *
 * Handles authentication (HMAC-SHA256) and communication with both
 * ZSKService (sendParcels, parcelPrinting, parcelStatus) and
 * ZSKSService (cz/parcels - synchronous with label).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CPS_API_Client {

    private $api_token;
    private $secret_key;
    private $base_url;
    private $base_url_zsks;
    private $id_contract;

    public function __construct() {
        $this->api_token    = get_option( 'cps_api_token', '' );
        $this->secret_key   = get_option( 'cps_secret_key', '' );
        $this->id_contract  = get_option( 'cps_id_contract', '' );

        $environment = get_option( 'cps_environment', 'test' );
        if ( $environment === 'production' ) {
            $this->base_url      = 'https://b2b.postaonline.cz:444/restservices/ZSKService/v1';
            $this->base_url_zsks = 'https://b2b.postaonline.cz:444/restservices/ZSKSService/v1';
        } else {
            $this->base_url      = 'https://b2b-test.postaonline.cz:444/restservices/ZSKService/v1';
            $this->base_url_zsks = 'https://b2b-test.postaonline.cz:444/restservices/ZSKSService/v1';
        }
    }

/**
     * Test the API connection by making a lightweight request.
     * We request the status of a dummy parcel to verify the HMAC-SHA256 authentication.
     * * @return array Array containing 'success' boolean and a 'message' string.
     */
    public function test_connection() {
        // Ping the API with a dummy tracking number
        $response = $this->get_parcel_status_current( 'DR0000000000C' );
        
        // Handle WordPress HTTP API (cURL) errors
        if ( ! $response['success'] && isset( $response['error'] ) ) {
            return array(
                'success' => false,
                // translators: %s: Error message returned from the API.
                'message' => sprintf( __( 'HTTP Request Error: %s', 'ceska-posta-shipping-for-woocommerce' ), $response['error'] )
            );
        }

        if ( isset( $response['code'] ) ) {
            $code = (int) $response['code'];
            
            // 401 Unauthorized or 403 Forbidden means the signature/credentials failed
            if ( $code === 401 || $code === 403 ) {
                return array(
                    'success' => false,
                    'message' => __( 'Authentication failed. Please double-check your API Token and Secret Key.', 'ceska-posta-shipping-for-woocommerce' )
                );
            }
            
            // Any other code (like 200 OK or 400 Bad Request/Not Found for the dummy ID) 
            // means the HMAC signature was accepted by the server.
            $environment = get_option( 'cps_environment', 'test' );
            return array(
                'success' => true,
                'message' => sprintf( 
                    // translators: %s: Success message returned from the API.
                    __( 'Connection successful! Authenticated with the %s environment.', 'ceska-posta-shipping-for-woocommerce' ), 
                    ucfirst( $environment ) 
                )
            );
        }
        
        return array(
            'success' => false,
            'message' => __( 'Unknown connection error occurred.', 'ceska-posta-shipping-for-woocommerce' )
        );
    }
    
    /**
     * Generate HMAC-SHA256 authorization headers.
     */
    private function generate_auth_headers( $body = null ) {
        $timestamp = time();
        $nonce     = wp_generate_uuid4();

        $content_hash = '';
        if ( $body !== null ) {
            $content_hash = hash( 'sha256', $body );
        }

        // Build signature input: "content_hash;timestamp;nonce" or ";timestamp;nonce" if no body
        $signature_input = $content_hash . ';' . $timestamp . ';' . $nonce;
        // Secret key is used as-is (the base64 string itself is the HMAC key)
        $signature       = base64_encode( hash_hmac( 'sha256', $signature_input, $this->secret_key, true ) );

        $headers = array(
            'Api-Token'               => $this->api_token,
            'Authorization'           => 'CP-HMAC-SHA256 nonce="' . $nonce . '", signature="' . $signature . '"',
            'Authorization-Timestamp' => (string) $timestamp,
            'Content-Type'            => 'application/json',
        );

        if ( $body !== null ) {
            $headers['Authorization-Content-SHA256'] = $content_hash;
        }

        return $headers;
    }

    /**
     * Make an API request.
     */
    private function request( $method, $url, $body = null ) {
        $json_body = $body !== null ? wp_json_encode( $body ) : null;
        $headers   = $this->generate_auth_headers( $json_body );

        $args = array(
            'method'    => $method,
            'headers'   => $headers,
            'timeout'   => 30,
            'sslverify' => false, // Česká Pošta B2B servers use certificates not in standard CA bundles
        );

        if ( $json_body !== null ) {
            $args['body'] = $json_body;
        }

        // Debug logging 
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            $logger = wc_get_logger();
            $context = array( 'source' => 'ceska-posta-shipping' );

            $logger->debug( 'CPS API Request: ' . $method . ' ' . $url, $context );
            $logger->debug( 'CPS API Body: ' . ( $json_body ?: '(none)' ), $context );
            $logger->debug( 'CPS API Content-SHA256: ' . ( isset( $headers['Authorization-Content-SHA256'] ) ? $headers['Authorization-Content-SHA256'] : '(none)' ), $context );
        }

        $response = wp_remote_request( $url, $args );

        if ( is_wp_error( $response ) ) {
            return array(
                'success' => false,
                'error'   => $response->get_error_message(),
            );
        }

        $code          = wp_remote_retrieve_response_code( $response );
        $response_body = wp_remote_retrieve_body( $response );
        $decoded = json_decode( $response_body, true );
        if ( json_last_error() !== JSON_ERROR_NONE ) {
            $decoded = null;
        }

        return array(
            'success'  => ( $code >= 200 && $code < 300 ),
            'code'     => $code,
            'data'     => $decoded,
            'raw_body' => $response_body,
        );
    }

    /**
     * Send parcels (async) via ZSKService.
     */
    public function send_parcels( $parcel_header, $parcel_data_list ) {
        $url = $this->base_url . '/sendParcels';
        if ( ! empty( $this->id_contract ) ) {
            $url .= '?idContract=' . urlencode( $this->id_contract );
        }

        $payload = array(
            'parcelHeader'   => $parcel_header,
            'parcelDataList' => $parcel_data_list,
        );

        return $this->request( 'POST', $url, $payload );
    }

    /**
     * Get result of sendParcels processing.
     */
    public function get_send_parcels_result( $transaction_id ) {
        $url = $this->base_url . '/sendParcels/idTransaction/' . urlencode( $transaction_id );
        return $this->request( 'GET', $url );
    }

    /**
     * Send parcel via ZSKSService (synchronous, returns label).
     */
    public function send_parcel_zsks( $parcels_request ) {
        $url = $this->base_url_zsks . '/cz/parcels';
        if ( ! empty( $this->id_contract ) ) {
            $url .= '?idContract=' . urlencode( $this->id_contract );
        }

        return $this->request( 'POST', $url, $parcels_request );
    }

    /**
     * Get parcel status.
     */
    public function get_parcel_status( $parcel_ids ) {
        $url = $this->base_url . '/parcelStatus';

        $payload = array(
            'parcelIds' => (array) $parcel_ids,
            'language'  => 'CZ',
        );

        return $this->request( 'POST', $url, $payload );
    }

    /**
     * Get current parcel status by ID.
     */
    public function get_parcel_status_current( $parcel_id ) {
        $url = $this->base_url . '/parcelStatuses/current/idParcel/' . urlencode( $parcel_id );
        return $this->request( 'GET', $url );
    }

    /**
     * Get parcel data history.
     */
    public function get_parcel_history( $parcel_id ) {
        $url = $this->base_url . '/parcelDataHistory/parcelID/' . urlencode( $parcel_id );
        return $this->request( 'GET', $url );
    }

    /**
     * Get printing data (label PDF) for parcels.
     */
    public function get_parcel_printing( $customer_id, $parcel_codes, $id_form = 101 ) {
        $url = $this->base_url . '/parcelPrinting';
        if ( ! empty( $this->id_contract ) ) {
            $url .= '?idContract=' . urlencode( $this->id_contract );
        }

        $payload = array(
            'printingHeader' => array(
                'customerID'      => $customer_id,
                'idForm'          => (int) $id_form,
                'shiftHorizontal' => 0,
                'shiftVertical'   => 0,
            ),
            'printingData' => (array) $parcel_codes,
        );

        return $this->request( 'POST', $url, $payload );
    }

    /**
     * Submit parcel via parcelService endpoint (sync with optional label).
     */
    public function send_parcel_service( $parcel_service_request ) {
        $url = $this->base_url . '/parcelService';
        if ( ! empty( $this->id_contract ) ) {
            $url .= '?idContract=' . urlencode( $this->id_contract );
        }

        return $this->request( 'POST', $url, $parcel_service_request );
    }

    /**
     * Check if the API client is configured.
     */
    public function is_configured() {
        return ! empty( $this->api_token ) && ! empty( $this->secret_key );
    }
}
