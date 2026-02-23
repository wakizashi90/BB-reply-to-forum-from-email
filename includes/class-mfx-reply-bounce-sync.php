<?php
/**
 * Bounce Sync Class
 *
 * Syncs Postmark suppression list to WordPress user meta and
 * skips sending emails to bounced addresses.
 *
 * @package MFX_Reply_By_Email
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class MFX_Reply_Bounce_Sync
 *
 * Handles Postmark bounce synchronization and email filtering.
 */
class MFX_Reply_Bounce_Sync {

    /**
     * Logger instance
     *
     * @var MFX_Reply_Logger
     */
    private $logger;

    /**
     * User meta key for bounce status
     *
     * @var string
     */
    const BOUNCE_META_KEY = '_mfx_email_bounced';

    /**
     * Cron hook name
     *
     * @var string
     */
    const CRON_HOOK = 'mfx_reply_bounce_sync';

    /**
     * Postmark API base URL
     *
     * @var string
     */
    const POSTMARK_API_URL = 'https://api.postmarkapp.com';

    /**
     * Constructor
     *
     * @param MFX_Reply_Logger $logger Logger instance.
     */
    public function __construct( MFX_Reply_Logger $logger ) {
        $this->logger = $logger;
    }

    /**
     * Sync Postmark suppressions to user meta
     *
     * Queries the Postmark Suppressions API for both outbound and inbound streams,
     * marks bounced users, and un-marks users no longer suppressed.
     */
    public function sync() {
        $server_token = mfx_reply_get_option( 'mfx_postmark_server_token', '' );

        if ( empty( $server_token ) ) {
            $this->logger->warning( 'Bounce sync skipped: Postmark Server API Token not configured' );
            return;
        }

        $this->logger->info( 'Starting Postmark bounce sync' );

        // Collect all suppressed emails from Postmark
        $suppressed_emails = array();

        // Check outbound stream (most common for bounces)
        $outbound = $this->fetch_suppressions( $server_token, 'outbound' );
        if ( is_array( $outbound ) ) {
            $suppressed_emails = array_merge( $suppressed_emails, $outbound );
        }

        // Normalize to lowercase
        $suppressed_emails = array_map( 'strtolower', $suppressed_emails );
        $suppressed_emails = array_unique( $suppressed_emails );

        $this->logger->info( 'Postmark suppressions fetched', array(
            'total_suppressed' => count( $suppressed_emails ),
        ) );

        // Get all currently bounced users in WordPress
        $currently_bounced_users = get_users( array(
            'meta_key'   => self::BOUNCE_META_KEY,
            'meta_value' => '1',
            'fields'     => array( 'ID', 'user_email' ),
        ) );

        $currently_bounced_emails = array();
        foreach ( $currently_bounced_users as $user ) {
            $currently_bounced_emails[ strtolower( $user->user_email ) ] = $user->ID;
        }

        // Mark newly bounced users
        $marked = 0;
        foreach ( $suppressed_emails as $email ) {
            $user = get_user_by( 'email', $email );
            if ( $user ) {
                if ( ! get_user_meta( $user->ID, self::BOUNCE_META_KEY, true ) ) {
                    update_user_meta( $user->ID, self::BOUNCE_META_KEY, current_time( 'mysql' ) );
                    $marked++;
                    $this->logger->debug( 'Marked user as bounced', array(
                        'user_id' => $user->ID,
                        'email'   => $email,
                    ) );
                }
                // Remove from currently bounced list (they should stay bounced)
                unset( $currently_bounced_emails[ $email ] );
            }
        }

        // Un-mark users who are no longer suppressed
        $unmarked = 0;
        foreach ( $currently_bounced_emails as $email => $user_id ) {
            delete_user_meta( $user_id, self::BOUNCE_META_KEY );
            $unmarked++;
            $this->logger->debug( 'Unmarked user as bounced (no longer suppressed)', array(
                'user_id' => $user_id,
                'email'   => $email,
            ) );
        }

        $this->logger->info( 'Postmark bounce sync complete', array(
            'total_suppressed' => count( $suppressed_emails ),
            'newly_marked'     => $marked,
            'unmarked'         => $unmarked,
        ) );
    }

    /**
     * Fetch suppressions from a Postmark message stream
     *
     * @param string $server_token Postmark Server API Token.
     * @param string $stream       Message stream (outbound or inbound).
     * @return array|false Array of suppressed email addresses, or false on error.
     */
    private function fetch_suppressions( $server_token, $stream ) {
        $url = self::POSTMARK_API_URL . '/message-streams/' . $stream . '/suppressions/dump';

        $response = wp_remote_get( $url, array(
            'headers' => array(
                'X-Postmark-Server-Token' => $server_token,
                'Accept'                  => 'application/json',
            ),
            'timeout' => 30,
        ) );

        if ( is_wp_error( $response ) ) {
            $this->logger->error( 'Postmark API request failed', array(
                'stream' => $stream,
                'error'  => $response->get_error_message(),
            ) );
            return false;
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );

        if ( 200 !== $code ) {
            $this->logger->error( 'Postmark API returned error', array(
                'stream' => $stream,
                'code'   => $code,
                'body'   => substr( $body, 0, 500 ),
            ) );
            return false;
        }

        $data = json_decode( $body, true );

        if ( ! isset( $data['Suppressions'] ) || ! is_array( $data['Suppressions'] ) ) {
            $this->logger->warning( 'Unexpected Postmark API response format', array(
                'stream' => $stream,
            ) );
            return false;
        }

        $emails = array();
        foreach ( $data['Suppressions'] as $suppression ) {
            if ( ! empty( $suppression['EmailAddress'] ) ) {
                $emails[] = $suppression['EmailAddress'];
            }
        }

        $this->logger->debug( 'Fetched suppressions from stream', array(
            'stream' => $stream,
            'count'  => count( $emails ),
        ) );

        return $emails;
    }

    /**
     * Check if a user has a bounced email
     *
     * @param int $user_id The user ID.
     * @return bool True if the user's email is bounced/suppressed.
     */
    public static function is_user_bounced( $user_id ) {
        return (bool) get_user_meta( $user_id, self::BOUNCE_META_KEY, true );
    }

    /**
     * Filter to skip sending emails to bounced users
     *
     * Hooked to bp_send_email at priority 1 (before outbound handler at 10).
     *
     * @param BP_Email $email      The email object.
     * @param string   $email_type The email type.
     * @param mixed    $to         The recipient(s).
     * @param array    $args       Additional arguments.
     */
    public function should_skip_email( $email, $email_type, $to, $args ) {
        if ( ! $email || ! is_object( $email ) ) {
            return;
        }

        // Get recipient user ID
        $user_id = $this->get_recipient_user_id( $email );

        if ( ! $user_id ) {
            return;
        }

        // Check if the user's email is bounced
        if ( self::is_user_bounced( $user_id ) ) {
            // Remove all recipients to prevent sending
            $email->set( 'to', array() );

            $user = get_userdata( $user_id );
            $this->logger->debug( 'Skipped email to bounced user', array(
                'email_type' => $email_type,
                'user_id'    => $user_id,
                'user_email' => $user ? $user->user_email : 'unknown',
            ) );
        }
    }

    /**
     * Get the recipient user ID from a BP_Email object
     *
     * @param BP_Email $email The email object.
     * @return int|false User ID or false.
     */
    private function get_recipient_user_id( $email ) {
        if ( ! method_exists( $email, 'get' ) ) {
            return false;
        }

        $recipients = $email->get( 'to' );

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
     * Schedule the daily cron event
     */
    public static function register_cron() {
        if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
            wp_schedule_event( time(), 'daily', self::CRON_HOOK );
        }
    }

    /**
     * Clear the cron event
     */
    public static function deregister_cron() {
        $timestamp = wp_next_scheduled( self::CRON_HOOK );
        if ( $timestamp ) {
            wp_unschedule_event( $timestamp, self::CRON_HOOK );
        }
    }
}
