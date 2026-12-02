<?php

declare(strict_types=1);

namespace Simply_Static\Tests\Unit;

use Simply_Static\Options;
use Simply_Static\Page;
use Simply_Static\Tests\Support\UnitTestCase;
use Simply_Static\Tests\Support\WpTestEnvironment as WpEnv;
use Simply_Static\Yoast_Integration;
use Simply_Static\Yoast_Sitemap_Handler;

final class YoastTestSitemapsRouter {
	public static function get_base_url( $name ) {
		return home_url( $name );
	}
}

/**
 * The installed Yoast plugin path and version are process-wide constants.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class YoastSitemapStylesheetTest extends UnitTestCase {
	private $directory;
	private $archive;

	protected function setUp(): void {
		parent::setUp();
		foreach ( array(
			'class-ss-plugin', 'class-ss-options', 'class-ss-util', 'class-ss-phpuri', 'class-ss-query',
			'models/class-ss-model', 'models/class-ss-page', 'handlers/class-ss-page-handler',
			'handlers/class-ss-yoast-sitemap-handler', 'integrations/class-ss-integration', 'integrations/class-ss-yoast-integration',
		) as $source ) {
			$this->requireSource( 'src/' . $source . '.php' );
		}

		$this->directory = sys_get_temp_dir() . '/ss-yoast-' . uniqid();
		$this->archive   = $this->directory . '/archive';
		mkdir( $this->directory . '/css', 0777, true );
		mkdir( $this->archive );
		define( 'WPSEO_FILE', $this->directory . '/wp-seo.php' );
		class_alias( YoastTestSitemapsRouter::class, 'WPSEO_Sitemaps_Router' );

		WpEnv::$home_url = 'https://example.test/wordpress';
		Options::instance()
			->set( 'origin_url', WpEnv::$home_url )
			->set( 'destination_url_type', 'absolute' )
			->set( 'destination_scheme', 'https://' )
			->set( 'destination_host', 'static.example/site' );
	}

	protected function tearDown(): void {
		foreach ( array( $this->archive, $this->directory . '/css' ) as $directory ) {
			foreach ( glob( $directory . '/*' ) as $file ) {
				unlink( $file );
			}
			rmdir( $directory );
		}
		rmdir( $this->directory );
		parent::tearDown();
	}

	private function handler( string $name ): Yoast_Sitemap_Handler {
		return new Yoast_Sitemap_Handler( Page::initialize( array( 'url' => home_url( $name ), 'file_path' => $name ) ) );
	}

	/** @dataProvider yoastReleases */
	public function test_export_uses_the_installed_stylesheet( string $version, string $extension, bool $prints_instruction ): void {
		define( 'WPSEO_VERSION', $version );
		$file = 'main-sitemap.' . $extension;
		$mime = 'text/' . $extension;
		file_put_contents( $this->directory . '/css/' . $file, $mime );
		$instruction = '<?xml-stylesheet type="' . $mime . '" href="' . plugin_dir_url( WPSEO_FILE ) . 'css/' . $file . '"?>';
		$handler     = $this->handler( 'sitemap_index.xml' );
		$handler->run_hooks();
		self::assertSame(
			'<?xml-stylesheet type="' . $mime . '" href="' . home_url( $file ) . '"?>',
			apply_filters( 'wpseo_stylesheet_url', $instruction )
		);

		$prolog = '<?xml version="1.0" encoding="UTF-8"?>' . ( $prints_instruction ? $instruction : '' );
		$index  = $prolog . '<sitemapindex><sitemap><loc>' . home_url( 'post-sitemap2.xml' ) . '</loc></sitemap></sitemapindex>';
		$alias  = $this->handler( 'sitemap.xml' );
		self::assertSame( home_url( 'sitemap_index.xml' ), $alias->prepare_url( home_url( 'sitemap.xml' ) ) );

		foreach ( array( 'sitemap_index.xml' => $index, 'post-sitemap2.xml' => $prolog . '<urlset/>', 'sitemap.xml' => $index ) as $name => $xml ) {
			file_put_contents( $this->archive . '/' . $name, $xml );
			$this->handler( $name )->after_file_fetch( $this->archive );
		}

		self::assertSame( $mime, file_get_contents( $this->archive . '/' . $file ) );
		foreach ( array( 'sitemap.xml', 'sitemap_index.xml', 'post-sitemap2.xml' ) as $name ) {
			$xml = file_get_contents( $this->archive . '/' . $name );
			self::assertSame( 1, substr_count( $xml, '<?xml-stylesheet' ) );
			self::assertStringContainsString( '<?xml-stylesheet type="' . $mime . '" href="https://static.example/site/' . $file . '"?>', $xml );
		}
		self::assertStringContainsString( '<loc>https://static.example/site/post-sitemap2.xml</loc>', file_get_contents( $this->archive . '/sitemap.xml' ) );
		self::assertContains( home_url( $file ), ( new Yoast_Integration() )->add_sitemap_url( array() ) );
	}

	public function yoastReleases(): array {
		return array(
			'29.0 CSS' => array( '29.0', 'css', true ),
			'28.9 omits the processing instruction' => array( '28.9', 'css', false ),
			'28.8 legacy XSL' => array( '28.8', 'xsl', true ),
		);
	}

	public function test_cached_main_xsl_is_upgraded_without_overriding_custom_stylesheets(): void {
		define( 'WPSEO_VERSION', '29.0' );
		file_put_contents( $this->directory . '/css/main-sitemap.css', 'urlset {}' );

		$handler = $this->handler( 'post-sitemap.xml' );
		$custom  = '<?xml-stylesheet type="text/css" href="https://cdn.example/main-sitemap.css"?>';
		self::assertSame( $custom, $handler->stylesheet_url( $custom ) );
		self::assertSame( '', $handler->stylesheet_url( '' ) );

		$cached = "<?xml-stylesheet href='" . home_url( 'main-sitemap.xsl' ) . "' type='text/xsl'?>";
		$path   = $this->archive . '/post-sitemap.xml';
		file_put_contents( $path, '<?xml version="1.0"?>' . $cached . '<urlset/>' );
		$handler->after_file_fetch( $this->archive );
		self::assertStringContainsString( '<?xml-stylesheet type="text/css" href="https://static.example/site/main-sitemap.css"?>', file_get_contents( $path ) );
	}

	public function test_addon_stylesheets_are_queued_only_when_registered_and_keep_their_names(): void {
		define( 'WPSEO_VERSION', '29.0' );
		file_put_contents( $this->directory . '/css/main-sitemap.css', 'urlset {}' );
		$integration = new Yoast_Integration();
		$additional  = array( home_url( 'already-queued/' ) );
		$expected    = array_merge( $additional, array( home_url( 'sitemap.xml' ), home_url( 'sitemap_index.xml' ), home_url( 'main-sitemap.css' ) ) );
		self::assertSame( $expected, $integration->add_sitemap_url( $additional ) );

		foreach ( array( 'news', 'video', 'geo', 'locations' ) as $type ) {
			add_action( 'wpseo_css_' . $type, '__return_true' );
			$name        = $type . '-sitemap.css';
			$expected[]  = home_url( $name );
			$instruction = '<?xml-stylesheet type="text/css" href="//example.test/wordpress/' . $name . '"?>';
			$handler     = $this->handler( $type . '-sitemap.xml' );
			self::assertSame( $instruction, $handler->stylesheet_url( $instruction ) );

			$path = $this->archive . '/' . $type . '-sitemap.xml';
			file_put_contents( $path, '<?xml version="1.0"?>' . $instruction . '<urlset/>' );
			$handler->after_file_fetch( $this->archive );
			self::assertStringContainsString( 'href="https://static.example/site/' . $name . '"', file_get_contents( $path ) );
		}
		self::assertSame( $expected, $integration->add_sitemap_url( $additional ) );

		$path = $this->archive . '/news-sitemap.xml';
		$xml  = '<?xml version="1.0"?><urlset/>';
		file_put_contents( $path, $xml );
		$this->handler( 'news-sitemap.xml' )->after_file_fetch( $this->archive );
		self::assertSame( $xml, file_get_contents( $path ) );
	}
}
