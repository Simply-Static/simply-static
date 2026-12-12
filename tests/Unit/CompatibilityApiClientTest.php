<?php

declare(strict_types=1);

namespace Simply_Static\Tests\Unit;

use Simply_Static\Compatibility_API_Client;
use Simply_Static\Plugin_Compatibility;
use Simply_Static\Tests\Support\UnitTestCase;
use Simply_Static\Tests\Support\WpTestEnvironment as WpEnv;

final class CompatibilityApiClientTest extends UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		$this->requireSource( 'src/class-ss-compatibility-api-client.php' );
		$this->requireSource( 'src/class-ss-plugin-compatibility.php' );
	}

	public function test_fetches_filters_and_caches_static_snapshot(): void {
		WpEnv::$remote_response['body'] = wp_json_encode( array(
			'schema_version' => '1.0',
			'plugins'        => array(
				array(
					'slug'                => 'working-plugin',
					'name'                => 'Working Plugin',
					'status'              => 'compatible_with_config',
					'compatible'          => true,
					'recommended_product' => 'pro',
					'icon'                => 'https://example.test/icon.svg',
				),
				array(
					'slug'       => 'dynamic-plugin',
					'name'       => 'Dynamic Plugin',
					'status'     => 'not_compatible',
					'compatible' => false,
				),
			),
		) );

		$plugins = Compatibility_API_Client::get_plugins();

		self::assertCount( 1, $plugins );
		self::assertSame( 'working-plugin', $plugins[0]['slug'] );
		self::assertSame( 'compatible_with_config', $plugins[0]['status'] );
		self::assertCount( 1, WpEnv::$remote_requests );
		self::assertSame( 'SAFE_GET', WpEnv::$remote_requests[0]['method'] );
		self::assertSame( Compatibility_API_Client::DEFAULT_ENDPOINT, WpEnv::$remote_requests[0]['url'] );
		// The published November 2026 snapshot exceeds 14 MiB after decompression.
		self::assertGreaterThanOrEqual( 15 * 1024 * 1024, WpEnv::$remote_requests[0]['args']['limit_response_size'] );

		// A second read comes from the transient and performs no network request.
		self::assertSame( $plugins, Compatibility_API_Client::get_plugins() );
		self::assertCount( 1, WpEnv::$remote_requests );
		Compatibility_API_Client::clear_cache();
		WpEnv::$remote_response['response']['code'] = 503;
		self::assertSame( $plugins, Compatibility_API_Client::get_plugins() );
	}

	public function test_uses_last_known_good_snapshot_when_remote_file_is_unavailable(): void {
		$stale = array( array( 'slug' => 'cached-plugin', 'name' => 'Cached Plugin' ) );
		WpEnv::$site_options[ Compatibility_API_Client::SNAPSHOT_OPTION ] = $stale;
		WpEnv::$remote_response['response']['code'] = 503;

		self::assertSame( $stale, Compatibility_API_Client::get_plugins() );
		self::assertStringContainsString( '503', WpEnv::$site_options[ Compatibility_API_Client::LAST_ERROR_OPTION ] );
		self::assertSame( $stale, Compatibility_API_Client::get_plugins() );
		self::assertCount( 1, WpEnv::$remote_requests );
	}

	public function test_invalid_feed_without_a_snapshot_is_retried_after_the_error_cache_clears(): void {
		WpEnv::$remote_response['body'] = '{"plugins":[';
		self::assertSame( array(), Compatibility_API_Client::get_plugins() );
		self::assertSame( array(), Compatibility_API_Client::get_plugins() );
		self::assertCount( 1, WpEnv::$remote_requests );
		self::assertArrayNotHasKey( Compatibility_API_Client::SNAPSHOT_OPTION, WpEnv::$site_options );

		Compatibility_API_Client::clear_cache();
		WpEnv::$remote_response['body'] = '{"plugins":[{"slug":"one-file","status":"fully_compatible"}]}';
		self::assertSame( array( 'one-file' ), wp_list_pluck( Compatibility_API_Client::get_plugins(), 'slug' ) );
		self::assertCount( 2, WpEnv::$remote_requests );
	}

	public function test_form_consent_and_translation_integrations_are_pro_teasers(): void {
		$this->requireSource( 'src/integrations/class-ss-integration.php' );
		$this->requireSource( 'src/integrations/class-ss-pro-integration.php' );
		foreach ( array(
			'multilingual'            => \Simply_Static\Multilingual_Integration::class,
			'sureforms'               => \Simply_Static\SureForms_Integration::class,
			'termageddon-usercentrics' => \Simply_Static\Termageddon_Integration::class,
		) as $id => $class ) {
			$this->requireSource( "src/integrations/pro/class-ss-{$id}-integration.php" );
			$integration = new $class();
			self::assertTrue( $integration->is_pro() );
			self::assertFalse( $integration->can_run() );
			$card = $integration->js_object();
			self::assertSame( 'both', $card['products'] );
			self::assertSame( 'sureforms' === $id ? 'both' : 'static', $card['site_mode'] );
			self::assertNotEmpty( $card['description'] );
		}
	}

	public function test_form_catalog_detects_licensed_editions_and_builder_extensions(): void {
		$this->requireSource( 'src/admin/inc/class-ss-form-provider-catalog.php' );
		$cards = \Simply_Static\Form_Provider_Catalog::cards( array(
			'custom-wpforms/wpforms.php' => array( 'Name' => 'WPForms', 'TextDomain' => 'wpforms-lite' ),
			'elementor/elementor.php'    => array( 'Name' => 'Elementor', 'TextDomain' => 'elementor' ),
			'ws-form-pro/ws-form.php'    => array( 'Name' => 'WS Form PRO', 'TextDomain' => 'ws-form' ),
			'custom/extension.php'       => array( 'Name' => 'Breakdance Forms for Oxygen', 'TextDomain' => 'custom' ),
		) );
		self::assertCount( 11, $cards ); // SureForms supplies the twelfth card through its integration.
		self::assertSame( array( 'oxygen-forms', 'wpforms', 'ws-form' ), array_keys( array_filter( $cards, static function ( $card ) {
			return $card['can_run'];
		} ) ) );
		foreach ( $cards as $card ) {
			self::assertTrue( $card['pro'] );
			self::assertSame( 'forms', $card['category'] );
			self::assertNotEmpty( $card['description'] );
			self::assertSame( 'both', $card['site_mode'] );
		}
	}

	public function test_borlabs_is_a_headless_pro_or_studio_teaser(): void {
		$this->requireSource( 'src/integrations/class-ss-integration.php' );
		$this->requireSource( 'src/integrations/class-ss-pro-integration.php' );
		$this->requireSource( 'src/integrations/pro/class-ss-borlabs-cookie-integration.php' );
		$integration = new \Simply_Static\Borlabs_Cookie_Integration();
		$integration->load();
		self::assertFalse( $integration->can_run() );
		self::assertTrue( $integration->is_pro() );
		self::assertSame( 'both', $integration->js_object()['products'] );
		self::assertSame( 'headless', $integration->js_object()['site_mode'] );
		$check = apply_filters( 'ss_diagnostic_plugin_check_borlabs-cookie', null );
		self::assertStringContainsString( 'Pro or Studio', $check['error'] );
		$records = apply_filters( 'ss_compatible_plugins', array() );
		self::assertFalse( $records[0]['wporg'] );
	}

	public function test_analytics_listings_include_the_pro_requirement_even_on_free(): void {
		$this->requireSource( 'src/integrations/class-ss-integration.php' );
		$this->requireSource( 'src/integrations/class-ss-pro-integration.php' );
		$providers = array(
			'burst-statistics' => \Simply_Static\Burst_Statistics_Integration::class,
			'independent-analytics' => \Simply_Static\Independent_Analytics_Integration::class,
			'koko-analytics' => \Simply_Static\Koko_Analytics_Integration::class,
		);
		foreach ( $providers as $slug => $class ) {
			$this->requireSource( "src/integrations/pro/class-ss-{$slug}-integration.php" );
			$integration = new $class();
			$integration->load();
			self::assertSame( 'both', $integration->js_object()['products'] );
			self::assertSame( 'headless', $integration->js_object()['site_mode'] );
			$check = apply_filters( 'ss_diagnostic_plugin_check_' . $slug, null );
			self::assertFalse( $check['test'] );
			self::assertStringContainsString( 'compatible with Simply Static Pro', $check['error'] );
			add_filter( 'simply_static_integration_' . $slug . '_enabled', '__return_true' );
			self::assertTrue( apply_filters( 'ss_diagnostic_plugin_check_' . $slug, null )['test'] );
		}

		$rows = apply_filters( 'ss_compatible_plugins', array( array( 'slug' => 'burst-statistics', 'version' => '3.7.6' ) ) );
		self::assertSame( array_keys( $providers ), array_column( $rows, 'slug' ) );
		self::assertSame( array( 'compatible_with_config' ), array_values( array_unique( array_column( $rows, 'status' ) ) ) );
		self::assertSame( array( 'pro', 'pro', 'pro' ), array_column( $rows, 'recommended_product' ) );
		self::assertSame( '3.7.6', $rows[0]['version'] );
	}

	public function test_paid_plugin_edition_can_use_the_compatibility_record_for_its_text_domain(): void {
		WpEnv::$site_transients[ Compatibility_API_Client::CACHE_KEY ] = 'snapshot';
		WpEnv::$site_options[ Compatibility_API_Client::SNAPSHOT_OPTION ] = array(
			array( 'slug' => 'independent-analytics', 'name' => 'Independent Analytics', 'status' => 'compatible_with_config' ),
		);
		$meta = ( new Plugin_Compatibility() )->filter_plugin_row_meta( array(), 'independent-analytics-pro/iawp.php', array(
			'slug' => 'independent-analytics-pro', 'TextDomain' => 'independent-analytics',
		) );
		self::assertSame( array( 'Compatible with Simply Static (requires configuration)' ), $meta );
	}

	public function test_plugin_compatibility_uses_central_data_and_keeps_filter_contract(): void {
		WpEnv::$site_transients[ Compatibility_API_Client::CACHE_KEY ] = 'snapshot';
		WpEnv::$site_options[ Compatibility_API_Client::SNAPSHOT_OPTION ] = array(
			array( 'slug' => 'central-plugin', 'name' => 'Central Plugin', 'status' => 'fully_compatible' ),
		);
		add_filter( 'ss_compatible_plugins', static function ( array $plugins ): array {
			$plugins[] = array( 'slug' => 'filtered-plugin', 'name' => 'Filtered Plugin' );
			return $plugins;
		} );

		$compatibility = new Plugin_Compatibility();
		$plugins       = $compatibility->get_plugins();

		self::assertSame( array( 'central-plugin', 'filtered-plugin' ), wp_list_pluck( $plugins, 'slug' ) );
		self::assertSame( array(), WpEnv::$remote_requests );
	}

	public function test_wordpress_rows_and_install_cards_use_the_same_filtered_status(): void {
		WpEnv::$site_transients[ Compatibility_API_Client::CACHE_KEY ] = 'snapshot';
		WpEnv::$site_options[ Compatibility_API_Client::SNAPSHOT_OPTION ] = array(
			array( 'slug' => 'directory-plugin', 'status' => 'compatible_with_config' ),
		);
		$filter_calls = 0;
		add_filter( 'ss_compatible_plugins', static function ( $plugins ) use ( &$filter_calls ) {
			++$filter_calls;
			$plugins[] = array( 'slug' => 'one-file' );
			return $plugins;
		} );
		new Plugin_Compatibility();

		$configured = 'Compatible with Simply Static (requires configuration)';
		$compatible = 'Compatible with Simply Static';
		foreach ( array(
			array( 'renamed/main.php', array( 'slug' => 'directory-plugin' ), $configured ),
			array( 'directory-plugin/main.php', array(), $configured ),
			array( 'one-file.php', array(), $compatible ),
			array( 'unlisted/main.php', array(), null ),
		) as list( $file, $data, $label ) ) {
			$meta = array( 'Version 1.0' );
			self::assertSame( $label ? array( $meta[0], $label ) : $meta, apply_filters( 'plugin_row_meta', $meta, $file, $data ) );
		}

		foreach ( array( 'directory-plugin' => $configured, 'one-file' => $compatible ) as $slug => $label ) {
			$card = apply_filters( 'plugin_install_description', 'Description', array( 'slug' => $slug ) );
			self::assertStringStartsWith( 'Description', $card );
			self::assertStringContainsString( 'class="ss-extension-card-message"', $card );
			self::assertStringContainsString( 'aria-label="' . $label . '"', $card );
		}
		self::assertSame( 'Description', apply_filters( 'plugin_install_description', 'Description', array( 'slug' => 'unlisted' ) ) );
		self::assertSame( 1, $filter_calls );
	}
}
