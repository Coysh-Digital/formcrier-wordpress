<?php

namespace Formcrier\WP\Tests\Unit;

use Formcrier\WP\SensitiveDataFilter;
use PHPUnit\Framework\TestCase;

/**
 * The fixture is copied from the Formcrier app (tests/Fixtures/sensitive-fields.json),
 * whose server-side filter is tested against the same cases.
 */
final class SensitiveDataFilterTest extends TestCase {

	/**
	 * @return iterable<string, array{array{key: string, type: string, value: string, drop: bool}}>
	 */
	public static function cases(): iterable {
		$fixture = json_decode( (string) file_get_contents( __DIR__ . '/../Fixtures/sensitive-fields.json' ), true );
		foreach ( $fixture['cases'] as $i => $case ) {
			yield $i . ': ' . $case['key'] => array( $case );
		}
	}

	/**
	 * @dataProvider cases
	 * @param array{key: string, type: string, value: string, drop: bool} $case A case.
	 */
	public function test_it_matches_the_server( array $case ): void {
		$allowed = SensitiveDataFilter::allowed(
			array(
				'key'   => $case['key'],
				'label' => $case['key'],
				'type'  => $case['type'],
				'value' => $case['value'],
			)
		);

		$this->assertSame( ! $case['drop'], $allowed );
	}
}
