<?php

namespace Formcrier\WP\Tests\Unit;

use Formcrier\WP\Adapters\WooCommerce;
use Formcrier\WP\Queue;
use PHPUnit\Framework\TestCase;

final class WooCommerceTest extends TestCase {

	public function test_it_builds_a_submission_from_an_order(): void {
		$capture = WooCommerce::capture(
			array(
				'number'         => '1042',
				'currency'       => 'GBP',
				'total'          => '120.00',
				'items'          => array(
					array(
						'name'     => 'CITB HS&E test',
						'quantity' => 1,
					),
					array(
						'name'     => 'Site safety course',
						'quantity' => 2,
					),
				),
				'first_name'     => 'Ada',
				'last_name'      => 'Lovelace',
				'email'          => 'ada@example.com',
				'phone'          => '020 7946 0000',
				'payment_method' => 'Credit card',
				'edit_url'       => 'https://example.com/wp-admin/post.php?post=1042&action=edit',
				'ip'             => '203.0.113.9',
				'user_agent'     => 'Mozilla/5.0',
			)
		);

		$this->assertSame( 'woocommerce', $capture->plugin );
		$this->assertSame( 'woocommerce-orders', $capture->ref );

		$values = array_column( $capture->fields, 'value', 'key' );
		$this->assertSame( '1042', $values['order_number'] );
		$this->assertSame( 'GBP 120.00', $values['total'] );
		$this->assertSame( "CITB HS&E test × 1\nSite safety course × 2", $values['items'] );
		$this->assertSame( 'Ada Lovelace', $values['name'] );
		$this->assertSame( 'ada@example.com', $values['email'] );

		$this->assertSame( '203.0.113.9', $capture->ip );
		$this->assertSame( 'Mozilla/5.0', $capture->user_agent );
	}

	public function test_it_leaves_out_what_the_order_does_not_have(): void {
		$capture = WooCommerce::capture(
			array(
				'number'   => '7',
				'currency' => 'GBP',
				'total'    => '5.00',
				'items'    => array(),
			)
		);

		$this->assertSame( array( 'order_number', 'total' ), array_column( $capture->fields, 'key' ) );
		$this->assertNull( $capture->ip );
		$this->assertNull( $capture->user_agent );
	}

	public function test_the_same_order_always_gets_the_same_uuid(): void {
		$first = Queue::uuid_for( 'https://example.com|woocommerce-order-1042' );

		$this->assertSame( $first, Queue::uuid_for( 'https://example.com|woocommerce-order-1042' ) );
		$this->assertNotSame( $first, Queue::uuid_for( 'https://example.com|woocommerce-order-1043' ) );
		$this->assertNotSame( $first, Queue::uuid_for( 'https://other.example|woocommerce-order-1042' ) );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{8}-[0-9a-f]{4}-5[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $first );
	}
}
