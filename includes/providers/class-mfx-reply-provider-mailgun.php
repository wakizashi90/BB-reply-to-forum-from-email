<?php
defined( 'ABSPATH' ) || exit;


class MFX_Reply_Provider_Mailgun extends MFX_Reply_Provider {

	public function get_slug() {
		return 'mailgun';
	}

	public function get_name() {
		return 'Mailgun';
	}

	public function parse_inbound( WP_REST_Request $request ) {
		$params = $request->get_params();

		if ( empty( $params['sender'] ) && empty( $params['from'] ) ) {
			return new WP_Error( 'empty_body', 'Missing required fields', array( 'status' => 400 ) );
		}

		$in_reply_to = $params['In-Reply-To'] ?? '';

		if ( empty( $in_reply_to ) && ! empty( $params['message-headers'] ) ) {
			$headers_array = json_decode( $params['message-headers'], true );
			if ( is_array( $headers_array ) ) {
				$in_reply_to = self::find_header_in_array( $headers_array, 'In-Reply-To' );
				if ( empty( $in_reply_to ) ) {
					$references = self::find_header_in_array( $headers_array, 'References' );
					if ( ! empty( $references ) ) {
						$refs = preg_split( '/\s+/', trim( $references ) );
						$in_reply_to = ! empty( $refs ) ? end( $refs ) : '';
					}
				}
			}
		}

		$from      = $params['from'] ?? $params['sender'] ?? '';
		$from_name = '';
		if ( preg_match( '/^(.+?)\s*</', $from, $m ) ) {
			$from_name = trim( $m[1], '"' );
		}

		return array(
			'to'             => $params['recipient'] ?? '',
			'from'           => $from,
			'from_name'      => $from_name,
			'subject'        => $params['subject'] ?? '',
			'text_body'      => $params['body-plain'] ?? '',
			'html_body'      => $params['body-html'] ?? '',
			'stripped_reply'  => $params['stripped-text'] ?? '',
			'message_id'     => $params['Message-Id'] ?? '',
			'in_reply_to'    => $in_reply_to,
			'headers'        => $params['message-headers'] ?? '',
		);
	}

	public function is_test_webhook( WP_REST_Request $request, array $email_data ) {
		return false;
	}

	public function verify_webhook( WP_REST_Request $request ) {
		$api_key = mfx_reply_get_option( 'mfx_mailgun_api_key', '' );
		if ( empty( $api_key ) ) {
			return true; 
		}

		$params    = $request->get_params();
		$timestamp = $params['timestamp'] ?? '';
		$token     = $params['token'] ?? '';
		$signature = $params['signature'] ?? '';

		if ( empty( $timestamp ) || empty( $token ) || empty( $signature ) ) {
			return new WP_Error( 'invalid_signature', 'Missing signature fields', array( 'status' => 403 ) );
		}

		$expected = hash_hmac( 'sha256', $timestamp . $token, $api_key );
		if ( ! hash_equals( $expected, $signature ) ) {
			return new WP_Error( 'invalid_signature', 'Webhook signature verification failed', array( 'status' => 403 ) );
		}

		return true;
	}

	public function get_reply_to_address() {
		$address = mfx_reply_get_option( 'mfx_mailgun_inbound_address', '' );
		return ! empty( $address ) ? $address : false;
	}

	public function get_settings_fields() {
		return array(
			array(
				'id'          => 'mfx_mailgun_inbound_address',
				'label'       => __( 'Inbound Email Address', 'mfx-reply-by-email' ),
				'type'        => 'text',
				'description' => __( 'The full inbound email address for receiving replies (e.g., reply@mg.example.com). Configure a Mailgun Route to forward to the webhook URL.', 'mfx-reply-by-email' ),
				'placeholder' => 'reply@mg.example.com',
			),
			array(
				'id'          => 'mfx_mailgun_api_key',
				'label'       => __( 'API Key', 'mfx-reply-by-email' ),
				'type'        => 'password',
				'description' => __( 'Your Mailgun API key, used for webhook signature verification. Found in Mailgun Dashboard > API Security.', 'mfx-reply-by-email' ),
				'placeholder' => '',
			),
		);
	}

	public function get_help_html() {
		ob_start();
		?>
		<div class="mfx-help-card">
			<h3><?php esc_html_e( 'Step 1: Configure Your Domain', 'mfx-reply-by-email' ); ?></h3>
			<p><?php esc_html_e( 'Add and verify a domain in your Mailgun account (e.g., mg.example.com). Set up the required DNS records (MX, TXT).', 'mfx-reply-by-email' ); ?></p>
		</div>
		<div class="mfx-help-card">
			<h3><?php esc_html_e( 'Step 2: Create an Inbound Route', 'mfx-reply-by-email' ); ?></h3>
			<ol>
				<li><?php esc_html_e( 'Log into your Mailgun account', 'mfx-reply-by-email' ); ?></li>
				<li><?php esc_html_e( 'Go to Receiving > Create Route', 'mfx-reply-by-email' ); ?></li>
				<li><?php esc_html_e( 'Expression Type: Match Recipient', 'mfx-reply-by-email' ); ?></li>
				<li><?php esc_html_e( 'Recipient: your inbound email address (e.g., reply@mg.example.com)', 'mfx-reply-by-email' ); ?></li>
				<li><?php printf( esc_html__( 'Action: Forward to %s', 'mfx-reply-by-email' ), '<code>' . esc_url( $this->get_webhook_url() ) . '</code>' ); ?></li>
				<li><?php esc_html_e( 'Also check "Store and notify" if you want backup storage', 'mfx-reply-by-email' ); ?></li>
			</ol>
		</div>
		<div class="mfx-help-card">
			<h3><?php esc_html_e( 'Step 3: Configure Plugin Settings', 'mfx-reply-by-email' ); ?></h3>
			<ol>
				<li><?php esc_html_e( 'Enter your full inbound email address', 'mfx-reply-by-email' ); ?></li>
				<li><?php esc_html_e( 'Enter your Mailgun API key for webhook verification', 'mfx-reply-by-email' ); ?></li>
				<li><?php esc_html_e( 'Enable the "Reply by Email" feature and save', 'mfx-reply-by-email' ); ?></li>
			</ol>
		</div>
		<?php
		return ob_get_clean();
	}

	public function is_configured() {
		return ! empty( mfx_reply_get_option( 'mfx_mailgun_inbound_address', '' ) );
	}

	private static function find_header_in_array( array $headers, $name ) {
		foreach ( $headers as $header ) {
			if ( is_array( $header ) && count( $header ) >= 2 &&
				 strtolower( $header[0] ) === strtolower( $name ) ) {
				return $header[1];
			}
		}
		return '';
	}
}
