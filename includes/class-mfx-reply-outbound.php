<?php
/**
 * Outbound Email Handler Class
 *
 * Tracks outgoing forum notification emails by storing Message-ID mappings
 * for later lookup when processing inbound email replies.
 *
 * @package MFX_Reply_By_Email
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class MFX_Reply_Outbound
 *
 * Handles tracking of outgoing BuddyBoss forum emails.
 */
class MFX_Reply_Outbound {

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
     * Forum email types that support reply-by-email
     *
     * @var array
     */
    private $forum_email_types = array(
        'bbp-new-forum-reply',       // Reply in standalone forum
        'bbp-new-forum-topic',       // New topic in standalone forum
        'bbp-new-at-mention',        // @mention in forum
        'groups-new-message',        // Group activity (may include discussions)
        'groups-new-discussion',     // New discussion in group forum (BuddyBoss group subscription)
        'activity-new-post',         // Activity post (may include discussions)
    );

    /**
     * Pending topic ID for phpmailer_init hook
     *
     * @var int|null
     */
    private static $pending_topic_id = null;

    /**
     * Pending user ID for phpmailer_init hook
     *
     * @var int|null
     */
    private static $pending_user_id = null;

    /**
     * Pending reply ID for phpmailer_init hook (for nested threading)
     *
     * @var int|null
     */
    private static $pending_reply_id = null;

    /**
     * Pending unfollow URL for add_reply_instructions hook
     *
     * @var string|null
     */
    private static $pending_unfollow_url = null;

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
     * Track forum notification emails for reply-by-email
     *
     * Hooked to: bp_send_email
     * Stores topic_id and user_id for the phpmailer_init hook to use.
     *
     * @param BP_Email $email      The email object.
     * @param string   $email_type The email type.
     * @param mixed    $to         The recipient(s).
     * @param array    $args       Additional arguments.
     */
    public function track_outgoing_email( $email, $email_type, $to, $args ) {
        // Get topic ID from args (check if this email contains forum/discussion data)
        $topic_id = $this->get_topic_id_from_args( $args );

        // Auto-detect forum emails: if it has a topic_id, it's a forum email
        // OR check if it's in our known forum email types list
        $is_forum_email = ! empty( $topic_id ) || in_array( $email_type, $this->forum_email_types, true );

        // Debug: Log email type and detection result
        $this->logger->debug( 'Email sent', array(
            'email_type'     => $email_type,
            'topic_id'       => $topic_id,
            'is_forum_email' => $is_forum_email,
        ) );

        // Only process forum emails
        if ( ! $is_forum_email ) {
            return;
        }

        if ( ! $topic_id ) {
            $this->logger->warning( 'Forum email detected but no topic_id found', array(
                'email_type' => $email_type,
            ) );
            return;
        }

        // Get recipient user ID
        $user_id = $this->get_recipient_user_id( $email );

        if ( ! $user_id ) {
            $this->logger->warning( 'Could not determine recipient user ID', array(
                'email_type' => $email_type,
                'topic_id'   => $topic_id,
            ) );
            return;
        }

        // Get the reply ID that triggered this notification (for nested threading)
        $reply_id = $this->get_reply_id_from_args( $args );

        // Store for phpmailer_init to use
        self::$pending_topic_id = $topic_id;
        self::$pending_user_id  = $user_id;
        self::$pending_reply_id = $reply_id;

        // Generate unfollow URL with secure token
        $unfollow_token = $this->token->generate( $topic_id, $user_id );
        $unfollow_url   = rest_url( 'mfx/v1/unfollow' ) . '?token=' . $unfollow_token;

        // Store for add_reply_instructions() and get_reply_instruction_html() to use
        self::$pending_unfollow_url = $unfollow_url;

        $this->logger->debug( 'Tracking forum email for reply-by-email', array(
            'email_type'    => $email_type,
            'topic_id'      => $topic_id,
            'user_id'       => $user_id,
            'reply_id'      => $reply_id,
            'unfollow_url'  => $unfollow_url,
        ) );
    }

    /**
     * Capture Message-ID and store mapping for reply tracking
     *
     * Hooked to: phpmailer_init (priority 999, runs late)
     * After PHPMailer is prepared, we capture the Message-ID and store a mapping
     * so we can look it up when processing inbound email replies.
     *
     * @param PHPMailer $phpmailer The PHPMailer instance.
     */
    public function capture_message_id( $phpmailer ) {
        // Check if we have pending data
        if ( empty( self::$pending_topic_id ) || empty( self::$pending_user_id ) ) {
            return;
        }

        $topic_id = self::$pending_topic_id;
        $user_id  = self::$pending_user_id;
        $reply_id = self::$pending_reply_id;

        // Clear pending data
        self::$pending_topic_id     = null;
        self::$pending_user_id      = null;
        self::$pending_reply_id     = null;
        self::$pending_unfollow_url = null;

        // Get the Message-ID - PHPMailer generates it in preSend()
        // At phpmailer_init time, MessageID might not be set yet, so we generate one
        $message_id = $phpmailer->MessageID;

        if ( empty( $message_id ) ) {
            // Generate a unique Message-ID
            $hostname = ! empty( $phpmailer->Hostname ) ? $phpmailer->Hostname : wp_parse_url( home_url(), PHP_URL_HOST );
            $message_id = sprintf(
                '<%s.%s@%s>',
                base_convert( (string) time(), 10, 36 ),
                base_convert( bin2hex( random_bytes( 8 ) ), 16, 36 ),
                $hostname
            );
            $phpmailer->MessageID = $message_id;
        }

        // Set Reply-To header via the active email provider
        $provider         = MFX_Reply_Provider_Registry::get_active_provider();
        $reply_to_address = $provider ? $provider->get_reply_to_address() : false;

        if ( ! empty( $reply_to_address ) ) {
            // Clear any existing Reply-To addresses
            $phpmailer->clearReplyTos();
            $phpmailer->addReplyTo( $reply_to_address );

            $this->logger->debug( 'Set Reply-To header for reply-by-email', array(
                'reply_to' => $reply_to_address,
                'provider' => $provider->get_slug(),
                'topic_id' => $topic_id,
                'user_id'  => $user_id,
            ) );
        } else {
            $this->logger->warning( 'Email provider not configured - Reply-To header not set', array(
                'topic_id' => $topic_id,
                'user_id'  => $user_id,
            ) );
        }

        // Store the mapping (including reply_id for nested threading)
        $stored = MFX_Reply_Helpers::store_message_mapping( $message_id, $topic_id, $user_id, $reply_id );

        if ( $stored ) {
            $this->logger->info( 'Stored Message-ID mapping for reply tracking', array(
                'message_id' => $message_id,
                'topic_id'   => $topic_id,
                'user_id'    => $user_id,
                'reply_to'   => $reply_id,
            ) );
        } else {
            $this->logger->error( 'Failed to store Message-ID mapping', array(
                'message_id' => $message_id,
                'topic_id'   => $topic_id,
                'user_id'    => $user_id,
            ) );
        }
    }

    /**
     * Add reply instructions to forum email content
     *
     * Hooked to: bp_email_get_content_html
     * BuddyBoss passes: $content, $property_name, $transform, $email_object
     *
     * @param string       $content       The email content.
     * @param string       $property_name The property name ('content_html').
     * @param string       $transform     The transform type.
     * @param BP_Email|null $email        The BP_Email object containing the email type.
     * @return string Modified content.
     */
    public function add_reply_instructions( $content, $property_name = '', $transform = '', $email = null ) {
        // Get the email type from the BP_Email object
        $email_type = '';
        if ( $email && is_object( $email ) && method_exists( $email, 'get' ) ) {
            $email_type = $email->get( 'type' );
        }

        // Check if this email type should have reply instructions
        // Use the known types list, but also allow filtering
        $should_add_instructions = in_array( $email_type, $this->forum_email_types, true );

        /**
         * Filter whether to add reply instructions to this email
         *
         * @param bool     $should_add_instructions Whether to add instructions.
         * @param string   $email_type              The email type.
         * @param BP_Email $email                   The email object.
         */
        $should_add_instructions = apply_filters( 'mfx_reply_should_add_instructions', $should_add_instructions, $email_type, $email );

        if ( ! $should_add_instructions ) {
            return $content;
        }

        // Replace {{unsubscribe}} in BuddyBoss template with actual unfollow URL
        // Done here (after BuddyBoss token processing) to avoid interfering with BuddyBoss's set_tokens()
        $has_template_unfollow = false;
        if ( ! empty( self::$pending_unfollow_url ) && strpos( $content, '{{unsubscribe}}' ) !== false ) {
            $content = str_replace( '{{unsubscribe}}', esc_url( self::$pending_unfollow_url ), $content );
            $has_template_unfollow = true;
        }

        $notice = $this->get_reply_instruction_html( $has_template_unfollow );

        return $content . $notice;
    }

    /**
     * Get topic ID from email arguments
     *
     * @param array $args Email arguments.
     * @return int|false Topic ID or false.
     */
    private function get_topic_id_from_args( $args ) {
        // Check tokens for discussion.id (BuddyBoss format)
        if ( isset( $args['tokens']['discussion.id'] ) ) {
            return intval( $args['tokens']['discussion.id'] );
        }

        // Check tokens for topic_id
        if ( isset( $args['tokens']['topic_id'] ) ) {
            return intval( $args['tokens']['topic_id'] );
        }

        // Check direct args
        if ( isset( $args['topic_id'] ) ) {
            return intval( $args['topic_id'] );
        }

        // Try to get from reply.id (BuddyBoss format with dot)
        if ( isset( $args['tokens']['reply.id'] ) ) {
            return bbp_get_reply_topic_id( intval( $args['tokens']['reply.id'] ) );
        }

        // Try to get from reply_id (underscore format)
        if ( isset( $args['tokens']['reply_id'] ) ) {
            return bbp_get_reply_topic_id( intval( $args['tokens']['reply_id'] ) );
        }

        return false;
    }

    /**
     * Get the reply ID that triggered this notification email
     *
     * @param array $args Email arguments.
     * @return int Reply ID or 0 if this is a topic notification (not a reply).
     */
    private function get_reply_id_from_args( $args ) {
        if ( isset( $args['tokens']['reply.id'] ) ) {
            return intval( $args['tokens']['reply.id'] );
        }

        if ( isset( $args['tokens']['reply_id'] ) ) {
            return intval( $args['tokens']['reply_id'] );
        }

        return 0;
    }

    /**
     * Get recipient user ID from email object
     *
     * @param BP_Email $email The email object.
     * @return int|false User ID or false.
     */
    private function get_recipient_user_id( $email ) {
        $recipients = $email->get_to();

        if ( empty( $recipients ) ) {
            return false;
        }

        $recipient = reset( $recipients );

        if ( ! $recipient instanceof BP_Email_Recipient ) {
            return false;
        }

        $user = $recipient->get_user( 'search-email' );

        if ( $user instanceof WP_User ) {
            return $user->ID;
        }

        return false;
    }

    /**
     * Get the HTML for reply instructions
     *
     * @param bool $skip_unfollow Whether to skip the unfollow button (already in BuddyBoss template).
     * @return string HTML content.
     */
    private function get_reply_instruction_html( $skip_unfollow = false ) {
        $unfollow_button = '';
        if ( ! $skip_unfollow && ! empty( self::$pending_unfollow_url ) ) {
            $unfollow_button = '<div style="margin-top: 15px;"><a style="border: 1px solid #dc3232; font-size: 14px; border-radius: 100px; width: 220px; text-align: center; height: 16px; line-height: 16px; padding: 8px; display: inline-block; text-decoration: none; color: #dc3232;" href="' . esc_url( self::$pending_unfollow_url ) . '">Unfollow this Discussion</a></div>';
        }

        $html = '
        <div style="margin-top: 30px; border-top: 2px dashed #b4b9be; padding-top: 10px; text-align: center; color: #999; font-size: 12px;">
            &#9660; To post your response, click Reply and send your message &#9660;
            ' . $unfollow_button . '
        </div>';

        /**
         * Filter the reply instruction HTML
         *
         * @param string $html The HTML content.
         */
        return apply_filters( 'mfx_reply_instruction_html', $html );
    }
}
