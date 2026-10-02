<?php
/**
 * Which workspace and site the key belongs to.
 *
 * @package Formcrier
 */

namespace Formcrier\WP;

use Formcrier\WP\Api\Client;
use Formcrier\WP\Api\Response;

defined( 'ABSPATH' ) || exit;

/**
 * Caches GET /me for ten minutes, picks the Formcrier site for this WordPress
 * site, and remembers when the key or plan stops sending working.
 */
final class Connection {

	const CACHE = 'formcrier_me';

	const BLOCKED = 'formcrier_blocked';

	/**
	 * The /me answer, from the cache unless $refresh.
	 *
	 * @param bool $refresh Ask the API again.
	 * @return array{ok: bool, error?: string, message?: string, workspace?: array<string, mixed>, key?: array<string, mixed>, sites?: list<array<string, mixed>>}
	 */
	public static function get( bool $refresh = false ): array {
		$cached = get_transient( self::CACHE );
		if ( ! $refresh && is_array( $cached ) ) {
			return $cached;
		}

		$response = ( new Client() )->me();
		$result   = $response->ok()
			? array_merge( array( 'ok' => true ), $response->body )
			: array(
				'ok'      => false,
				'error'   => $response->error_code(),
				'message' => $response->message(),
			);

		if ( $response->ok() ) {
			delete_option( self::BLOCKED );
		} elseif ( $response->blocks_sending() ) {
			self::block( $response );
		}

		// Don't hammer the API while it's unreachable, but check again soon.
		set_transient( self::CACHE, $result, $response->ok() || $response->blocks_sending() ? 10 * MINUTE_IN_SECONDS : MINUTE_IN_SECONDS );

		return $result;
	}

	/**
	 * Forgets the cached answer (after the key changes).
	 */
	public static function forget(): void {
		delete_transient( self::CACHE );
		delete_option( self::BLOCKED );
	}

	/**
	 * The Formcrier site this WordPress site sends to: the one chosen in the
	 * settings, else the one whose domain matches this site's, else the only one.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function site(): ?array {
		$me    = self::get();
		$sites = isset( $me['sites'] ) && is_array( $me['sites'] ) ? $me['sites'] : array();
		if ( array() === $sites ) {
			return null;
		}

		$chosen = Settings::site_id();
		$host   = self::normalise_host( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );

		foreach ( $sites as $site ) {
			if ( '' !== $chosen && ( $site['id'] ?? '' ) === $chosen ) {
				return $site;
			}
		}

		foreach ( $sites as $site ) {
			if ( self::normalise_host( (string) ( $site['domain'] ?? '' ) ) === $host ) {
				return $site;
			}
		}

		return 1 === count( $sites ) ? $sites[0] : null;
	}

	/**
	 * Whether alerts should still go out when the site's own email failed.
	 */
	public static function alert_on_mail_failure(): bool {
		$site = self::site();

		return null === $site || ! empty( $site['alert_on_mail_failure'] );
	}

	/**
	 * Why sending is stopped (a bad key, or a plan that refuses the request), if it is.
	 *
	 * @return array{error: string, message: string}|null
	 */
	public static function blocked(): ?array {
		$blocked = get_option( self::BLOCKED );

		// A refusal only counts for the key that was refused, so a new key in wp-config.php works at once.
		if ( ! is_array( $blocked ) || ( $blocked['key'] ?? '' ) !== self::key_id() ) {
			return null;
		}

		return array(
			'error'   => (string) $blocked['error'],
			'message' => (string) $blocked['message'],
		);
	}

	/**
	 * Stops sending until the key or plan changes.
	 *
	 * @param Response $response The refusal.
	 */
	public static function block( Response $response ): void {
		update_option(
			self::BLOCKED,
			array(
				'error'   => $response->error_code(),
				'message' => $response->message(),
				'key'     => self::key_id(),
			),
			false
		);
	}

	/**
	 * Identifies the current key without storing it.
	 */
	private static function key_id(): string {
		return substr( hash( 'sha256', Settings::api_key() ), 0, 16 );
	}

	/**
	 * The same host with or without www.
	 *
	 * @param string $host A host name.
	 */
	private static function normalise_host( string $host ): string {
		return (string) preg_replace( '/^www\./', '', strtolower( $host ) );
	}
}
