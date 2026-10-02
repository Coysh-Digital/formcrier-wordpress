<?php

namespace Formcrier\WP\Tests\Unit;

use Formcrier\WP\Api\Response;
use Formcrier\WP\Queue;
use PHPUnit\Framework\TestCase;

final class QueueTest extends TestCase {

	public function test_it_retries_only_what_might_work_later(): void {
		$this->assertSame( 'sent', Queue::outcome( new Response( 202 ), 1 ) );
		$this->assertSame( 'retry', Queue::outcome( new Response( 0, array(), 'timed out' ), 1 ) );
		$this->assertSame( 'retry', Queue::outcome( new Response( 503 ), 3 ) );
		$this->assertSame( 'retry', Queue::outcome( new Response( 429 ), 5 ) );
		$this->assertSame( 'failed', Queue::outcome( new Response( 503 ), 6 ) );
		$this->assertSame( 'failed', Queue::outcome( new Response( 422, array( 'error' => 'invalid' ) ), 1 ) );
	}

	public function test_it_knows_when_sending_is_blocked(): void {
		$this->assertTrue( ( new Response( 401, array( 'error' => 'unauthenticated' ) ) )->blocks_sending() );
		$this->assertTrue( ( new Response( 403, array( 'error' => 'plan_upgrade_required' ) ) )->blocks_sending() );
		$this->assertFalse( ( new Response( 403, array( 'error' => 'script_disabled' ) ) )->blocks_sending() );
		$this->assertFalse( ( new Response( 500 ) )->blocks_sending() );
		$this->assertFalse( ( new Response( 401, array( 'error' => 'no_key' ) ) )->blocks_sending() );
	}
}
