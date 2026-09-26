<?php
/**
 * Ninja Forms.
 *
 * @package Formcrier
 */

namespace Formcrier\WP\Adapters;

use Formcrier\WP\Capture;
use Formcrier\WP\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * Ninja Forms (3.x). `ninja_forms_after_submission` fires after a successful
 * submission, with each field's key, label, type and value. Ref: nf-{id}.
 * Keys: the field keys.
 */
final class NinjaForms implements Adapter {

	/** Field types that aren't content (the script skips the same). */
	const SKIP = '/submit|html|hr|hidden|password|captcha|spam|note|creditcard/';

	/**
	 * {@inheritDoc}
	 */
	public function key(): string {
		return 'ninjaforms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Ninja Forms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return function_exists( 'Ninja_Forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'ninja_forms_after_submission', array( $this, 'submitted' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function save_hooks(): array {
		return array( 'ninja_forms_save_form' );
	}

	/**
	 * A successful submission.
	 *
	 * @param array<string, mixed> $data The submission.
	 */
	public function submitted( $data ): void {
		if ( ! is_array( $data ) || empty( $data['form_id'] ) ) {
			return;
		}

		$title   = (string) ( $data['settings']['title'] ?? '' );
		$capture = new Capture( $this->key(), 'nf-' . $data['form_id'], $title );

		foreach ( (array) ( $data['fields'] ?? array() ) as $id => $field ) {
			$type = (string) ( $field['type'] ?? '' );
			if ( preg_match( self::SKIP, $type ) ) {
				continue;
			}

			$key   = (string) ( $field['key'] ?? $id );
			$value = $field['value'] ?? '';
			if ( 'file_upload' === $type ) {
				$value = array_map( static fn( $url ) => wp_basename( (string) $url ), (array) $value );
			}

			$capture->add( $key, (string) ( $field['label'] ?? '' ), $type, $value );
		}

		Queue::push( $capture );
	}

	/**
	 * {@inheritDoc}
	 */
	public function forms(): array {
		$forms = array();

		foreach ( (array) Ninja_Forms()->form()->get_forms() as $form ) {
			$id     = $form->get_id();
			$fields = array();
			foreach ( (array) Ninja_Forms()->form( $id )->get_fields() as $field ) {
				$type = (string) $field->get_setting( 'type' );
				if ( ! preg_match( self::SKIP, $type ) ) {
					$fields[] = array(
						'key'   => (string) $field->get_setting( 'key' ),
						'label' => (string) $field->get_setting( 'label' ),
						'type'  => Capture::type( $type ),
					);
				}
			}

			$forms[] = array(
				'ref'    => 'nf-' . $id,
				'name'   => (string) $form->get_setting( 'title' ),
				'fields' => $fields,
			);
		}

		return $forms;
	}
}
