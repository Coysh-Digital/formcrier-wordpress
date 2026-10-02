<?php
/**
 * Strips what Formcrier must never receive.
 *
 * @package Formcrier
 */

namespace Formcrier\WP;

defined( 'ABSPATH' ) || exit;

/**
 * A copy of Formcrier's server-side filter (App\Ingestion\SensitiveDataFilter),
 * applied before anything leaves this site: passwords, payment card numbers
 * (Luhn), CSRF, nonce and captcha tokens. tests/Fixtures/sensitive-fields.json
 * is shared with the server, so keep the two in step.
 */
final class SensitiveDataFilter {

	/** Field names (lower-cased) that are tokens, never content. */
	const TOKEN_FIELDS = array(
		'_token',
		'csrf_token',
		'csrfmiddlewaretoken',
		'_csrf',
		'authenticity_token',
		'__requestverificationtoken',
		'craft_csrf_token',
		'_wpnonce',
		'_wp_http_referer',
		'nonce',
		'_nonce',
		'g-recaptcha-response',
		'h-captcha-response',
		'cf-turnstile-response',
		'frc-captcha-solution',
		'recaptcha_token',
		'recaptcha',
		'_wpcf7',
		'_wpcf7_version',
		'_wpcf7_locale',
		'_wpcf7_unit_tag',
		'_wpcf7_container_post',
		'_wpcf7_posted_data_hash',
		'gform_submit',
		'gform_unique_id',
		'state_1',
		'is_submit_1',
		'gform_target_page_number_1',
		'gform_source_page_number_1',
		'gform_field_values',
		'wpforms[nonce]',
		'action',
	);

	/** Field-name patterns for card details and secrets. */
	const SECRET_NAME = '/pass(word|wd|phrase|code)|^(pass|pwd|pin)$|card.?(number|no|num)|^cc.?(num|number|no)?$|cvv|cvc|^csc$|security.?code|(card|cc).?exp|iban|sort.?code|account.?(number|no|num)/i';

	/**
	 * The fields that may be sent.
	 *
	 * @param list<array{key: string, label: string, type: string, value: string}> $fields Fields.
	 * @return list<array{key: string, label: string, type: string, value: string}>
	 */
	public static function filter( array $fields ): array {
		return array_values( array_filter( $fields, array( self::class, 'allowed' ) ) );
	}

	/**
	 * Whether one field may be sent.
	 *
	 * @param array{key: string, label: string, type: string, value: string} $field A field.
	 */
	public static function allowed( array $field ): bool {
		$key   = $field['key'];
		$value = $field['value'];

		if ( 'password' === $field['type'] ) {
			return false;
		}

		if ( in_array( strtolower( $key ), self::TOKEN_FIELDS, true ) || preg_match( '/(nonce|captcha|csrf|_token$)/i', $key ) ) {
			return false;
		}

		if ( preg_match( self::SECRET_NAME, $key ) && '' !== $value && str_word_count( $value ) <= 4 ) {
			return false;
		}

		return ! self::contains_card_number( $value );
	}

	/**
	 * A 13–19 digit run (spaces and dashes allowed) that passes the Luhn check.
	 *
	 * @param string $value A value.
	 */
	public static function contains_card_number( string $value ): bool {
		if ( ! preg_match_all( '/(?<!\d)(?:\d[ -]?){12,18}\d(?!\d)/', $value, $matches ) ) {
			return false;
		}

		foreach ( $matches[0] as $candidate ) {
			$digits = (string) preg_replace( '/\D/', '', $candidate );
			if ( strlen( $digits ) >= 13 && strlen( $digits ) <= 19 && self::luhn( $digits ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The Luhn check.
	 *
	 * @param string $digits Digits only.
	 */
	public static function luhn( string $digits ): bool {
		$sum    = 0;
		$double = false;

		for ( $i = strlen( $digits ) - 1; $i >= 0; $i-- ) {
			$d = (int) $digits[ $i ];
			if ( $double ) {
				$d *= 2;
				if ( $d > 9 ) {
					$d -= 9;
				}
			}
			$sum   += $d;
			$double = ! $double;
		}

		return 0 === $sum % 10;
	}
}
