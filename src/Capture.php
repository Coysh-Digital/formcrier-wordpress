<?php
/**
 * One submission, ready to send.
 *
 * @package Formcrier
 */

namespace Formcrier\WP;

defined( 'ABSPATH' ) || exit;

/**
 * What an adapter hands to the queue: the form, its fields and where it was sent from.
 */
final class Capture {

	/** Field types Formcrier understands; everything else is sent as text. */
	const TYPES = array( 'text', 'email', 'tel', 'textarea', 'select', 'checkbox', 'radio', 'number', 'date', 'url', 'file', 'hidden', 'password' );

	/** Common form-plugin type names, mapped to Formcrier's. */
	const TYPE_ALIASES = array(
		'phone'           => 'tel',
		'telephone'       => 'tel',
		'multiline'       => 'textarea',
		'message'         => 'textarea',
		'paragraph'       => 'textarea',
		'checkboxes'      => 'checkbox',
		'acceptance'      => 'checkbox',
		'consent'         => 'checkbox',
		'gdpr-checkbox'   => 'checkbox',
		'listcheckbox'    => 'checkbox',
		'dropdown'        => 'select',
		'multiselect'     => 'select',
		'listselect'      => 'select',
		'listmultiselect' => 'select',
		'listradio'       => 'radio',
		'datetime'        => 'date',
		'date-time'       => 'date',
		'time'            => 'date',
		'website'         => 'url',
		'fileupload'      => 'file',
		'file-upload'     => 'file',
		'file_upload'     => 'file',
		'upload'          => 'file',
		'input_email'     => 'email',
		'input_text'      => 'text',
		'input_number'    => 'number',
		'input_url'       => 'url',
		'input_date'      => 'date',
		'input_file'      => 'file',
		'input_image'     => 'file',
		'input_name'      => 'text',
		'input_hidden'    => 'hidden',
		'input_checkbox'  => 'checkbox',
		'input_radio'     => 'radio',
		'phone_number'    => 'tel',
	);

	/**
	 * The form plugin (the adapter key, e.g. "cf7").
	 *
	 * @var string
	 */
	public $plugin;

	/**
	 * The form's reference, the same one the listener script uses (e.g. "cf7-12").
	 *
	 * @var string
	 */
	public $ref;

	/**
	 * The form's name.
	 *
	 * @var string
	 */
	public $name;

	/**
	 * The fields.
	 *
	 * @var list<array{key: string, label: string, type: string, value: string}>
	 */
	public $fields = array();

	/**
	 * The page the form was on.
	 *
	 * @var string|null
	 */
	public $page_url;

	/**
	 * The visitor's IP address (Formcrier stores only a salted hash of it).
	 *
	 * @var string|null
	 */
	public $ip;

	/**
	 * The visitor's browser.
	 *
	 * @var string|null
	 */
	public $user_agent;

	/**
	 * Constructor.
	 *
	 * @param string $plugin Adapter key.
	 * @param string $ref    Form reference.
	 * @param string $name   Form name.
	 */
	public function __construct( string $plugin, string $ref, string $name ) {
		$this->plugin = $plugin;
		$this->ref    = $ref;
		$this->name   = $name;
	}

	/**
	 * Adds a field. Empty values are left out, as the script does.
	 *
	 * @param string $key   The field's name on the page (so it matches the script).
	 * @param string $label What the visitor saw.
	 * @param string $type  The form plugin's type name.
	 * @param mixed  $value The value; lists are joined with commas.
	 */
	public function add( string $key, string $label, string $type, $value ): self {
		$value = self::stringify( $value );
		if ( '' === $key || '' === $value ) {
			return $this;
		}

		$this->fields[] = array(
			'key'   => substr( $key, 0, 120 ),
			'label' => self::clean_label( $label ),
			'type'  => self::type( $type ),
			'value' => $value,
		);

		return $this;
	}

	/**
	 * Formcrier's type for a form plugin's type name.
	 *
	 * @param string $type A form plugin's type.
	 */
	public static function type( string $type ): string {
		$type = strtolower( trim( $type ) );
		$type = self::TYPE_ALIASES[ $type ] ?? $type;

		return in_array( $type, self::TYPES, true ) ? $type : 'text';
	}

	/**
	 * A value as text: lists joined with commas, booleans as Yes and No.
	 *
	 * @param mixed $value A value.
	 */
	public static function stringify( $value ): string {
		if ( is_bool( $value ) ) {
			return $value ? 'Yes' : 'No';
		}

		if ( is_array( $value ) ) {
			$parts = array();
			array_walk_recursive(
				$value,
				static function ( $item ) use ( &$parts ) {
					$item = self::stringify( $item );
					if ( '' !== $item ) {
						$parts[] = $item;
					}
				}
			);

			return implode( ', ', $parts );
		}

		if ( ! is_scalar( $value ) ) {
			return '';
		}

		return trim( substr( (string) $value, 0, 10000 ) );
	}

	/**
	 * A label without markup or a trailing "*" or ":".
	 *
	 * @param string $label A label.
	 */
	public static function clean_label( string $label ): string {
		$label = html_entity_decode( strip_tags( $label ), ENT_QUOTES, 'UTF-8' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- also runs without WordPress in tests.
		$label = (string) preg_replace( '/\s+/u', ' ', $label );
		$label = (string) preg_replace( '/[\s*:]+$/u', '', trim( $label ) );

		return function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 190 ) : substr( $label, 0, 190 );
	}

	/**
	 * The body for POST /api/v1/submissions.
	 *
	 * @param string $site_id The Formcrier site, when known.
	 * @return array<string, mixed>
	 */
	public function payload( string $site_id = '' ): array {
		$payload = array(
			'source'       => 'wordpress',
			'form'         => array(
				'external_ref' => substr( $this->ref, 0, 190 ),
				'name'         => substr( '' !== $this->name ? $this->name : $this->ref, 0, 190 ),
				'plugin'       => $this->plugin,
			),
			'fields'       => SensitiveDataFilter::filter( $this->fields ),
			'submitted_at' => gmdate( 'c' ),
			'meta'         => array_filter(
				array(
					'ip'         => $this->ip,
					'user_agent' => $this->user_agent,
				)
			),
		);

		if ( null !== $this->page_url && preg_match( '#^https?://#i', $this->page_url ) ) {
			$payload['page_url'] = substr( $this->page_url, 0, 2048 );
		}

		if ( '' !== $site_id ) {
			$payload['site'] = $site_id;
		}

		return $payload;
	}
}
