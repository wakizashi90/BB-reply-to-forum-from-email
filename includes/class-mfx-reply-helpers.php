<?php
/**
 * Helpers Class
 *
 * Utility functions for email processing.
 *
 * @package MFX_Reply_By_Email
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class MFX_Reply_Helpers
 *
 * Static helper functions for email content processing.
 */
class MFX_Reply_Helpers {

    /**
     * Clean email reply content
     *
     * Removes quoted text, signatures, and other unwanted content.
     *
     * @param string $content The raw email content.
     * @return string Cleaned content.
     */
    public static function clean_email_content( $content ) {
        if ( empty( $content ) ) {
            return '';
        }

        // Strip everything at and below our reply marker
        $content = self::remove_reply_marker( $content );

        // Remove common signature patterns
        $content = self::remove_signatures( $content );

        // Remove quoted reply text
        $content = self::remove_quoted_text( $content );

        // Clean up whitespace
        $content = self::clean_whitespace( $content );

        // Convert to safe HTML
        $content = self::convert_to_html( $content );

        return $content;
    }

    /**
     * Remove everything at and below the reply marker
     *
     * @param string $content The content.
     * @return string Content above the marker only.
     */
    private static function remove_reply_marker( $content ) {
        // Match the plain-text version of our marker that email clients produce
        $pattern = '/[\x{25BC}\x{2584}]*\s*To post your response,\s*click Reply and send your message\s*[\x{25BC}\x{2584}]*/u';

        if ( preg_match( $pattern, $content, $matches, PREG_OFFSET_CAPTURE ) ) {
            $content = substr( $content, 0, $matches[0][1] );
        }

        return $content;
    }

    /**
     * Remove email signatures
     *
     * @param string $content The content.
     * @return string Content without signatures.
     */
    private static function remove_signatures( $content ) {
        // Standard signature delimiter (-- followed by newline)
        $content = preg_replace( '/\r?\n--\s*\r?\n.*$/s', '', $content );

        // Mobile signatures
        $patterns = array(
            '/\r?\nSent from my (iPhone|iPad|Android|Galaxy|Samsung|Mobile|Pixel|OnePlus).*$/si',
            '/\r?\nGet Outlook for (iOS|Android).*$/si',
            '/\r?\nSent from Mail for Windows.*$/si',
            '/\r?\nSent via .* Mail.*$/si',
            '/\r?\nSent from Yahoo Mail.*$/si',
            '/\r?\nSent from AOL Mobile Mail.*$/si',
        );

        foreach ( $patterns as $pattern ) {
            $content = preg_replace( $pattern, '', $content );
        }

        return $content;
    }

    /**
     * Remove quoted reply text
     *
     * @param string $content The content.
     * @return string Content without quoted text.
     */
    private static function remove_quoted_text( $content ) {
        $lines       = explode( "\n", $content );
        $clean_lines = array();
        $in_quote    = false;

        foreach ( $lines as $line ) {
            $trimmed = trim( $line );

            // Check for quote markers
            if ( self::is_quote_header( $trimmed ) ) {
                $in_quote = true;
                continue;
            }

            // Lines starting with > are quoted
            if ( preg_match( '/^>+/', $trimmed ) ) {
                continue;
            }

            // Horizontal rules often precede quotes
            if ( preg_match( '/^[-_=]{5,}$/', $trimmed ) ) {
                $in_quote = true;
                continue;
            }

            // Skip lines after we hit a quote
            if ( $in_quote ) {
                continue;
            }

            $clean_lines[] = $line;
        }

        return implode( "\n", $clean_lines );
    }

    /**
     * Check if a line is a quote header
     *
     * @param string $line The line to check.
     * @return bool True if it's a quote header.
     */
    private static function is_quote_header( $line ) {
        $patterns = array(
            // Gmail/Standard
            '/^On .+ wrote:$/i',
            '/^On .+, .+ wrote:$/i',

            // Outlook
            '/^From: .+$/i',
            '/^-----Original Message-----$/i',
            '/^________________________________$/i',

            // Apple Mail
            '/^On .+ at .+, .+ wrote:$/i',

            // Generic
            '/^-{3,}\s*Original Message\s*-{3,}$/i',
            '/^-{3,}\s*Forwarded Message\s*-{3,}$/i',
        );

        foreach ( $patterns as $pattern ) {
            if ( preg_match( $pattern, $line ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Clean up whitespace in content
     *
     * @param string $content The content.
     * @return string Cleaned content.
     */
    private static function clean_whitespace( $content ) {
        // Normalize line endings
        $content = str_replace( "\r\n", "\n", $content );
        $content = str_replace( "\r", "\n", $content );

        // Remove excessive blank lines (more than 2 consecutive)
        $content = preg_replace( '/\n{3,}/', "\n\n", $content );

        // Trim leading/trailing whitespace
        $content = trim( $content );

        return $content;
    }

    /**
     * Convert plain text to HTML
     *
     * @param string $content The plain text content.
     * @return string HTML content.
     */
    private static function convert_to_html( $content ) {
        // Escape HTML entities
        $content = esc_html( $content );

        // Convert URLs to links
        $content = self::linkify_urls( $content );

        // Convert line breaks to paragraphs
        $content = wpautop( $content );

        return $content;
    }

    /**
     * Convert URLs in text to clickable links
     *
     * @param string $content The content.
     * @return string Content with linked URLs.
     */
    private static function linkify_urls( $content ) {
        // Match URLs
        $pattern = '/(https?:\/\/[^\s<>"\']+)/i';

        return preg_replace_callback( $pattern, function( $matches ) {
            $url = $matches[1];
            // Remove trailing punctuation that's not part of the URL
            $url = rtrim( $url, '.,;:!?)' );
            return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $url ) . '</a>';
        }, $content );
    }

    /**
     * Extract email address from "Name <email>" format
     *
     * @param string $from The From header value.
     * @return string Just the email address.
     */
    public static function extract_email_address( $from ) {
        if ( preg_match( '/<([^>]+)>/', $from, $matches ) ) {
            return trim( $matches[1] );
        }

        return trim( $from );
    }

    /**
     * Get the webhook URL for the active provider
     *
     * @return string The webhook URL.
     */
    public static function get_webhook_url() {
        $provider = MFX_Reply_Provider_Registry::get_active_provider();
        if ( $provider ) {
            return $provider->get_webhook_url();
        }
        // Fallback when no provider set yet
        return rest_url( 'mfx/v1/inbound/postmark' );
    }

    /**
     * Format file size for display
     *
     * @param int $bytes Size in bytes.
     * @return string Formatted size.
     */
    public static function format_file_size( $bytes ) {
        if ( $bytes >= 1048576 ) {
            return round( $bytes / 1048576, 2 ) . ' MB';
        } elseif ( $bytes >= 1024 ) {
            return round( $bytes / 1024, 2 ) . ' KB';
        }

        return $bytes . ' bytes';
    }

    /**
     * Format timestamp for display
     *
     * @param int $timestamp Unix timestamp.
     * @return string Formatted date/time.
     */
    public static function format_timestamp( $timestamp ) {
        return date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
    }

    /**
     * Store email message mapping for reply tracking
     *
     * Maps a Message-ID to topic_id and user info for later lookup when
     * processing inbound email replies. Supports multiple recipients per Message-ID.
     *
     * @param string $message_id The email Message-ID header value.
     * @param int    $topic_id   The forum topic ID.
     * @param int    $user_id    The recipient user ID.
     * @param int    $reply_id   The reply ID that triggered the notification (0 for topic notifications).
     * @return bool True on success.
     */
    public static function store_message_mapping( $message_id, $topic_id, $user_id, $reply_id = 0 ) {
        // Clean up the Message-ID (remove angle brackets if present)
        $message_id = self::clean_message_id( $message_id );

        if ( empty( $message_id ) ) {
            return false;
        }

        // Get user email for verification
        $user = get_user_by( 'id', $user_id );
        if ( ! $user ) {
            return false;
        }
        $user_email = strtolower( trim( $user->user_email ) );

        // Get expiry days from settings (default 30)
        $expiry_days = (int) mfx_reply_get_option( 'mfx_reply_token_expiry_days', 30 );
        $expiry      = $expiry_days * DAY_IN_SECONDS;

        // Store as transient with Message-ID as key
        // Support multiple recipients per Message-ID
        $key  = 'mfx_msg_' . md5( $message_id );
        $existing = get_transient( $key );

        if ( $existing && is_array( $existing ) && isset( $existing['recipients'] ) ) {
            // Add to existing recipients list
            $data = $existing;
            $data['recipients'][ $user_email ] = array(
                'user_id'  => intval( $user_id ),
                'topic_id' => intval( $topic_id ),
                'reply_id' => intval( $reply_id ),
            );
        } else {
            // Create new mapping with recipients array
            $data = array(
                'message_id' => $message_id,
                'topic_id'   => intval( $topic_id ), // Primary topic (all recipients same topic)
                'reply_id'   => intval( $reply_id ),  // Reply that triggered notification (for nesting)
                'created'    => time(),
                'recipients' => array(
                    $user_email => array(
                        'user_id'  => intval( $user_id ),
                        'topic_id' => intval( $topic_id ),
                        'reply_id' => intval( $reply_id ),
                    ),
                ),
            );
        }

        return set_transient( $key, $data, $expiry );
    }

    /**
     * Look up email message mapping by Message-ID and sender email
     *
     * @param string $message_id   The Message-ID to look up.
     * @param string $sender_email The sender's email address.
     * @return array|false Array with topic_id and user_id, or false if not found.
     */
    public static function get_message_mapping( $message_id, $sender_email = '' ) {
        $message_id = self::clean_message_id( $message_id );

        if ( empty( $message_id ) ) {
            return false;
        }

        $key  = 'mfx_msg_' . md5( $message_id );
        $data = get_transient( $key );

        if ( ! $data || ! is_array( $data ) ) {
            return false;
        }

        // If sender email provided, look up specific recipient
        if ( ! empty( $sender_email ) && isset( $data['recipients'] ) ) {
            $sender_email = strtolower( trim( $sender_email ) );
            if ( isset( $data['recipients'][ $sender_email ] ) ) {
                return array(
                    'topic_id'   => $data['recipients'][ $sender_email ]['topic_id'],
                    'user_id'    => $data['recipients'][ $sender_email ]['user_id'],
                    'reply_id'   => $data['recipients'][ $sender_email ]['reply_id'] ?? 0,
                    'message_id' => $data['message_id'],
                );
            }
            return false; // Sender not in recipients list
        }

        // Legacy format or no sender specified - return first/only mapping
        if ( isset( $data['user_id'] ) ) {
            return $data;
        }

        return false;
    }

    /**
     * Clean up a Message-ID value
     *
     * Removes angle brackets and whitespace.
     *
     * @param string $message_id The Message-ID.
     * @return string Cleaned Message-ID.
     */
    public static function clean_message_id( $message_id ) {
        // Remove angle brackets
        $message_id = preg_replace( '/^<|>$/', '', trim( $message_id ) );
        // Also handle multiple angle brackets
        $message_id = trim( $message_id, '<> ' );

        return $message_id;
    }

    /**
     * Extract In-Reply-To header from Postmark headers array
     *
     * @param array $headers Postmark Headers array with Name/Value pairs.
     * @return string|false The In-Reply-To value or false.
     */
    public static function get_in_reply_to_from_headers( $headers ) {
        if ( ! is_array( $headers ) ) {
            return false;
        }

        foreach ( $headers as $header ) {
            if ( isset( $header['Name'] ) && strtolower( $header['Name'] ) === 'in-reply-to' ) {
                return $header['Value'];
            }
        }

        // Also check References header as fallback
        foreach ( $headers as $header ) {
            if ( isset( $header['Name'] ) && strtolower( $header['Name'] ) === 'references' ) {
                // References can contain multiple Message-IDs, get the last one (most recent)
                $refs = preg_split( '/\s+/', trim( $header['Value'] ) );
                if ( ! empty( $refs ) ) {
                    return end( $refs );
                }
            }
        }

        return false;
    }
}
