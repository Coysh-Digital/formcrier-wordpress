<?php
/**
 * The Formcrier API client.
 *
 * @package Formcrier
 */

namespace Formcrier\WP\Api;

use Formcrier\WP\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Talks to the secret-key API (/api/v1) with the WordPress HTTP API.
 */
final class Client {

	/**
	 * GET /me: the key's workspace, plan and sites.
	 */
	public function me(): Response {
		return $this->request( 'GET', '/me' );
	}

	/**
	 * POST /submissions.
	 *
	 * @param array<string, mixed> $payload         The submission.
	 * @param string               $idempotency_key Same on every retry, so a submission is never alerted twice.
	 */
	public function submit( array $payload, string $idempotency_key ): Response {
		return $this->request( 'POST', '/submissions', $payload, array( 'Idempotency-Key' => $idempotency_key ) );
	}

	/**
	 * PUT /forms/sync: registers this site's forms, and says which are switched on.
	 *
	 * @param array<string, mixed> $payload Source, site and forms.
	 */
	public function sync_forms( array $payload ): Response {
		return $this->request( 'PUT', '/forms/sync', $payload );
	}

	/**
	 * PATCH /forms/{id}: switch a form on or off.
	 *
	 * @param string $form_id Formcrier's form ID.
	 * @param bool   $enabled On or off.
	 */
	public function set_form_enabled( string $form_id, bool $enabled ): Response {
		return $this->request( 'PATCH', '/forms/' . rawurlencode( $form_id ), array( 'enabled' => $enabled ) );
	}

	/**
	 * POST /test: a test alert to every connected destination.
	 */
	public function test_alert(): Response {
		return $this->request( 'POST', '/test', array() );
	}

	/**
	 * A request with the key.
	 *
	 * @param string                    $method  HTTP method.
	 * @param string                    $path    Path under /api/v1.
	 * @param array<string, mixed>|null $body    JSON body.
	 * @param array<string, string>     $headers Extra headers.
	 */
	private function request( string $method, string $path, ?array $body = null, array $headers = array() ): Response {
		$key = Settings::api_key();
		if ( '' === $key ) {
			return new Response(
				401,
				array(
					'error'   => 'no_key',
					'message' => __( 'Add your Formcrier secret key first.', 'formcrier' ),
				)
			);
		}

		$args = array(
			'method'     => $method,
			'timeout'    => 5,
			'user-agent' => 'Formcrier-WordPress/' . FORMCRIER_VERSION . '; ' . home_url(),
			'headers'    => array_merge(
				array(
					'Authorization' => 'Bearer ' . $key,
					'Accept'        => 'application/json',
				),
				$headers
			),
		);

		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = (string) wp_json_encode( (object) $body );
		}

		$result = wp_remote_request( Settings::api_url() . '/api/v1' . $path, $args );

		if ( is_wp_error( $result ) ) {
			return new Response( 0, array(), $result->get_error_message() );
		}

		$decoded = json_decode( (string) wp_remote_retrieve_body( $result ), true );

		return new Response( (int) wp_remote_retrieve_response_code( $result ), is_array( $decoded ) ? $decoded : array() );
	}
}
