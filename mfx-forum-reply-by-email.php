<?php
/**
 * Plugin Name: MFX Forum Reply by Email
 * Plugin URI:  https://community.techservealliance.org
 * Description: Reply to BuddyBoss forum notifications directly via email. Supports Postmark, SendGrid, Mailgun, and Amazon SES.
 * Version:     1.0.1
 * Author:      MemberFix
 * Author URI:  https://memberfix.rocks
 * License:     GPL-2.0+
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain: mfx-reply-by-email
 *
 * Requires PHP: 7.4
 * Requires at least: 5.8
 * Requires Plugins: buddyboss-platform
 *
 * @package MFX_Reply_By_Email
 */

defined( 'ABSPATH' ) || exit;
define( 'MFX_REPLY_VERSION', '1.0.2' );
define( 'MFX_REPLY_PLUGIN_FILE', __FILE__ );
define( 'MFX_REPLY_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MFX_REPLY_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'MFX_REPLY_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );


function mfx_reply_autoloader( $class_name ) {
    if ( strpos( $class_name, 'MFX_Reply' ) !== 0 ) {
        return;
    }

    $file_name = 'class-' . strtolower( str_replace( '_', '-', $class_name ) ) . '.php';

    $includes_path = MFX_REPLY_PLUGIN_DIR . 'includes/' . $file_name;
    if ( file_exists( $includes_path ) ) {
        require_once $includes_path;
        return;
    }

    $providers_path = MFX_REPLY_PLUGIN_DIR . 'includes/providers/' . $file_name;
    if ( file_exists( $providers_path ) ) {
        require_once $providers_path;
        return;
    }

    $admin_path = MFX_REPLY_PLUGIN_DIR . 'admin/' . $file_name;
    if ( file_exists( $admin_path ) ) {
        require_once $admin_path;
        return;
    }
}
spl_autoload_register( 'mfx_reply_autoloader' );


function mfx_reply_check_dependencies() {
    if ( ! function_exists( 'buddypress' ) || ! function_exists( 'bbp_get_topic' ) ) {
        return false;
    }
    return true;
}


function mfx_reply_dependency_notice() {
    ?>
    <div class="notice notice-error">
        <p>
            <strong><?php esc_html_e( 'MFX Forum Reply by Email', 'mfx-reply-by-email' ); ?>:</strong>
            <?php esc_html_e( 'This plugin requires BuddyBoss Platform with Forums enabled. Please install and activate BuddyBoss Platform first.', 'mfx-reply-by-email' ); ?>
        </p>
    </div>
    <?php
}


function mfx_reply_init() {
    if ( ! mfx_reply_check_dependencies() ) {
        add_action( 'admin_notices', 'mfx_reply_dependency_notice' );
        return;
    }

    $loader = new MFX_Reply_Loader();
    $loader->init();
}
add_action( 'plugins_loaded', 'mfx_reply_init', 20 );


function mfx_reply_activate() {
    $upload_dir = wp_upload_dir();
    $log_dir = $upload_dir['basedir'] . '/mfx-reply-logs';

    if ( ! file_exists( $log_dir ) ) {
        wp_mkdir_p( $log_dir );
    }

    $htaccess_file = $log_dir . '/.htaccess';
    if ( ! file_exists( $htaccess_file ) ) {
        file_put_contents( $htaccess_file, "Order deny,allow\nDeny from all" );
    }

    $index_file = $log_dir . '/index.php';
    if ( ! file_exists( $index_file ) ) {
        file_put_contents( $index_file, '<?php // Silence is golden.' );
    }

    $defaults = array(
        'mfx_reply_enabled'           => false,
        'mfx_reply_debug_mode'        => false,
        'mfx_reply_secret_key'        => '',
        'mfx_reply_provider'          => 'postmark',
        'mfx_postmark_inbound_hash'   => '',
        'mfx_reply_token_expiry_days' => 30,
        'mfx_reply_admin_notices'     => array(),
    );

    foreach ( $defaults as $option => $value ) {
        if ( get_option( $option ) === false ) {
            add_option( $option, $value );
        }
    }

    MFX_Reply_Bounce_Sync::register_cron();

    flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'mfx_reply_activate' );


function mfx_reply_deactivate() {
    MFX_Reply_Bounce_Sync::deregister_cron();

    flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'mfx_reply_deactivate' );


function mfx_reply_get_option( $key, $default = null ) {
    $value = get_option( $key, $default );
    return $value;
}


function mfx_reply_is_enabled() {
    return (bool) mfx_reply_get_option( 'mfx_reply_enabled', false );
}


function mfx_reply_is_debug() {
    return (bool) mfx_reply_get_option( 'mfx_reply_debug_mode', false );
}
