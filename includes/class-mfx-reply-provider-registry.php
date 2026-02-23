<?php
/**
 * Provider Registry Class
 *
 * Manages email provider instances.
 *
 * @package MFX_Reply_By_Email
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class MFX_Reply_Provider_Registry
 *
 * Static registry that holds all registered email providers.
 */
class MFX_Reply_Provider_Registry {

	/**
	 * Registered provider instances, keyed by slug.
	 *
	 * @var MFX_Reply_Provider[]
	 */
	private static $providers = array();

	/**
	 * Register all built-in providers.
	 */
	public static function init() {
		self::register( new MFX_Reply_Provider_Postmark() );
		self::register( new MFX_Reply_Provider_Sendgrid() );
		self::register( new MFX_Reply_Provider_Mailgun() );
		self::register( new MFX_Reply_Provider_Ses() );

		/**
		 * Allow third-party plugins to register additional providers.
		 *
		 * Use MFX_Reply_Provider_Registry::register() to add a provider.
		 */
		do_action( 'mfx_reply_register_providers' );
	}

	/**
	 * Register a provider.
	 *
	 * @param MFX_Reply_Provider $provider Provider instance.
	 */
	public static function register( MFX_Reply_Provider $provider ) {
		self::$providers[ $provider->get_slug() ] = $provider;
	}

	/**
	 * Get the currently active provider instance.
	 *
	 * @return MFX_Reply_Provider|null
	 */
	public static function get_active_provider() {
		$slug = mfx_reply_get_option( 'mfx_reply_provider', 'postmark' );
		return self::get_provider( $slug );
	}

	/**
	 * Get a provider by slug.
	 *
	 * @param string $slug Provider slug.
	 * @return MFX_Reply_Provider|null
	 */
	public static function get_provider( $slug ) {
		return self::$providers[ $slug ] ?? null;
	}

	/**
	 * Get all registered providers.
	 *
	 * @return MFX_Reply_Provider[]
	 */
	public static function get_all_providers() {
		return self::$providers;
	}

	/**
	 * Get provider choices for a dropdown (slug => name).
	 *
	 * @return array
	 */
	public static function get_choices() {
		$choices = array();
		foreach ( self::$providers as $slug => $provider ) {
			$choices[ $slug ] = $provider->get_name();
		}
		return $choices;
	}
}
