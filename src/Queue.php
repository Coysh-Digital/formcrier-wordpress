<?php
/**
 * Sends submissions without making the visitor wait, and retries.
 *
 * @package Formcrier
 */

namespace Formcrier\WP;

use Formcrier\WP\Api\Client;
use Formcrier\WP\Api\Response;

defined( 'ABSPATH' ) || exit;

/**
 * Captured submissions go into the {prefix}formcrier_queue table first, so
 * nothing is lost if Formcrier can't be reached. They're sent at the end of the
 * request (after the visitor has their answer, where the server allows it) and
 * retried by WP-Cron with backoff. A row is deleted once sent, or given up on.
 */
final class Queue {

	const DB_VERSION = '1';

	const RETRY_HOOK = 'formcrier_retry';

	const HOUSEKEEPING_HOOK = 'formcrier_housekeeping';

	/** Seconds to wait before each retry. */
	const BACKOFF = array( 60, 300, 1800, 7200, 21600 );

	/**
	 * Row IDs to send when this request ends.
	 *
	 * @var list<int>
	 */
	private static $pending = array();

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( self::RETRY_HOOK, array( self::class, 'process_due' ) );
		add_action( self::HOUSEKEEPING_HOOK, array( self::class, 'housekeeping' ) );

		if ( ! wp_next_scheduled( self::HOUSEKEEPING_HOOK ) ) {
			self::schedule_housekeeping();
		}
	}

	/**
	 * Hourly: send anything due whose retry event went missing.
	 */
	public static function schedule_housekeeping(): void {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::HOUSEKEEPING_HOOK );
	}

	/**
	 * The queue table's name.
	 */
	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'formcrier_queue';
	}

	/**
	 * Creates or updates the table (also per site on multisite, the first time the plugin runs there).
	 */
	public static function install(): void {
		global $wpdb;

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$table = self::table();

		dbDelta(
			$wpdb->prepare(
				"CREATE TABLE %i (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				uuid char(36) NOT NULL,
				form_name varchar(190) NOT NULL DEFAULT '',
				payload longtext NOT NULL,
				attempts smallint(5) unsigned NOT NULL DEFAULT 0,
				next_attempt_at datetime NOT NULL,
				last_error varchar(190) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY uuid (uuid),
				KEY next_attempt_at (next_attempt_at)
			) ",
				$table
			) . $wpdb->get_charset_collate() . ';'
		);

		update_option( 'formcrier_db_version', self::DB_VERSION );
	}

	/**
	 * Installs the table if this site hasn't got it yet.
	 */
	public static function maybe_install(): void {
		if ( get_option( 'formcrier_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Queues a submission from an adapter, and sends it when this request ends.
	 *
	 * @param Capture     $capture         The submission.
	 * @param string|null $idempotency_key A stable key for something that must be sent once (an order, a booking). Without one, every push is a new submission.
	 */
	public static function push( Capture $capture, ?string $idempotency_key = null ): void {
		global $wpdb;

		if ( '' === Settings::api_key() ) {
			return;
		}

		$blocked = Connection::blocked();
		if ( null !== $blocked ) {
			Log::add( $capture->name, 'failed', $blocked['message'] );

			return;
		}

		// Forms switched off in Formcrier aren't sent, like the script. Unknown forms are: Formcrier adds them.
		// An old "off" is checked again from the queue (send()), in case it was switched on since.
		if ( ! FormSync::is_enabled( $capture->ref ) && FormSync::is_fresh() ) {
			return;
		}

		$capture->page_url   = $capture->page_url ?? self::referer();
		$capture->ip         = $capture->ip ?? self::server( 'REMOTE_ADDR' );
		$capture->user_agent = $capture->user_agent ?? self::server( 'HTTP_USER_AGENT' );

		$site  = Connection::site();
		$now   = current_time( 'mysql', true );
		$saved = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own queue table.
			self::table(),
			array(
				'uuid'            => null !== $idempotency_key && '' !== $idempotency_key ? self::uuid_for( home_url() . '|' . $idempotency_key ) : wp_generate_uuid4(),
				'form_name'       => substr( $capture->name, 0, 190 ),
				'payload'         => (string) wp_json_encode( $capture->payload( null !== $site ? (string) $site['id'] : Settings::site_id() ) ),
				'attempts'        => 0,
				'next_attempt_at' => $now,
				'created_at'      => $now,
			)
		);

		if ( ! $saved ) {
			return;
		}

		if ( array() === self::$pending ) {
			add_action( 'shutdown', array( self::class, 'flush' ), 1000 );
		}
		self::$pending[] = (int) $wpdb->insert_id;
	}

	/**
	 * A UUID that's the same every time for the same input (version 5 layout, SHA-1 of the input).
	 * The queue's unique key then refuses a second copy, and Formcrier's Idempotency-Key header
	 * stops one that was sent before.
	 *
	 * @param string $input What identifies the thing, including the site.
	 */
	public static function uuid_for( string $input ): string {
		$hex = substr( sha1( 'formcrier|' . $input ), 0, 32 );

		return sprintf(
			'%s-%s-5%s-%s%s-%s',
			substr( $hex, 0, 8 ),
			substr( $hex, 8, 4 ),
			substr( $hex, 13, 3 ),
			dechex( ( hexdec( $hex[16] ) & 0x3 ) | 0x8 ),
			substr( $hex, 17, 3 ),
			substr( $hex, 20, 12 )
		);
	}

	/**
	 * Sends this request's submissions once the visitor has their answer.
	 */
	public static function flush(): void {
		if ( function_exists( 'fastcgi_finish_request' ) && ! self::is_cli() ) {
			fastcgi_finish_request();
		}

		$ids           = self::$pending;
		self::$pending = array();

		foreach ( $ids as $id ) {
			self::send( $id );
		}
	}

	/**
	 * Sends every row that's due (WP-Cron).
	 */
	public static function process_due(): void {
		global $wpdb;

		$table = self::table();
		$ids   = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own queue table.
			$wpdb->prepare( 'SELECT id FROM %i WHERE next_attempt_at <= %s ORDER BY id LIMIT 50', $table, current_time( 'mysql', true ) )
		);

		foreach ( $ids as $id ) {
			self::send( (int) $id );
		}

		self::schedule_next_retry();
	}

	/**
	 * Housekeeping: anything overdue gets sent.
	 */
	public static function housekeeping(): void {
		self::process_due();
	}

	/**
	 * Sends one row, then deletes it or schedules a retry.
	 *
	 * @param int $id Row ID.
	 */
	public static function send( int $id ): void {
		global $wpdb;

		$table = self::table();
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own queue table.
		if ( ! is_array( $row ) ) {
			return;
		}

		// Claim the row so an overlapping cron run doesn't send it at the same time.
		$claimed = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own queue table.
			$table,
			array( 'next_attempt_at' => gmdate( 'Y-m-d H:i:s', time() + 120 ) ),
			array(
				'id'              => $id,
				'next_attempt_at' => $row['next_attempt_at'],
			)
		);
		if ( 1 !== $claimed ) {
			return;
		}

		$payload = json_decode( (string) $row['payload'], true );
		$payload = is_array( $payload ) ? $payload : array();

		if ( ! FormSync::should_send( (string) ( $payload['form']['external_ref'] ?? '' ) ) ) {
			$wpdb->delete( $table, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own queue table.

			return;
		}

		$response = ( new Client() )->submit( $payload, (string) $row['uuid'] );
		$attempts = (int) $row['attempts'] + 1;
		$outcome  = self::outcome( $response, $attempts );

		if ( 'retry' === $outcome ) {
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own queue table.
				$table,
				array(
					'attempts'        => $attempts,
					'next_attempt_at' => gmdate( 'Y-m-d H:i:s', time() + self::BACKOFF[ $attempts - 1 ] ),
					'last_error'      => substr( $response->message(), 0, 190 ),
				),
				array( 'id' => $id )
			);
			self::schedule_next_retry();

			return;
		}

		$wpdb->delete( $table, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own queue table.

		if ( $response->blocks_sending() ) {
			Connection::block( $response );
		}

		Log::add( (string) $row['form_name'], 'sent' === $outcome ? 'sent' : 'failed', 'sent' === $outcome ? '' : $response->message() );
	}

	/**
	 * What to do after an attempt: "sent", "retry" or "failed".
	 *
	 * @param Response $response The API's answer.
	 * @param int      $attempts Attempts so far, including this one.
	 */
	public static function outcome( Response $response, int $attempts ): string {
		if ( $response->ok() ) {
			return 'sent';
		}

		return $response->retryable() && $attempts <= count( self::BACKOFF ) ? 'retry' : 'failed';
	}

	/**
	 * Waiting submissions (for the settings screen).
	 */
	public static function waiting(): int {
		global $wpdb;
		$table = self::table();

		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own queue table.
	}

	/**
	 * Schedules a cron run for the next row that's due.
	 */
	private static function schedule_next_retry(): void {
		global $wpdb;
		$table = self::table();
		$next  = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(next_attempt_at) FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin's own queue table.

		if ( ! $next ) {
			return;
		}

		$at        = max( time() + 30, (int) strtotime( $next . ' UTC' ) );
		$scheduled = wp_next_scheduled( self::RETRY_HOOK );
		if ( $scheduled && $scheduled <= $at ) {
			return;
		}

		if ( $scheduled ) {
			wp_unschedule_event( $scheduled, self::RETRY_HOOK );
		}
		wp_schedule_single_event( $at, self::RETRY_HOOK );
	}

	/**
	 * The page the form was on: AJAX form plugins post to admin-ajax or the REST API, so it's the referer.
	 */
	private static function referer(): ?string {
		$referer = wp_get_raw_referer();

		return $referer ? esc_url_raw( $referer ) : null;
	}

	/**
	 * A $_SERVER value, sanitised.
	 *
	 * @param string $key Server variable.
	 */
	private static function server( string $key ): ?string {
		if ( ! isset( $_SERVER[ $key ] ) || ! is_string( $_SERVER[ $key ] ) ) {
			return null;
		}

		return sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
	}

	/**
	 * Running from WP-CLI or the command line.
	 */
	private static function is_cli(): bool {
		return 'cli' === PHP_SAPI;
	}
}
