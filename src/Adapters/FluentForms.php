<?php
/**
 * Fluent Forms.
 *
 * @package Formcrier
 */

namespace Formcrier\WP\Adapters;

use Formcrier\WP\Capture;
use Formcrier\WP\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * Fluent Forms (5.x). `fluentform/submission_inserted` fires once the entry is
 * saved, with the posted data keyed by each field's name attribute. Labels come
 * from the form's field definitions. Ref: ff-{id}. Keys: the name attributes.
 */
final class FluentForms implements Adapter {

	/** Elements that aren't content. */
	const SKIP = array( 'custom_html', 'section_break', 'recaptcha', 'hcaptcha', 'turnstile', 'input_password', 'shortcode', 'action_hook', 'form_step', 'custom_submit_button', 'input_hidden', 'payment_method', 'multi_payment_component', 'custom_payment_component', 'item_quantity_component', 'payment_summary_component', 'payment_coupon' );

	/**
	 * {@inheritDoc}
	 */
	public function key(): string {
		return 'fluentforms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Fluent Forms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return defined( 'FLUENTFORM' ) || defined( 'FLUENTFORM_VERSION' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'fluentform/submission_inserted', array( $this, 'submitted' ), 10, 3 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function save_hooks(): array {
		return array( 'fluentform/after_form_update' );
	}

	/**
	 * A saved entry.
	 *
	 * @param int                  $entry_id The entry.
	 * @param array<string, mixed> $data     Posted data.
	 * @param object               $form     The form row.
	 */
	public function submitted( $entry_id, $data, $form ): void {
		if ( ! is_array( $data ) || ! is_object( $form ) || empty( $form->id ) ) {
			return;
		}

		$capture = new Capture( $this->key(), 'ff-' . $form->id, (string) ( $form->title ?? '' ) );

		foreach ( self::fields( (string) ( $form->form_fields ?? '' ) ) as $field ) {
			$value = $data[ $field['key'] ] ?? '';
			if ( 'input_name' === $field['element'] && is_array( $value ) ) {
				$value = implode( ' ', array_filter( array_map( 'strval', $value ) ) );
			} elseif ( in_array( $field['element'], array( 'input_file', 'input_image' ), true ) ) {
				$value = array_map( static fn( $url ) => wp_basename( (string) $url ), (array) $value );
			}

			$capture->add( $field['key'], $field['label'], $field['element'], $value );
		}

		Queue::push( $capture );
	}

	/**
	 * {@inheritDoc}
	 */
	public function forms(): array {
		global $wpdb;

		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Fluent Forms keeps its forms in its own table, with no API to list them from cron.
			$wpdb->prepare(
				'SELECT id, title, form_fields FROM %i WHERE status = %s ORDER BY id LIMIT %d',
				$wpdb->prefix . 'fluentform_forms',
				'published',
				200
			)
		);
		$forms = array();

		foreach ( (array) $rows as $row ) {
			$forms[] = array(
				'ref'    => 'ff-' . $row->id,
				'name'   => (string) $row->title,
				'fields' => array_map(
					static fn( array $f ) => array(
						'key'   => $f['key'],
						'label' => $f['label'],
						'type'  => Capture::type( $f['element'] ),
					),
					self::fields( (string) $row->form_fields )
				),
			);
		}

		return $forms;
	}

	/**
	 * The form's content fields, in order, from its JSON definition (containers flattened).
	 *
	 * @param string $json The form_fields column.
	 * @return list<array{key: string, label: string, element: string}>
	 */
	public static function fields( string $json ): array {
		$definition = json_decode( $json, true );
		$out        = array();
		$walk       = static function ( array $items ) use ( &$walk, &$out ) {
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}

				foreach ( (array) ( $item['columns'] ?? array() ) as $column ) {
					$walk( (array) ( $column['fields'] ?? array() ) );
				}

				$element = (string) ( $item['element'] ?? '' );
				$name    = (string) ( $item['attributes']['name'] ?? '' );
				if ( '' === $name || in_array( $element, self::SKIP, true ) ) {
					continue;
				}

				$label = (string) ( $item['settings']['label'] ?? '' );
				if ( '' === $label ) {
					$label = (string) ( $item['settings']['admin_field_label'] ?? '' );
				}

				$out[] = array(
					'key'     => $name,
					'label'   => '' !== $label ? $label : ( 'input_name' === $element ? 'Name' : '' ),
					'element' => $element,
				);
			}
		};

		$walk( is_array( $definition ) ? (array) ( $definition['fields'] ?? array() ) : array() );

		return $out;
	}
}
