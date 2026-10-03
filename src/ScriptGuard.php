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

	const HANDLE = 'formcrier-script-guard';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Adds the list to the page's head, before the script loads.
	 */
	public static function enqueue(): void {
		if ( ! Settings::script_also_installed() || '' === Settings::api_key() ) {
			return;
		}

		$keys = array_keys( Plugin::adapters() );
		if ( array() === $keys ) {
			return;
		}

		// A handle with no file of its own, so the line goes out through the script API.
		wp_register_script( self::HANDLE, false, array(), FORMCRIER_VERSION, false );
		wp_add_inline_script( self::HANDLE, 'window.formcrierServer = ' . wp_json_encode( $keys ) . ';' );
		wp_enqueue_script( self::HANDLE );
	}
}
