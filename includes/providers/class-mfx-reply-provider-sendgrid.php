<?php
/**
 * SendGrid Provider Class
 *
 * Handles inbound email parsing and configuration for SendGrid Inbound Parse.
 *
 * @package MFX_Reply_By_Email
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class MFX_Reply_Provider_Sendgrid
 *
 * SendGrid Inbound Parse email provider implementation.
 */
class MFX_Reply_Provider_Sendgrid extends MFX_Reply_Provider {

	/**
	 * Get the provider slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'sendgrid';
	}

	/**
	 * Get the provider display name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'SendGrid';
	}

	/**
	 * Parse the inbound webhook request.
	 *
	 * SendGrid Inbound Parse sends multipart/form-data.
	 *
	 * @param WP_REST_Request $request The webhook request.
	 * @return array|WP_Error Normalized email data or error.
	 */
	public function parse_inbound( WP_REST_Request $request ) {
		$params = $request->get_params();

		if ( empty( $params['from'] ) && empty( $params['envelope'] ) ) {
			return new WP_Error( 'empty_body', 'Missing required fields', array( 'status' => 400 ) );
		}

		// Parse In-Reply-To from raw headers string
		$headers_raw = $params['headers'] ?? '';
		$in_reply_to = self::get_in_reply_to_from_raw_headers( $headers_raw );
		$message_id  = self::parse_header_from_raw( $headers_raw, 'Message-ID' );

		// Extract sender name from "Name <email>" format
		$from      = $params['from'] ?? '';
		$from_name = '';
		if ( preg_match( '/^(.+?)\s*</', $from, $m ) ) {
			$from_name = trim( $m[1], '"' );
		}

		return array(
			'to'             => $params['to'] ?? '',
			'from'           => $from,
			'from_name'      => $from_name,
			'subject'        => $params['subject'] ?? '',
			'text_body'      => $params['text'] ?? '',
			'html_body'      => $params['html'] ?? '',
			'stripped_reply'  => '', // SendGrid does not provide a stripped reply
			'message_id'     => $message_id,
			'in_reply_to'    => $in_reply_to,
			'headers'        => $headers_raw,
		);
	}

	/**
	 * Determine if this is a test webhook.
	 *
	 * @param WP_REST_Request $request    The webhook request.
	 * @param array           $email_data The parsed email data.
	 * @return bool
	 */
	public function is_test_webhook( WP_REST_Request $request, array $email_data ) {
		return false; // SendGrid does not send test webhooks.
	}

	/**
	 * Verify the webhook request.
	 *
	 * SendGrid Inbound Parse can optionally use basic auth or OAuth.
	 * We check for the optional webhook verification key if configured.
	 *
	 * @param WP_REST_Request $request The webhook request.
	 * @return true|WP_Error
	 */
	public function verify_webhook( WP_REST_Request $request ) {
		$webhook_key = mfx_reply_get_option( 'mfx_sendgrid_webhook_key', '' );
		if ( empty( $webhook_key ) ) {
			return true; // No key configured, skip verification.
		}

		// Check for basic auth header
		$auth_header = $request->get_header( 'Authorization' );
		if ( ! empty( $auth_header ) ) {
			$expected = 'Basic ' . base64_encode( 'sendgrid:' . $webhook_key );
			if ( hash_equals( $expected, $auth_header ) ) {
				return true;
			}
			return new WP_Error( 'invalid_auth', 'Webhook authentication failed', array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Get the Reply-To email address.
	 *
	 * @return string|false
	 */
	public function get_reply_to_address() {
		$address = mfx_reply_get_option( 'mfx_sendgrid_inbound_address', '' );
		return ! empty( $address ) ? $address : false;
	}

	/**
	 * Get the admin settings fields.
	 *
	 * @return array
	 */
	public function get_settings_fields() {
		return array(
			array(
				'id'          => 'mfx_sendgrid_inbound_address',
				'label'       => __( 'Inbound Email Address', 'mfx-reply-by-email' ),
				'type'        => 'text',
				'description' => __( 'The full inbound parse email address (e.g., reply@parse.example.com). Configure MX records for this domain to point to mx.sendgrid.net.', 'mfx-reply-by-email' ),
				'placeholder' => 'reply@parse.example.com',
			),
			array(
				'id'          => 'mfx_sendgrid_webhook_key',
				'label'       => __( 'Webhook Verification Key', 'mfx-reply-by-email' ),
				'type'        => 'password',
				'description' => __( 'Optional. Used for basic auth verification of incoming webhooks.', 'mfx-reply-by-email' ),
				'placeholder' => '',
			),
		);
	}

	/**
	 * Get setup instructions HTML.
	 *
	 * @return string
	 */
	public function get_help_html() {
		ob_start();
		?>
		<div class="mfx-help-card">
			<h3><?php esc_html_e( 'Step 1: Configure DNS', 'mfx-reply-by-email' ); ?></h3>
			<p><?php esc_html_e( 'Add an MX record for your inbound domain (e.g., parse.example.com) pointing to mx.sendgrid.net with priority 10.', 'mfx-reply-by-email' ); ?></p>
		</div>
		<div class="mfx-help-card">
			<h3><?php esc_html_e( 'Step 2: Set Up Inbound Parse', 'mfx-reply-by-email' ); ?></h3>
			<ol>
				<li><?php esc_html_e( 'Log into your SendGrid account', 'mfx-reply-by-email' ); ?></li>
				<li><?php esc_html_e( 'Go to Settings > Inbound Parse', 'mfx-reply-by-email' ); ?></li>
				<li><?php esc_html_e( 'Click "Add Host & URL"', 'mfx-reply-by-email' ); ?></li>
				<li><?php esc_html_e( 'Enter your subdomain and domain', 'mfx-reply-by-email' ); ?></li>
				<li><?php printf( esc_html__( 'Set the Destination URL to: %s', 'mfx-reply-by-email' ), '<code>' . esc_url( $this->get_webhook_url() ) . '</code>' ); ?></li>
				<li><?php esc_html_e( 'Check "POST the raw, full MIME message" is unchecked', 'mfx-reply-by-email' ); ?></li>
			</ol>
		</div>
		<div class="mfx-help-card">
			<h3><?php esc_html_e( 'Step 3: Configure Plugin Settings', 'mfx-reply-by-email' ); ?></h3>
			<ol>
				<li><?php esc_html_e( 'Enter your full inbound email address (e.g., reply@parse.example.com)', 'mfx-reply-by-email' ); ?></li>
				<li><?php esc_html_e( 'Optionally set a webhook verification key for security', 'mfx-reply-by-email' ); ?></li>
				<li><?php esc_html_e( 'Enable the "Reply by Email" feature and save', 'mfx-reply-by-email' ); ?></li>
			</ol>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Check if provider is configured.
	 *
	 * @return bool
	 */
	public function is_configured() {
		return ! empty( mfx_reply_get_option( 'mfx_sendgrid_inbound_address', '' ) );
	}
}
