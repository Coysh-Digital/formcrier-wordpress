<?php
/**
 * Recent sends.
 *
 * @package Formcrier
 */

namespace Formcrier\WP;

defined( 'ABSPATH' ) || exit;

/**
 * The last 50 sends for the settings screen: form name, outcome and time. Never
 * what the visitor entered.
 */
final class Log {

	const OPTION = 'formcrier_log';

	const KEEP = 50;

	/**
	 * Records a send.
	 *
	 * @param string $form   Form name.
	 * @param string $status "sent" or "failed".
	 * @param string $detail Why it failed.
	 */
	public static function add( string $form, string $status, string $detail = '' ): void {
		$log = self::all();
		array_unshift(
			$log,
			array(
				'form'   => substr( $form, 0, 190 ),
				'status' => $status,
				'detail' => substr( $detail, 0, 190 ),
				'at'     => time(),
			)
		);

		update_option( self::OPTION, array_slice( $log, 0, self::KEEP ), false );
	}

	/**
	 * Newest first.
	 *
	 * @return list<array{form: string, status: string, detail: string, at: int}>
	 */
	public static function all(): array {
		$log = get_option( self::OPTION, array() );

		return is_array( $log ) ? array_values( $log ) : array();
	}
}
