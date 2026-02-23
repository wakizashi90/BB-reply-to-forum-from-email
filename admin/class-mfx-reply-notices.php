<?php
defined( 'ABSPATH' ) || exit;


class MFX_Reply_Notices {


    private $logger;

    public function __construct( MFX_Reply_Logger $logger ) {
        $this->logger = $logger;
    }

    public function display_notices() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $this->display_configuration_warnings();

        $this->display_error_notices();
    }

    private function display_configuration_warnings() {
        $screen = get_current_screen();
        if ( ! $screen || ! in_array( $screen->id, array( 'settings_page_mfx-reply-by-email', 'dashboard' ), true ) ) {
            return;
        }

        if ( mfx_reply_is_enabled() ) {
            $secret_key = mfx_reply_get_option( 'mfx_reply_secret_key', '' );
            $provider   = MFX_Reply_Provider_Registry::get_active_provider();
            $provider_configured = $provider && $provider->is_configured();

            if ( empty( $secret_key ) || ! $provider_configured ) {
                ?>
                <div class="notice notice-warning">
                    <p>
                        <strong><?php esc_html_e( 'MFX Reply by Email:', 'mfx-reply-by-email' ); ?></strong>
                        <?php esc_html_e( 'The feature is enabled but not fully configured.', 'mfx-reply-by-email' ); ?>
                        <?php if ( empty( $secret_key ) ) : ?>
                            <?php esc_html_e( 'Please set a Secret Key.', 'mfx-reply-by-email' ); ?>
                        <?php endif; ?>
                        <?php if ( ! $provider_configured ) : ?>
                            <?php esc_html_e( 'Please configure your email provider settings.', 'mfx-reply-by-email' ); ?>
                        <?php endif; ?>
                        <a href="<?php echo esc_url( admin_url( 'options-general.php?page=mfx-reply-by-email' ) ); ?>">
                            <?php esc_html_e( 'Configure Settings', 'mfx-reply-by-email' ); ?>
                        </a>
                    </p>
                </div>
                <?php
            }
        }
    }


    private function display_error_notices() {
        $notices = get_option( 'mfx_reply_admin_notices', array() );

        if ( empty( $notices ) ) {
            return;
        }

        $screen = get_current_screen();
        if ( ! $screen || ! in_array( $screen->id, array( 'settings_page_mfx-reply-by-email', 'dashboard', 'edit-forum', 'edit-topic', 'edit-reply' ), true ) ) {
            return;
        }

        $count = count( $notices );
        ?>
        <div class="notice notice-error is-dismissible mfx-reply-error-notice" data-notice-id="inbound-errors">
            <p>
                <strong><?php esc_html_e( 'MFX Reply by Email:', 'mfx-reply-by-email' ); ?></strong>
                <?php
                printf(
                    esc_html( _n(
                        '%d inbound email failed to process.',
                        '%d inbound emails failed to process.',
                        $count,
                        'mfx-reply-by-email'
                    ) ),
                    $count
                );
                ?>
            </p>
            <ul class="mfx-notice-list">
                <?php foreach ( array_slice( $notices, -5 ) as $notice ) : ?>
                    <li>
                        <strong><?php echo esc_html( $notice['message'] ); ?></strong>
                        <?php if ( ! empty( $notice['from'] ) ) : ?>
                            - <?php echo esc_html( $notice['from'] ); ?>
                        <?php endif; ?>
                        <span class="mfx-notice-time">
                            (<?php echo esc_html( MFX_Reply_Helpers::format_timestamp( $notice['timestamp'] ) ); ?>)
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p>
                <a href="<?php echo esc_url( admin_url( 'options-general.php?page=mfx-reply-by-email&tab=logs' ) ); ?>" class="button button-small">
                    <?php esc_html_e( 'View Logs', 'mfx-reply-by-email' ); ?>
                </a>
                <button type="button" class="button button-small mfx-dismiss-errors">
                    <?php esc_html_e( 'Dismiss All', 'mfx-reply-by-email' ); ?>
                </button>
            </p>
        </div>
        <?php
    }

    public function ajax_dismiss_notice() {
        check_ajax_referer( 'mfx_reply_admin', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        update_option( 'mfx_reply_admin_notices', array() );

        wp_send_json_success();
    }

    public static function add_notice( $message, $type = 'error', $extra_data = array() ) {
        $notices = get_option( 'mfx_reply_admin_notices', array() );

        $notice = array_merge( array(
            'message'   => $message,
            'type'      => $type,
            'timestamp' => current_time( 'timestamp' ),
        ), $extra_data );

        $notices[] = $notice;

        $notices = array_slice( $notices, -20 );

        update_option( 'mfx_reply_admin_notices', $notices );
    }
}
