<?php
defined( 'ABSPATH' ) || exit;

$active_provider_slug = mfx_reply_get_option( 'mfx_reply_provider', 'postmark' );
$active_provider      = MFX_Reply_Provider_Registry::get_active_provider();
$all_providers        = MFX_Reply_Provider_Registry::get_all_providers();
?>

<div class="wrap mfx-reply-settings">
    <h1><?php esc_html_e( 'Reply by Email Settings', 'mfx-reply-by-email' ); ?></h1>

    <?php
    $is_enabled    = mfx_reply_is_enabled();
    $is_configured = ! empty( mfx_reply_get_option( 'mfx_reply_secret_key' ) ) && $active_provider && $active_provider->is_configured();
    ?>

    <div class="mfx-status-bar">
        <span class="mfx-status-label"><?php esc_html_e( 'Status:', 'mfx-reply-by-email' ); ?></span>
        <?php if ( $is_enabled && $is_configured ) : ?>
            <span class="mfx-status mfx-status-active"><?php esc_html_e( 'Active', 'mfx-reply-by-email' ); ?></span>
        <?php elseif ( $is_enabled ) : ?>
            <span class="mfx-status mfx-status-warning"><?php esc_html_e( 'Enabled - Not Configured', 'mfx-reply-by-email' ); ?></span>
        <?php else : ?>
            <span class="mfx-status mfx-status-inactive"><?php esc_html_e( 'Disabled', 'mfx-reply-by-email' ); ?></span>
        <?php endif; ?>
    </div>

    <nav class="nav-tab-wrapper">
        <a href="<?php echo esc_url( admin_url( 'options-general.php?page=mfx-reply-by-email&tab=settings' ) ); ?>"
           class="nav-tab <?php echo 'settings' === $active_tab ? 'nav-tab-active' : ''; ?>">
            <?php esc_html_e( 'Settings', 'mfx-reply-by-email' ); ?>
        </a>
        <a href="<?php echo esc_url( admin_url( 'options-general.php?page=mfx-reply-by-email&tab=logs' ) ); ?>"
           class="nav-tab <?php echo 'logs' === $active_tab ? 'nav-tab-active' : ''; ?>">
            <?php esc_html_e( 'Logs', 'mfx-reply-by-email' ); ?>
        </a>
        <a href="<?php echo esc_url( admin_url( 'options-general.php?page=mfx-reply-by-email&tab=bounces' ) ); ?>"
           class="nav-tab <?php echo 'bounces' === $active_tab ? 'nav-tab-active' : ''; ?>">
            <?php esc_html_e( 'Bounces', 'mfx-reply-by-email' ); ?>
        </a>
        <a href="<?php echo esc_url( admin_url( 'options-general.php?page=mfx-reply-by-email&tab=help' ) ); ?>"
           class="nav-tab <?php echo 'help' === $active_tab ? 'nav-tab-active' : ''; ?>">
            <?php esc_html_e( 'Help', 'mfx-reply-by-email' ); ?>
        </a>
    </nav>

    <div class="mfx-tab-content">
        <?php if ( 'settings' === $active_tab ) : ?>

            <form method="post" action="options.php">
                <?php settings_fields( $this->option_group ); ?>

                <?php // General Settings ?>
                <?php $this->render_settings_section( 'mfx_reply_general' ); ?>

                <?php // Provider Selection ?>
                <?php $this->render_settings_section( 'mfx_reply_provider_section' ); ?>

                <?php // Provider-specific settings (wrapped in show/hide divs) ?>
                <?php foreach ( $all_providers as $provider ) :
                    $slug      = $provider->get_slug();
                    $is_active = ( $slug === $active_provider_slug );
                ?>
                    <div class="mfx-provider-settings" data-provider="<?php echo esc_attr( $slug ); ?>"
                         style="<?php echo $is_active ? '' : 'display:none;'; ?>">

                        <?php $this->render_provider_fields( $slug ); ?>

                        <table class="form-table" role="presentation">
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Webhook URL', 'mfx-reply-by-email' ); ?></th>
                                <td>
                                    <code id="mfx-webhook-url-<?php echo esc_attr( $slug ); ?>" class="mfx-webhook-url">
                                        <?php echo esc_html( $provider->get_webhook_url() ); ?>
                                    </code>
                                    <button type="button" class="button button-small mfx-copy-btn"
                                            data-clipboard-target="#mfx-webhook-url-<?php echo esc_attr( $slug ); ?>">
                                        <?php esc_html_e( 'Copy', 'mfx-reply-by-email' ); ?>
                                    </button>
                                    <p class="description">
                                        <?php esc_html_e( 'Configure your email provider to send inbound emails to this URL.', 'mfx-reply-by-email' ); ?>
                                    </p>
                                </td>
                            </tr>
                        </table>
                    </div>
                <?php endforeach; ?>

                <?php // Bounce Management ?>
                <?php $this->render_settings_section( 'mfx_reply_bounce' ); ?>

                <?php // Security ?>
                <?php $this->render_settings_section( 'mfx_reply_security' ); ?>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Test Webhook', 'mfx-reply-by-email' ); ?></th>
                        <td>
                            <button type="button" class="button" id="mfx-test-webhook">
                                <?php esc_html_e( 'Test Webhook', 'mfx-reply-by-email' ); ?>
                            </button>
                            <span id="mfx-webhook-test-result" style="display:none; margin-left:10px;"></span>
                            <p class="description">
                                <?php esc_html_e( 'Sends a test request to verify the webhook endpoint is reachable.', 'mfx-reply-by-email' ); ?>
                            </p>
                        </td>
                    </tr>
                </table>

                <?php submit_button(); ?>
            </form>

        <?php elseif ( 'logs' === $active_tab ) : ?>

            <?php $this->render_logs_tab(); ?>

        <?php elseif ( 'bounces' === $active_tab ) : ?>

            <?php $this->render_bounce_report_tab(); ?>

        <?php elseif ( 'help' === $active_tab ) : ?>

            <?php $this->render_help_tab(); ?>

        <?php endif; ?>
    </div>
</div>
