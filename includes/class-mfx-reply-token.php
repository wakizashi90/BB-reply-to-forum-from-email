<?php
defined( 'ABSPATH' ) || exit;


class MFX_Reply_Token {

    public function generate( $topic_id, $user_id ) {
        $secret_key = $this->get_secret_key();
        $timestamp  = time();
        $data       = $topic_id . '|' . $user_id . '|' . $timestamp;
        // Use truncated signature (first 16 chars) to keep token within email local part limit
        $signature  = substr( hash_hmac( 'sha256', $data, $secret_key ), 0, 16 );
        $token      = base64_encode( $data . '|' . $signature );

        // Make URL-safe
        return $this->make_url_safe( $token );
    }

    public function decode( $token ) {
        $secret_key = $this->get_secret_key();

        // Reverse URL-safe encoding
        $token   = $this->reverse_url_safe( $token );
        $decoded = base64_decode( $token );

        if ( ! $decoded ) {
            return false;
        }

        $parts = explode( '|', $decoded );

        if ( count( $parts ) !== 4 ) {
            return false;
        }

        list( $topic_id, $user_id, $timestamp, $signature ) = $parts;

        // Verify signature (truncated to first 16 chars)
        $data              = $topic_id . '|' . $user_id . '|' . $timestamp;
        $expected_signature = substr( hash_hmac( 'sha256', $data, $secret_key ), 0, 16 );

        if ( ! hash_equals( $expected_signature, $signature ) ) {
            return false;
        }

        // Check token expiry
        $expiry_days = (int) mfx_reply_get_option( 'mfx_reply_token_expiry_days', 30 );
        $max_age     = $expiry_days * DAY_IN_SECONDS;

        if ( time() - intval( $timestamp ) > $max_age ) {
            return false;
        }

        return array(
            'topic_id'  => intval( $topic_id ),
            'user_id'   => intval( $user_id ),
            'timestamp' => intval( $timestamp ),
        );
    }

    /**
     * Validate a token without returning data
     *
     * @param string $token The token to validate.
     * @return bool True if valid, false otherwise.
     */
    public function validate( $token ) {
        return $this->decode( $token ) !== false;
    }

    /**
     * Get the secret key for token signing
     *
     * @return string The secret key.
     */
    private function get_secret_key() {
        $key = mfx_reply_get_option( 'mfx_reply_secret_key', '' );

        // Fallback to AUTH_KEY if no custom key is set
        if ( empty( $key ) ) {
            $key = defined( 'AUTH_KEY' ) ? AUTH_KEY : 'mfx-default-secret-key';
        }

        return $key;
    }

    /**
     * Make a base64 string URL-safe
     *
     * @param string $string The base64 string.
     * @return string URL-safe string.
     */
    private function make_url_safe( $string ) {
        return strtr( $string, '+/=', '-_.' );
    }

    /**
     * Reverse URL-safe encoding
     *
     * @param string $string The URL-safe string.
     * @return string Original base64 string.
     */
    private function reverse_url_safe( $string ) {
        return strtr( $string, '-_.', '+/=' );
    }

    /**
     * Generate a random secret key
     *
     * @param int $length Key length (default: 64).
     * @return string Random key.
     */
    public static function generate_secret_key( $length = 64 ) {
        $characters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()_+-=';
        $key        = '';

        for ( $i = 0; $i < $length; $i++ ) {
            $key .= $characters[ random_int( 0, strlen( $characters ) - 1 ) ];
        }

        return $key;
    }
}
