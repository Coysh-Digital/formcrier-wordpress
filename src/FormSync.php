<?php
/**
 * Keeps Formcrier's list of this site's forms up to date.
 *
 * @package Formcrier
 */

namespace Formcrier\WP;

use Formcrier\WP\Api\Client;
use Formcrier\WP\Api\Response;

defined( 'ABSPATH' ) || exit;

/**
 * Sends every form from the active form plugins to PUT /forms/sync, so they
 * appear in the dashboard with switches, and caches which are switched on.
 * Runs when the settings are saved, a minute after a form is saved, and twice a day.
 */
final class FormSync {

	const HOOK = 'formcrier_sync_forms';

	const SOON_HOOK = 'formcrier_sync_forms_soon';

	const OPTION = 'formcrier_forms';

	const SYNCED_AT = 'formcrier_forms_synced_at';

	/** How long a "switched off" answer is trusted before checking again. */
	const FRESH_FOR = 600;

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'scheduled' ) );
		add_action( self::SOON_HOOK, array( self::class, 'scheduled' ) );

		if ( ! wp_next_scheduled( self::HOOK ) && '' !== Settings::api_key() ) {
			wp_schedule_event( time() + 300, 'twicedaily', self::HOOK );
		}

		add_action(
			'init',
			static function () {
				foreach ( Plugin::adapters() as $adapter ) {
					foreach ( $adapter->save_hooks() as $hook ) {
						add_action( $hook, array( self::class, 'soon' ) );
					}
				}
			},
			20
		);
	}

	/**
	 * Syncs in a minute (a form was saved; several saves make one sync).
	 */
	public static function soon(): void {
		if ( '' !== Settings::api_key() && ! wp_next_scheduled( self::SOON_HOOK ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::SOON_HOOK );
		}
	}

	/**
	 * The cron events.
	 */
	public static function scheduled(): void {
		self::run();
	}

	/**
	 * Sends the forms, and remembers Formcrier's answer.
	 */
	public static function run(): Response {
		$forms = array();
		foreach ( Plugin::adapters() as $adapter ) {
			foreach ( $adapter->forms() as $form ) {
				$forms[] = array(
					'external_ref' => $form['ref'],
					'name'         => '' !== $form['name'] ? $form['name'] : $form['ref'],
					'plugin'       => $adapter->key(),
					'fields'       => array_slice( $form['fields'], 0, 200 ),
				);
			}
		}

		$site    = Connection::site();
		$payload = array(
			'source' => 'wordpress',
			'forms'  => array_slice( $forms, 0, 200 ),
		);
		if ( null !== $site ) {
			$payload['site'] = $site['id'];
		}

		$response = ( new Client() )->sync_forms( $payload );

		if ( $response->ok() && isset( $response->body['forms'] ) && is_array( $response->body['forms'] ) ) {
			$known = array();
			foreach ( $response->body['forms'] as $form ) {
				$known[ (string) $form['external_ref'] ] = array(
					'id'      => (string) $form['id'],
					'name'    => (string) $form['name'],
					'enabled' => (bool) $form['enabled'],
				);
			}
			update_option( self::OPTION, $known, false );
			update_option( self::SYNCED_AT, time(), false );
		} elseif ( $response->blocks_sending() ) {
			Connection::block( $response );
		}

		return $response;
	}

	/**
	 * Formcrier's forms by ref: ID, name and whether alerts are on.
	 *
	 * @return array<string, array{id: string, name: string, enabled: bool}>
	 */
	public static function known(): array {
		$known = get_option( self::OPTION, array() );

		return is_array( $known ) ? $known : array();
	}

	/**
	 * Whether a form's submissions should be sent, from what we last heard. Forms
	 * Formcrier hasn't seen yet are sent, and Formcrier decides (it adds them,
	 * switched off unless the site listens to all forms).
	 *
	 * @param string $ref Form reference.
	 */
	public static function is_enabled( string $ref ): bool {
		$known = self::known();

		return ! isset( $known[ $ref ] ) || $known[ $ref ]['enabled'];
	}

	/**
	 * Whether a switched-off answer is recent enough to trust.
	 */
	public static function is_fresh(): bool {
		return time() - (int) get_option( self::SYNCED_AT, 0 ) < self::FRESH_FOR;
	}

	/**
	 * Whether to send, checking with Formcrier first when a form looked switched off
	 * but we haven't asked for a while (it may have been switched on in the dashboard).
	 * Runs from the queue, never while the visitor waits.
	 *
	 * @param string $ref Form reference.
	 */
	public static function should_send( string $ref ): bool {
		if ( self::is_enabled( $ref ) ) {
			return true;
		}

		if ( ! self::is_fresh() ) {
			self::run();
		}

		return self::is_enabled( $ref );
	}

	/**
	 * Remembers a switch flipped on the settings screen.
	 *
	 * @param string $ref     Form reference.
	 * @param bool   $enabled On or off.
	 */
	public static function remember( string $ref, bool $enabled ): void {
		$known = self::known();
		if ( isset( $known[ $ref ] ) ) {
			$known[ $ref ]['enabled'] = $enabled;
			update_option( self::OPTION, $known, false );
		}
	}
}
