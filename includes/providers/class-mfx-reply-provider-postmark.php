<?php
/**
 * Postmark Provider Class
 *
 * Handles inbound email parsing and configuration for Postmark.
 *
 * @package MFX_Reply_By_Email
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class MFX_Reply_Provider_Postmark
 *
 * Postmark email provider implementation.
 */
class MFX_Reply_Provider_Postmark extends MFX_Reply_Provider {

	/**
	 * Get the provider slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'postmark';
	}

	/**
	 * Get the provider display name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'Postmark';
	}

	/**
	 * Parse the inbound webhook request.
	 *
	 * @param WP_REST_Request $request The webhook request.
	 * @return array|WP_Error Normalized email data or error.
	 */
	public function parse_inbound( WP_REST_Request $request ) {
		$body = $request->get_json_params();

		if ( empty( $body ) ) {
			$raw  = $request->get_body();
			$body = json_decode( $raw, true );
		}

		if ( empty( $body ) ) {
			return new WP_Error( 'empty_body', 'Empty request body', array( 'status' => 400 ) );
		}

		// Extract To address
		$to_address = '';
		if ( ! empty( $body['ToFull'] ) && is_array( $body['ToFull'] ) ) {
			$to_address = $body['ToFull'][0]['Email'] ?? '';
		} elseif ( ! empty( $body['To'] ) ) {
			$to_address = $body['To'];
		} elseif ( ! empty( $body['OriginalRecipient'] ) ) {
			$to_address = $body['OriginalRecipient'];
		}

		// Extract In-Reply-To from Headers array
		$in_reply_to = '';
		if ( ! empty( $body['Headers'] ) && is_array( $body['Headers'] ) ) {
			$in_reply_to = MFX_Reply_Helpers::get_in_reply_to_from_headers( $body['Headers'] );
		}

		return array(
			'to'             => $to_address,
			'from'           => $body['From'] ?? '',
			'from_name'      => $body['FromName'] ?? '',
			'subject'        => $body['Subject'] ?? '',
			'text_body'      => $body['TextBody'] ?? '',
			'html_body'      => $body['HtmlBody'] ?? '',
			'stripped_reply'  => $body['StrippedTextReply'] ?? '',
			'message_id'     => $body['MessageID'] ?? '',
			'in_reply_to'    => $in_reply_to,
			'headers'        => $body['Headers'] ?? array(),
		);
	}

	/**
	 * Determine if this is a Postmark test webhook.
	 *
	 * @param WP_REST_Request $request    The webhook request.
	 * @param array           $email_data The parsed email data.
	 * @return bool
	 */
	public function is_test_webhook( WP_REST_Request $request, array $email_data ) {
		return ( strpos( $email_data['from'], 'postmarkapp.com' ) !== false ||
				 strpos( $email_data['to'], 'SampleHash' ) !== false ||
				 strpos( $email_data['to'], 'mailbox+' ) !== false );
	}

	/**
	 * Get the Reply-To email address.
	 *
	 * @return string|false
	 */
	public function get_reply_to_address() {
		$hash = mfx_reply_get_option( 'mfx_postmark_inbound_hash', '' );
		if ( empty( $hash ) ) {
			return false;
		}
		return $hash . '@inbound.postmarkapp.com';
	}

	/**
	 * Get the admin settings fields.
	 *
	 * @return array
	 */
	public function get_settings_fields() {
		return array(
			array(
				'id'          => 'mfx_postmark_inbound_hash',
				'label'       => __( 'Postmark Inbound Hash', 'mfx-reply-by-email' ),
				'type'        => 'text',
				'description' => __( 'The hash from your Postmark inbound email address (the part before @inbound.postmarkapp.com).', 'mfx-reply-by-email' ),
				'placeholder' => 'abc123xyz789',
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
			<h3><?php esc_html_e( 'Step 1: Create a Postmark Account', 'mfx-reply-by-email' ); ?></h3>
			<p><?php esc_html_e( 'Sign up for a Postmark account at postmarkapp.com if you don\'t have one already.', 'mfx-reply-by-email' ); ?></p>
		</div>
		<div class="mfx-help-card">
			<h3><?php esc_html_e( 'Step 2: Get Your Inbound Hash', 'mfx-reply-by-email' ); ?></h3>
			<ol>
				<li><?php esc_html_e( 'Log into your Postmark account', 'mfx-reply-by-email' ); ?></li>
				<li><?php esc_html_e( 'Go to Servers > Select your server > Inbound tab', 'mfx-reply-by-email' ); ?></li>
				<li><?php esc_html_e( 'Your inbound email address will be shown (e.g., abc123xyz@inbound.postmarkapp.com)', 'mfx-reply-by-email' ); ?></li>
				<li><?php esc_html_e( 'Copy the part before @inbound.postmarkapp.com - that\'s your Inbound Hash', 'mfx-reply-by-email' ); ?></li>
			</ol>
		</div>
		<div class="mfx-help-card">
			<h3><?php esc_html_e( 'Step 3: Configure Postmark Webhook', 'mfx-reply-by-email' ); ?></h3>
			<p><?php esc_html_e( 'In the Postmark Inbound settings, set the Webhook URL to:', 'mfx-reply-by-email' ); ?></p>
			<p><code><?php echo esc_url( $this->get_webhook_url() ); ?></code></p>
		</div>
		<div class="mfx-help-card">
			<h3><?php esc_html_e( 'Step 4: Configure Plugin Settings', 'mfx-reply-by-email' ); ?></h3>
			<ol>
				<li><?php esc_html_e( 'Enter your Postmark Inbound Hash in the settings above', 'mfx-reply-by-email' ); ?></li>
				<li><?php esc_html_e( 'Generate and save a Secret Key', 'mfx-reply-by-email' ); ?></li>
				<li><?php esc_html_e( 'Enable the "Reply by Email" feature', 'mfx-reply-by-email' ); ?></li>
				<li><?php esc_html_e( 'Save your settings', 'mfx-reply-by-email' ); ?></li>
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
		return ! empty( mfx_reply_get_option( 'mfx_postmark_inbound_hash', '' ) );
	}
}
