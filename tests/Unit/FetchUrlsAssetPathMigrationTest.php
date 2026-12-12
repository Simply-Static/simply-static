<?php

declare(strict_types=1);

namespace Simply_Static\Tests\Unit;

use Simply_Static\Fetch_Urls_Task;
use Simply_Static\Options;
use Simply_Static\Page;
use Simply_Static\Page_Handler;
use Simply_Static\Tests\Support\UnitTestCase;
use Simply_Static\Tests\Support\WpTestEnvironment as WpEnv;

require_once dirname( __DIR__, 2 ) . '/src/class-ss-plugin.php';
require_once dirname( __DIR__, 2 ) . '/src/class-ss-options.php';
require_once dirname( __DIR__, 2 ) . '/src/class-ss-phpuri.php';
require_once dirname( __DIR__, 2 ) . '/src/class-ss-util.php';
require_once dirname( __DIR__, 2 ) . '/src/class-ss-query.php';
require_once dirname( __DIR__, 2 ) . '/src/models/class-ss-model.php';
require_once dirname( __DIR__, 2 ) . '/src/models/class-ss-page.php';
require_once dirname( __DIR__, 2 ) . '/src/handlers/class-ss-page-handler.php';
require_once dirname( __DIR__, 2 ) . '/src/class-ss-url-fetcher.php';
require_once dirname( __DIR__, 2 ) . '/src/tasks/class-ss-task.php';
require_once dirname( __DIR__, 2 ) . '/src/tasks/traits/class-ss-skip-further-processing-exception.php';
require_once dirname( __DIR__, 2 ) . '/src/tasks/traits/trait-ss-can-process-pages.php';
require_once dirname( __DIR__, 2 ) . '/src/tasks/class-ss-fetch-urls-task.php';

final class FetchUrlsAssetPathMigrationWpdb {
	public $reads = 0;

	/** @var array<string,mixed> */
	public $row = array();

	/** @var array<int,array<string,mixed>> */
	public $updates = array();

	public function get_blog_prefix(): string {
		return 'wp_';
	}

	/**
	 * @param string $query
	 * @param mixed  $output
	 *
	 * @return array<string,mixed>
	 */
	public function get_row( $query, $output = null ): array {
		$this->reads++;
		return $this->row;
	}

	/**
	 * @param array<string,mixed> $data
	 * @param array<string,mixed> $where
	 */
	public function update( string $table, array $data, array $where ): int {
		$this->updates[] = array(
			'table' => $table,
			'data'  => $data,
			'where' => $where,
		);
		$this->row = array_merge( $this->row, $data );

		return 1;
	}
}

final class FetchUrlsAssetPathMigrationTest extends UnitTestCase {

	private const ASSET_URL = 'https://example.test/wordpress/wp-content/uploads/2022/05/top-menu-04@2x.png';
	private const HASHED_PATH = 'wordpress/wp-content/uploads/2022/05/933db1a4d7081b14748e63e95353a2a4.png';
	private const LEGACY_PATH = 'wordpress/wp-content/uploads/2022/05/top-menu-04@2x.png';

	/** @var FetchUrlsAssetPathMigrationWpdb */
	private $wpdb;

	protected function setUp(): void {
		parent::setUp();

		$this->wpdb       = new FetchUrlsAssetPathMigrationWpdb();
		$GLOBALS['wpdb'] = $this->wpdb;

		WpEnv::$home_url = 'https://example.test';
		WpEnv::$site_url = 'https://example.test/wordpress';
		WpEnv::$options['simply-static'] = array(
			'archive_start_time' => '2026-07-12 11:00:00',
			'generate_type'      => 'update',
			'origin_url'         => '',
		);
		Options::reinstance();

		// Match WP Multibyte Patch's behavior for filenames that require URL encoding.
		add_filter(
			'sanitize_file_name',
			static function ( string $sanitized, string $raw ): string {
				return $raw === rawurlencode( $raw ) ? $sanitized : md5( $raw );
			},
			10,
			2
		);
	}

	public function test_full_export_keeps_first_discovery_but_inherits_a_later_post_id(): void {
		Options::instance()->set( 'generate_type', 'export' );
		$this->wpdb->row = $this->childRow( self::HASHED_PATH );
		$this->wpdb->row['found_on_id'] = null;
		$task = new Fetch_Urls_Task();
		$parent = $this->parentPage();
		$task->set_url_found_on( $parent, self::ASSET_URL );
		$parent->id = 8;
		$task->set_url_found_on( $parent, self::ASSET_URL );
		self::assertSame( 1, $this->wpdb->reads );

		$parent->post_id = 99;
		$task->set_url_found_on( $parent, self::ASSET_URL );
		$parent->post_id = 100;
		$task->set_url_found_on( $parent, self::ASSET_URL );
		self::assertSame( 2, $this->wpdb->reads );
		self::assertSame( 7, $this->wpdb->row['found_on_id'] );
		self::assertSame( 99, $this->wpdb->row['post_id'] );
	}

	public function test_settled_links_are_scoped_to_exact_url_blog_and_task(): void {
		Options::instance()->set( 'generate_type', 'export' );
		$this->wpdb->row = $this->childRow( self::HASHED_PATH );
		$this->wpdb->row['found_on_id'] = 0;
		$task = new Fetch_Urls_Task();
		$task->set_url_found_on( $this->parentPage(), self::ASSET_URL );
		$task->set_url_found_on( $this->parentPage(), self::ASSET_URL );
		self::assertSame( 1, $this->wpdb->reads );
		$task->set_url_found_on( $this->parentPage(), self::ASSET_URL . '?v=2' );
		( new Fetch_Urls_Task() )->set_url_found_on( $this->parentPage(), self::ASSET_URL );
		WpEnv::$current_blog_id = 2;
		$task->set_url_found_on( $this->parentPage(), self::ASSET_URL );
		self::assertSame( 4, $this->wpdb->reads );
	}

	public function test_full_export_retries_a_previously_non_public_link(): void {
		Options::instance()->set( 'generate_type', 'export' );
		$this->wpdb->row = $this->childRow( self::HASHED_PATH );
		$this->wpdb->row['found_on_id'] = null;
		WpEnv::$url_post_ids[ self::ASSET_URL ] = 88;
		WpEnv::$post_statuses[88] = 'draft';
		$task = new Fetch_Urls_Task();
		$task->set_url_found_on( $this->parentPage(), self::ASSET_URL );
		self::assertSame( 0, $this->wpdb->reads );
		WpEnv::$post_statuses[88] = 'publish';
		$task->set_url_found_on( $this->parentPage(), self::ASSET_URL );
		self::assertSame( 88, $this->wpdb->row['post_id'] );
	}

	public function test_partial_exports_recheck_repeated_links(): void {
		$this->wpdb->row = $this->childRow( self::HASHED_PATH );
		foreach ( array( 'update', 'single', 'build' ) as $scope ) {
			Options::instance()->set( 'generate_type', 'update' === $scope ? 'update' : 'export' );
			WpEnv::$options['simply-static-use-single'] = 'single' === $scope;
			WpEnv::$options['simply-static-use-build'] = 'build' === $scope;
			$task = new Fetch_Urls_Task();
			$task->set_url_found_on( $this->parentPage(), self::ASSET_URL );
			$task->set_url_found_on( $this->parentPage(), self::ASSET_URL );
		}
		self::assertSame( 6, $this->wpdb->reads );
	}

	public function test_update_requeues_existing_asset_when_sanitized_path_changed(): void {
		$this->wpdb->row = $this->childRow( self::LEGACY_PATH );

		( new Fetch_Urls_Task() )->set_url_found_on( $this->parentPage(), self::ASSET_URL );

		self::assertCount( 1, $this->wpdb->updates );
		self::assertSame(
			array(
				'last_modified_at' => '2026-07-12 12:00:00',
			),
			$this->wpdb->updates[0]['data']
		);
		self::assertSame( array( 'id' => 42 ), $this->wpdb->updates[0]['where'] );
	}

	public function test_update_does_not_requeue_asset_when_stored_path_is_current(): void {
		$this->wpdb->row = $this->childRow( self::HASHED_PATH );

		( new Fetch_Urls_Task() )->set_url_found_on( $this->parentPage(), self::ASSET_URL );

		self::assertSame( array(), $this->wpdb->updates );
	}

	public function test_link_to_public_custom_status_is_not_skipped(): void {
		$this->wpdb->row = $this->childRow( self::LEGACY_PATH );
		WpEnv::$url_post_ids[ self::ASSET_URL ] = 88;
		WpEnv::$post_statuses[ 88 ] = 'nepromovat';
		WpEnv::$registered_post_statuses = array(
			'publish'    => (object) array( 'name' => 'publish', 'public' => true ),
			'nepromovat' => (object) array( 'name' => 'nepromovat', 'public' => true ),
			'draft'      => (object) array( 'name' => 'draft', 'public' => false ),
		);

		( new Fetch_Urls_Task() )->set_url_found_on( $this->parentPage(), self::ASSET_URL );

		self::assertCount( 1, $this->wpdb->updates );
	}

	public function test_new_link_uses_the_public_post_id_when_parent_has_none(): void {
		$this->wpdb->row = $this->childRow( self::HASHED_PATH );
		$this->wpdb->row['found_on_id'] = null;
		WpEnv::$url_post_ids[ self::ASSET_URL ] = 88;
		WpEnv::$post_statuses[88] = 'publish';

		( new Fetch_Urls_Task() )->set_url_found_on( $this->parentPage(), self::ASSET_URL );

		self::assertSame( 88, $this->wpdb->row['post_id'] );
		self::assertSame( 7, $this->wpdb->row['found_on_id'] );
	}

	public function test_link_to_non_public_status_is_skipped(): void {
		$this->wpdb->row = $this->childRow( self::LEGACY_PATH );
		WpEnv::$url_post_ids[ self::ASSET_URL ] = 88;
		WpEnv::$post_statuses[ 88 ] = 'draft';
		WpEnv::$registered_post_statuses = array(
			'publish' => (object) array( 'name' => 'publish', 'public' => true ),
			'draft'   => (object) array( 'name' => 'draft', 'public' => false ),
		);

		( new Fetch_Urls_Task() )->set_url_found_on( $this->parentPage(), self::ASSET_URL );

		self::assertSame( array(), $this->wpdb->updates );
	}

	/** @return array<string,mixed> */
	private function childRow( string $file_path ): array {
		return array(
			'id'                  => 42,
			'site_id'             => 1,
			'url'                 => self::ASSET_URL,
			'file_path'           => $file_path,
			'http_status_code'    => 200,
			'content_type'        => 'image/png',
			'handler'             => Page_Handler::class,
			'found_on_id'         => 7,
			'fetch_attempts'      => 0,
			'last_checked_at'     => '2026-01-10 08:00:00',
			'last_modified_at'    => '2026-01-10 08:00:00',
			'last_transferred_at' => '2026-01-10 08:00:00',
			'created_at'          => '2026-01-10 08:00:00',
			'updated_at'          => '2026-07-12 12:00:00',
		);
	}

	private function parentPage(): Page {
		return Page::initialize(
			array(
				'id'      => 7,
				'site_id' => 1,
				'url'     => 'https://example.test/',
			)
		);
	}
}
