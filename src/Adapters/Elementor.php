<?php
/**
 * Elementor Pro forms.
 *
 * @package Formcrier
 */

namespace Formcrier\WP\Adapters;

use Formcrier\WP\Capture;
use Formcrier\WP\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * Elementor Pro's Form widget (3.x). `elementor_pro/forms/new_record` fires
 * after validation, with the fields by their custom ID. Ref: el-{widget id}.
 * Keys: form_fields[{custom id}].
 */
final class Elementor implements Adapter {

	/** Field types that aren't content. */
	const SKIP = array( 'html', 'step', 'recaptcha', 'recaptcha_v3', 'honeypot', 'password', 'hidden' );

	/**
	 * {@inheritDoc}
	 */
	public function key(): string {
		return 'elementor';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Elementor Pro';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return defined( 'ELEMENTOR_PRO_VERSION' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'elementor_pro/forms/new_record', array( $this, 'submitted' ), 10, 2 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function save_hooks(): array {
		return array( 'elementor/editor/after_save' );
	}

	/**
	 * A new record.
	 *
	 * @param object $record  ElementorPro\Modules\Forms\Classes\Form_Record.
	 * @param object $handler The AJAX handler.
	 */
	public function submitted( $record, $handler ): void {
		if ( ! is_object( $record ) || ! method_exists( $record, 'get_form_settings' ) ) {
			return;
		}

		$id      = (string) $record->get_form_settings( 'id' );
		$capture = new Capture( $this->key(), 'el-' . $id, (string) $record->get_form_settings( 'form_name' ) );

		foreach ( (array) $record->get( 'fields' ) as $custom_id => $field ) {
			$type = (string) ( $field['type'] ?? '' );
			if ( in_array( $type, self::SKIP, true ) ) {
				continue;
			}

			$value = $field['value'] ?? '';
			if ( 'upload' === $type ) {
				$value = array_map( static fn( $url ) => wp_basename( trim( (string) $url ) ), explode( ',', (string) $value ) );
			}

			$capture->add( 'form_fields[' . ( $field['id'] ?? $custom_id ) . ']', (string) ( $field['title'] ?? '' ), $type, $value );
		}

		$meta = (array) $record->get( 'meta' );
		if ( ! empty( $meta['page_url']['value'] ) ) {
			$capture->page_url = (string) $meta['page_url']['value'];
		}

		Queue::push( $capture );
	}

	/**
	 * {@inheritDoc}
	 */
	public function forms(): array {
		global $wpdb;

		// Form widgets live inside each published page's Elementor data (revisions keep a copy too, so leave those out).
		$rows  = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery -- Elementor has no API to list form widgets; this runs from cron and the settings screen only.
			$wpdb->prepare(
				'SELECT m.meta_value FROM %i AS m INNER JOIN %i AS p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_status = %s AND m.meta_value LIKE %s LIMIT %d',
				$wpdb->postmeta,
				$wpdb->posts,
				'_elementor_data',
				'publish',
				'%' . $wpdb->esc_like( '"widgetType":"form"' ) . '%',
				200
			)
		);
		$forms = array();

		foreach ( (array) $rows as $json ) {
			foreach ( self::widgets( (string) $json ) as $form ) {
				$forms[ $form['ref'] ] = $form;
			}
		}

		return array_values( $forms );
	}

	/**
	 * The form widgets in one page's Elementor data.
	 *
	 * @param string $json The _elementor_data meta value.
	 * @return list<array{ref: string, name: string, fields: list<array{key: string, label: string, type: string}>}>
	 */
	public static function widgets( string $json ): array {
		$data = json_decode( $json, true );
		$out  = array();
		$walk = static function ( array $elements ) use ( &$walk, &$out ) {
			foreach ( $elements as $element ) {
				if ( ! is_array( $element ) ) {
					continue;
				}

				if ( 'form' === ( $element['widgetType'] ?? '' ) && ! empty( $element['id'] ) ) {
					$fields = array();
					foreach ( (array) ( $element['settings']['form_fields'] ?? array() ) as $field ) {
						$type = (string) ( $field['field_type'] ?? 'text' );
						if ( ! in_array( $type, self::SKIP, true ) && ! empty( $field['custom_id'] ) ) {
							$fields[] = array(
								'key'   => 'form_fields[' . $field['custom_id'] . ']',
								'label' => (string) ( $field['field_label'] ?? '' ),
								'type'  => Capture::type( $type ),
							);
						}
					}

					$out[] = array(
						'ref'    => 'el-' . $element['id'],
						'name'   => (string) ( $element['settings']['form_name'] ?? '' ),
						'fields' => $fields,
					);
				}

				$walk( (array) ( $element['elements'] ?? array() ) );
			}
		};

		$walk( is_array( $data ) ? $data : array() );

		return $out;
	}
}
