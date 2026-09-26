<?php
/**
 * Gravity Forms.
 *
 * @package Formcrier
 */

namespace Formcrier\WP\Adapters;

use Formcrier\WP\Capture;
use Formcrier\WP\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * Gravity Forms (2.5+). `gform_after_submission` fires once the entry is saved;
 * spam entries are skipped. Ref: gf-{id}. Keys: input_{field id}, with
 * multi-input fields (name, address) joined into one value.
 */
final class GravityForms implements Adapter {

	/** Field types that aren't content. */
	const SKIP = array( 'html', 'section', 'page', 'captcha', 'password', 'creditcard', 'hidden' );

	/**
	 * {@inheritDoc}
	 */
	public function key(): string {
		return 'gravityforms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Gravity Forms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return class_exists( 'GFAPI' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'gform_after_submission', array( $this, 'submitted' ), 10, 2 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function save_hooks(): array {
		return array( 'gform_after_save_form' );
	}

	/**
	 * A saved entry.
	 *
	 * @param array<string, mixed> $entry The entry.
	 * @param array<string, mixed> $form  The form.
	 */
	public function submitted( $entry, $form ): void {
		if ( ! is_array( $entry ) || ! is_array( $form ) || 'spam' === ( $entry['status'] ?? '' ) ) {
			return;
		}

		$capture = new Capture( $this->key(), 'gf-' . $form['id'], (string) ( $form['title'] ?? '' ) );

		foreach ( (array) ( $form['fields'] ?? array() ) as $field ) {
			if ( ! is_object( $field ) ) {
				continue;
			}

			$type = (string) ( method_exists( $field, 'get_input_type' ) ? $field->get_input_type() : ( $field->type ?? '' ) );
			if ( in_array( $type, self::SKIP, true ) ) {
				continue;
			}

			$value = method_exists( $field, 'get_value_export' ) ? $field->get_value_export( $entry, (string) $field->id, true ) : ( $entry[ (string) $field->id ] ?? '' );
			if ( 'fileupload' === $type ) {
				$value = self::file_names( $value );
			}

			$capture->add( 'input_' . $field->id, self::label_of( $field ), $type, $value );
		}

		$capture->page_url   = isset( $entry['source_url'] ) ? (string) $entry['source_url'] : null;
		$capture->ip         = isset( $entry['ip'] ) ? (string) $entry['ip'] : null;
		$capture->user_agent = isset( $entry['user_agent'] ) ? (string) $entry['user_agent'] : null;

		Queue::push( $capture );
	}

	/**
	 * {@inheritDoc}
	 */
	public function forms(): array {
		$forms = array();

		foreach ( (array) \GFAPI::get_forms() as $form ) {
			$fields = array();
			foreach ( (array) ( $form['fields'] ?? array() ) as $field ) {
				$type = (string) ( method_exists( $field, 'get_input_type' ) ? $field->get_input_type() : $field->type );
				if ( ! in_array( $type, self::SKIP, true ) ) {
					$fields[] = array(
						'key'   => 'input_' . $field->id,
						'label' => self::label_of( $field ),
						'type'  => Capture::type( $type ),
					);
				}
			}

			$forms[] = array(
				'ref'    => 'gf-' . $form['id'],
				'name'   => (string) ( $form['title'] ?? '' ),
				'fields' => $fields,
			);
		}

		return $forms;
	}

	/**
	 * A field's label, or its admin label when the label is hidden.
	 *
	 * @param object $field A GF_Field.
	 */
	private static function label_of( $field ): string {
		$label = (string) ( $field->label ?? '' );

		return '' !== $label ? $label : (string) ( $field->adminLabel ?? '' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	}

	/**
	 * File names from a file field's URLs (Formcrier doesn't take the files themselves yet).
	 *
	 * @param mixed $value URL, comma-separated URLs or a JSON list of URLs.
	 * @return list<string>
	 */
	private static function file_names( $value ): array {
		$urls = is_string( $value ) ? json_decode( $value, true ) : $value;
		if ( ! is_array( $urls ) ) {
			$urls = preg_split( '/\s*,\s*/', (string) $value );
		}

		return array_values( array_filter( array_map( static fn( $url ) => wp_basename( (string) wp_parse_url( (string) $url, PHP_URL_PATH ) ), (array) $urls ) ) );
	}
}
