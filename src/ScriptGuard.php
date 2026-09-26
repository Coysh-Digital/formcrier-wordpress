<?php
/**
 * Stops double alerts when the Formcrier script is also on the site.
 *
 * @package Formcrier
 */

namespace Formcrier\WP;

defined( 'ABSPATH' ) || exit;

/**
 * Tells the listener script to leave the plugin's forms alone
 * (window.formcrierServer lists the form plugins the plugin sends for), so each
 * submission is sent once, from the server.
 */
final class ScriptGuard {

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'wp_head', array( self::class, 'print' ), 1 );
	}

	/**
	 * Prints the list before the script loads.
	 */
	public static function print(): void {
		if ( ! Settings::script_also_installed() || '' === Settings::api_key() ) {
			return;
		}

		$keys = array_keys( Plugin::adapters() );
		if ( array() === $keys ) {
			return;
		}

		wp_print_inline_script_tag( 'window.formcrierServer = ' . wp_json_encode( $keys ) . ';' );
	}
}
