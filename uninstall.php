<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

function mfx_reply_uninstall_cleanup() {
    $options = array(
        'mfx_reply_enabled',
        'mfx_reply_debug_mode',
        'mfx_reply_secret_key',
        'mfx_reply_provider',
        'mfx_postmark_inbound_hash',
        'mfx_sendgrid_inbound_address',
        'mfx_sendgrid_webhook_key',
        'mfx_mailgun_inbound_address',
        'mfx_mailgun_api_key',
        'mfx_ses_inbound_address',
        'mfx_ses_topic_arn',
        'mfx_postmark_server_token',
        'mfx_reply_token_expiry_days',
        'mfx_reply_admin_notices',
    );

    foreach ( $options as $option ) {
        delete_option( $option );
    }

    $timestamp = wp_next_scheduled( 'mfx_reply_bounce_sync' );
    if ( $timestamp ) {
        wp_unschedule_event( $timestamp, 'mfx_reply_bounce_sync' );
    }

    delete_metadata( 'user', 0, '_mfx_email_bounced', '', true );
}

mfx_reply_uninstall_cleanup();
