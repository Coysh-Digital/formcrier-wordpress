<?php
/**
 * WPForms.
 *
 * @package Formcrier
 */

namespace Formcrier\WP\Adapters;

use Formcrier\WP\Capture;
use Formcrier\WP\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * WPForms (Lite and Pro, 1.8+). `wpforms_process_complete` fires after a
 * submission passes validation and spam checks. Ref: wpforms-{id}.
 * Keys: wpforms[fields][{field id}].
 */
final class WPForms implements Adapter {

	/** Field types that aren't content. */
	const SKIP = array( 'divider', 'html', 'pagebreak', 'captcha', 'content', 'entry-preview', 'layout', 'repeater', 'credit-card', 'stripe-credit-card', 'square', 'authorize_net', 'password', 'hidden' );

	/**
	 * {@inheritDoc}
	 */
	public function key(): string {
		return 'wpforms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'WPForms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return function_exists( 'wpforms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'wpforms_process_complete', array( $this, 'submitted' ), 10, 3 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function save_hooks(): array {
		return array( 'wpforms_builder_save_form' );
	}

	/**
	 * A completed submission.
	 *
	 * @param array<int|string, array<string, mixed>> $fields    Processed fields.
	 * @param array<string, mixed>                    $entry     The raw entry.
	 * @param array<string, mixed>                    $form_data The form.
	 */
	public function submitted( $fields, $entry, $form_data ): void {
		if ( ! is_array( $fields ) || ! is_array( $form_data ) || empty( $form_data['id'] ) ) {
			return;
		}

		$capture = new Capture( $this->key(), 'wpforms-' . $form_data['id'], (string) ( $form_data['settings']['form_title'] ?? '' ) );

		foreach ( $fields as $id => $field ) {
			$type = (string) ( $field['type'] ?? '' );
			if ( in_array( $type, self::SKIP, true ) ) {
				continue;
			}

			$value = $field['value'] ?? '';
			if ( 'file-upload' === $type ) {
				$value = array_map( static fn( $url ) => wp_basename( (string) $url ), (array) preg_split( '/\R/', (string) $value ) );
			}

			$capture->add( 'wpforms[fields][' . ( $field['id'] ?? $id ) . ']', (string) ( $field['name'] ?? '' ), $type, $value );
		}

		Queue::push( $capture );
	}

	/**
	 * {@inheritDoc}
	 */
	public function forms(): array {
		$forms = array();
		$posts = wpforms()->form->get(
			'',
			array(
				'posts_per_page' => 200, // phpcs:ignore WordPress.WP.PostsPerPage -- Formcrier takes up to 200 forms per site.
				'cap'            => false, // Syncs run from cron, with no user.
			)
		); // phpcs:ignore WordPress.WP.PostsPerPage -- Formcrier takes up to 200 forms per site.

		foreach ( is_array( $posts ) ? $posts : array() as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}

			$data   = function_exists( 'wpforms_decode' ) ? wpforms_decode( $post->post_content ) : json_decode( $post->post_content, true );
			$fields = array();
			foreach ( (array) ( $data['fields'] ?? array() ) as $id => $field ) {
				$type = (string) ( $field['type'] ?? '' );
				if ( ! in_array( $type, self::SKIP, true ) ) {
					$fields[] = array(
						'key'   => 'wpforms[fields][' . ( $field['id'] ?? $id ) . ']',
						'label' => (string) ( $field['label'] ?? '' ),
						'type'  => Capture::type( $type ),
					);
				}
			}

			$forms[] = array(
				'ref'    => 'wpforms-' . $post->ID,
				'name'   => (string) $post->post_title,
				'fields' => $fields,
			);
		}

		return $forms;
	}
}
