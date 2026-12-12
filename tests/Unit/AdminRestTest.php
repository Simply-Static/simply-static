<?php

declare(strict_types=1);

namespace Simply_Static\Tests\Unit;

use Simply_Static\Admin_Rest;
use Simply_Static\Tests\Support\UnitTestCase;
use Simply_Static\Tests\Support\WpTestEnvironment as WpEnv;

final class AdminRestTest extends UnitTestCase {

	/** @var Admin_Rest */
	private $rest;

	protected function setUp(): void {
		parent::setUp();
		$this->requireSource( 'src/class-ss-options.php' );
		$this->requireSource( 'src/class-ss-util.php' );
		$this->requireSource( 'src/admin/inc/class-ss-admin-rest.php' );

		$this->rest = new Admin_Rest();
	}

	public function test_settings_export_cannot_be_tricked_into_including_secrets(): void {
		WpEnv::$options['simply-static'] = array(
			'delivery_method'                 => 'zip',
			'origin_url'                      => 'https://private-origin.example.test',
			'local_dir'                       => '/srv/private-export',
			'github_personal_access_token'     => 'explicit-secret',
			'github-personal-access-token'     => 'legacy-secret',
			'future_provider_auth_token'       => 'future-secret',
			'custom_provider_private_key_file' => 'future-private-key',
			'archive_deploy_id'                => 'runtime-deploy',
			'archive_task_list'                => array( 'setup', 'fetch_urls' ),
			'generate_type'                   => 'update',
			'zip_batch_offset'                => 2500,
			'zip_batch_state'                 => array( 'offset' => 2500, 'pending' => true ),
			'zip_total_files'                 => 100000,
			'zip_files'                       => array( '/srv/private-export/index.html' ),
			'fetch_concurrency'               => 4,
			'provider'                        => array(
				'label'       => 'Public provider label',
				'credentials' => array(
					'api_secret' => 'nested-secret',
					'region'     => 'eu-central-1',
				),
			),
		);

		add_filter(
			'ss_export_excluded_options',
			static function (): array {
				return array();
			}
		);

		$export = json_decode( (string) $this->rest->get_settings_export(), true );

		self::assertSame(
			array(
				'delivery_method' => 'zip',
				'provider'        => array( 'label' => 'Public provider label' ),
			),
			$export
		);
	}

	public function test_initial_link_format_is_prefilled_without_overwriting_a_configured_destination(): void {
		WpEnv::$home_url = 'http://localhost:10026/news/';
		WpEnv::$options['simply-static'] = array( 'integrations' => array() );
		WpEnv::$transients['simply_static_has_build_terms'] = 0;
		$settings = $this->rest->get_settings();
		self::assertSame( 'http://localhost:10026/news', \Simply_Static\Options::reinstance()->get_destination_url() );
		self::assertSame( 'absolute', $settings['destination_url_type'] );
		self::assertSame( 'http://', $settings['destination_scheme'] );
		self::assertSame( 'localhost:10026/news', $settings['destination_host'] );

		$this->saveSettings( array( 'destination_url_type' => 'absolute', 'destination_scheme' => '//', 'destination_host' => 'static.test/press%20room', 'integrations' => array() ) );
		self::assertSame( 'static.test/press%20room', $this->rest->get_settings()['destination_host'] );
		self::assertSame( '//', $this->rest->get_settings()['destination_scheme'] );
		$this->saveSettings( array( 'delivery_method' => 'zip' ) );
		self::assertSame( 'static.test/press%20room', WpEnv::$options['simply-static']['destination_host'] );
	}

	public function test_default_plugin_selection_and_explicit_required_only_selection_are_distinct(): void {
		WpEnv::$options['active_plugins'] = array( 'security/security.php', 'simply-static-pro/pro.php', 'query-monitor/plugin.php', 'hello.php' );
		WpEnv::$options['simply-static'] = array( 'integrations' => array(), 'plugins_to_include' => array() );
		WpEnv::$transients['simply_static_has_build_terms'] = 0;

		self::assertSame( array( 'security', 'simply-static-pro' ), $this->rest->get_settings()['plugins_to_include'] );
		$this->saveSettings( array( 'plugins_to_include' => array( 'simply-static-pro' ), 'integrations' => array() ) );
		self::assertSame( array( 'simply-static-pro' ), $this->rest->get_settings()['plugins_to_include'] );
	}

	public function test_saving_default_crawlers_preserves_the_distinction_from_disabling_all_crawlers(): void {
		$this->saveSettings( array( 'crawlers' => null ) );
		self::assertArrayHasKey( 'crawlers', WpEnv::$options['simply-static'] );
		self::assertNull( WpEnv::$options['simply-static']['crawlers'] );

		$this->saveSettings( array( 'crawlers' => array() ) );
		self::assertSame( array(), WpEnv::$options['simply-static']['crawlers'] );
	}

	/** @dataProvider invalidLinkFormats */
	public function test_invalid_link_destination_is_rejected_without_changing_settings( array $destination ): void {
		$original = array( 'delivery_method' => 'zip' );
		WpEnv::$options['simply-static'] = $original;
		$request = new \WP_REST_Request( $destination );
		$response = json_decode( $this->rest->save_settings( $request ), true );
		self::assertSame( 400, $response['status'] );
		self::assertSame( $original, WpEnv::$options['simply-static'] );
	}

	public function invalidLinkFormats(): array {
		return array(
			'offline'    => array( array( 'destination_url_type' => 'offline' ) ),
			'root'       => array( array( 'destination_url_type' => 'relative', 'relative_path' => '/' ) ),
			'empty path' => array( array( 'destination_url_type' => 'relative', 'relative_path' => '' ) ),
			'dot path'   => array( array( 'destination_url_type' => 'relative', 'relative_path' => '/blog/%2e%2e/' ) ),
			'domain'     => array( array( 'destination_url_type' => 'relative', 'relative_path' => '//elsewhere.test/' ) ),
			'query'      => array( array( 'destination_url_type' => 'absolute', 'destination_scheme' => 'https://', 'destination_host' => 'example.test/?x=1' ) ),
		);
	}

	public function test_advanced_link_options_require_separate_opt_ins_and_keep_legacy_exports_working(): void {
		$relative = array( 'destination_url_type' => 'relative', 'relative_path' => '/my%20blog/' );
		$this->saveSettings( $relative );
		self::assertSame( '/my%20blog/', WpEnv::$options['simply-static']['relative_path'] );
		add_filter( 'ss_allow_relative_root', '__return_true' );
		$this->saveSettings( array( 'destination_url_type' => 'relative', 'relative_path' => '/' ) );
		$offline = array( 'destination_url_type' => 'offline' );
		$response = json_decode( $this->rest->save_settings( new \WP_REST_Request( $offline ) ), true );
		self::assertSame( 400, $response['status'] );
		add_filter( 'ss_allow_offline_urls', '__return_true' );
		$this->saveSettings( $offline );
		remove_filter( 'ss_allow_offline_urls', '__return_true' );
		$this->saveSettings( $offline + array( 'debugging_mode' => true ) );
		self::assertSame( 'offline', WpEnv::$options['simply-static']['destination_url_type'] );
		$this->saveSettings( $relative );
		$response = json_decode( $this->rest->save_settings( new \WP_REST_Request( $offline ) ), true );
		self::assertSame( 400, $response['status'] );
	}

	public function test_save_settings_normalizes_multiline_booleans_and_nested_unknown_arrays(): void {
		$this->saveSettings(
			array(
				'additional_urls'               => "  https://one.test/\r\nhttps://two.test/<b>path</b>  ",
				'critical_css_custom'           => "<b>body</b> {\r\n color: red;\n}",
				'css_optimize_delay_js_excludes' => " *googletagmanager.com*\r\ngtm-<b>bootstrap</b> ",
				'css_optimize_delay_js_timeout'  => '75',
				'use_search'                    => 'false',
				'server_cron'                   => 'yes',
				'ss_use_builds'                 => '0',
				'custom_provider'               => array(
					'label'   => " <strong>Primary</strong>\n provider ",
					'details' => array(
						'region' => '<em>Europe</em>',
						'tags'   => array( '<i>fast</i>', " static\nsite " ),
					),
				),
			)
		);

		$saved = WpEnv::$options['simply-static'];

		self::assertSame( "https://one.test/\nhttps://two.test/path", $saved['additional_urls'] );
		self::assertSame( "body {\n color: red;\n}", $saved['critical_css_custom'] );
		self::assertSame( "*googletagmanager.com*\ngtm-bootstrap", $saved['css_optimize_delay_js_excludes'] );
		self::assertSame( 60, $saved['css_optimize_delay_js_timeout'] );
		self::assertFalse( $saved['use_search'] );
		self::assertTrue( $saved['server_cron'] );
		self::assertFalse( $saved['ss_use_builds'] );
		self::assertSame(
			array(
				'label'   => 'Primary provider',
				'details' => array(
					'region' => 'Europe',
					'tags'   => array( 'fast', 'static site' ),
				),
			),
			$saved['custom_provider']
		);
	}

	public function test_target_picker_keeps_patterns_url_escapes_and_legacy_exclusions(): void {
		$regex = '/(?<part>archive)\/\d+$/i';
		$targets = "https://example.test/a%20page/\n" . $regex;
		$rows = array( array( 'url' => 'preview' ), array( 'url' => $regex ) );
		WpEnv::$options['simply-static'] = array( 'urls_to_exclude' => $rows, 'integrations' => array() );
		WpEnv::$transients['simply_static_has_build_terms'] = 0;
		self::assertSame( "preview\n" . $regex, $this->rest->get_settings()['urls_to_exclude'] );
		$this->saveSettings( array( 'additional_urls' => $targets, 'additional_files' => $regex, 'urls_to_exclude' => $rows ) );
		self::assertSame( $targets, WpEnv::$options['simply-static']['additional_urls'] );
		self::assertSame( $regex, WpEnv::$options['simply-static']['additional_files'] );
		self::assertSame( "preview\n" . $regex, WpEnv::$options['simply-static']['urls_to_exclude'] );
	}

	public function test_search_display_options_can_be_customized_and_reset(): void {
		$this->saveSettings( array( 'search_results_heading' => '<b>Gezocht naar:</b>', 'search_excerpt_length' => '45' ) );
		$saved = WpEnv::$options['simply-static'];
		self::assertSame( 'Gezocht naar:', $saved['search_results_heading'] );
		self::assertSame( 45, $saved['search_excerpt_length'] );

		foreach ( array( 0, -1, '2.5', 'words', true, array( 40 ) ) as $invalid ) {
			$request = new \WP_REST_Request( array( 'search_excerpt_length' => $invalid ) );
			$response = json_decode( (string) $this->rest->save_settings( $request ), true );
			self::assertSame( 400, $response['status'] );
			self::assertSame( $saved, WpEnv::$options['simply-static'] );
		}

		$this->saveSettings( array( 'search_results_heading' => '', 'search_excerpt_length' => '' ) );
		self::assertSame( '', WpEnv::$options['simply-static']['search_results_heading'] );
		self::assertSame( 20, WpEnv::$options['simply-static']['search_excerpt_length'] );
	}

	public function test_fetch_concurrency_accepts_only_one_to_four_requests(): void {
		foreach ( array( 1, '2', 3, '4' ) as $limit ) {
			$this->saveSettings( array( 'fetch_concurrency' => $limit ) );
			self::assertSame( (int) $limit, WpEnv::$options['simply-static']['fetch_concurrency'] );
		}
		foreach ( array( 0, 5, '2.5', true, array( 2 ) ) as $invalid ) {
			$request = new \WP_REST_Request( array( 'fetch_concurrency' => $invalid ) );
			$response = json_decode( (string) $this->rest->save_settings( $request ), true );
			self::assertSame( 400, $response['status'] );
			self::assertSame( 4, WpEnv::$options['simply-static']['fetch_concurrency'] );
		}
	}

	public function test_save_settings_normalizes_ftp_and_sftp_connection_controls(): void {
		$this->saveSettings(
			array(
				'ftp_port'         => '70000',
				'sftp_port'        => '2222',
				'ftp_timeout'      => '1',
				'sftp_timeout'     => '900',
				'ftp_passive_mode' => 'false',
				'sftp_bulk_upload' => 'yes',
			)
		);

		$saved = WpEnv::$options['simply-static'];
		self::assertSame( 21, $saved['ftp_port'] );
		self::assertSame( 2222, $saved['sftp_port'] );
		self::assertSame( 5, $saved['ftp_timeout'] );
		self::assertSame( 300, $saved['sftp_timeout'] );
		self::assertFalse( $saved['ftp_passive_mode'] );
		self::assertTrue( $saved['sftp_bulk_upload'] );
	}

	public function test_save_settings_preserves_valid_custom_replacement_text_and_rejects_invalid_rows(): void {
		$this->saveSettings(
			array(
				'custom_replacements' => array(
					array(
						'search'  => "<meta name=\"generator\">\n",
						'replace' => "  <meta name=\"site\" content=\"static\">\n",
					),
					array( 'search' => '', 'replace' => 'must be ignored' ),
					array( 'search' => array( 'invalid' ), 'replace' => 'must be ignored' ),
					array( 'search' => "remove\0null", 'replace' => "safe\0value" ),
				),
			)
		);

		self::assertSame(
			array(
				array(
					'search'  => "<meta name=\"generator\">\n",
					'replace' => "  <meta name=\"site\" content=\"static\">\n",
				),
				array( 'search' => 'removenull', 'replace' => 'safevalue' ),
			),
			WpEnv::$options['simply-static']['custom_replacements']
		);
	}

	/**
	 * @dataProvider unsafeWebhookProvider
	 */
	public function test_save_settings_rejects_private_and_invalid_webhook_urls( string $field, string $url ): void {
		$this->saveSettings( array( $field => $url ) );

		self::assertSame( '', WpEnv::$options['simply-static'][ $field ] );
	}

	/** @return array<string,array{string,string}> */
	public function unsafeWebhookProvider(): array {
		return array(
			'unified private IPv4' => array( 'ss_webhook_url', 'http://127.0.0.1/hook' ),
			'unified invalid'      => array( 'ss_webhook_url', 'javascript:alert(1)' ),
			'legacy private IPv4'  => array( 'ss_single_export_webhook_url', 'http://10.0.0.8/hook' ),
			'legacy invalid'       => array( 'ss_single_export_webhook_url', 'not a URL' ),
		);
	}

	public function test_save_settings_accepts_a_public_https_webhook_url(): void {
		$this->saveSettings( array( 'ss_webhook_url' => 'https://hooks.example.test/deploy' ) );

		self::assertSame(
			'https://hooks.example.test/deploy',
			WpEnv::$options['simply-static']['ss_webhook_url']
		);
	}

	public function test_save_settings_preserves_internal_runtime_values_even_if_the_form_attempts_to_replace_them(): void {
		$runtime = array(
			'encryption_key'                 => 'installation-key',
			'archive_status_messages'        => array( 'fetch' => array( 'message' => 'Running' ) ),
			'archive_deploy_id'               => 'deployment-123',
			'deploy_manifest_schema_version' => 2,
			'pages_status'                   => array( 'total' => 15, 'done' => 4 ),
			'archive_name'                   => 'simply-static-1.zip',
			'archive_start_time'             => '2026-07-12 10:00:00',
			'archive_end_time'               => null,
			'generate_type'                  => 'update',
			'archive_task_list'              => array( 'setup', 'fetch_urls', 'create_zip_archive', 'wrapup' ),
			'zip_batch_offset'               => 250,
			'zip_batch_state'                => array( 'offset' => 250, 'pending' => true ),
			'zip_total_files'                => 900,
			'zip_files'                      => array( '/tmp/archive/a.html', '/tmp/archive/b.html' ),
			'version'                        => '3.4.5',
		);
		WpEnv::$options['simply-static'] = $runtime + array( 'delivery_method' => 'zip' );

		$this->saveSettings( array(
			'delivery_method'         => 'local',
			'encryption_key'          => 'attacker-controlled',
			'archive_status_messages' => array( 'injected' => 'message' ),
			'archive_name'            => '../../outside.zip',
			'generate_type'           => 'export',
			'archive_task_list'       => array( 'injected_task' ),
			'zip_batch_offset'        => 0,
			'zip_batch_state'         => array( 'offset' => 0, 'pending' => false ),
			'zip_total_files'         => 0,
			'zip_files'               => array(),
			'version'                 => '0.0.0',
		) );

		foreach ( $runtime as $key => $value ) {
			self::assertSame( $value, WpEnv::$options['simply-static'][ $key ], $key );
		}
		self::assertSame( 'local', WpEnv::$options['simply-static']['delivery_method'] );
	}

	public function test_cross_site_site_admin_is_denied_without_network_authorization(): void {
		$this->configureMultisiteTarget();
		WpEnv::$capabilities = array(
			'publish_pages'  => true,
			'manage_options' => true,
		);

		$request = new \WP_REST_Request( array( 'blog_id' => 2 ) );

		self::assertFalse( $this->rest->can_generate_for_request( $request ) );
		self::assertFalse( $this->rest->can_view_activity_log_for_request( $request ) );
	}

	/**
	 * @dataProvider inactiveSiteProvider
	 */
	public function test_network_admin_is_denied_for_inactive_target_sites( string $status ): void {
		$this->configureMultisiteTarget( array( $status => 1 ) );
		WpEnv::$capabilities['manage_network_options'] = true;

		$request = new \WP_REST_Request( array( 'blog_id' => 2 ) );

		self::assertFalse( $this->rest->can_generate_for_request( $request ) );
		self::assertFalse( $this->rest->can_view_activity_log_for_request( $request ) );
	}

	/** @return array<string,array{string}> */
	public function inactiveSiteProvider(): array {
		return array(
			'deleted'  => array( 'deleted' ),
			'spam'     => array( 'spam' ),
			'archived' => array( 'archived' ),
		);
	}

	public function test_authorized_network_admin_can_access_an_active_target_site(): void {
		$this->configureMultisiteTarget();
		WpEnv::$capabilities['manage_network_options'] = true;

		$request = new \WP_REST_Request( array( 'blog_id' => 2 ) );

		self::assertTrue( $this->rest->can_generate_for_request( $request ) );
		self::assertTrue( $this->rest->can_view_activity_log_for_request( $request ) );
	}

	public function test_explicit_empty_integrations_remains_empty_after_save_and_read(): void {
		$this->saveSettings( array( 'integrations' => array() ) );
		WpEnv::$transients['simply_static_has_build_terms'] = 0;

		self::assertSame( array(), WpEnv::$options['simply-static']['integrations'] );
		self::assertSame( array(), $this->rest->get_settings()['integrations'] );
	}

	/** @param array<string,mixed> $params */
	private function saveSettings( array $params ): void {
		$response = json_decode(
			(string) $this->rest->save_settings( new \WP_REST_Request( $params ) ),
			true
		);

		self::assertSame( 200, $response['status'] ?? null );
	}

	/** @param array<string,mixed> $overrides */
	private function configureMultisiteTarget( array $overrides = array() ): void {
		WpEnv::$multisite = true;
		WpEnv::$sites[2]  = (object) array_merge(
			array(
				'blog_id'  => 2,
				'deleted'  => 0,
				'spam'     => 0,
				'archived' => 0,
			),
			$overrides
		);
		WpEnv::$site_capabilities[2] = array(
			'publish_pages'  => true,
			'manage_options' => true,
		);
	}
}
