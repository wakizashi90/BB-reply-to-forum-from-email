<?php
defined( 'ABSPATH' ) || exit;


class MFX_Reply_Admin {


    private $logger;

    private $page_slug = 'mfx-reply-by-email';

    private $option_group = 'mfx_reply_settings';

    public function __construct( MFX_Reply_Logger $logger ) {
        $this->logger = $logger;
    }

    public function add_settings_page() {
        add_options_page(
            __( 'Reply by Email', 'mfx-reply-by-email' ),
            __( 'Reply by Email', 'mfx-reply-by-email' ),
            'manage_options',
            $this->page_slug,
            array( $this, 'render_settings_page' )
        );
    }

    public function register_settings() {
        add_settings_section(
            'mfx_reply_general',
            __( 'General Settings', 'mfx-reply-by-email' ),
            array( $this, 'render_general_section' ),
            $this->page_slug
        );

        register_setting( $this->option_group, 'mfx_reply_enabled', array(
            'type'              => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'default'           => false,
        ) );

        add_settings_field(
            'mfx_reply_enabled',
            __( 'Enable Reply by Email', 'mfx-reply-by-email' ),
            array( $this, 'render_checkbox_field' ),
            $this->page_slug,
            'mfx_reply_general',
            array(
                'id'          => 'mfx_reply_enabled',
                'description' => __( 'Allow users to reply to forum notifications via email.', 'mfx-reply-by-email' ),
            )
        );

        register_setting( $this->option_group, 'mfx_reply_debug_mode', array(
            'type'              => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'default'           => false,
        ) );

        add_settings_field(
            'mfx_reply_debug_mode',
            __( 'Debug Mode', 'mfx-reply-by-email' ),
            array( $this, 'render_checkbox_field' ),
            $this->page_slug,
            'mfx_reply_general',
            array(
                'id'          => 'mfx_reply_debug_mode',
                'description' => __( 'Enable detailed logging for troubleshooting.', 'mfx-reply-by-email' ),
            )
        );

        add_settings_section(
            'mfx_reply_provider_section',
            __( 'Email Provider', 'mfx-reply-by-email' ),
            array( $this, 'render_provider_section' ),
            $this->page_slug
        );

        register_setting( $this->option_group, 'mfx_reply_provider', array(
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default'           => 'postmark',
        ) );

        add_settings_field(
            'mfx_reply_provider',
            __( 'Email Service Provider', 'mfx-reply-by-email' ),
            array( $this, 'render_provider_select' ),
            $this->page_slug,
            'mfx_reply_provider_section'
        );

        $providers = MFX_Reply_Provider_Registry::get_all_providers();
        foreach ( $providers as $provider ) {
            $slug = $provider->get_slug();

            foreach ( $provider->get_settings_fields() as $field ) {
                register_setting( $this->option_group, $field['id'], array(
                    'type'              => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                    'default'           => '',
                ) );

                $render_method = 'password' === $field['type'] ? 'render_password_field' : 'render_text_field';

                add_settings_field(
                    $field['id'],
                    $field['label'],
                    array( $this, $render_method ),
                    $this->page_slug,
                    'mfx_reply_provider_' . $slug,
                    array(
                        'id'          => $field['id'],
                        'description' => $field['description'] ?? '',
                        'placeholder' => $field['placeholder'] ?? '',
                        'provider'    => $slug,
                    )
                );
            }
        }

        add_settings_section(
            'mfx_reply_bounce',
            __( 'Bounce Management', 'mfx-reply-by-email' ),
            array( $this, 'render_bounce_section' ),
            $this->page_slug
        );

        register_setting( $this->option_group, 'mfx_postmark_server_token', array(
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default'           => '',
        ) );

        add_settings_field(
            'mfx_postmark_server_token',
            __( 'Postmark Server API Token', 'mfx-reply-by-email' ),
            array( $this, 'render_password_field' ),
            $this->page_slug,
            'mfx_reply_bounce',
            array(
                'id'          => 'mfx_postmark_server_token',
                'description' => __( 'Required for bounce synchronization. Find it in Postmark → Server → API Tokens.', 'mfx-reply-by-email' ),
                'placeholder' => '',
            )
        );

        add_settings_section(
            'mfx_reply_security',
            __( 'Security', 'mfx-reply-by-email' ),
            array( $this, 'render_security_section' ),
            $this->page_slug
        );

        register_setting( $this->option_group, 'mfx_reply_secret_key', array(
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default'           => '',
        ) );

        add_settings_field(
            'mfx_reply_secret_key',
            __( 'Secret Key', 'mfx-reply-by-email' ),
            array( $this, 'render_secret_key_field' ),
            $this->page_slug,
            'mfx_reply_security'
        );

        register_setting( $this->option_group, 'mfx_reply_token_expiry_days', array(
            'type'              => 'integer',
            'sanitize_callback' => 'absint',
            'default'           => 30,
        ) );

        add_settings_field(
            'mfx_reply_token_expiry_days',
            __( 'Token Expiry (Days)', 'mfx-reply-by-email' ),
            array( $this, 'render_number_field' ),
            $this->page_slug,
            'mfx_reply_security',
            array(
                'id'          => 'mfx_reply_token_expiry_days',
                'description' => __( 'Number of days before email reply tokens expire.', 'mfx-reply-by-email' ),
                'min'         => 1,
                'max'         => 365,
            )
        );
    }


    public function render_settings_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'settings';

        include MFX_REPLY_PLUGIN_DIR . 'admin/views/settings-page.php';
    }

    public function render_general_section() {
        echo '<p>' . esc_html__( 'Configure the basic settings for reply by email functionality.', 'mfx-reply-by-email' ) . '</p>';
    }

    public function render_provider_section() {
        echo '<p>' . esc_html__( 'Select your email service provider and configure its settings below.', 'mfx-reply-by-email' ) . '</p>';
    }

    public function render_provider_select() {
        $current = mfx_reply_get_option( 'mfx_reply_provider', 'postmark' );
        $choices = MFX_Reply_Provider_Registry::get_choices();
        ?>
        <select name="mfx_reply_provider" id="mfx_reply_provider">
            <?php foreach ( $choices as $slug => $name ) : ?>
                <option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $current, $slug ); ?>>
                    <?php echo esc_html( $name ); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <p class="description">
            <?php esc_html_e( 'Choose the email service that will handle inbound email replies.', 'mfx-reply-by-email' ); ?>
        </p>
        <?php
    }

    public function render_bounce_section() {
        echo '<p>' . esc_html__( 'Automatically sync bounced emails from Postmark and skip sending notifications to undeliverable addresses.', 'mfx-reply-by-email' ) . '</p>';
    }

    public function render_security_section() {
        echo '<p>' . esc_html__( 'Security settings for token generation and validation.', 'mfx-reply-by-email' ) . '</p>';
    }

    public function render_settings_section( $section_id ) {
        global $wp_settings_sections, $wp_settings_fields;
        $page = $this->page_slug;

        if ( ! isset( $wp_settings_sections[ $page ][ $section_id ] ) ) {
            return;
        }

        $section = $wp_settings_sections[ $page ][ $section_id ];

        if ( ! empty( $section['title'] ) ) {
            echo '<h2>' . esc_html( $section['title'] ) . '</h2>';
        }
        if ( ! empty( $section['callback'] ) ) {
            call_user_func( $section['callback'], $section );
        }

        if ( isset( $wp_settings_fields[ $page ][ $section_id ] ) ) {
            echo '<table class="form-table" role="presentation">';
            do_settings_fields( $page, $section_id );
            echo '</table>';
        }
    }

    public function render_provider_fields( $provider_slug ) {
        global $wp_settings_fields;
        $page       = $this->page_slug;
        $section_id = 'mfx_reply_provider_' . $provider_slug;

        if ( ! isset( $wp_settings_fields[ $page ][ $section_id ] ) ) {
            return;
        }

        echo '<table class="form-table" role="presentation">';
        do_settings_fields( $page, $section_id );
        echo '</table>';
    }

    public function render_checkbox_field( $args ) {
        $id      = $args['id'];
        $value   = get_option( $id );
        $checked = $value ? 'checked' : '';
        ?>
        <label>
            <input type="checkbox" name="<?php echo esc_attr( $id ); ?>" id="<?php echo esc_attr( $id ); ?>" value="1" <?php echo esc_attr( $checked ); ?>>
            <?php echo esc_html( $args['description'] ); ?>
        </label>
        <?php
    }

    public function render_text_field( $args ) {
        $id          = $args['id'];
        $value       = get_option( $id, '' );
        $placeholder = isset( $args['placeholder'] ) ? $args['placeholder'] : '';
        ?>
        <input type="text" name="<?php echo esc_attr( $id ); ?>" id="<?php echo esc_attr( $id ); ?>"
               value="<?php echo esc_attr( $value ); ?>" class="regular-text"
               placeholder="<?php echo esc_attr( $placeholder ); ?>">
        <?php if ( isset( $args['description'] ) ) : ?>
            <p class="description"><?php echo esc_html( $args['description'] ); ?></p>
        <?php endif; ?>
        <?php
    }

    public function render_password_field( $args ) {
        $id          = $args['id'];
        $value       = get_option( $id, '' );
        $placeholder = isset( $args['placeholder'] ) ? $args['placeholder'] : '';
        ?>
        <input type="password" name="<?php echo esc_attr( $id ); ?>" id="<?php echo esc_attr( $id ); ?>"
               value="<?php echo esc_attr( $value ); ?>" class="regular-text"
               placeholder="<?php echo esc_attr( $placeholder ); ?>" autocomplete="off">
        <?php if ( isset( $args['description'] ) ) : ?>
            <p class="description"><?php echo esc_html( $args['description'] ); ?></p>
        <?php endif; ?>
        <?php
    }

    public function render_number_field( $args ) {
        $id    = $args['id'];
        $value = get_option( $id, 30 );
        $min   = isset( $args['min'] ) ? $args['min'] : 1;
        $max   = isset( $args['max'] ) ? $args['max'] : 365;
        ?>
        <input type="number" name="<?php echo esc_attr( $id ); ?>" id="<?php echo esc_attr( $id ); ?>"
               value="<?php echo esc_attr( $value ); ?>" class="small-text"
               min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>">
        <?php if ( isset( $args['description'] ) ) : ?>
            <p class="description"><?php echo esc_html( $args['description'] ); ?></p>
        <?php endif; ?>
        <?php
    }

    public function render_secret_key_field() {
        $value = get_option( 'mfx_reply_secret_key', '' );
        ?>
        <input type="text" name="mfx_reply_secret_key" id="mfx_reply_secret_key"
               value="<?php echo esc_attr( $value ); ?>" class="large-text code">
        <p>
            <button type="button" class="button" id="mfx-generate-key">
                <?php esc_html_e( 'Generate New Key', 'mfx-reply-by-email' ); ?>
            </button>
        </p>
        <p class="description">
            <?php esc_html_e( 'A secret key used to sign and verify email reply tokens. Keep this secure.', 'mfx-reply-by-email' ); ?>
        </p>
        <?php
    }

    public function enqueue_styles( $hook ) {
        if ( 'settings_page_mfx-reply-by-email' !== $hook ) {
            return;
        }

        wp_enqueue_style(
            'mfx-reply-admin',
            MFX_REPLY_PLUGIN_URL . 'assets/admin.css',
            array(),
            MFX_REPLY_VERSION
        );

        wp_enqueue_script(
            'mfx-reply-admin',
            MFX_REPLY_PLUGIN_URL . 'assets/admin.js',
            array( 'jquery' ),
            MFX_REPLY_VERSION,
            true
        );

        wp_localize_script( 'mfx-reply-admin', 'mfxReplyAdmin', array(
            'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
            'nonce'          => wp_create_nonce( 'mfx_reply_admin' ),
            'activeProvider' => mfx_reply_get_option( 'mfx_reply_provider', 'postmark' ),
            'strings'        => array(
                'confirmClearLogs' => __( 'Are you sure you want to clear all logs?', 'mfx-reply-by-email' ),
                'copied'           => __( 'Copied!', 'mfx-reply-by-email' ),
                'error'            => __( 'An error occurred.', 'mfx-reply-by-email' ),
            ),
        ) );
    }

    public function ajax_generate_key() {
        check_ajax_referer( 'mfx_reply_admin', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        $key = MFX_Reply_Token::generate_secret_key( 64 );

        wp_send_json_success( array( 'key' => $key ) );
    }

    public function ajax_clear_logs() {
        check_ajax_referer( 'mfx_reply_admin', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        $this->logger->clear_logs();

        wp_send_json_success();
    }

    public function ajax_test_webhook() {
        check_ajax_referer( 'mfx_reply_admin', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        $webhook_url = MFX_Reply_Helpers::get_webhook_url();

        $response = wp_remote_post( $webhook_url, array(
            'body'    => wp_json_encode( array( 'test' => true ) ),
            'headers' => array( 'Content-Type' => 'application/json' ),
            'timeout' => 10,
        ) );

        if ( is_wp_error( $response ) ) {
            wp_send_json_error( $response->get_error_message() );
        }

        $code = wp_remote_retrieve_response_code( $response );

        wp_send_json_success( array(
            'code'    => $code,
            'message' => $code === 403 ? __( 'Endpoint is reachable (feature disabled response)', 'mfx-reply-by-email' ) : __( 'Endpoint responded', 'mfx-reply-by-email' ),
        ) );
    }

    public function render_logs_tab() {
        $log_files     = $this->logger->get_log_files();
        $selected_date = isset( $_GET['log_date'] ) ? sanitize_text_field( $_GET['log_date'] ) : null;
        $entries       = $this->logger->get_entries( $selected_date, 100 );
        ?>
        <div class="mfx-logs-section">
            <h2><?php esc_html_e( 'Log Files', 'mfx-reply-by-email' ); ?></h2>

            <div class="mfx-logs-toolbar">
                <?php if ( ! empty( $log_files ) ) : ?>
                    <select id="mfx-log-date" onchange="window.location.href='<?php echo esc_url( admin_url( 'options-general.php?page=mfx-reply-by-email&tab=logs&log_date=' ) ); ?>' + this.value;">
                        <option value=""><?php esc_html_e( 'Select date...', 'mfx-reply-by-email' ); ?></option>
                        <?php foreach ( $log_files as $file ) : ?>
                            <option value="<?php echo esc_attr( $file['date'] ); ?>" <?php selected( $selected_date, $file['date'] ); ?>>
                                <?php echo esc_html( $file['date'] . ' (' . MFX_Reply_Helpers::format_file_size( $file['size'] ) . ')' ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>

                <button type="button" class="button" id="mfx-clear-logs">
                    <?php esc_html_e( 'Clear All Logs', 'mfx-reply-by-email' ); ?>
                </button>
            </div>

            <?php if ( ! empty( $entries ) ) : ?>
                <div class="mfx-log-entries">
                    <table class="widefat fixed striped">
                        <thead>
                            <tr>
                                <th class="column-log-entry"><?php esc_html_e( 'Log Entry', 'mfx-reply-by-email' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $entries as $entry ) : ?>
                                <tr>
                                    <td>
                                        <code class="mfx-log-line <?php echo esc_attr( $this->get_log_level_class( $entry ) ); ?>">
                                            <?php echo esc_html( $entry ); ?>
                                        </code>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else : ?>
                <p class="mfx-no-logs"><?php esc_html_e( 'No log entries found.', 'mfx-reply-by-email' ); ?></p>
            <?php endif; ?>
        </div>
        <?php
    }

    private function get_log_level_class( $entry ) {
        if ( strpos( $entry, '[ERROR]' ) !== false ) {
            return 'mfx-log-error';
        } elseif ( strpos( $entry, '[WARNING]' ) !== false ) {
            return 'mfx-log-warning';
        } elseif ( strpos( $entry, '[INFO]' ) !== false ) {
            return 'mfx-log-info';
        } elseif ( strpos( $entry, '[DEBUG]' ) !== false ) {
            return 'mfx-log-debug';
        }
        return '';
    }

    public function render_help_tab() {
        $active_provider = MFX_Reply_Provider_Registry::get_active_provider();
        $all_providers   = MFX_Reply_Provider_Registry::get_all_providers();
        ?>
        <div class="mfx-help-section">
            <h2><?php esc_html_e( 'Setup Guide', 'mfx-reply-by-email' ); ?></h2>

            <div class="mfx-help-provider-tabs">
                <?php foreach ( $all_providers as $provider ) : ?>
                    <button type="button" class="button mfx-help-provider-tab <?php echo $provider === $active_provider ? 'button-primary' : ''; ?>"
                            data-provider="<?php echo esc_attr( $provider->get_slug() ); ?>">
                        <?php echo esc_html( $provider->get_name() ); ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <?php foreach ( $all_providers as $provider ) : ?>
                <div class="mfx-help-provider-content" data-provider="<?php echo esc_attr( $provider->get_slug() ); ?>"
                     style="<?php echo $provider !== $active_provider ? 'display:none;' : ''; ?>">
                    <?php echo $provider->get_help_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML is escaped within get_help_html(). ?>
                </div>
            <?php endforeach; ?>

            <div class="mfx-help-card" style="margin-top: 20px;">
                <h3><?php esc_html_e( 'How It Works', 'mfx-reply-by-email' ); ?></h3>
                <ol>
                    <li><?php esc_html_e( 'When a forum notification email is sent, a unique Reply-To address is added', 'mfx-reply-by-email' ); ?></li>
                    <li><?php esc_html_e( 'When you reply to the email, the email provider receives it', 'mfx-reply-by-email' ); ?></li>
                    <li><?php esc_html_e( 'The provider forwards the email to this site via webhook', 'mfx-reply-by-email' ); ?></li>
                    <li><?php esc_html_e( 'The plugin verifies the sender and creates a forum reply', 'mfx-reply-by-email' ); ?></li>
                </ol>
            </div>

            <div class="mfx-help-card">
                <h3><?php esc_html_e( 'Testing', 'mfx-reply-by-email' ); ?></h3>
                <ol>
                    <li><?php esc_html_e( 'Subscribe to a forum topic', 'mfx-reply-by-email' ); ?></li>
                    <li><?php esc_html_e( 'Have someone post a reply (or use another account)', 'mfx-reply-by-email' ); ?></li>
                    <li><?php esc_html_e( 'You will receive an email notification', 'mfx-reply-by-email' ); ?></li>
                    <li><?php esc_html_e( 'Reply directly to that email', 'mfx-reply-by-email' ); ?></li>
                    <li><?php esc_html_e( 'Your reply should appear in the forum!', 'mfx-reply-by-email' ); ?></li>
                </ol>
            </div>
        </div>
        <?php
    }

    public function render_bounce_report_tab() {
        $bounced_users = get_users( array(
            'meta_query' => array(
                array(
                    'key'     => MFX_Reply_Bounce_Sync::BOUNCE_META_KEY,
                    'compare' => 'EXISTS',
                ),
            ),
            'orderby'    => 'display_name',
            'order'      => 'ASC',
        ) );

        $count = count( $bounced_users );
        ?>
        <div class="mfx-bounce-report">
            <h2><?php esc_html_e( 'Bounced Email Addresses', 'mfx-reply-by-email' ); ?></h2>
            <p><?php echo esc_html( sprintf( __( '%d bounced user(s) found.', 'mfx-reply-by-email' ), $count ) ); ?></p>

            <?php if ( $count > 0 ) : ?>
                <div class="mfx-bounce-toolbar" style="margin-bottom: 15px;">
                    <button type="button" class="button" id="mfx-export-bounces">
                        <?php esc_html_e( 'Export CSV', 'mfx-reply-by-email' ); ?>
                    </button>
                    <button type="button" class="button" id="mfx-clear-all-bounces" style="margin-left: 5px;">
                        <?php esc_html_e( 'Clear All Bounces', 'mfx-reply-by-email' ); ?>
                    </button>
                </div>

                <table class="widefat fixed striped" id="mfx-bounce-table">
                    <thead>
                        <tr>
                            <th style="width: 22%;"><?php esc_html_e( 'Name', 'mfx-reply-by-email' ); ?></th>
                            <th style="width: 28%;"><?php esc_html_e( 'Email', 'mfx-reply-by-email' ); ?></th>
                            <th style="width: 14%;"><?php esc_html_e( 'Role', 'mfx-reply-by-email' ); ?></th>
                            <th style="width: 18%;"><?php esc_html_e( 'Bounced Since', 'mfx-reply-by-email' ); ?></th>
                            <th style="width: 18%;"><?php esc_html_e( 'Action', 'mfx-reply-by-email' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $bounced_users as $user ) :
                            $bounced_raw = get_user_meta( $user->ID, MFX_Reply_Bounce_Sync::BOUNCE_META_KEY, true );
                            $bounced_date = ( '1' === $bounced_raw ) ? '—' : date_i18n( 'M j, Y', strtotime( $bounced_raw ) );
                        ?>
                            <tr data-user-id="<?php echo esc_attr( $user->ID ); ?>">
                                <td><?php echo esc_html( $user->display_name ); ?></td>
                                <td><?php echo esc_html( $user->user_email ); ?></td>
                                <td><?php echo esc_html( implode( ', ', $user->roles ) ); ?></td>
                                <td><?php echo esc_html( $bounced_date ); ?></td>
                                <td>
                                    <button type="button" class="button button-small mfx-clear-bounce"
                                            data-user-id="<?php echo esc_attr( $user->ID ); ?>">
                                        <?php esc_html_e( 'Clear', 'mfx-reply-by-email' ); ?>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else : ?>
                <p class="description"><?php esc_html_e( 'No bounced users found. Bounces are synced daily from Postmark.', 'mfx-reply-by-email' ); ?></p>
            <?php endif; ?>
        </div>
        <?php
    }

    public function ajax_export_bounces() {
        check_ajax_referer( 'mfx_reply_admin', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        $bounced_users = get_users( array(
            'meta_query' => array(
                array(
                    'key'     => MFX_Reply_Bounce_Sync::BOUNCE_META_KEY,
                    'compare' => 'EXISTS',
                ),
            ),
            'orderby'    => 'display_name',
            'order'      => 'ASC',
        ) );

        $rows = array();
        $rows[] = array( 'Name', 'Email', 'Role', 'Bounced Since' );

        foreach ( $bounced_users as $user ) {
            $bounced_raw  = get_user_meta( $user->ID, MFX_Reply_Bounce_Sync::BOUNCE_META_KEY, true );
            $bounced_date = ( '1' === $bounced_raw ) ? '' : date_i18n( 'Y-m-d', strtotime( $bounced_raw ) );

            $rows[] = array(
                $user->display_name,
                $user->user_email,
                implode( ', ', $user->roles ),
                $bounced_date,
            );
        }

        wp_send_json_success( array( 'rows' => $rows ) );
    }

    public function ajax_clear_bounce() {
        check_ajax_referer( 'mfx_reply_admin', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        $user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;

        if ( ! $user_id ) {
            wp_send_json_error( 'Invalid user ID' );
        }

        delete_user_meta( $user_id, MFX_Reply_Bounce_Sync::BOUNCE_META_KEY );

        wp_send_json_success();
    }

    public function ajax_clear_all_bounces() {
        check_ajax_referer( 'mfx_reply_admin', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized' );
        }

        delete_metadata( 'user', 0, MFX_Reply_Bounce_Sync::BOUNCE_META_KEY, '', true );

        wp_send_json_success();
    }
}
