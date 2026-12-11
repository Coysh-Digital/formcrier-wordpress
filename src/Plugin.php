<?php
/**
 * Wires the plugin together.
 *
 * @package Formcrier
 */

namespace Formcrier\WP;

use Formcrier\WP\Adapters\Adapter;
use Formcrier\WP\Admin\SettingsPage;

defined( 'ABSPATH' ) || exit;

/**
 * Boots the adapters for the form plugins that are active, the queue and the settings screen.
 */
final class Plugin {

	/**
	 * Every adapter we ship, by key. The keys match the listener script's adapter names.
	 *
	 * @var array<string, class-string<Adapter>>
	 */
	const ADAPTERS = array(
		'cf7'          => Adapters\ContactForm7::class,
		'gravityforms' => Adapters\GravityForms::class,
		'ninjaforms'   => Adapters\NinjaForms::class,
		'wpforms'      => Adapters\WPForms::class,
		'fluentforms'  => Adapters\FluentForms::class,
		'elementor'    => Adapters\Elementor::class,
		'formidable'   => Adapters\Formidable::class,
		'woocommerce'  => Adapters\WooCommerce::class,
	);

	/**
	 * Adapters whose form plugin is active.
	 *
	 * @var array<string, Adapter>|null
	 */
	private static $active = null;

	/**
	 * Runs on plugins_loaded.
	 */
	public static function boot(): void {
		Queue::maybe_install();
		Queue::register();
		FormSync::register();
		ScriptGuard::register();

		// WooCommerce asks for this before init, earlier than the adapters register.
		add_action( 'before_woocommerce_init', array( Adapters\WooCommerce::class, 'declare_compatibility' ) );

		// Form plugins load in any order, so look for them once everything has loaded.
		add_action(
			'init',
			static function () {
				foreach ( self::adapters() as $adapter ) {
					$adapter->register();
				}
			},
			20
		);

		if ( is_admin() ) {
			SettingsPage::register();
		}
	}

	/**
	 * The adapters for form plugins that are installed and active.
	 *
	 * @return array<string, Adapter>
	 */
	public static function adapters(): array {
		if ( null === self::$active ) {
			self::$active = array();
			foreach ( self::ADAPTERS as $key => $class ) {
				$adapter = new $class();
				if ( $adapter->is_active() ) {
					self::$active[ $key ] = $adapter;
				}
			}
		}

		return self::$active;
	}

	/**
	 * Activation: create the queue table and schedule housekeeping.
	 */
	public static function activate(): void {
		Queue::install();
		Queue::schedule_housekeeping();
	}

	/**
	 * Deactivation: stop our scheduled events (the queue table stays until uninstall).
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( Queue::RETRY_HOOK );
		wp_clear_scheduled_hook( Queue::HOUSEKEEPING_HOOK );
		wp_clear_scheduled_hook( FormSync::HOOK );
		wp_clear_scheduled_hook( FormSync::SOON_HOOK );
	}
}
