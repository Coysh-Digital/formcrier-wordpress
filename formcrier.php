<?php
/**
 * Plugin Name:       Formcrier
 * Plugin URI:        https://formcrier.com/integrations/wordpress
 * Description:       Get your website's form submissions and paid WooCommerce orders on WhatsApp, SMS, Telegram, Slack, Teams or email within seconds. Works with Contact Form 7, Gravity Forms, Ninja Forms, WPForms, Fluent Forms, Elementor Pro forms, Formidable Forms and WooCommerce.
 * Version:           1.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Formcrier
 * Author URI:        https://formcrier.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       formcrier
 *
 * @package Formcrier
 */

defined( 'ABSPATH' ) || exit;

define( 'FORMCRIER_VERSION', '1.1.0' );
define( 'FORMCRIER_FILE', __FILE__ );
define( 'FORMCRIER_DIR', __DIR__ );

spl_autoload_register(
	static function ( $class_name ) {
		if ( 0 !== strpos( $class_name, 'Formcrier\\WP\\' ) ) {
			return;
		}

		$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class_name, strlen( 'Formcrier\\WP\\' ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( __FILE__, array( \Formcrier\WP\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Formcrier\WP\Plugin::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \Formcrier\WP\Plugin::class, 'boot' ) );
