<?php

namespace Formcrier\WP\Tests\Unit;

use Formcrier\WP\Capture;
use PHPUnit\Framework\TestCase;

final class CaptureTest extends TestCase {

	public function test_it_maps_form_plugin_types(): void {
		$this->assertSame( 'tel', Capture::type( 'phone' ) );
		$this->assertSame( 'email', Capture::type( 'input_email' ) );
		$this->assertSame( 'file', Capture::type( 'fileupload' ) );
		$this->assertSame( 'text', Capture::type( 'name' ) );
		$this->assertSame( 'textarea', Capture::type( 'textarea' ) );
	}

	public function test_it_turns_values_into_text(): void {
		$this->assertSame( 'Red, Blue', Capture::stringify( array( 'Red', '', array( 'Blue' ) ) ) );
		$this->assertSame( 'Yes', Capture::stringify( true ) );
		$this->assertSame( '', Capture::stringify( null ) );
		$this->assertSame( '42', Capture::stringify( 42 ) );
	}

	public function test_it_cleans_labels(): void {
		$this->assertSame( 'Your name', Capture::clean_label( ' <b>Your name</b> * : ' ) );
		$this->assertSame( 'Tom & Jerry', Capture::clean_label( 'Tom &amp; Jerry' ) );
	}

	public function test_it_leaves_out_empty_and_sensitive_fields(): void {
		$capture = ( new Capture( 'cf7', 'cf7-12', 'Contact' ) )
			->add( 'your-name', 'Your name', 'text', 'Tom Price' )
			->add( 'empty', 'Empty', 'text', '' )
			->add( 'card', 'Notes', 'textarea', 'Card 4111 1111 1111 1111' )
			->add( '_wpnonce', '', 'hidden', 'abc' );
		$capture->page_url = 'https://acmeplumbing.co.uk/contact';

		$payload = $capture->payload( 'site123' );

		$this->assertSame( 'wordpress', $payload['source'] );
		$this->assertSame(
			array(
				'external_ref' => 'cf7-12',
				'name'         => 'Contact',
				'plugin'       => 'cf7',
			),
			$payload['form']
		);
		$this->assertSame( array( 'your-name' ), array_column( $payload['fields'], 'key' ) );
		$this->assertSame( 'site123', $payload['site'] );
		$this->assertSame( 'https://acmeplumbing.co.uk/contact', $payload['page_url'] );
	}
}
