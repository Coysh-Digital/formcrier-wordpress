<?php
/**
 * Settings → Formcrier.
 *
 * @package Formcrier
 */

namespace Formcrier\WP\Admin;

use Formcrier\WP\Api\Client;
use Formcrier\WP\Connection;
use Formcrier\WP\FormSync;
use Formcrier\WP\Log;
use Formcrier\WP\Plugin;
use Formcrier\WP\Queue;
use Formcrier\WP\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * The settings screen: the key and connection, the forms with a switch each,
 * a test alert, double-alert protection and recent sends. Every action posts
 * to admin-post.php and redirects back with a notice.
 */
final class SettingsPage {

	const SLUG = 'formcrier';

	const CAPABILITY = 'manage_options';

	/**
	 * The screen's hook suffix, from add_options_page().
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'admin_post_formcrier_save', array( self::class, 'save' ) );
		add_action( 'admin_post_formcrier_toggle', array( self::class, 'toggle' ) );
		add_action( 'admin_post_formcrier_sync', array( self::class, 'sync' ) );
		add_action( 'admin_post_formcrier_test', array( self::class, 'test' ) );
		add_action( 'admin_notices', array( self::class, 'blocked_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FORMCRIER_FILE ), array( self::class, 'action_links' ) );
	}

	/**
	 * Settings → Formcrier.
	 */
	public static function menu(): void {
		self::$hook = (string) add_options_page( 'Formcrier', 'Formcrier', self::CAPABILITY, self::SLUG, array( self::class, 'render' ) );
	}

	/**
	 * The screen's stylesheet, on this screen only.
	 *
	 * @param string $hook_suffix The current admin screen.
	 */
	public static function enqueue( $hook_suffix ): void {
		if ( '' === self::$hook || $hook_suffix !== self::$hook ) {
			return;
		}

		wp_enqueue_style( 'formcrier-settings', plugins_url( 'assets/settings.css', FORMCRIER_FILE ), array(), FORMCRIER_VERSION );
	}

	/**
	 * A "Settings" link on the Plugins screen.
	 *
	 * @param array<string, string> $links Existing links.
	 * @return array<string, string>
	 */
	public static function action_links( $links ): array {
		return array_merge( array( 'settings' => '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'formcrier' ) . '</a>' ), (array) $links );
	}

	/**
	 * The screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$formcrier_has_key    = '' !== Settings::api_key();
		$formcrier_connection = $formcrier_has_key ? Connection::get() : null;
		$formcrier_site       = $formcrier_has_key ? Connection::site() : null;
		$formcrier_known      = FormSync::known();
		$formcrier_groups     = array();

		if ( $formcrier_has_key && ! empty( $formcrier_connection['ok'] ) ) {
			// Refresh the list when the screen opens, if it's more than five minutes old.
			if ( false === get_transient( 'formcrier_synced_recently' ) ) {
				FormSync::run();
				set_transient( 'formcrier_synced_recently', 1, 5 * MINUTE_IN_SECONDS );
				$formcrier_known = FormSync::known();
			}

			foreach ( Plugin::adapters() as $adapter ) {
				$formcrier_groups[] = array(
					'label' => $adapter->label(),
					'forms' => $adapter->forms(),
				);
			}
		}

		$formcrier_notice  = self::take_notice();
		$formcrier_log     = Log::all();
		$formcrier_waiting = Queue::waiting();

		include FORMCRIER_DIR . '/views/settings.php';
	}

	/**
	 * Saves the key, the site and the script setting, then checks the key and syncs forms.
	 */
	public static function save(): void {
		self::authorise();
		check_admin_referer( 'formcrier_save' );

		$values = array(
			'site_id'     => isset( $_POST['site_id'] ) ? sanitize_text_field( wp_unslash( $_POST['site_id'] ) ) : '',
			'script_also' => ! empty( $_POST['script_also'] ),
		);

		if ( ! Settings::key_from_constant() && isset( $_POST['api_key'] ) ) {
			$key = trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) );
			// The field shows a placeholder once a key is saved; left empty, the saved key stays.
			if ( '' !== $key ) {
				if ( 0 !== strpos( $key, 'sk_live_' ) ) {
					self::finish( 'error', __( 'That isn\'t a secret key. Secret keys start with sk_live_. Make one in Formcrier under Integrations & API keys.', 'formcrier' ) );
				}
				$values['api_key'] = $key;
			} elseif ( ! empty( $_POST['remove_key'] ) ) {
				$values['api_key'] = '';
			}
		}

		Settings::update( $values );
		Connection::forget();

		if ( '' === Settings::api_key() ) {
			self::finish( 'success', __( 'Settings saved.', 'formcrier' ) );
		}

		$me = Connection::get( true );
		if ( empty( $me['ok'] ) ) {
			self::finish( 'error', (string) ( $me['message'] ?? __( 'Formcrier could not be reached.', 'formcrier' ) ) );
		}

		FormSync::run();
		set_transient( 'formcrier_synced_recently', 1, 5 * MINUTE_IN_SECONDS );

		/* translators: %s: workspace name */
		self::finish( 'success', sprintf( __( 'Connected to %s.', 'formcrier' ), (string) ( $me['workspace']['name'] ?? 'Formcrier' ) ) );
	}

	/**
	 * Switches a form on or off in Formcrier.
	 */
	public static function toggle(): void {
		self::authorise();
		check_admin_referer( 'formcrier_toggle' );

		$ref     = isset( $_POST['ref'] ) ? sanitize_text_field( wp_unslash( $_POST['ref'] ) ) : '';
		$enabled = ! empty( $_POST['enabled'] );
		$known   = FormSync::known();

		if ( ! isset( $known[ $ref ] ) ) {
			FormSync::run();
			$known = FormSync::known();
		}
		if ( ! isset( $known[ $ref ] ) ) {
			self::finish( 'error', __( 'Formcrier doesn\'t know that form yet. Press Sync forms and try again.', 'formcrier' ) );
		}

		$response = ( new Client() )->set_form_enabled( $known[ $ref ]['id'], $enabled );
		if ( ! $response->ok() ) {
			self::finish( 'error', $response->message() );
		}

		FormSync::remember( $ref, $enabled );
		self::finish(
			'success',
			$enabled
				/* translators: %s: form name */
				? sprintf( __( 'Alerts are on for %s.', 'formcrier' ), $known[ $ref ]['name'] )
				/* translators: %s: form name */
				: sprintf( __( 'Alerts are off for %s.', 'formcrier' ), $known[ $ref ]['name'] )
		);
	}

	/**
	 * Syncs forms now.
	 */
	public static function sync(): void {
		self::authorise();
		check_admin_referer( 'formcrier_sync' );

		$response = FormSync::run();
		set_transient( 'formcrier_synced_recently', 1, 5 * MINUTE_IN_SECONDS );

		self::finish( $response->ok() ? 'success' : 'error', $response->ok() ? __( 'Forms synced.', 'formcrier' ) : $response->message() );
	}

	/**
	 * Sends a test alert to every connected destination.
	 */
	public static function test(): void {
		self::authorise();
		check_admin_referer( 'formcrier_test' );

		$response = ( new Client() )->test_alert();
		if ( ! $response->ok() ) {
			self::finish( 'error', $response->message() );
		}

		$sent   = (int) ( $response->body['sent'] ?? 0 );
		$failed = (array) ( $response->body['failed'] ?? array() );

		if ( 0 === $sent ) {
			self::finish( 'error', (string) ( $failed[0]['message'] ?? __( 'The test alert wasn\'t sent.', 'formcrier' ) ) );
		}

		/* translators: %d: number of alerts */
		self::finish( 'success', sprintf( _n( '%d test alert sent. Check your phone.', '%d test alerts sent. Check each destination.', $sent, 'formcrier' ), $sent ) );
	}

	/**
	 * A warning on the Plugins screen and the dashboard when sending has stopped.
	 */
	public static function blocked_notice(): void {
		$screen  = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$blocked = Connection::blocked();

		if ( null === $blocked || ! current_user_can( self::CAPABILITY ) || ! $screen || ! in_array( $screen->id, array( 'plugins', 'dashboard' ), true ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error is-dismissible"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
			esc_html__( 'Formcrier isn\'t sending form submissions.', 'formcrier' ),
			esc_html( $blocked['message'] ),
			esc_url( self::url() ),
			esc_html__( 'Check the settings', 'formcrier' )
		);
	}

	/**
	 * The screen's URL.
	 */
	public static function url(): string {
		return admin_url( 'options-general.php?page=' . self::SLUG );
	}

	/**
	 * Stops anyone who can't manage options. Each action checks its nonce right after.
	 */
	private static function authorise(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You can\'t change Formcrier\'s settings.', 'formcrier' ), 403 );
		}
	}

	/**
	 * Redirects back to the screen with a notice.
	 *
	 * @param string $type    "success" or "error".
	 * @param string $message The notice.
	 * @return never
	 */
	private static function finish( string $type, string $message ): void {
		set_transient(
			'formcrier_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			MINUTE_IN_SECONDS
		);

		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * The notice from the last action, once.
	 *
	 * @return array{type: string, message: string}|null
	 */
	private static function take_notice(): ?array {
		$key    = 'formcrier_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		delete_transient( $key );

		return is_array( $notice ) ? $notice : null;
	}
}
