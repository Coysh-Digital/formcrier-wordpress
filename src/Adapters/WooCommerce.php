<?php
/**
 * WooCommerce orders.
 *
 * @package Formcrier
 */

namespace Formcrier\WP\Adapters;

use Formcrier\WP\Capture;
use Formcrier\WP\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce (HPOS or posts storage). An order alerts once, and only when it's paid:
 * `woocommerce_order_status_processing` and `_completed` fire after a gateway calls
 * payment_complete(), or when staff mark an offline order (bank transfer, cheque) paid.
 * Pending, failed, cancelled and on-hold orders never alert. One virtual form,
 * ref `woocommerce-orders`, so the dashboard's switch and routing work as for any form.
 */
final class WooCommerce implements Adapter {

	/** The one form's ref. */
	const REF = 'woocommerce-orders';

	/** Order meta marking an order as sent (a second hook for the same order, or a status change back and forth, sends nothing). */
	const META = '_formcrier_alerted';

	/**
	 * {@inheritDoc}
	 */
	public function key(): string {
		return 'woocommerce';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'WooCommerce';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_order' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_action( 'woocommerce_order_status_processing', array( $this, 'paid' ), 30 );
		add_action( 'woocommerce_order_status_completed', array( $this, 'paid' ), 30 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function save_hooks(): array {
		return array();
	}

	/**
	 * Tells WooCommerce this plugin works with high-performance order storage. It only reads orders through the CRUD API.
	 * Hooked in Plugin::boot(), because before_woocommerce_init runs before the adapters register on init.
	 */
	public static function declare_compatibility(): void {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', FORMCRIER_FILE, true );
		}
	}

	/**
	 * An order went to processing or completed.
	 *
	 * @param int $order_id The order.
	 */
	public function paid( $order_id ): void {
		$order = wc_get_order( (int) $order_id );
		if ( ! $order instanceof \WC_Order || ! $order->is_paid() ) {
			return;
		}

		// Claim the order before queuing, so a second hook in this request finds it taken.
		if ( '' !== (string) $order->get_meta( self::META ) ) {
			return;
		}
		// Only the meta is written: a full save here would run other plugins' order-save hooks mid-transition.
		$order->update_meta_data( self::META, gmdate( 'c' ) );
		$order->save_meta_data();

		$items = array();
		foreach ( $order->get_items() as $item ) {
			$items[] = array(
				'name'     => (string) $item->get_name(),
				'quantity' => (int) ( method_exists( $item, 'get_quantity' ) ? $item->get_quantity() : 1 ),
			);
		}

		$capture = self::capture(
			array(
				'number'         => (string) $order->get_order_number(),
				'currency'       => (string) $order->get_currency(),
				'total'          => (string) $order->get_total(),
				'items'          => $items,
				'first_name'     => (string) $order->get_billing_first_name(),
				'last_name'      => (string) $order->get_billing_last_name(),
				'email'          => (string) $order->get_billing_email(),
				'phone'          => (string) $order->get_billing_phone(),
				'payment_method' => (string) $order->get_payment_method_title(),
				'edit_url'       => (string) $order->get_edit_order_url(),
				// An order made in the admin carries the staff member's IP and browser, not a customer's.
				'ip'             => 'admin' === $order->get_created_via() ? '' : (string) $order->get_customer_ip_address(),
				'user_agent'     => 'admin' === $order->get_created_via() ? '' : (string) $order->get_customer_user_agent(),
			)
		);

		Queue::push( $capture, 'woocommerce-order-' . (int) $order->get_id() );
	}

	/**
	 * Builds the submission from an order's plain values (no WooCommerce needed, so it's testable).
	 *
	 * @param array<string, mixed> $order The order's number, currency, total, items, billing details, payment method, edit link, IP and browser.
	 */
	public static function capture( array $order ): Capture {
		$capture = new Capture( 'woocommerce', self::REF, 'WooCommerce orders' );

		$lines = array();
		foreach ( (array) ( $order['items'] ?? array() ) as $item ) {
			$lines[] = trim( (string) ( $item['name'] ?? '' ) ) . ' × ' . max( 1, (int) ( $item['quantity'] ?? 1 ) );
		}

		$name  = trim( ( (string) ( $order['first_name'] ?? '' ) ) . ' ' . ( (string) ( $order['last_name'] ?? '' ) ) );
		$total = trim( ( (string) ( $order['currency'] ?? '' ) ) . ' ' . ( (string) ( $order['total'] ?? '' ) ) );

		$capture->add( 'order_number', 'Order', 'text', (string) ( $order['number'] ?? '' ) );
		$capture->add( 'total', 'Total', 'text', $total );
		$capture->add( 'items', 'Items', 'textarea', implode( "\n", $lines ) );
		$capture->add( 'name', 'Name', 'text', $name );
		$capture->add( 'email', 'Email', 'email', (string) ( $order['email'] ?? '' ) );
		$capture->add( 'phone', 'Phone', 'tel', (string) ( $order['phone'] ?? '' ) );
		$capture->add( 'payment_method', 'Paid with', 'text', (string) ( $order['payment_method'] ?? '' ) );
		$capture->add( 'order_url', 'Open the order', 'url', (string) ( $order['edit_url'] ?? '' ) );

		// The customer's own details, not the payment gateway's server that told us it was paid.
		$ip = (string) ( $order['ip'] ?? '' );
		$ua = (string) ( $order['user_agent'] ?? '' );

		$capture->ip         = '' !== $ip ? $ip : null;
		$capture->user_agent = '' !== $ua ? $ua : null;

		return $capture;
	}

	/**
	 * {@inheritDoc}
	 */
	public function forms(): array {
		return array(
			array(
				'ref'    => self::REF,
				'name'   => 'WooCommerce orders',
				'fields' => array(
					array(
						'key'   => 'order_number',
						'label' => 'Order',
						'type'  => 'text',
					),
					array(
						'key'   => 'total',
						'label' => 'Total',
						'type'  => 'text',
					),
					array(
						'key'   => 'items',
						'label' => 'Items',
						'type'  => 'textarea',
					),
					array(
						'key'   => 'name',
						'label' => 'Name',
						'type'  => 'text',
					),
					array(
						'key'   => 'email',
						'label' => 'Email',
						'type'  => 'email',
					),
					array(
						'key'   => 'phone',
						'label' => 'Phone',
						'type'  => 'tel',
					),
					array(
						'key'   => 'payment_method',
						'label' => 'Paid with',
						'type'  => 'text',
					),
					array(
						'key'   => 'order_url',
						'label' => 'Open the order',
						'type'  => 'url',
					),
				),
			),
		);
	}
}
