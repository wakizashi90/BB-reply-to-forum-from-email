<?php
/**
 * Logger Class
 *
 * Handles logging to dedicated log files.
 *
 * @package MFX_Reply_By_Email
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class MFX_Reply_Logger
 *
 * Manages logging to dedicated files with log levels and rotation.
 */
class MFX_Reply_Logger {

    /**
     * Log levels
     */
    const LEVEL_INFO    = 'INFO';
    const LEVEL_WARNING = 'WARNING';
    const LEVEL_ERROR   = 'ERROR';
    const LEVEL_DEBUG   = 'DEBUG';

    /**
     * Log directory path
     *
     * @var string
     */
    private $log_dir;

    /**
     * Constructor
     */
    public function __construct() {
        $upload_dir    = wp_upload_dir();
        $this->log_dir = $upload_dir['basedir'] . '/mfx-reply-logs';

        // Ensure log directory exists
        $this->ensure_log_directory();
    }

    /**
     * Log an info message
     *
     * @param string $message The message to log.
     * @param array  $context Additional context data.
     */
    public function info( $message, $context = array() ) {
        $this->log( self::LEVEL_INFO, $message, $context );
    }

    /**
     * Log a warning message
     *
     * @param string $message The message to log.
     * @param array  $context Additional context data.
     */
    public function warning( $message, $context = array() ) {
        $this->log( self::LEVEL_WARNING, $message, $context );
    }

    /**
     * Log an error message
     *
     * @param string $message The message to log.
     * @param array  $context Additional context data.
     */
    public function error( $message, $context = array() ) {
        $this->log( self::LEVEL_ERROR, $message, $context );
    }

    /**
     * Log a debug message (only in debug mode)
     *
     * @param string $message The message to log.
     * @param array  $context Additional context data.
     */
    public function debug( $message, $context = array() ) {
        if ( mfx_reply_is_debug() ) {
            $this->log( self::LEVEL_DEBUG, $message, $context );
        }
    }

    /**
     * Write a log entry
     *
     * @param string $level   Log level.
     * @param string $message The message.
     * @param array  $context Additional context.
     */
    private function log( $level, $message, $context = array() ) {
        // Skip if not enabled and not an error
        if ( ! mfx_reply_is_enabled() && $level !== self::LEVEL_ERROR ) {
            return;
        }

        $log_file = $this->get_log_file_path();
        $timestamp = current_time( 'Y-m-d H:i:s' );

        // Format context
        $context_string = '';
        if ( ! empty( $context ) ) {
            $context_string = ' | ' . wp_json_encode( $context, JSON_UNESCAPED_SLASHES );
        }

        // Format log entry
        $entry = sprintf(
            "[%s] [%s] %s%s\n",
            $timestamp,
            $level,
            $message,
            $context_string
        );

        // Write to file
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
        file_put_contents( $log_file, $entry, FILE_APPEND | LOCK_EX );

        // Also log to WordPress debug log if WP_DEBUG_LOG is enabled
        if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
            error_log( '[MFX Reply] ' . $entry );
        }
    }

    /**
     * Get the current log file path
     *
     * @return string Log file path.
     */
    private function get_log_file_path() {
        $date = current_time( 'Y-m-d' );
        return $this->log_dir . '/mfx-reply-' . $date . '.log';
    }

    /**
     * Ensure log directory exists with protection
     */
    private function ensure_log_directory() {
        if ( ! file_exists( $this->log_dir ) ) {
            wp_mkdir_p( $this->log_dir );

            // Create .htaccess
            $htaccess = $this->log_dir . '/.htaccess';
            if ( ! file_exists( $htaccess ) ) {
                file_put_contents( $htaccess, "Order deny,allow\nDeny from all" );
            }

            // Create index.php
            $index = $this->log_dir . '/index.php';
            if ( ! file_exists( $index ) ) {
                file_put_contents( $index, '<?php // Silence is golden.' );
            }
        }
    }

    /**
     * Get log entries from a specific file or today's log
     *
     * @param string $date Optional date in Y-m-d format.
     * @param int    $limit Number of entries to return (from end).
     * @return array Log entries.
     */
    public function get_entries( $date = null, $limit = 100 ) {
        if ( null === $date ) {
            $date = current_time( 'Y-m-d' );
        }

        $log_file = $this->log_dir . '/mfx-reply-' . $date . '.log';

        if ( ! file_exists( $log_file ) ) {
            return array();
        }

        $content = file_get_contents( $log_file );
        $lines   = explode( "\n", trim( $content ) );

        // Return last N entries
        if ( count( $lines ) > $limit ) {
            $lines = array_slice( $lines, -$limit );
        }

        return array_reverse( $lines ); // Newest first
    }

    /**
     * Get list of available log files
     *
     * @return array List of log files with dates.
     */
    public function get_log_files() {
        $files = glob( $this->log_dir . '/mfx-reply-*.log' );

        if ( ! $files ) {
            return array();
        }

        $log_files = array();

        foreach ( $files as $file ) {
            $filename = basename( $file );
            if ( preg_match( '/mfx-reply-(\d{4}-\d{2}-\d{2})\.log/', $filename, $matches ) ) {
                $log_files[] = array(
                    'date'     => $matches[1],
                    'filename' => $filename,
                    'size'     => filesize( $file ),
                    'path'     => $file,
                );
            }
        }

        // Sort by date descending
        usort( $log_files, function( $a, $b ) {
            return strcmp( $b['date'], $a['date'] );
        } );

        return $log_files;
    }

    /**
     * Clear all log files
     *
     * @return bool Success status.
     */
    public function clear_logs() {
        $files = glob( $this->log_dir . '/mfx-reply-*.log' );

        if ( ! $files ) {
            return true;
        }

        foreach ( $files as $file ) {
            unlink( $file );
        }

        $this->info( 'Logs cleared by admin' );

        return true;
    }

    /**
     * Clear log files older than X days
     *
     * @param int $days Number of days to keep.
     * @return int Number of files deleted.
     */
    public function cleanup_old_logs( $days = 30 ) {
        $files   = glob( $this->log_dir . '/mfx-reply-*.log' );
        $deleted = 0;
        $cutoff  = strtotime( "-{$days} days" );

        if ( ! $files ) {
            return 0;
        }

        foreach ( $files as $file ) {
            if ( filemtime( $file ) < $cutoff ) {
                unlink( $file );
                $deleted++;
            }
        }

        if ( $deleted > 0 ) {
            $this->info( "Cleaned up {$deleted} old log files" );
        }

        return $deleted;
    }

    /**
     * Get log directory path
     *
     * @return string
     */
    public function get_log_dir() {
        return $this->log_dir;
    }
}
