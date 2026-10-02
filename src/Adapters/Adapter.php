<?php
/**
 * A form plugin.
 *
 * @package Formcrier
 */

namespace Formcrier\WP\Adapters;

defined( 'ABSPATH' ) || exit;

/**
 * One form plugin: whether it's active, its forms, and the hook that captures
 * a submission. Form refs and field keys match the listener script's adapters
 * (snippet/src/adapters in the Formcrier app), so a site moving from the script
 * to the plugin keeps its forms and their settings.
 */
interface Adapter {

	/**
	 * The adapter's key, the same as the script's (e.g. "cf7").
	 */
	public function key(): string;

	/**
	 * The form plugin's name, for people.
	 */
	public function label(): string;

	/**
	 * Whether the form plugin is installed and active.
	 */
	public function is_active(): bool;

	/**
	 * Hooks into the form plugin's "submitted" action.
	 */
	public function register(): void;

	/**
	 * Every form, for the dashboard: its ref, name and fields (no values).
	 *
	 * @return list<array{ref: string, name: string, fields: list<array{key: string, label: string, type: string}>}>
	 */
	public function forms(): array;

	/**
	 * Actions that fire when a form is saved, so the list is synced soon after.
	 *
	 * @return list<string>
	 */
	public function save_hooks(): array;
}
