<?php
/**
 * Abstract Email Provider Class
 *
 * Base class for all email service providers.
 *
 * @package MFX_Reply_By_Email
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class MFX_Reply_Provider
 *
 * Abstract base class that all email providers must extend.
 */
abstract class MFX_Reply_Provider {

	/**
	 * Get the provider slug (unique identifier).
	 *
	 * @return string e.g. 'postmark', 'sendgrid', 'mailgun', 'ses'.
	 */
	abstract public function get_slug();

	/**
	 * Get the provider display name.
	 *
	 * @return string e.g. 'Postmark', 'SendGrid'.
	 */
	abstract public function get_name();

	/**
	 * Parse the inbound webhook request into a normalized email data array.
	 *
	 * @param WP_REST_Request $request The webhook request.
	 * @return array|WP_Error Normalized array with keys:
	 *   'to', 'from', 'from_name', 'subject', 'text_body', 'html_body',
	 *   'stripped_reply', 'message_id', 'in_reply_to', 'headers'
	 *   Or WP_Error on failure.
	 */
	abstract public function parse_inbound( WP_REST_Request $request );

	/**
	 * Determine if this request is a test/ping webhook.
	 *
	 * @param WP_REST_Request $request    The webhook request.
	 * @param array           $email_data The parsed email data.
	 * @return bool
	 */
	abstract public function is_test_webhook( WP_REST_Request $request, array $email_data );

	/**
	 * Get the Reply-To email address to use in outgoing emails.
	 *
	 * @return string|false Full email address or false if not configured.
	 */
	abstract public function get_reply_to_address();

	/**
	 * Get the list of admin settings fields this provider requires.
	 *
	 * Each element: array( 'id' => string, 'label' => string, 'type' => 'text'|'password',
	 *                       'description' => string, 'placeholder' => string )
	 *
	 * @return array
	 */
	abstract public function get_settings_fields();

	/**
	 * Get the setup instructions HTML for the Help tab.
	 *
	 * @return string HTML content.
	 */
	abstract public function get_help_html();

	/**
	 * Check if the provider is fully configured.
	 *
	 * @return bool
	 */
	abstract public function is_configured();

	/**
	 * Verify the webhook request signature/authenticity.
	 *
	 * Override in provider subclass to implement signature verification.
	 *
	 * @param WP_REST_Request $request The webhook request.
	 * @return true|WP_Error True if valid, WP_Error if invalid.
	 */
	public function verify_webhook( WP_REST_Request $request ) {
		return true;
	}

	/**
	 * Handle provider-specific pre-processing (e.g., SNS subscription confirmation).
	 *
	 * Return a WP_REST_Response to short-circuit normal processing, or null to continue.
	 *
	 * @param WP_REST_Request $request The webhook request.
	 * @return WP_REST_Response|null
	 */
	public function handle_special_requests( WP_REST_Request $request ) {
		return null;
	}

	/**
	 * Get the webhook URL for this provider.
	 *
	 * @return string
	 */
	public function get_webhook_url() {
		return rest_url( 'mfx/v1/inbound/' . $this->get_slug() );
	}

	/**
	 * Parse a specific header from a raw headers string.
	 *
	 * Utility method for providers that receive headers as a raw string.
	 *
	 * @param string $headers_raw The raw headers string.
	 * @param string $header_name The header name to find.
	 * @return string The header value, or empty string if not found.
	 */
	protected static function parse_header_from_raw( $headers_raw, $header_name ) {
		$pattern = '/^' . preg_quote( $header_name, '/' ) . ':\s*(.+?)(?=\r?\n[^\s]|\r?\n$|$)/mis';
		if ( preg_match( $pattern, $headers_raw, $matches ) ) {
			return trim( $matches[1] );
		}
		return '';
	}

	/**
	 * Extract In-Reply-To from headers, with References fallback.
	 *
	 * Utility method for providers that need to parse In-Reply-To from raw headers.
	 *
	 * @param string $headers_raw The raw headers string.
	 * @return string The In-Reply-To value, or empty string.
	 */
	protected static function get_in_reply_to_from_raw_headers( $headers_raw ) {
		$in_reply_to = static::parse_header_from_raw( $headers_raw, 'In-Reply-To' );
		if ( ! empty( $in_reply_to ) ) {
			return $in_reply_to;
		}

		// Fallback to References (last Message-ID)
		$references = static::parse_header_from_raw( $headers_raw, 'References' );
		if ( ! empty( $references ) ) {
			$refs = preg_split( '/\s+/', trim( $references ) );
			if ( ! empty( $refs ) ) {
				return end( $refs );
			}
		}

		return '';
	}
}
