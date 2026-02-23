<?php
/**
 * Plugin Loader Class
 *
 * Registers all hooks, filters, and REST routes for the plugin.
 *
 * @package MFX_Reply_By_Email
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class MFX_Reply_Loader
 *
 * Main loader that initializes all plugin components.
 */
class MFX_Reply_Loader {

    /**
     * Token handler instance
     *
     * @var MFX_Reply_Token
     */
    private $token;

    /**
     * Outbound email handler instance
     *
     * @var MFX_Reply_Outbound
     */
    private $outbound;

    /**
     * Inbound webhook handler instance
     *
     * @var MFX_Reply_Inbound
     */
    private $inbound;

    /**
     * Logger instance
     *
     * @var MFX_Reply_Logger
     */
    private $logger;

    /**
     * Admin handler instance
     *
     * @var MFX_Reply_Admin
     */
    private $admin;

    /**
     * Notices handler instance
     *
     * @var MFX_Reply_Notices
     */
    private $notices;

    /**
     * Bounce sync handler instance
     *
     * @var MFX_Reply_Bounce_Sync
     */
    private $bounce_sync;

    /**
     * Initialize all plugin components
     */
    public function init() {
        // Initialize core components
        $this->logger   = new MFX_Reply_Logger();
        $this->token    = new MFX_Reply_Token();

        // Initialize provider registry before outbound/inbound handlers
        MFX_Reply_Provider_Registry::init();

        $this->outbound    = new MFX_Reply_Outbound( $this->token, $this->logger );
        $this->inbound     = new MFX_Reply_Inbound( $this->token, $this->logger );
        $this->bounce_sync = new MFX_Reply_Bounce_Sync( $this->logger );

        // Register hooks for enabled features
        $this->register_hooks();

        // Initialize admin components
        if ( is_admin() ) {
            $this->init_admin();
        }
    }

    /**
     * Register all hooks and filters
     */
    private function register_hooks() {
        // REST API routes (always register, permission check inside)
        add_action( 'rest_api_init', array( $this->inbound, 'register_routes' ) );

        // Only register email modification hooks if enabled
        if ( mfx_reply_is_enabled() ) {
            // Track outgoing forum emails - capture topic_id and user_id
            add_action( 'bp_send_email', array( $this->outbound, 'track_outgoing_email' ), 10, 4 );

            // Capture Message-ID after email is prepared and store mapping
            add_action( 'phpmailer_init', array( $this->outbound, 'capture_message_id' ), 999 );

            // Add reply instructions to email content
            // BuddyBoss passes: $content, $property_name, $transform, $email_object
            add_filter( 'bp_email_get_content_html', array( $this->outbound, 'add_reply_instructions' ), 10, 4 );

            // Subscribe user to topic after email reply
            add_action( 'bbp_new_reply', array( $this->inbound, 'subscribe_user_after_reply' ), 20 );
        }

        // Bounce sync cron handler (always register so scheduled events fire)
        add_action( 'mfx_reply_bounce_sync', array( $this->bounce_sync, 'sync' ) );

        // Skip emails to bounced users (priority 1, before outbound handler at 10)
        add_action( 'bp_send_email', array( $this->bounce_sync, 'should_skip_email' ), 1, 4 );

        // Plugin action links
        add_filter( 'plugin_action_links_' . MFX_REPLY_PLUGIN_BASENAME, array( $this, 'add_action_links' ) );
    }

    /**
     * Initialize admin components
     */
    private function init_admin() {
        $this->notices = new MFX_Reply_Notices( $this->logger );
        $this->admin   = new MFX_Reply_Admin( $this->logger );

        // Admin menu
        add_action( 'admin_menu', array( $this->admin, 'add_settings_page' ) );

        // Register settings
        add_action( 'admin_init', array( $this->admin, 'register_settings' ) );

        // Admin notices
        add_action( 'admin_notices', array( $this->notices, 'display_notices' ) );

        // Admin styles
        add_action( 'admin_enqueue_scripts', array( $this->admin, 'enqueue_styles' ) );

        // AJAX handlers
        add_action( 'wp_ajax_mfx_reply_generate_key', array( $this->admin, 'ajax_generate_key' ) );
        add_action( 'wp_ajax_mfx_reply_clear_logs', array( $this->admin, 'ajax_clear_logs' ) );
        add_action( 'wp_ajax_mfx_reply_dismiss_notice', array( $this->notices, 'ajax_dismiss_notice' ) );
        add_action( 'wp_ajax_mfx_reply_test_webhook', array( $this->admin, 'ajax_test_webhook' ) );

        // Bounce report AJAX handlers
        add_action( 'wp_ajax_mfx_reply_export_bounces', array( $this->admin, 'ajax_export_bounces' ) );
        add_action( 'wp_ajax_mfx_reply_clear_bounce', array( $this->admin, 'ajax_clear_bounce' ) );
        add_action( 'wp_ajax_mfx_reply_clear_all_bounces', array( $this->admin, 'ajax_clear_all_bounces' ) );
    }

    /**
     * Add plugin action links
     *
     * @param array $links Existing links.
     * @return array Modified links.
     */
    public function add_action_links( $links ) {
        $settings_link = sprintf(
            '<a href="%s">%s</a>',
            admin_url( 'options-general.php?page=mfx-reply-by-email' ),
            __( 'Settings', 'mfx-reply-by-email' )
        );

        array_unshift( $links, $settings_link );

        return $links;
    }

    /**
     * Get logger instance
     *
     * @return MFX_Reply_Logger
     */
    public function get_logger() {
        return $this->logger;
    }

    /**
     * Get token handler instance
     *
     * @return MFX_Reply_Token
     */
    public function get_token() {
        return $this->token;
    }
}
