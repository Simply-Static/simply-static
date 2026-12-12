<?php

declare(strict_types=1);

namespace Simply_Static\Tests\Unit;

use Simply_Static\Fetch_Pool;
use Simply_Static\Page;
use Simply_Static\Tests\Support\UnitTestCase;

require_once dirname( __DIR__, 2 ) . '/src/class-ss-plugin.php';
require_once dirname( __DIR__, 2 ) . '/src/class-ss-options.php';
require_once dirname( __DIR__, 2 ) . '/src/class-ss-util.php';
require_once dirname( __DIR__, 2 ) . '/src/models/class-ss-model.php';
require_once dirname( __DIR__, 2 ) . '/src/models/class-ss-page.php';
require_once dirname( __DIR__, 2 ) . '/src/handlers/class-ss-page-handler.php';
require_once dirname( __DIR__, 2 ) . '/src/tasks/class-ss-fetch-pool.php';

final class FakeFetchPool extends Fetch_Pool {
	public $groups = array();
	public $status = 200;

	public function __construct() {
		parent::__construct( 50, 'test-deploy' );
	}

	protected function transfer( $pending ) {
		$this->groups[] = count( $pending );
		$responses = array();
		foreach ( array_reverse( $pending, true ) as $index => $entry ) {
			$responses[ $index ] = array( 'code' => $this->status, 'headers' => $entry['request']['url'] );
		}
		return $responses;
	}
}

final class FetchPoolTest extends UnitTestCase {
	public function test_serial_configuration_and_custom_curl_hooks_disable_pool(): void {
		self::assertNull( Fetch_Pool::create( 1, 'test-deploy' ) );
		self::assertNull( Fetch_Pool::create( 2, '' ) );
		add_action( 'http_api_curl', '__return_false' );
		self::assertNull( Fetch_Pool::create( 2, 'test-deploy' ) );
	}

	public function test_assets_and_retries_stay_serial(): void {
		$pool = new FakeFetchPool();
		$page = Page::initialize( array( 'id' => 1, 'url' => home_url( '/page/' ) ) );
		self::assertTrue( $pool->accepts( $page ) );
		$page->fetch_attempts = 1;
		self::assertFalse( $pool->accepts( $page ) );
		$page->fetch_attempts = 0;
		$page->url = home_url( '/wp-content/uploads/photo.png' );
		self::assertFalse( $pool->accepts( $page ) );
	}

	private function run_pool( FakeFetchPool $pool, int $count ): array {
		if ( ! class_exists( 'Fiber' ) ) {
			self::markTestSkipped( 'Fibers unavailable.' );
		}
		$finished = array();
		foreach ( range( 1, $count ) as $id ) {
			$page = Page::initialize( array( 'id' => $id, 'url' => home_url( '/page/' ) ) );
			$pool->submit( $page, static function ( $page ) use ( $pool, &$finished ) {
				$result = $pool->request( (string) $page->id, array(), '', array() );
				$finished[] = (int) $result;
			} );
		}
		$pool->flush();
		self::assertFalse( has_action( 'requests-requests.before_request' ) );
		return $finished;
	}

	public function test_ramp_caps_at_four_and_finishes_in_claim_order(): void {
		$pool = new FakeFetchPool();
		self::assertSame( range( 1, 14 ), $this->run_pool( $pool, 14 ) );
		self::assertSame( array( 2, 3, 4, 4, 1 ), $pool->groups );
		self::assertFalse( get_transient( 'simply_static_serial_fetch' ) );
	}

	public function test_overload_drains_claims_and_disables_parallelism_for_export(): void {
		foreach ( array( 408, 429, 503 ) as $status ) {
			$pool = new FakeFetchPool();
			$pool->status = $status;
			self::assertSame( array( 1, 2 ), $this->run_pool( $pool, 2 ) );
			self::assertFalse( $pool->accepts( Page::initialize( array( 'url' => home_url() ) ) ) );
			self::assertSame( 'test-deploy', get_transient( 'simply_static_serial_fetch' ) );
			delete_transient( 'simply_static_serial_fetch' );
		}
	}
}
