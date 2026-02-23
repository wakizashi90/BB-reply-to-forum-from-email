<?php
/**
 * Amazon SES Provider Class
 *
 * Handles inbound email parsing and configuration for Amazon SES via SNS.
 *
 * @package MFX_Reply_By_Email
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class MFX_Reply_Provider_Ses
 *
 * Amazon SES email provider implementation (via SNS notifications).
 */
class MFX_Reply_Provider_Ses extends MFX_Reply_Provider {

	/**
	 * Get the provider slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'ses';
	}

	/**
	 * Get the provider display name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'Amazon SES';
	}

	/**
	 * Handle SNS subscription confirmation.
	 *
	 * @param WP_REST_Request $request The webhook request.
	 * @return WP_REST_Response|null
	 */
	public function handle_special_requests( WP_REST_Request $request ) {
		$body = json_decode( $request->get_body(), true );

		if ( empty( $body['Type'] ) ) {
			return null;
		}

		// Handle SNS Subscription Confirmation
		if ( 'SubscriptionConfirmation' === $body['Type'] ) {
			$subscribe_url = $body['SubscribeURL'] ?? '';
			if ( ! empty( $subscribe_url ) ) {
				wp_remote_get( $subscribe_url, array( 'timeout' => 10 ) );
				return new WP_REST_Response( array(
					'success' => true,
					'message' => 'SNS subscription confirmed',
				), 200 );
			}
			return new WP_REST_Response( array( 'error' => 'Missing SubscribeURL' ), 400 );
		}

		// Handle SNS Unsubscribe Confirmation
		if ( 'UnsubscribeConfirmation' === $body['Type'] ) {
			return new WP_REST_Response( array(
				'success' => true,
				'message' => 'Unsubscribe confirmation received',
			), 200 );
		}

		return null;
	}

	/**
	 * Parse the inbound webhook request.
	 *
	 * SES sends notifications via SNS as JSON with Type = 'Notification'.
	 *
	 * @param WP_REST_Request $request The webhook request.
	 * @return array|WP_Error Normalized email data or error.
	 */
	public function parse_inbound( WP_REST_Request $request ) {
		$body = json_decode( $request->get_body(), true );

		if ( empty( $body ) || ( $body['Type'] ?? '' ) !== 'Notification' ) {
			return new WP_Error( 'invalid_payload', 'Not an SNS notification', array( 'status' => 400 ) );
		}

		$message = json_decode( $body['Message'] ?? '', true );
		if ( empty( $message ) ) {
			return new WP_Error( 'invalid_payload', 'Cannot parse SNS message', array( 'status' => 400 ) );
		}

		$mail    = $message['mail'] ?? array();
		$content = $message['content'] ?? '';
		$headers = $mail['headers'] ?? array();
		$common  = $mail['commonHeaders'] ?? array();

		// Extract In-Reply-To and Message-ID from headers
		$in_reply_to = '';
		$message_id  = '';
		foreach ( $headers as $header ) {
			$name = strtolower( $header['name'] ?? '' );
			if ( 'in-reply-to' === $name ) {
				$in_reply_to = $header['value'] ?? '';
			}
			if ( 'message-id' === $name ) {
				$message_id = $header['value'] ?? '';
			}
		}

		// Fallback to References for In-Reply-To
		if ( empty( $in_reply_to ) ) {
			foreach ( $headers as $header ) {
				if ( strtolower( $header['name'] ?? '' ) === 'references' ) {
					$refs = preg_split( '/\s+/', trim( $header['value'] ?? '' ) );
					$in_reply_to = ! empty( $refs ) ? end( $refs ) : '';
					break;
				}
			}
		}

		// Parse text/html from MIME content if available
		$text_body = '';
		$html_body = '';
		if ( ! empty( $content ) ) {
			$text_body = self::extract_mime_part( $content, 'text/plain' );
			$html_body = self::extract_mime_part( $content, 'text/html' );
		}

		// Extract To address
		$to = '';
		if ( ! empty( $mail['destination'] ) && is_array( $mail['destination'] ) ) {
			$to = $mail['destination'][0];
		}

		// Extract From address
		$from = $mail['source'] ?? '';
		if ( ! empty( $common['from'] ) && is_array( $common['from'] ) ) {
			$from = $common['from'][0];
		}

		$from_name = '';
		if ( preg_match( '/^(.+?)\s*</', $from, $m ) ) {
			$from_name = trim( $m[1], '"' );
		}

		return array(
			'to'             => $to,
			'from'           => $from,
			'from_name'      => $from_name,
			'subject'        => $common['subject'] ?? '',
			'text_body'      => $text_body,
			'html_body'      => $html_body,
			'stripped_reply'  => '', // SES does not provide a stripped reply.
			'message_id'     => $message_id,
			'in_reply_to'    => $in_reply_to,
			'headers'        => $headers,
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
		return false; // Tests handled by handle_special_requests.
	}

	/**
	 * Verify the webhook request.
	 *
	 * Validates that the SNS message comes from a trusted source.
	 *
	 * @param WP_REST_Request $request The webhook request.
	 * @return true|WP_Error
	 */
	public function verify_webhook( WP_REST_Request $request ) {
		$body = json_decode( $request->get_body(), true );
		if ( empty( $body ) ) {
			return new WP_Error( 'invalid_payload', 'Empty body', array( 'status' => 400 ) );
		}

		// Verify TopicArn if configured
		$expected_arn = mfx_reply_get_option( 'mfx_ses_topic_arn', '' );
		if ( ! empty( $expected_arn ) && ( $body['TopicArn'] ?? '' ) !== $expected_arn ) {
			return new WP_Error( 'invalid_topic', 'SNS topic ARN mismatch', array( 'status' => 403 ) );
		}

		// Verify the signing certificate URL is from amazonaws.com
		$signing_cert_url = $body['SigningCertURL'] ?? $body['SigningCertUrl'] ?? '';
		if ( ! empty( $signing_cert_url ) ) {
			$parsed = wp_parse_url( $signing_cert_url );
			if ( empty( $parsed['host'] ) || ! preg_match( '/\.amazonaws\.com$/', $parsed['host'] ) ) {
				return new WP_Error( 'invalid_cert', 'Invalid signing certificate URL', array( 'status' => 403 ) );
			}
		}

		return true;
	}

	/**
	 * Get the Reply-To email address.
	 *
	 * @return string|false
	 */
	public function get_reply_to_address() {
		$address = mfx_reply_get_option( 'mfx_ses_inbound_address', '' );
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
				'id'          => 'mfx_ses_inbound_address',
				'label'       => __( 'Inbound Email Address', 'mfx-reply-by-email' ),
				'type'        => 'text',
				'description' => __( 'The full email address configured to receive replies via SES (e.g., reply@example.com). Configure MX records and SES Receipt Rules.', 'mfx-reply-by-email' ),
				'placeholder' => 'reply@example.com',
			),
			array(
				'id'          => 'mfx_ses_topic_arn',
				'label'       => __( 'SNS Topic ARN', 'mfx-reply-by-email' ),
				'type'        => 'text',
				'description' => __( 'Optional. The Amazon SNS Topic ARN for verifying incoming notifications.', 'mfx-reply-by-email' ),
				'placeholder' => 'arn:aws:sns:us-east-1:123456789012:ses-inbound',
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
			<h3><?php esc_html_e( 'Step 1: Verify Your Domain in SES', 'mfx-reply-by-email' ); ?></h3>
			<p><?php esc_html_e( 'In the AWS Console, go to Amazon SES > Verified Identities and verify your domain. Add the required DNS records (DKIM, MX).', 'mfx-reply-by-email' ); ?></p>
		</div>
		<div class="mfx-help-card">
			<h3><?php esc_html_e( 'Step 2: Configure MX Records', 'mfx-reply-by-email' ); ?></h3>
			<p><?php esc_html_e( 'Add an MX record for your inbound domain pointing to the SES inbound SMTP endpoint for your region (e.g., inbound-smtp.us-east-1.amazonaws.com with priority 10).', 'mfx-reply-by-email' ); ?></p>
		</div>
		<div class="mfx-help-card">
			<h3><?php esc_html_e( 'Step 3: Create a Receipt Rule', 'mfx-reply-by-email' ); ?></h3>
			<ol>
				<li><?php esc_html_e( 'Go to Amazon SES > Email Receiving > Receipt Rules', 'mfx-reply-by-email' ); ?></li>
				<li><?php esc_html_e( 'Create a new rule for your inbound email address', 'mfx-reply-by-email' ); ?></li>
				<li><?php esc_html_e( 'Add an SNS action that publishes to an SNS Topic', 'mfx-reply-by-email' ); ?></li>
				<li><?php esc_html_e( 'Set the encoding to UTF-8 and notification type to "Full headers and content"', 'mfx-reply-by-email' ); ?></li>
			</ol>
		</div>
		<div class="mfx-help-card">
			<h3><?php esc_html_e( 'Step 4: Create an SNS HTTP Subscription', 'mfx-reply-by-email' ); ?></h3>
			<ol>
				<li><?php esc_html_e( 'Go to Amazon SNS > Subscriptions', 'mfx-reply-by-email' ); ?></li>
				<li><?php esc_html_e( 'Create a subscription for the SNS topic from Step 3', 'mfx-reply-by-email' ); ?></li>
				<li><?php esc_html_e( 'Protocol: HTTPS', 'mfx-reply-by-email' ); ?></li>
				<li><?php printf( esc_html__( 'Endpoint: %s', 'mfx-reply-by-email' ), '<code>' . esc_url( $this->get_webhook_url() ) . '</code>' ); ?></li>
				<li><?php esc_html_e( 'The plugin will automatically confirm the subscription', 'mfx-reply-by-email' ); ?></li>
			</ol>
		</div>
		<div class="mfx-help-card">
			<h3><?php esc_html_e( 'Step 5: Configure Plugin Settings', 'mfx-reply-by-email' ); ?></h3>
			<ol>
				<li><?php esc_html_e( 'Enter your inbound email address', 'mfx-reply-by-email' ); ?></li>
				<li><?php esc_html_e( 'Optionally enter the SNS Topic ARN for additional verification', 'mfx-reply-by-email' ); ?></li>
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
		return ! empty( mfx_reply_get_option( 'mfx_ses_inbound_address', '' ) );
	}

	/**
	 * Extract a MIME part from raw MIME content.
	 *
	 * @param string $mime         Raw MIME content.
	 * @param string $content_type The content type to find (e.g., 'text/plain').
	 * @return string Extracted content or empty string.
	 */
	private static function extract_mime_part( $mime, $content_type ) {
		$escaped = preg_quote( $content_type, '/' );
		$pattern = '/Content-Type:\s*' . $escaped . '[^\r\n]*\r?\n(?:[^\r\n]+\r?\n)*\r?\n(.*?)(?=\r?\n--|\Z)/si';

		if ( preg_match( $pattern, $mime, $matches ) ) {
			$content = $matches[1];
			// Check for Content-Transfer-Encoding
			if ( preg_match( '/Content-Transfer-Encoding:\s*quoted-printable/i', $mime ) ) {
				$content = quoted_printable_decode( $content );
			} elseif ( preg_match( '/Content-Transfer-Encoding:\s*base64/i', $mime ) ) {
				$content = base64_decode( $content );
			}
			return $content;
		}

		return '';
	}
}
