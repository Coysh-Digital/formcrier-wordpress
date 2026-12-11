<?php
// Unit tests cover the plugin's pure logic, without loading WordPress.
define( 'ABSPATH', __DIR__ . '/' );
define( 'FORMCRIER_VERSION', '1.1.0' );

require __DIR__ . '/../vendor/autoload.php';

// The few WordPress functions the pure logic calls.
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	/**
	 * As wp-includes/formatting.php: strips tags and the content of script and style elements.
	 *
	 * @param string $text          HTML.
	 * @param bool   $remove_breaks Collapse whitespace too.
	 */
	function wp_strip_all_tags( $text, $remove_breaks = false ) {
		$text = (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text );
		$text = strip_tags( $text );
		if ( $remove_breaks ) {
			$text = (string) preg_replace( '/[\r\n\t ]+/', ' ', $text );
		}

		return trim( $text );
	}
}
