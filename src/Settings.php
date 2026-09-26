<?php
/**
 * The plugin's settings.
 *
 * @package Formcrier
 */

namespace Formcrier\WP;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the formcrier_settings option. The key and API URL can also
 * come from constants in wp-config.php, which then win.
 */
final class Settings {

	const OPTION = 'formcrier_settings';

	const DEFAULT_API_URL = 'https://api.formcrier.com';

	/**
	 * The secret key (sk_live_…), from FORMCRIER_API_KEY or the settings screen.
	 */
	public static function api_key(): string {
		if ( self::key_from_constant() ) {
			return trim( (string) constant( 'FORMCRIER_API_KEY' ) );
		}

		return (string) self::get( 'api_key', '' );
	}

	/**
	 * Whether FORMCRIER_API_KEY is set in wp-config.php (the field is then locked).
	 */
	public static function key_from_constant(): bool {
		return defined( 'FORMCRIER_API_KEY' ) && '' !== trim( (string) constant( 'FORMCRIER_API_KEY' ) );
	}

	/**
	 * The API's base URL. FORMCRIER_API_URL points it at staging or a local copy.
	 */
	public static function api_url(): string {
		$url = defined( 'FORMCRIER_API_URL' ) ? (string) constant( 'FORMCRIER_API_URL' ) : (string) getenv( 'FORMCRIER_API_URL' );

		return rtrim( '' !== $url ? $url : self::DEFAULT_API_URL, '/' );
	}

	/**
	 * The Formcrier site ID submissions go to, when the key covers more than one site.
	 */
	public static function site_id(): string {
		return (string) self::get( 'site_id', '' );
	}

	/**
	 * Whether the Formcrier script is also installed on this site.
	 */
	public static function script_also_installed(): bool {
		return (bool) self::get( 'script_also', false );
	}

	/**
	 * A setting.
	 *
	 * @param string $key     Setting name.
	 * @param mixed  $fallback Value when unset.
	 * @return mixed
	 */
	public static function get( string $key, $fallback = null ) {
		$settings = get_option( self::OPTION, array() );

		return is_array( $settings ) && array_key_exists( $key, $settings ) ? $settings[ $key ] : $fallback;
	}

	/**
	 * Merges values into the settings.
	 *
	 * @param array<string, mixed> $values New values.
	 */
	public static function update( array $values ): void {
		$settings = get_option( self::OPTION, array() );
		update_option( self::OPTION, array_merge( is_array( $settings ) ? $settings : array(), $values ), false );
	}
}
