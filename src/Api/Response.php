<?php
/**
 * An API response.
 *
 * @package Formcrier
 */

namespace Formcrier\WP\Api;

defined( 'ABSPATH' ) || exit;

/**
 * What came back from the Formcrier API, or why nothing did.
 */
final class Response {

	/**
	 * HTTP status, or 0 when the request never completed.
	 *
	 * @var int
	 */
	public $status;

	/**
	 * The decoded JSON body.
	 *
	 * @var array<string, mixed>
	 */
	public $body;

	/**
	 * A transport error (timeout, DNS…), when there was one.
	 *
	 * @var string|null
	 */
	public $transport_error;

	/**
	 * Constructor.
	 *
	 * @param int                  $status          HTTP status.
	 * @param array<string, mixed> $body            Decoded body.
	 * @param string|null          $transport_error Transport error.
	 */
	public function __construct( int $status, array $body = array(), ?string $transport_error = null ) {
		$this->status          = $status;
		$this->body            = $body;
		$this->transport_error = $transport_error;
	}

	/**
	 * A 2xx answer.
	 */
	public function ok(): bool {
		return $this->status >= 200 && $this->status < 300;
	}

	/**
	 * Worth trying again later: no answer, rate limited or a server error.
	 */
	public function retryable(): bool {
		return 0 === $this->status || 429 === $this->status || $this->status >= 500;
	}

	/**
	 * Formcrier refused the key, or the plan doesn't allow it: nothing will work until that changes.
	 * No key at all isn't a refusal.
	 */
	public function blocks_sending(): bool {
		return ( 401 === $this->status && 'no_key' !== $this->error_code() ) || ( 403 === $this->status && 'plan_upgrade_required' === $this->error_code() );
	}

	/**
	 * The API's error code, e.g. "unauthenticated".
	 */
	public function error_code(): string {
		if ( null !== $this->transport_error ) {
			return 'unreachable';
		}

		return isset( $this->body['error'] ) && is_string( $this->body['error'] ) ? $this->body['error'] : ( $this->ok() ? '' : 'http_' . $this->status );
	}

	/**
	 * A sentence for people.
	 */
	public function message(): string {
		if ( null !== $this->transport_error ) {
			return $this->transport_error;
		}

		return isset( $this->body['message'] ) && is_string( $this->body['message'] ) ? $this->body['message'] : 'HTTP ' . $this->status;
	}
}
