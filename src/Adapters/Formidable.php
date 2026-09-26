<?php
/**
 * Formidable Forms.
 *
 * @package Formcrier
 */

namespace Formcrier\WP\Adapters;

use Formcrier\WP\Capture;
use Formcrier\WP\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * Formidable Forms (6.x). `frm_after_create_entry` fires once the entry is
 * saved; drafts are skipped. Ref: frm-{id}. Keys: item_meta[{field id}].
 */
final class Formidable implements Adapter {

	/** Field types that aren't content. */
	const SKIP = array( 'divider', 'end_divider', 'break', 'html', 'captcha', 'submit', 'password', 'hidden', 'credit_card', 'summary', 'form' );

	/**
	 * {@inheritDoc}
	 */
	public function key(): string {
		return 'formidable';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Formidable Forms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return class_exists( 'FrmForm' ) && class_exists( 'FrmEntry' ) && class_exists( 'FrmField' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'frm_after_create_entry', array( $this, 'submitted' ), 30, 2 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function save_hooks(): array {
		return array( 'frm_update_form' );
	}

	/**
	 * A saved entry.
	 *
	 * @param int $entry_id The entry.
	 * @param int $form_id  The form.
	 */
	public function submitted( $entry_id, $form_id ): void {
		$entry = \FrmEntry::getOne( (int) $entry_id, true );
		$form  = \FrmForm::getOne( (int) $form_id );
		if ( ! $entry || ! $form || ! empty( $entry->is_draft ) ) {
			return;
		}

		$capture = new Capture( $this->key(), 'frm-' . $form->id, (string) $form->name );
		$metas   = (array) ( $entry->metas ?? array() );

		foreach ( (array) \FrmField::get_all_for_form( (int) $form->id ) as $field ) {
			if ( in_array( $field->type, self::SKIP, true ) ) {
				continue;
			}

			$value = $metas[ $field->id ] ?? '';
			if ( 'file' === $field->type ) {
				$value = array_map( static fn( $id ) => wp_basename( (string) get_attached_file( (int) $id ) ), (array) $value );
			}

			$capture->add( 'item_meta[' . $field->id . ']', (string) $field->name, (string) $field->type, $value );
		}

		$description = maybe_unserialize( $entry->description ?? '' );
		if ( is_array( $description ) && ! empty( $description['referrer'] ) ) {
			$capture->page_url = (string) $description['referrer'];
		}
		if ( is_array( $description ) && ! empty( $description['browser'] ) ) {
			$capture->user_agent = (string) $description['browser'];
		}

		Queue::push( $capture );
	}

	/**
	 * {@inheritDoc}
	 */
	public function forms(): array {
		$forms = array();

		foreach ( (array) \FrmForm::getAll( array( 'is_template' => 0, 'status' => 'published', 'parent_form_id' => 0 ) ) as $form ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			$fields = array();
			foreach ( (array) \FrmField::get_all_for_form( (int) $form->id ) as $field ) {
				if ( ! in_array( $field->type, self::SKIP, true ) ) {
					$fields[] = array(
						'key'   => 'item_meta[' . $field->id . ']',
						'label' => (string) $field->name,
						'type'  => Capture::type( (string) $field->type ),
					);
				}
			}

			$forms[] = array(
				'ref'    => 'frm-' . $form->id,
				'name'   => (string) $form->name,
				'fields' => $fields,
			);
		}

		return $forms;
	}
}
