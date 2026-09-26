<?php
/**
 * Contact Form 7.
 *
 * @package Formcrier
 */

namespace Formcrier\WP\Adapters;

use Formcrier\WP\Capture;
use Formcrier\WP\Connection;
use Formcrier\WP\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * Contact Form 7 (5.x). `wpcf7_submit` fires for every outcome; we send
 * "mail_sent", and "mail_failed" when the site still wants alerts when its own
 * email fails. Ref: cf7-{id}. Keys: the form-tag names.
 */
final class ContactForm7 implements Adapter {

	/** Form-tag types that aren't content. */
	const SKIP = array( 'submit', 'captchac', 'captchar', 'quiz', 'recaptcha', 'hidden', 'password' );

	/**
	 * {@inheritDoc}
	 */
	public function key(): string {
		return 'cf7';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Contact Form 7';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return defined( 'WPCF7_VERSION' ) && class_exists( 'WPCF7_ContactForm' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'wpcf7_submit', array( $this, 'submitted' ), 10, 2 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function save_hooks(): array {
		return array( 'wpcf7_after_save' );
	}

	/**
	 * A submission, whatever its outcome.
	 *
	 * @param \WPCF7_ContactForm   $form   The form.
	 * @param array<string, mixed> $result Its outcome.
	 */
	public function submitted( $form, $result ): void {
		$status = is_array( $result ) ? (string) ( $result['status'] ?? '' ) : '';
		if ( 'mail_sent' !== $status && ! ( 'mail_failed' === $status && Connection::alert_on_mail_failure() ) ) {
			return;
		}

		$submission = \WPCF7_Submission::get_instance();
		if ( ! $submission ) {
			return;
		}

		$capture = new Capture( $this->key(), 'cf7-' . $form->id(), (string) $form->title() );
		$labels  = self::labels( (string) $form->prop( 'form' ) );
		$posted  = (array) $submission->get_posted_data();
		$files   = (array) $submission->uploaded_files();

		foreach ( $form->scan_form_tags() as $tag ) {
			$name = (string) $tag->name;
			if ( '' === $name || in_array( $tag->basetype, self::SKIP, true ) ) {
				continue;
			}

			if ( 'file' === $tag->basetype ) {
				$value = array_map( 'wp_basename', (array) ( $files[ $name ] ?? array() ) );
			} elseif ( 'acceptance' === $tag->basetype ) {
				$value = ! empty( $posted[ $name ] );
			} else {
				$value = $posted[ $name ] ?? '';
			}

			$capture->add( $name, $labels[ $name ] ?? '', (string) $tag->basetype, $value );
		}

		$capture->page_url   = (string) $submission->get_meta( 'url' );
		$capture->ip         = (string) $submission->get_meta( 'remote_ip' );
		$capture->user_agent = (string) $submission->get_meta( 'user_agent' );

		Queue::push( $capture );
	}

	/**
	 * {@inheritDoc}
	 */
	public function forms(): array {
		$forms = array();

		foreach ( \WPCF7_ContactForm::find() as $form ) {
			$labels = self::labels( (string) $form->prop( 'form' ) );
			$fields = array();
			foreach ( $form->scan_form_tags() as $tag ) {
				if ( '' !== (string) $tag->name && ! in_array( $tag->basetype, self::SKIP, true ) ) {
					$fields[] = array(
						'key'   => (string) $tag->name,
						'label' => $labels[ $tag->name ] ?? '',
						'type'  => Capture::type( (string) $tag->basetype ),
					);
				}
			}

			$forms[] = array(
				'ref'    => 'cf7-' . $form->id(),
				'name'   => (string) $form->title(),
				'fields' => $fields,
			);
		}

		return $forms;
	}

	/**
	 * Labels from the form template, by tag name. CF7 has no label setting, so
	 * this reads the text of the <label> that wraps a tag, or of a <label> just
	 * before one. Tags without one are labelled by Formcrier from their name.
	 *
	 * @param string $template The form template.
	 * @return array<string, string>
	 */
	public static function labels( string $template ): array {
		$labels = array();
		$tag    = '\[[a-z_]+\*?\s+([A-Za-z][\w:.-]*)[^\]]*\]';

		if ( preg_match_all( '#<label\b[^>]*>(.*?)</label>\s*(?:<br\s*/?>\s*)?(?:' . $tag . ')?#is', $template, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$inner = $match[1];
				if ( preg_match( '#' . $tag . '#i', $inner, $inside ) ) {
					$name = $inside[1];
				} elseif ( ! empty( $match[2] ) ) {
					$name = $match[2];
				} else {
					continue;
				}

				$text = Capture::clean_label( (string) preg_replace( '#\[[^\]]*\]#', ' ', $inner ) );
				if ( '' !== $text && ! isset( $labels[ $name ] ) ) {
					$labels[ $name ] = $text;
				}
			}
		}

		return $labels;
	}
}
