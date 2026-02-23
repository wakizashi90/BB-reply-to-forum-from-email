<?php
/**
 * Inbound Email Handler Class
 *
 * Processes incoming emails from provider webhooks.
 *
 * @package MFX_Reply_By_Email
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class MFX_Reply_Inbound
 *
 * Handles incoming email webhooks and creates forum replies.
 */
class MFX_Reply_Inbound {

    /**
     * Token handler instance
     *
     * @var MFX_Reply_Token
     */
    private $token;

    /**
     * Logger instance
     *
     * @var MFX_Reply_Logger
     */
    private $logger;

    /**
     * Constructor
     *
     * @param MFX_Reply_Token  $token  Token handler instance.
     * @param MFX_Reply_Logger $logger Logger instance.
     */
    public function __construct( MFX_Reply_Token $token, MFX_Reply_Logger $logger ) {
        $this->token  = $token;
        $this->logger = $logger;
    }

    /**
     * Register REST API routes
     *
     * Registers per-provider endpoints plus the legacy Postmark endpoint.
     */
    public function register_routes() {
        // Register a route for each provider
        $providers = MFX_Reply_Provider_Registry::get_all_providers();
        foreach ( $providers as $provider ) {
            register_rest_route( 'mfx/v1', '/inbound/' . $provider->get_slug(), array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'handle_inbound' ),
                'permission_callback' => '__return_true', // Validation done via Message-ID lookup + sender verification.
            ) );
        }

        // Legacy endpoint for backward compatibility
        register_rest_route( 'mfx/v1', '/postmark-inbound', array(
            'methods'             => 'POST',
            'callback'            => array( $this, 'handle_inbound_legacy' ),
            'permission_callback' => '__return_true',
        ) );

        // Unfollow endpoint — one-click topic unsubscribe from email
        register_rest_route( 'mfx/v1', '/unfollow', array(
            'methods'             => 'GET',
            'callback'            => array( $this, 'handle_unfollow' ),
            'permission_callback' => '__return_true',
        ) );
    }

    /**
     * Handle legacy Postmark endpoint
     *
     * Forces the Postmark provider for the old /postmark-inbound URL.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response The response.
     */
    public function handle_inbound_legacy( WP_REST_Request $request ) {
        $request->set_param( '_mfx_provider_slug', 'postmark' );
        return $this->handle_inbound( $request );
    }

    /**
     * Handle topic unfollow from email link
     *
     * Verifies the signed token and removes the user's subscription to the topic.
     * Shows a simple HTML confirmation page.
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response|void
     */
    public function handle_unfollow( WP_REST_Request $request ) {
        $token_string = $request->get_param( 'token' );

        if ( empty( $token_string ) ) {
            return $this->render_unfollow_page( false, 'Invalid request. No token provided.' );
        }

        // Decode and verify the token
        $token_data = $this->token->decode( $token_string );

        if ( ! $token_data ) {
            $this->logger->warning( 'Invalid or expired unfollow token' );
            return $this->render_unfollow_page( false, 'This unfollow link has expired or is invalid. Please log in to manage your subscriptions.' );
        }

        $topic_id = $token_data['topic_id'];
        $user_id  = $token_data['user_id'];

        // Verify user exists
        $user = get_userdata( $user_id );
        if ( ! $user ) {
            $this->logger->error( 'Unfollow: User not found', array( 'user_id' => $user_id ) );
            return $this->render_unfollow_page( false, 'User not found.' );
        }

        // Verify topic exists
        $topic = bbp_get_topic( $topic_id );
        if ( empty( $topic ) ) {
            $this->logger->error( 'Unfollow: Topic not found', array( 'topic_id' => $topic_id ) );
            return $this->render_unfollow_page( false, 'Discussion not found.' );
        }

        // Remove the subscription
        $removed = bbp_remove_user_subscription( $user_id, $topic_id );

        if ( $removed ) {
            $this->logger->info( 'User unfollowed topic via email link', array(
                'user_id'  => $user_id,
                'topic_id' => $topic_id,
            ) );
            $topic_title = bbp_get_topic_title( $topic_id );
            return $this->render_unfollow_page( true, 'You have successfully unfollowed "' . esc_html( $topic_title ) . '". You will no longer receive email notifications for this discussion.' );
        }

        // If removal returned false, user might not have been subscribed
        $this->logger->warning( 'Unfollow: Subscription not found or already removed', array(
            'user_id'  => $user_id,
            'topic_id' => $topic_id,
        ) );
        return $this->render_unfollow_page( true, 'You are not currently following this discussion.' );
    }

    /**
     * Render a simple HTML page for the unfollow result
     *
     * @param bool   $success Whether the operation succeeded.
     * @param string $message The message to display.
     */
    private function render_unfollow_page( $success, $message ) {
        $site_name = get_bloginfo( 'name' );
        $site_url  = home_url( '/' );
        $icon      = $success ? '&#10003;' : '&#10007;';
        $color     = $success ? '#46b450' : '#dc3232';

        header( 'Content-Type: text/html; charset=utf-8' );
        echo '<!DOCTYPE html><html><head>';
        echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
        echo '<title>' . esc_html( $site_name ) . ' - Unfollow Discussion</title>';
        echo '<style>body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;display:flex;justify-content:center;align-items:center;min-height:100vh;margin:0;background:#f0f0f1;}';
        echo '.card{background:#fff;border-radius:8px;box-shadow:0 1px 3px rgba(0,0,0,0.13);padding:40px;text-align:center;max-width:450px;margin:20px;}';
        echo '.icon{font-size:48px;color:' . $color . ';margin-bottom:16px;}';
        echo '.message{font-size:16px;color:#3c434a;line-height:1.6;margin-bottom:24px;}';
        echo '.link{color:#2271b1;text-decoration:none;}';
        echo '.link:hover{text-decoration:underline;}</style></head><body>';
        echo '<div class="card">';
        echo '<div class="icon">' . $icon . '</div>';
        echo '<div class="message">' . esc_html( $message ) . '</div>';
        echo '<a class="link" href="' . esc_url( $site_url ) . '">Return to ' . esc_html( $site_name ) . '</a>';
        echo '</div></body></html>';
        exit;
    }

    /**
     * Handle inbound email from any provider
     *
     * @param WP_REST_Request $request The request object.
     * @return WP_REST_Response The response.
     */
    public function handle_inbound( WP_REST_Request $request ) {
        // Check if feature is enabled
        if ( ! mfx_reply_is_enabled() ) {
            $this->logger->warning( 'Inbound email received but feature is disabled' );
            return new WP_REST_Response( array( 'error' => 'Feature disabled' ), 403 );
        }

        // Determine which provider to use
        $provider = $this->resolve_provider( $request );
        if ( ! $provider ) {
            $this->logger->error( 'Could not determine email provider for inbound request' );
            return new WP_REST_Response( array( 'error' => 'Unknown provider' ), 400 );
        }

        // Handle special requests (e.g., SNS subscription confirmation)
        $special_response = $provider->handle_special_requests( $request );
        if ( null !== $special_response ) {
            $this->logger->info( 'Provider handled special request', array( 'provider' => $provider->get_slug() ) );
            return $special_response;
        }

        // Verify webhook signature
        $verified = $provider->verify_webhook( $request );
        if ( is_wp_error( $verified ) ) {
            $this->logger->error( 'Webhook verification failed', array(
                'provider' => $provider->get_slug(),
                'error'    => $verified->get_error_message(),
            ) );
            return new WP_REST_Response( array( 'error' => $verified->get_error_message() ), 403 );
        }

        // Parse inbound email via provider
        $email_data = $provider->parse_inbound( $request );
        if ( is_wp_error( $email_data ) ) {
            $this->logger->error( 'Failed to parse inbound email', array(
                'provider' => $provider->get_slug(),
                'error'    => $email_data->get_error_message(),
            ) );
            $status = 400;
            $error_data = $email_data->get_error_data();
            if ( is_array( $error_data ) && isset( $error_data['status'] ) ) {
                $status = $error_data['status'];
            }
            return new WP_REST_Response( array( 'error' => $email_data->get_error_message() ), $status );
        }

        // Check for test webhook
        if ( $provider->is_test_webhook( $request, $email_data ) ) {
            $this->logger->info( 'Test webhook received', array( 'provider' => $provider->get_slug() ) );
            return new WP_REST_Response( array( 'success' => true, 'message' => 'Test webhook received' ), 200 );
        }

        $this->logger->info( 'Inbound email received', array(
            'provider'    => $provider->get_slug(),
            'to'          => $email_data['to'],
            'from'        => $email_data['from'],
            'subject'     => $email_data['subject'],
            'in_reply_to' => $email_data['in_reply_to'],
        ) );

        // Get sender email for lookup
        $sender_email = MFX_Reply_Helpers::extract_email_address( $email_data['from'] );

        // Look up mapping by In-Reply-To header
        $mapping = $this->lookup_message_mapping( $email_data, $sender_email );

        if ( ! $mapping ) {
            $this->logger->error( 'Could not find message mapping', array(
                'in_reply_to' => $email_data['in_reply_to'],
                'from'        => $email_data['from'],
            ) );
            $this->add_admin_notice( 'Could not find original message - email may have expired or not be a reply to a forum notification', $email_data );
            return new WP_REST_Response( array( 'error' => 'Original message not found' ), 400 );
        }

        $topic_id = $mapping['topic_id'];
        $user_id  = $mapping['user_id'];
        $reply_to = ! empty( $mapping['reply_id'] ) ? intval( $mapping['reply_id'] ) : 0;

        $this->logger->debug( 'Found message mapping', array(
            'topic_id'   => $topic_id,
            'user_id'    => $user_id,
            'reply_to'   => $reply_to,
            'message_id' => $mapping['message_id'],
        ) );

        // Verify user exists
        $user = get_user_by( 'id', $user_id );

        if ( ! $user ) {
            $this->logger->error( 'User not found', array( 'user_id' => $user_id ) );
            $this->add_admin_notice( 'User not found', $email_data );
            return new WP_REST_Response( array( 'error' => 'User not found' ), 404 );
        }

        // Verify sender email matches user (already verified in lookup, but double-check)
        $user_email = strtolower( trim( $user->user_email ) );
        $sender_email_lower = strtolower( trim( $sender_email ) );

        if ( $sender_email_lower !== $user_email ) {
            $this->logger->error( 'Sender email mismatch', array(
                'sender'   => $sender_email_lower,
                'expected' => $user_email,
                'user_id'  => $user_id,
            ) );
            $this->add_admin_notice( 'Sender email does not match user', $email_data );
            return new WP_REST_Response( array( 'error' => 'Sender verification failed' ), 403 );
        }

        // Verify topic exists
        $topic = bbp_get_topic( $topic_id );

        if ( ! $topic ) {
            $this->logger->error( 'Topic not found', array( 'topic_id' => $topic_id ) );
            $this->add_admin_notice( 'Topic not found', $email_data );
            return new WP_REST_Response( array( 'error' => 'Topic not found' ), 404 );
        }

        // Get forum ID
        $forum_id = bbp_get_topic_forum_id( $topic_id );

        // Set current user for permission checks
        wp_set_current_user( $user_id );

        // Check if user can reply
        if ( ! bbp_current_user_can_access_create_reply_form( $forum_id ) ) {
            $this->logger->error( 'User cannot reply to topic', array(
                'user_id'  => $user_id,
                'topic_id' => $topic_id,
                'forum_id' => $forum_id,
            ) );
            $this->add_admin_notice( 'User does not have permission to reply', $email_data );
            return new WP_REST_Response( array( 'error' => 'User cannot reply to this topic' ), 403 );
        }

        // Check if topic is closed
        if ( bbp_is_topic_closed( $topic_id ) ) {
            $this->logger->error( 'Topic is closed', array( 'topic_id' => $topic_id ) );
            $this->add_admin_notice( 'Topic is closed', $email_data );
            return new WP_REST_Response( array( 'error' => 'Topic is closed' ), 403 );
        }

        // Get reply content
        $reply_content = MFX_Reply_Helpers::clean_email_content( $email_data['stripped_reply'] ?: $email_data['text_body'] );

        if ( empty( trim( $reply_content ) ) ) {
            $this->logger->error( 'Empty reply content', array(
                'topic_id' => $topic_id,
                'user_id'  => $user_id,
            ) );
            $this->add_admin_notice( 'Empty reply content', $email_data );
            return new WP_REST_Response( array( 'error' => 'Empty reply content' ), 400 );
        }

        // Create the forum reply (with nested threading if replying to a specific reply)
        $reply_args = array(
            'post_parent'  => $topic_id,
            'post_content' => $reply_content,
            'post_author'  => $user_id,
            'post_status'  => bbp_get_public_status_id(),
        );

        $reply_meta = array(
            'forum_id' => $forum_id,
            'topic_id' => $topic_id,
        );

        if ( ! empty( $reply_to ) ) {
            $reply_meta['reply_to'] = $reply_to;
        }

        $reply_id = bbp_insert_reply( $reply_args, $reply_meta );

        if ( is_wp_error( $reply_id ) ) {
            $this->logger->error( 'Failed to create reply', array(
                'error'    => $reply_id->get_error_message(),
                'topic_id' => $topic_id,
                'user_id'  => $user_id,
            ) );
            $this->add_admin_notice( 'Failed to create reply: ' . $reply_id->get_error_message(), $email_data );
            return new WP_REST_Response( array( 'error' => $reply_id->get_error_message() ), 500 );
        }

        // Mark existing forum notifications as read for this user/topic
        // so BuddyBoss will send new notifications for future replies
        $this->mark_notifications_read( $user_id, $topic_id );

        // Fire bbp_new_reply action so BuddyBoss can:
        // 1. Notify other topic subscribers about this email reply
        // 2. Trigger our subscribe_user_after_reply hook to subscribe the email replier
        // Note: bbp_insert_reply() does NOT fire this action — only the web form handler does
        do_action( 'bbp_new_reply', $reply_id, $topic_id, $forum_id, false, $user_id, false, $reply_to );

        // Success!
        $this->logger->info( 'Reply created successfully via email', array(
            'reply_id' => $reply_id,
            'topic_id' => $topic_id,
            'user_id'  => $user_id,
            'forum_id' => $forum_id,
            'reply_to' => $reply_to,
        ) );

        return new WP_REST_Response( array(
            'success'  => true,
            'reply_id' => $reply_id,
            'topic_id' => $topic_id,
            'user_id'  => $user_id,
        ), 200 );
    }

    /**
     * Resolve which provider should handle this request
     *
     * @param WP_REST_Request $request The request object.
     * @return MFX_Reply_Provider|null The provider or null if not found.
     */
    private function resolve_provider( WP_REST_Request $request ) {
        // Check if provider was explicitly set (legacy endpoint)
        $forced_slug = $request->get_param( '_mfx_provider_slug' );
        if ( ! empty( $forced_slug ) ) {
            return MFX_Reply_Provider_Registry::get_provider( $forced_slug );
        }

        // Detect from route: /mfx/v1/inbound/{provider_slug}
        $route = $request->get_route();
        if ( preg_match( '#/mfx/v1/inbound/([a-z0-9_-]+)#', $route, $matches ) ) {
            return MFX_Reply_Provider_Registry::get_provider( $matches[1] );
        }

        // Fallback to active provider
        return MFX_Reply_Provider_Registry::get_active_provider();
    }

    /**
     * Look up message mapping from In-Reply-To header
     *
     * @param array  $email_data   The email data.
     * @param string $sender_email The sender's email address.
     * @return array|false The mapping data or false if not found.
     */
    private function lookup_message_mapping( $email_data, $sender_email ) {
        // Try In-Reply-To header
        if ( ! empty( $email_data['in_reply_to'] ) ) {
            $mapping = MFX_Reply_Helpers::get_message_mapping( $email_data['in_reply_to'], $sender_email );
            if ( $mapping ) {
                $this->logger->debug( 'Found mapping via In-Reply-To header', array(
                    'in_reply_to' => $email_data['in_reply_to'],
                    'sender'      => $sender_email,
                ) );
                return $mapping;
            }
        }

        $this->logger->debug( 'No mapping found', array(
            'in_reply_to' => $email_data['in_reply_to'],
            'sender'      => $sender_email,
        ) );

        return false;
    }

    /**
     * Add admin notice for failed inbound email
     *
     * @param string $message    Error message.
     * @param array  $email_data Email data for context.
     */
    private function add_admin_notice( $message, $email_data ) {
        $notices = get_option( 'mfx_reply_admin_notices', array() );

        $notices[] = array(
            'message'   => $message,
            'from'      => $email_data['from'] ?? 'Unknown',
            'subject'   => $email_data['subject'] ?? 'No subject',
            'timestamp' => current_time( 'timestamp' ),
        );

        // Keep only last 10 notices
        $notices = array_slice( $notices, -10 );

        update_option( 'mfx_reply_admin_notices', $notices );
    }

    /**
     * Mark forum notifications as read for a user/topic
     *
     * When a user replies via email, they've effectively "read" the topic.
     * Marking notifications read allows BuddyBoss to send new notifications
     * for future replies instead of deduplicating them.
     *
     * @param int $user_id  The user ID.
     * @param int $topic_id The topic ID.
     */
    private function mark_notifications_read( $user_id, $topic_id ) {
        if ( ! function_exists( 'bp_notifications_mark_notifications_by_item_id' ) ) {
            return;
        }

        // Mark bbp-new-forum-reply notifications as read for this topic
        bp_notifications_mark_notifications_by_item_id( $user_id, $topic_id, 'forums', 'bbp_new_reply' );

        // Also try BuddyBoss-specific action names
        bp_notifications_mark_notifications_by_item_id( $user_id, $topic_id, 'forums', 'bb_forums_subscribed_reply' );
        bp_notifications_mark_notifications_by_item_id( $user_id, $topic_id, 'forums', 'bb_forums_subscribed_discussion' );

        $this->logger->debug( 'Marked forum notifications as read', array(
            'user_id'  => $user_id,
            'topic_id' => $topic_id,
        ) );
    }

    /**
     * Subscribe user to topic after creating a reply via email
     *
     * @param int $reply_id The reply ID.
     */
    public function subscribe_user_after_reply( $reply_id ) {
        $topic_id = bbp_get_reply_topic_id( $reply_id );
        $user_id  = bbp_get_reply_author_id( $reply_id );

        if ( $topic_id && $user_id && ! bbp_is_user_subscribed( $user_id, $topic_id ) ) {
            bbp_add_user_subscription( $user_id, $topic_id );
        }
    }
}
