<?php

declare(strict_types=1);

namespace Simply_Static\Tests\Unit;

use Simply_Static\Options;
use Simply_Static\Page;
use Simply_Static\Tests\Support\UnitTestCase;
use Simply_Static\Tests\Support\WpTestEnvironment as WpEnv;
use Simply_Static\Url_Extractor;
use Simply_Static\Url_Fetcher;
use Simply_Static\Util;

final class UrlExtractorTest extends UnitTestCase {

	/** @var string */
	private $archive_dir;

	protected function setUp(): void {
		parent::setUp();
		$this->requireSource( 'src/class-ss-plugin.php' );
		$this->requireSource( 'src/class-ss-options.php' );
		$this->requireSource( 'src/class-ss-phpuri.php' );
		$this->requireSource( 'src/class-ss-html-encoding-helper.php' );
		$this->requireSource( 'src/class-ss-util.php' );
		$this->requireSource( 'src/class-ss-query.php' );
		$this->requireSource( 'src/models/class-ss-model.php' );
		$this->requireSource( 'src/models/class-ss-page.php' );
		$this->requireSource( 'src/handlers/class-ss-page-handler.php' );
		$this->requireSource( 'src/class-ss-url-fetcher.php' );
		$this->requireSource( 'src/class-ss-url-extractor.php' );

		$base = WpEnv::$upload_dir['basedir'] . '/simply-static/url-extractor';
		WpEnv::$options['simply-static'] = array(
			'temp_files_dir'       => $base,
			'archive_name'         => 'archive/',
			'destination_url_type' => 'absolute',
			'destination_scheme'   => 'https://',
			'destination_host'     => 'static.example.test',
			'relative_path'        => '',
			'origin_url'           => '',
			'force_replace_url'    => false,
			'use_forms'            => false,
			'use_comments'         => false,
		);
		Options::reinstance();
		$this->archive_dir = trailingslashit( $base ) . 'archive/';
		wp_mkdir_p( $this->archive_dir );
	}

	/**
	 * @dataProvider htmlLinkProvider
	 */
	public function test_extracts_local_html_links_and_ignores_non_crawlable_links( string $html, ?string $expected ): void {
		$extractor = $this->extractor( 'html', $html );
		$urls      = $extractor->extract_and_update_urls();

		if ( null === $expected ) {
			self::assertSame( array(), array_values( $urls ) );
		} else {
			self::assertContains( $expected, $urls );
		}
	}

	/** @return array<string,array{string,?string}> */
	public function htmlLinkProvider(): array {
		return array(
			'root relative'       => array( '<a href="/one.html">one</a>', 'https://example.test/one.html' ),
			'document relative'   => array( '<a href="two.html">two</a>', 'https://example.test/blog/two.html' ),
			'parent path'         => array( '<a href="../three.html">three</a>', 'https://example.test/three.html' ),
			'protocol relative'   => array( '<a href="//example.test/four.html">four</a>', 'https://example.test/four.html' ),
			'query and fragment'  => array( '<a href="/five.html?q=1#part">five</a>', 'https://example.test/five.html' ),
			'external'            => array( '<a href="https://external.test/a">external</a>', null ),
			'javascript'          => array( '<a href="javascript:alert(1)">bad</a>', null ),
			'fragment only'       => array( '<a href="#section">same page</a>', null ),
			'commented markup'    => array( '<!-- <a href="/hidden">hidden</a> -->', null ),
		);
	}

	public function test_extracts_srcset_style_and_media_attributes(): void {
		$html = '<style>.hero{background:url("/hero.webp")}</style>'
			. '<img src="/image.jpg" srcset="/small.jpg 320w, /large.jpg 1280w" style="mask-image:url(/mask.svg)">'
			. '<video src="movie.mp4" poster="/poster.jpg"></video>';
		$urls = $this->extractor( 'html', $html )->extract_and_update_urls();

		foreach ( array(
			'https://example.test/hero.webp',
			'https://example.test/image.jpg',
			'https://example.test/small.jpg',
			'https://example.test/large.jpg',
			'https://example.test/mask.svg',
			'https://example.test/blog/movie.mp4',
			'https://example.test/poster.jpg',
		) as $expected ) {
			self::assertContains( $expected, $urls );
		}
	}

	public function test_smart_crawl_follows_page_links_matching_an_additional_url_regex(): void {
		WpEnv::$options['simply-static']['smart_crawl'] = true;
		WpEnv::$options['simply-static']['additional_urls'] = '/\\/faq\\/.*$/i';
		Options::reinstance();

		$html = '<a href="/faq/">FAQ index</a>'
			. '<a href="/faq/bad-credit-boat-loans-faqs">FAQ category</a>'
			. '<a href="/about/">About</a>'
			. '<link rel="stylesheet" href="/wp-content/themes/site/style.css">';
		$urls = $this->extractor( 'html', $html )->extract_and_update_urls();

		self::assertContains( 'https://example.test/faq/', $urls );
		self::assertContains( 'https://example.test/faq/bad-credit-boat-loans-faqs', $urls );
		self::assertContains( 'https://example.test/wp-content/themes/site/style.css', $urls );
		self::assertNotContains( 'https://example.test/about/', $urls );
	}

	public function test_smart_crawl_discovers_referenced_core_assets_with_includes_crawler_disabled(): void {
		WpEnv::$options['simply-static']['smart_crawl'] = true;
		WpEnv::$options['simply-static']['crawlers']    = array( 'home', 'post_type' );
		Options::reinstance();

		$html = '<link rel="stylesheet" href="/wp-includes/css/dashicons.min.css?ver=6.8">'
			. '<script src="/wp-includes/js/jquery/jquery.min.js?ver=3.7.1"></script>'
			. '<a href="/about/">About</a>';
		$extractor = $this->extractor( 'html', $html );
		$urls      = $extractor->extract_and_update_urls();

		self::assertContains( 'https://example.test/wp-includes/css/dashicons.min.css', $urls );
		self::assertContains( 'https://example.test/wp-includes/js/jquery/jquery.min.js', $urls );
		self::assertNotContains( 'https://example.test/about/', $urls );
		self::assertStringContainsString( 'https://static.example.test/wp-includes/css/dashicons.min.css', $extractor->get_body() );
		self::assertStringContainsString( 'https://static.example.test/wp-includes/js/jquery/jquery.min.js', $extractor->get_body() );
	}

	public function test_smart_crawl_discovers_core_stylesheet_dependencies_with_includes_crawler_disabled(): void {
		WpEnv::$options['simply-static']['smart_crawl'] = true;
		WpEnv::$options['simply-static']['crawlers']    = array( 'home', 'post_type' );
		Options::reinstance();

		$css = '@font-face{font-family:dashicons;src:url("../fonts/dashicons.woff2")} '
			. '.icon{background-image:url("../images/spinner.gif")}';
		$extractor = $this->extractor( 'css', $css, 'dashicons.min.css', 'https://example.test/wp-includes/css/dashicons.min.css' );
		$urls      = $extractor->extract_and_update_urls();

		self::assertContains( 'https://example.test/wp-includes/fonts/dashicons.woff2', $urls );
		self::assertContains( 'https://example.test/wp-includes/images/spinner.gif', $urls );
		self::assertStringContainsString( 'https://static.example.test/wp-includes/fonts/dashicons.woff2', $extractor->get_body() );
		self::assertStringContainsString( 'https://static.example.test/wp-includes/images/spinner.gif', $extractor->get_body() );
	}

	public function test_removes_wordpress_rest_discovery_links_when_rest_api_is_not_exported(): void {
		WpEnv::$options['simply-static']['add_rest_api'] = false;
		Options::reinstance();

		$html = '<html><head>'
			. '<link href="https://example.test/wp-json/" rel="https://api.w.org/">'
			. '<link title="REST JSON" href="https://example.test/?rest_route=/wp/v2/pages/7" type="application/json" rel="alternate">'
			. '<link rel="alternate" type="application/json+oembed" href="https://example.test/wp-json/oembed/1.0/embed?url=https%3A%2F%2Fexample.test%2Fblog%2Fpage">'
			. '<link rel="alternate" type="text/xml+oembed" href="https://example.test/wp-json/oembed/1.0/embed?format=xml">'
			. '<link title="Site feed" rel="alternate" type="application/json" href="https://example.test/feed.json">'
			. '</head><body></body></html>';
		$extractor = $this->extractor( 'html', $html );
		$urls      = $extractor->extract_and_update_urls();
		$body      = $extractor->get_body();

		self::assertStringNotContainsString( 'api.w.org', $body );
		self::assertStringNotContainsString( 'rest_route', $body );
		self::assertStringNotContainsString( 'json+oembed', $body );
		self::assertStringNotContainsString( 'xml+oembed', $body );
		self::assertStringContainsString( 'title="Site feed"', $body );
		self::assertNotContains( 'https://example.test/wp-json/', $urls );
		self::assertContains( 'https://example.test/feed.json', $urls );
	}

	public function test_preserves_wordpress_rest_discovery_links_when_rest_api_is_exported(): void {
		WpEnv::$options['simply-static']['add_rest_api'] = true;
		Options::reinstance();

		$html      = '<link rel="https://api.w.org/" href="https://example.test/wp-json/">';
		$extractor = $this->extractor( 'html', $html );
		$urls      = $extractor->extract_and_update_urls();

		self::assertStringContainsString( 'rel="https://api.w.org/"', $extractor->get_body() );
		self::assertStringContainsString( 'href="https://static.example.test/wp-json/"', $extractor->get_body() );
		self::assertContains( 'https://example.test/wp-json/', $urls );
	}

	public function test_css_imports_and_urls_are_extracted_and_rewritten(): void {
		$css = '@import url("../base.css"); .a{background:url(./image.png)} .b{src:url(https://external.test/font.woff2)}'
			. ".c{background:url('../single.png')}";
		$extractor = $this->extractor( 'css', $css, 'assets/site.css' );
		$urls = $extractor->extract_and_update_urls();

		self::assertContains( 'https://example.test/base.css', $urls );
		self::assertContains( 'https://example.test/blog/image.png', $urls );
		self::assertContains( 'https://example.test/single.png', $urls );
		self::assertNotContains( 'https://external.test/font.woff2', $urls );
		self::assertStringContainsString( 'https://static.example.test/base.css', $extractor->get_body() );
		self::assertStringContainsString( "url('https://static.example.test/single.png')", $extractor->get_body() );
	}

	public function test_inline_styles_rewrite_font_urls_without_decoding_markup(): void {
		$html      = '<style>@font-face{src:url("https://example.test/fonts/site.woff2?a=1&amp;b=2")}'
			. '.label{--text:"&#60;/style&#62;&#60;em&#62;"}'
			. '.label:before{content:"&#x3c;em&#62;&#34;"}'
			. '.icon{background:url("https://external.test/icon.svg#&lt;/style&gt;")}</style>';
		$extractor = $this->extractor( 'html', $html );
		$urls      = $extractor->extract_and_update_urls();
		$body      = $extractor->get_body();

		self::assertContains( 'https://example.test/fonts/site.woff2', $urls );
		self::assertStringContainsString( 'url("https://static.example.test/fonts/site.woff2?a=1&b=2")', $body );
		self::assertStringContainsString( '--text:"&#60;/style&#62;&#60;em&#62;"', $body );
		self::assertStringContainsString( 'content:"\3c em\3e \22 "', $body );
		self::assertStringContainsString( 'url("https://external.test/icon.svg#%3C/style%3E")', $body );
		self::assertSame( 1, substr_count( $body, '</style>' ) );
	}

	public function test_css_content_escapes_preserve_following_spaces_and_hex_characters(): void {
		$extractor = $this->extractor( 'css', '.label::before{content:"A &#38; B &#x3c;em&#62;"}', 'label.css' );
		$extractor->extract_and_update_urls();

		// The first space terminates the escape. The second belongs to the label.
		self::assertSame( '.label::before{content:"A \26  B \3c em\3e "}', $extractor->get_body() );
	}

	public function test_html_restores_distinct_svg_data_uris_with_multi_digit_indexes(): void {
		$rules = array();
		foreach ( range( 0, 14 ) as $index ) {
			$rules[] = '.icon' . $index . '{background:url("data:image/svg+xml,<svg><title>icon-' . $index . '</title></svg>")}';
		}
		$extractor = $this->extractor( 'html', '<html><head><style>' . implode( $rules ) . '</style></head><body></body></html>' );
		$extractor->extract_and_update_urls();

		self::assertStringContainsString( implode( $rules ), $extractor->get_body() );
	}

	public function test_css_svg_data_uri_preserves_namespace_url(): void {
		$css = '.search{background-image:url("data:image/svg+xml,<svg xmlns=\\"http://www.w3.org/2000/svg\\" '
			. 'width=\\"24\\" height=\\"24\\" fill=\\"none\\" stroke=\\"rgb(136, 145, 164)\\">'
			. '<circle cx=\\"11\\" cy=\\"11\\" r=\\"8\\"></circle></svg>")}'
			. '.select{mask-image:url("data:image/svg+xml,%3Csvg xmlns=\\"http://www.w3.org/2000/svg\\"%3E%3C/svg%3E")}';
		$extractor = $this->extractor( 'css', $css, 'assets/site.css' );

		$extractor->extract_and_update_urls();

		self::assertSame( $css, $extractor->get_body() );
	}

	public function test_cropper_stylesheet_only_crawls_active_assets(): void {
		$css = '.label::after{content:"/*"}'
			. "/* @done_in_js\nbackground: url(castle.jpg); https://example.test/comment.jpg\n*/"
			. '.imgCrop_marqueeHoriz{background:url(marqueeHoriz.gif)}'
			. '.cover{background:url("/uploads/castle.jpg")}';
		$extractor = $this->extractor( 'css', $css, 'cropper.css', 'https://example.test/wp-includes/js/crop/cropper.css' );
		$urls      = $extractor->extract_and_update_urls();

		self::assertNotContains( 'https://example.test/wp-includes/js/crop/castle.jpg', $urls );
		self::assertNotContains( 'https://example.test/comment.jpg', $urls );
		self::assertContains( 'https://example.test/wp-includes/js/crop/marqueeHoriz.gif', $urls );
		self::assertContains( 'https://example.test/uploads/castle.jpg', $urls );
		self::assertStringContainsString( 'background: url(castle.jpg); https://example.test/comment.jpg', $extractor->get_body() );
	}

	public function test_large_css_svg_data_uri_does_not_empty_stylesheet(): void {
		$path = str_repeat( 'M0 0L1 1', 4000 );
		$css  = '.icon{background-image:url("data:image/svg+xml,<svg xmlns=\\"http://www.w3.org/2000/svg\\">'
			. '<path d=\\"' . $path . '\\"></path></svg>")}.after{background-image:url("../after.png")}';
		$expected  = str_replace( '../after.png', 'https://static.example.test/after.png', $css );
		$extractor = $this->extractor( 'css', $css, 'assets/large-svg.css' );

		$extractor->extract_and_update_urls();

		$body = $extractor->get_body();
		self::assertSame( strlen( $expected ), strlen( $body ) );
		self::assertSame( hash( 'sha256', $expected ), hash( 'sha256', $body ) );
	}

	public function test_svg_export_preserves_embedded_image_and_rewrites_linked_image(): void {
		// A plain RGB bitmap keeps the multi-megabyte fixture out of the repository.
		$bitmap = "P6\n800 600\n255\n" . str_repeat( "\xff\xff\x99", 800 * 600 );
		$data   = base64_encode( $bitmap );
		$svg    = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">'
			. '<image xlink:href="data:image/x-portable-pixmap;base64,' . substr( $data, 0, 76 ) . "\n" . substr( $data, 76 ) . '"/>'
			. '<image href="//example.test/uploads/linked.png"/></svg>';
		$extractor = $this->extractor( 'image/svg+xml', $svg, 'illustration.svg' );

		$urls = $extractor->extract_and_update_urls();

		$expected = str_replace( '//example.test/uploads/linked.png', 'https://static.example.test/uploads/linked.png', $svg );
		self::assertSame( hash( 'sha256', $expected ), hash( 'sha256', $extractor->get_body() ) );
		self::assertSame( array( 'https://example.test/uploads/linked.png' ), array_values( $urls ) );
	}

	public function test_svg_style_skips_unquoted_base64_and_keeps_following_link(): void {
		$pixel = base64_encode( "P6\n1 1\n255\n\xff\xff\xff" );
		$style = '.icon{background:url(data:image/x-portable-pixmap;base64,' . $pixel . '),url("https://example.test/fallback.png")}';
		$svg   = '<svg xmlns="http://www.w3.org/2000/svg"><style>' . $style . '</style></svg>';

		$extractor = $this->extractor( 'image/svg+xml', $svg, 'icon.svg' );
		$urls      = $extractor->extract_and_update_urls();

		self::assertSame( str_replace( 'https://example.test/', 'https://static.example.test/', $svg ), $extractor->get_body() );
		self::assertSame( array( 'https://example.test/fallback.png' ), array_values( $urls ) );
	}

	public function test_json_and_xml_urls_are_replaced_without_touching_external_origins(): void {
		$json = '{"local":"https:\/\/example.test\/api\/items","external":"https:\/\/external.test\/api"}';
		$json_extractor = $this->extractor( 'json', $json, 'data.json' );
		$json_extractor->extract_and_update_urls();
		self::assertStringContainsString( 'static.example.test', $json_extractor->get_body() );
		self::assertStringContainsString( 'external.test', $json_extractor->get_body() );

		$xml = '<?xml version="1.0"?><urlset><url><loc>https://example.test/page</loc></url><image>https://external.test/a.jpg</image></urlset>';
		$xml_extractor = $this->extractor( 'xml', $xml, 'sitemap.xml' );
		$urls = $xml_extractor->extract_and_update_urls();
		self::assertContains( 'https://example.test/page', $urls );
		self::assertStringContainsString( 'https://static.example.test/page', $xml_extractor->get_body() );
		self::assertStringContainsString( 'https://external.test/a.jpg', $xml_extractor->get_body() );
	}

	public function test_feed_discovery_links_target_the_exported_xml_file(): void {
		WpEnv::$options['simply-static']['add_feeds'] = true;
		Options::reinstance();

		$html = '<html><head>'
			. '<link rel="alternate" type="application/rss+xml" href="https://example.test/feed/">'
			. '</head><body><a href="https://example.test/feed/">ordinary page link</a></body></html>';
		$extractor = $this->extractor( 'html', $html );

		$urls = $extractor->extract_and_update_urls();
		$body = $extractor->get_body();

		self::assertStringContainsString( 'href="https://static.example.test/feed/index.xml"', $body );
		self::assertStringContainsString( 'href="https://static.example.test/feed/"', $body );
		self::assertContains( 'https://example.test/feed/', $urls );
	}

	public function test_disabled_feeds_are_not_advertised(): void {
		WpEnv::$options['simply-static']['add_feeds'] = false;
		Options::reinstance();

		$html = '<html><head>'
			. '<link rel="alternate" type="application/rss+xml" href="https://example.test/feed/">'
			. '</head><body></body></html>';
		$extractor = $this->extractor( 'html', $html );

		$extractor->extract_and_update_urls();

		self::assertStringNotContainsString( 'application/rss+xml', $extractor->get_body() );
	}

	public function test_external_feed_discovery_links_are_preserved(): void {
		WpEnv::$options['simply-static']['add_feeds'] = false;
		Options::reinstance();

		$html = '<html><head>'
			. '<link rel="alternate" type="application/rss+xml" href="https://feeds.example.net/feed/">'
			. '</head><body></body></html>';
		$extractor = $this->extractor( 'html', $html );

		$extractor->extract_and_update_urls();

		self::assertStringContainsString( 'href="https://feeds.example.net/feed/"', $extractor->get_body() );
	}

	public function test_plain_permalink_feed_discovery_targets_the_stable_xml_file(): void {
		WpEnv::$options['simply-static']['add_feeds'] = true;
		Options::reinstance();

		$html = '<html><head>'
			. '<link rel="alternate" type="application/rss+xml" href="https://example.test/?feed=rss2">'
			. '</head><body></body></html>';
		$extractor = $this->extractor( 'html', $html );

		$extractor->extract_and_update_urls();

		self::assertStringContainsString(
			'href="https://static.example.test/feed/index.xml"',
			$extractor->get_body()
		);
	}

	public function test_feed_self_reference_targets_xml_and_preserves_all_items(): void {
		$xml = '<?xml version="1.0" encoding="UTF-8"?>'
			. '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel>'
			. '<atom:link href="https://example.test/feed/" rel="self" type="application/rss+xml" />'
			. '<link>https://example.test/</link>'
			. '<item><guid>https://example.test/?p=1</guid><link>https://example.test/one/</link></item>'
			. '<item><guid>https://example.test/?p=2</guid><link>https://example.test/two/</link></item>'
			. '</channel></rss>';
		$extractor = $this->extractor( 'xml', $xml, 'feed/index.xml', 'https://example.test/feed/' );

		$extractor->extract_and_update_urls();
		$body = $extractor->get_body();

		self::assertStringContainsString( 'href="https://static.example.test/feed/index.xml"', $body );
		self::assertStringContainsString( '<link>https://static.example.test/</link>', $body );
		self::assertStringContainsString( '<link>https://static.example.test/one/</link>', $body );
		self::assertStringContainsString( '<link>https://static.example.test/two/</link>', $body );

		$document = new \DOMDocument();
		self::assertTrue( $document->loadXML( $body ) );
		self::assertSame( 2, $document->getElementsByTagName( 'item' )->length );
	}

	public function test_feed_entities_are_xml_safe_and_cdata_and_comments_keep_their_text(): void {
		$xml = '<rss version="2.0" xmlns:media="http://search.yahoo.com/mrss/"><channel><item>'
			. '<media:title>Czech &bull; English &amp; &#169;</media:title>'
			. '<description><![CDATA[Keep &bull; here]]></description><!-- &bull; -->'
			. '</item></channel></rss>';
		$extractor = $this->extractor( 'xml', $xml, 'feed/index.xml', 'https://example.test/feed/' );
		$extractor->extract_and_update_urls();

		$xml = $extractor->get_body();
		$document = new \DOMDocument();
		self::assertTrue( $document->loadXML( $xml ) );
		self::assertSame( 'Czech • English & ©', $document->getElementsByTagName( 'title' )->item( 0 )->textContent );
		self::assertStringContainsString( '<![CDATA[Keep &bull; here]]>', $xml );
		self::assertStringContainsString( '<!-- &bull; -->', $xml );
		self::assertStringContainsString( '&amp; &#169;', $xml );
	}

	public function test_plain_permalink_feed_only_rewrites_its_self_reference(): void {
		$xml = '<?xml version="1.0" encoding="UTF-8"?>'
			. '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel>'
			. '<atom:link href="https://example.test/?feed=rss2" rel="self" type="application/rss+xml" />'
			. '<link>https://example.test/</link>'
			. '</channel></rss>';
		$extractor = $this->extractor( 'xml', $xml, 'feed/index.xml', 'https://example.test/?feed=rss2' );

		$extractor->extract_and_update_urls();
		$body = $extractor->get_body();

		self::assertStringContainsString( 'href="https://static.example.test/feed/index.xml"', $body );
		self::assertStringContainsString( '<link>https://static.example.test/</link>', $body );
	}

	public function test_replaces_bare_origin_host_in_inline_scripts(): void {
		$html = '<script id="google_gtagjs-js-after">'
			. 'gtag("set","linker",{"domains":["example.test"]});'
			. "const alternate = 'example.test';"
			. 'const external = "external.test";'
			. 'const prefixed = "www.example.test";'
			. 'const suffixed = "example.test.invalid";'
			. 'const email = "user@example.test";'
			. '</script>';
		$extractor = $this->extractor( 'html', $html );

		$extractor->extract_and_update_urls();
		$body = $extractor->get_body();

		self::assertStringContainsString( '"domains":["static.example.test"]', $body );
		self::assertStringContainsString( "const alternate = 'static.example.test';", $body );
		self::assertStringContainsString( 'const external = "external.test";', $body );
		self::assertStringContainsString( 'const prefixed = "www.example.test";', $body );
		self::assertStringContainsString( 'const suffixed = "example.test.invalid";', $body );
		self::assertStringContainsString( 'const email = "user@example.test";', $body );
	}

	/**
	 * @dataProvider builderFrontendHomeUrlProvider
	 */
	public function test_rewrites_builder_home_url_at_script_string_boundary( string $frontend, bool $escaped ): void {
		$origin          = 'https://example.test';
		$attacker_origin = $origin . '.attacker.test';
		$home_url        = $escaped ? addcslashes( $origin, '/' ) : $origin;
		$attacker_url    = $escaped ? addcslashes( $attacker_origin, '/' ) : $attacker_origin;
		$destination     = $escaped ? 'https:\/\/static.example.test' : 'https://static.example.test';
		$html            = '<script>window.' . $frontend . ' = {"data":{'
			. '"homeUrl":"' . $home_url . '",'
			. '"externalHomeUrl":"' . $attacker_url . '"'
			. '}};</script>';
		$extractor       = $this->extractor( 'html', $html );

		$extractor->extract_and_update_urls();
		$body = $extractor->get_body();

		self::assertStringContainsString( '"homeUrl":"' . $destination . '"', $body );
		self::assertStringContainsString( '"externalHomeUrl":"' . $attacker_url . '"', $body );
	}

	/** @return array<string,array{string,bool}> */
	public function builderFrontendHomeUrlProvider(): array {
		return array(
			'Oxygen escaped'       => array( 'OxygenFrontend', true ),
			'Oxygen unescaped'     => array( 'OxygenFrontend', false ),
			'Breakdance escaped'   => array( 'BreakdanceFrontend', true ),
			'Breakdance unescaped' => array( 'BreakdanceFrontend', false ),
		);
	}

	public function test_preserves_bare_origin_host_for_non_absolute_exports(): void {
		WpEnv::$options['simply-static']['destination_url_type'] = 'relative';
		WpEnv::$options['simply-static']['relative_path'] = '/';
		Options::reinstance();

		$html = '<script>gtag("set","linker",{"domains":["example.test"]});</script>';
		$extractor = $this->extractor( 'html', $html );

		$extractor->extract_and_update_urls();

		self::assertStringContainsString( '"domains":["example.test"]', $extractor->get_body() );
	}

	public function test_comment_author_text_cannot_restore_a_comment_inside_an_attribute(): void {
		$comment   = '<!-- " data-note="from-comment" title=" -->';
		$html      = '<img alt="Sam &#060;!-- COMMENT_PLACEHOLDER_0 --&#062; Avatar">'
			. '<a aria-label="Reply to Sam &#x0003C;!-- COMMENT_PLACEHOLDER_0 --&#x0003e;">Reply</a>'
			. '<p>Thanks! ' . $comment . '</p>';
		$extractor = $this->extractor( 'html', $html );
		$extractor->extract_and_update_urls();

		$body     = $extractor->get_body();
		$document = new \DOMDocument();
		self::assertTrue( $document->loadHTML( $body ) );
		$avatar = $document->getElementsByTagName( 'img' )->item( 0 );
		$reply  = $document->getElementsByTagName( 'a' )->item( 0 );
		self::assertSame( 'Sam <!-- COMMENT_PLACEHOLDER_0 --> Avatar', $avatar->getAttribute( 'alt' ) );
		self::assertSame( 'Reply to Sam <!-- COMMENT_PLACEHOLDER_0 -->', $reply->getAttribute( 'aria-label' ) );
		self::assertFalse( $avatar->hasAttribute( 'data-note' ) );
		self::assertFalse( $reply->hasAttribute( 'data-note' ) );
		self::assertStringContainsString( '<p>Thanks! ' . $comment . '</p>', $body );
	}

	/**
	 * @dataProvider htmlEntityFilterProvider
	 */
	public function test_style_delimiters_in_comment_urls_cannot_turn_text_into_markup( bool $preserve, bool $decode ): void {
		add_filter( 'ss_extract_html_preserve_attributes', $preserve ? '__return_true' : '__return_false' );
		add_filter( 'simply_static_decode_final_html', $decode ? '__return_true' : '__return_false' );

		$html      = '<p><a href="https://external.test/?x=&lt;!--&lt;style&gt;--&gt;">Link</a>'
			. ' example.test &lt;em&gt;example&lt;/em&gt; '
			. '<q cite="https://external.test/?y=&lt;!--&lt;/style&gt;--&gt;">Quote</q></p>';
		$extractor = $this->extractor( 'html', $html );
		$extractor->extract_and_update_urls();

		$body = $extractor->get_body();
		self::assertStringContainsString( '&lt;em&gt;example&lt;/em&gt;', $body );
		self::assertDoesNotMatchRegularExpression( '/(?:href|cite)="[^"]*[<>]/', $body );
		$document = new \DOMDocument();
		self::assertTrue( $document->loadHTML( $body ) );
		self::assertSame( 0, $document->getElementsByTagName( 'em' )->length );
		$href = $document->getElementsByTagName( 'a' )->item( 0 )->getAttribute( 'href' );
		$cite = $document->getElementsByTagName( 'q' )->item( 0 )->getAttribute( 'cite' );
		self::assertSame( 'https://external.test/?x=<!--<style>-->', rawurldecode( $href ) );
		self::assertSame( 'https://external.test/?y=<!--</style>-->', rawurldecode( $cite ) );
	}

	/** @return array<string,array{bool,bool}> */
	public function htmlEntityFilterProvider(): array {
		return array(
			'both enabled'          => array( true, true ),
			'preservation disabled' => array( false, true ),
			'final decode disabled' => array( true, false ),
			'both disabled'         => array( false, false ),
		);
	}

	public function test_local_and_external_image_urls_keep_angle_brackets_encoded(): void {
		$marker    = '&#060;!--&#x3c;sample&#x3e;--&#062;';
		$html      = '<img src="/photo.jpg#' . $marker . '" srcset="/photo.jpg 1x, https://external.test/image.jpg#' . $marker . ' 2x">';
		$extractor = $this->extractor( 'html', $html );
		$extractor->extract_and_update_urls();

		$body = $extractor->get_body();
		self::assertDoesNotMatchRegularExpression( '/(?:src|srcset)="[^"]*[<>]/', $body );
		$document = new \DOMDocument();
		self::assertTrue( $document->loadHTML( $body ) );
		$image = $document->getElementsByTagName( 'img' )->item( 0 );
		self::assertSame( 'https://static.example.test/photo.jpg#<!--<sample>-->', rawurldecode( $image->getAttribute( 'src' ) ) );
		self::assertSame( 'https://static.example.test/photo.jpg 1x, https://external.test/image.jpg#<!--<sample>--> 2x', rawurldecode( $image->getAttribute( 'srcset' ) ) );
	}

	public function test_angle_brackets_are_url_encoded_only_in_urls(): void {
		$html      = '<meta name="description" content="Use &lt;q&gt; to quote text">'
			. '<div data-background="https://example.test/image.jpg#&lt;one&gt;"></div>';
		$extractor = $this->extractor( 'html', $html );
		$extractor->extract_and_update_urls();

		$body = $extractor->get_body();
		self::assertStringContainsString( 'content="Use &lt;q&gt; to quote text"', $body );
		self::assertStringContainsString( 'data-background="https://static.example.test/image.jpg#%3Cone%3E"', $body );
	}

	public function test_style_delimiters_in_serialized_attributes_do_not_trigger_css_processing(): void {
		// Simulate a filter returning literal angle brackets regardless of the libxml version.
		$html = '<p title="<style>">example.test url(/sample.png) &lt;em&gt;</p><p title="</style>">End</p>';
		add_filter( 'ss_dom_before_save', static function () use ( $html ) {
			return $html;
		} );

		$extractor = $this->extractor( 'html', '<p>Text</p>' );
		self::assertSame( array(), $extractor->extract_and_update_urls() );
		self::assertSame( $html, $extractor->get_body() );
	}

	public function test_serialized_attributes_cannot_request_preserved_page_content(): void {
		$markers = '<!-- COMMENT_PLACEHOLDER_0 --> <!-- CONDITIONAL_COMMENT_PLACEHOLDER_0 --> '
			. '<!-- SCRIPT_PLACEHOLDER_0 --> SS_SVG_DATA_URI_PLACEHOLDER_0';
		// Exercise restoration independently of how libxml serializes angle brackets in attributes.
		add_filter( 'ss_dom_before_save', static function ( $dom ) use ( $markers ) {
			return str_replace( 'author-text', $markers, $dom->saveHTML() );
		} );

		$regions   = array(
			'<!-- " data-note="comment" -->',
			'<!--[if IE]><span title="legacy"></span><![endif]-->',
			'<script type="application/json">{"label":"script"}</script>',
			'<style>.icon{background:url("data:image/svg+xml,<svg><title>icon</title></svg>")}</style>',
		);
		$extractor = $this->extractor( 'html', '<html><body><img alt="author-text">' . implode( '', $regions ) . '</body></html>' );
		$extractor->extract_and_update_urls();

		$body = $extractor->get_body();
		self::assertStringContainsString( 'alt="' . $markers . '"', $body );
		foreach ( $regions as $region ) {
			self::assertSame( 1, substr_count( $body, $region ), $region );
		}
	}

	public function test_protected_fragments_are_restored_once_and_only_in_the_current_pass(): void {
		$markers = array();
		add_filter( 'ss_dom_before_save', static function ( $dom ) use ( &$markers ) {
			$body      = $dom->getElementsByTagName( 'body' )->item( 0 );
			$marker    = $dom->saveHTML( $body->firstChild );
			$markers[] = $marker;

			// Duplicate the first marker, then replay it during the next extraction.
			return '<p>' . $marker . $markers[0] . '</p>';
		} );

		$region    = '<!--[if IE]><script src="/legacy.js"></script><![endif]-->';
		$input     = '<html><body>' . $region . '</body></html>';
		$expected  = str_replace( '/legacy.js', 'https://static.example.test/legacy.js', $region );
		$extractor = $this->extractor( 'html', $input );
		$extractor->extract_and_update_urls();
		self::assertSame( '<p>' . $expected . '</p>', $extractor->get_body() );

		$extractor->save_body( $input );
		$extractor->extract_and_update_urls();
		self::assertNotSame( $markers[0], $markers[1] );
		self::assertSame( '<p>' . $expected . $markers[0] . '</p>', $extractor->get_body() );
	}

	public function test_literal_form_and_xmp_markers_survive_url_replacement(): void {
		WpEnv::$options['simply-static']['force_replace_url'] = true;
		Options::reinstance();

		$literal   = '<p>SS_PRESERVED_FORM_ACTION_0</p><ss-xmp-placeholder data-index="0"></ss-xmp-placeholder>';
		$form      = '<form action="https://example.test/download.php"></form>';
		$template  = '<xmp>Sample code</xmp>';
		$extractor = $this->extractor( 'html', $literal . $form . $template );
		$extractor->extract_and_update_urls();

		$body = $extractor->get_body();
		self::assertStringContainsString( $literal, $body );
		self::assertStringContainsString( $form, $body );
		self::assertSame( 1, substr_count( $body, $template ) );
	}

	public function test_padded_decimal_and_hex_attribute_entities_remain_encoded(): void {
		$html      = '<p title="&#034;&#00039;&#060;&#000062;&#038; &#x0022;&#X027;&#x3c;&#X00003E;&#x026;">Text</p>';
		$extractor = $this->extractor( 'html', $html );
		$extractor->extract_and_update_urls();

		$encoded = '&quot;&apos;&lt;&gt;&amp;';
		self::assertStringContainsString( 'title="' . $encoded . ' ' . $encoded . '"', $extractor->get_body() );
	}

	public function test_literal_markup_inside_quoted_attributes_is_not_extracted_as_page_content(): void {
		$example   = '<!-- "sample" --><xmp>Example</xmp><script src="/example.js"></script>';
		$html      = "<div title='" . $example . "'>Example</div><!-- real comment --><script src=\"/real.js\"></script>";
		$extractor = $this->extractor( 'html', $html );
		$urls      = $extractor->extract_and_update_urls();

		$document = new \DOMDocument();
		self::assertTrue( $document->loadHTML( $extractor->get_body() ) );
		self::assertSame( $example, $document->getElementsByTagName( 'div' )->item( 0 )->getAttribute( 'title' ) );
		self::assertSame( array( 'https://example.test/real.js' ), array_values( $urls ) );
		self::assertStringContainsString( '<!-- real comment --><script src="https://static.example.test/real.js"></script>', $extractor->get_body() );
	}

	public function test_inline_svg_styles_keep_both_quote_styles_without_queuing_markers(): void {
		$background = 'background:url("data:image/svg+xml,<svg><title>one</title></svg>")';
		$mask       = "mask:url('data:image/svg+xml,<svg><title>two</title></svg>')";
		$html       = "<div style='$background'></div><span style=\"$mask\"></span>"
			. '<div style="background:url(&#039;/photo.jpg&#039;)"></div>';
		$extractor  = $this->extractor( 'html', $html );
		$urls       = $extractor->extract_and_update_urls();

		$document = new \DOMDocument();
		self::assertTrue( $document->loadHTML( $extractor->get_body() ) );
		self::assertSame( $background, $document->getElementsByTagName( 'div' )->item( 0 )->getAttribute( 'style' ) );
		self::assertSame( $mask, $document->getElementsByTagName( 'span' )->item( 0 )->getAttribute( 'style' ) );
		self::assertSame( array( 'https://example.test/photo.jpg' ), array_values( $urls ) );
		self::assertStringContainsString( 'https://static.example.test/photo.jpg', $extractor->get_body() );
	}

	public function test_url_processing_uses_original_characters_without_leaking_entity_markers(): void {
		$html = '<a href="/blog/?x=1&#038;y=2">Link</a><img src="/foo&#039;s.jpg">'
			. '<script src="/app.js?a=1&#x026;b=2"></script>'
			. '<!--[if IE]><script src="/legacy.js?a=1&amp;b=2"></script><![endif]-->';
		$extractor = $this->extractor( 'html', $html );
		$urls      = $extractor->extract_and_update_urls();
		$body      = $extractor->get_body();

		self::assertContains( "https://example.test/foo's.jpg", $urls );
		self::assertStringNotContainsString( '_PLACEHOLDER', implode( ' ', $urls ) );
		self::assertStringContainsString( 'href="https://static.example.test/blog/?x=1&amp;y=2"', $body );
		self::assertStringContainsString( 'src="https://static.example.test/app.js?a=1&amp;b=2"', $body );
		self::assertStringContainsString( '<!--[if IE]><script src="https://static.example.test/legacy.js?a=1&amp;b=2"></script><![endif]-->', $body );
	}

	public function test_numeric_entity_handling_respects_script_and_style_text(): void {
		$html      = '<style>.quote:before{content:"&#039;"}</style>'
			. '<script>const asset = "https://example.test/wp-content/icon.svg?a=1&#38;b=2";</script>';
		$extractor = $this->extractor( 'html', $html );
		$urls      = $extractor->extract_and_update_urls();
		$body      = $extractor->get_body();

		self::assertStringContainsString( '.quote:before{content:"\'"}', $body );
		self::assertStringContainsString( '"https://static.example.test/wp-content/icon.svg?a=1&#38;b=2"', $body );
		self::assertContains( 'https://example.test/wp-content/icon.svg', $urls );
	}

	public function test_nested_fragments_round_trip_without_any_remaining_markers(): void {
		$script    = '<script type="text/template"><!-- template note --><xmp>{{ title }}</xmp></script>';
		$style     = '<style>.icon{mask:url("data:image/svg+xml,<svg><title>icon</title></svg>")}</style>';
		$region    = '<!--[if IE]>' . $script . $style . '<![endif]-->';
		$input     = '<html><body>' . str_repeat( $region, 12 ) . '</body></html>';
		$extractor = $this->extractor( 'html', $input );
		$extractor->extract_and_update_urls();

		self::assertSame( 12, substr_count( $extractor->get_body(), $region ) );
		self::assertStringNotContainsString( '_PLACEHOLDER', $extractor->get_body() );
	}

	public function test_protected_form_actions_preserve_embedded_quotes_and_distinct_values(): void {
		$html = '';
		foreach ( range( 0, 11 ) as $index ) {
			$html .= "<form action='/download.php?label=\"item-$index\"'></form>";
		}
		$extractor = $this->extractor( 'html', $html );
		$extractor->extract_and_update_urls();

		$document = new \DOMDocument();
		self::assertTrue( $document->loadHTML( $extractor->get_body() ) );
		$forms = $document->getElementsByTagName( 'form' );
		self::assertSame( 12, $forms->length );
		foreach ( $forms as $index => $form ) {
			self::assertSame( '/download.php?label="item-' . $index . '"', $form->getAttribute( 'action' ) );
		}
	}

	public function test_final_decode_skips_preserved_html_regions(): void {
		$entities = '&GT;&LT;&QUOT;&#060;&#045;&#x003e;&copy;';
		$regions  = array(
			'<!-- note --' . $entities . ' -->',
			'<script>const label = "' . $entities . '";</script>',
			'<xmp>' . $entities . '</xmp>',
		);
		$extractor = $this->extractor( 'html', '<html><body><p>Text</p>' . implode( '', $regions ) . '</body></html>' );

		$extractor->extract_and_update_urls();

		foreach ( $regions as $region ) {
			self::assertStringContainsString( $region, $extractor->get_body() );
		}
	}

	public function test_final_decode_keeps_ascii_entities_in_filtered_markup(): void {
		add_filter( 'ss_dom_before_save', function () {
			return '<p title="&QUOT;&#034;&#x0022;">&LT;&#060;&#x003e;&#10003;</p>';
		} );
		$extractor = $this->extractor( 'html', '<html><body><p>Text</p></body></html>' );

		$extractor->extract_and_update_urls();

		self::assertStringContainsString( '<p title="&QUOT;&#034;&#x0022;">&LT;&#060;&#x003e;✓</p>', $extractor->get_body() );
	}

	public function test_restores_comments_when_dom_filter_returns_html_string(): void {
		add_filter( 'ss_dom_before_save', function ( $dom ) {
			return $dom instanceof \DOMDocument ? $dom->saveHTML() : $dom;
		} );

		$html = '<meta name="google-site-verification" content="verification-code">'
			. '<!-- Google tag (gtag.js) snippet added by Site Kit -->'
			. '<script id="google_gtagjs-js-after">'
			. 'gtag("set","linker",{"domains":["example.test"]});'
			. '</script>'
			. '<!-- End Google tag (gtag.js) snippet added by Site Kit -->';
		$extractor = $this->extractor( 'html', $html );

		$extractor->extract_and_update_urls();
		$body = $extractor->get_body();

		self::assertStringContainsString( '<!-- Google tag (gtag.js) snippet added by Site Kit -->', $body );
		self::assertStringContainsString( '<!-- End Google tag (gtag.js) snippet added by Site Kit -->', $body );
		self::assertStringContainsString( '"domains":["static.example.test"]', $body );
		self::assertStringNotContainsString( 'COMMENT_PLACEHOLDER', $body );
		self::assertStringNotContainsString( 'SCRIPT_PLACEHOLDER', $body );
	}

	public function test_elementor_widget_settings_round_trip_as_json(): void {
		$settings = array(
			'_animation' => 'fadeInUp',
			'menu'       => array( 'label' => 'Café & "日本語"', 'active' => true ),
			'icon'       => '<svg viewBox="0 0 16 16"><title>Next &amp; Back</title></svg>',
		);
		$encoded = htmlspecialchars( json_encode( $settings, JSON_UNESCAPED_UNICODE ), ENT_QUOTES, 'UTF-8' );
		$html = '<html><body><div class="elementor-widget" data-settings="' . $encoded . '"></div></body></html>';
		$extractor = $this->extractor( 'html', $html );
		$extractor->extract_and_update_urls();

		$document = new \DOMDocument();
		$document->loadHTML( $extractor->get_body() );
		$attribute = $document->getElementsByTagName( 'div' )->item( 0 )->getAttribute( 'data-settings' );
		self::assertSame( $settings, json_decode( $attribute, true ) );
	}

	public function test_elementor_inline_config_rewrites_assets_without_changing_json(): void {
		$config = array(
			'urls' => array( 'assets' => 'https://example.test/wp-content/plugins/elementor/assets/' ),
			'i18n' => array( 'next' => 'Suivant →', 'label' => 'A & B' ),
		);
		$html = '<html><body><script>var elementorFrontendConfig = ' . json_encode( $config ) . ';</script></body></html>';
		$extractor = $this->extractor( 'html', $html );
		$extractor->extract_and_update_urls();

		$config['urls']['assets'] = 'https://static.example.test/wp-content/plugins/elementor/assets/';
		self::assertStringContainsString( 'var elementorFrontendConfig = ' . json_encode( $config ) . ';', $extractor->get_body() );
	}

	public function test_elementor_icon_font_and_xmp_template_survive_export(): void {
		$template = '<xmp><div class="elementor-widget">{{ settings.title }} &amp; More</div></xmp>';
		$html = '<html><head><style>.eicon-next:before{content:"&#61710;"}</style></head><body>' . $template . '</body></html>';
		$extractor = $this->extractor( 'html', $html );
		$extractor->extract_and_update_urls();

		self::assertStringContainsString( $template, $extractor->get_body() );
		self::assertStringContainsString( "content:\"\u{F10E}\"", $extractor->get_body() );
	}

	public function test_decodes_css_glyphs_when_dom_filter_returns_html_string(): void {
		add_filter( 'ss_dom_before_save', function ( $dom ) {
			return $dom instanceof \DOMDocument ? $dom->saveHTML() : $dom;
		} );

		$html = '<html><head><style id="elementor-frontend-inline-css">'
			. '.previous::after{content:"←"}.next::after{content:"→"}.check::before{content:"✓"}'
			. '</style></head><body></body></html>';
		$extractor = $this->extractor( 'html', $html );

		$extractor->extract_and_update_urls();
		$body = $extractor->get_body();

		self::assertStringContainsString( 'content:"←"', $body );
		self::assertStringContainsString( 'content:"→"', $body );
		self::assertStringContainsString( 'content:"✓"', $body );
		self::assertStringNotContainsString( '&larr;', $body );
		self::assertStringNotContainsString( '&rarr;', $body );
		self::assertStringNotContainsString( '&#10003;', $body );
	}

	public function test_restores_comments_in_script_only_html_fragment(): void {
		$html = '<!-- Google tag (gtag.js) snippet added by Site Kit -->'
			. '<script>gtag("config","G-TEST");</script>'
			. '<!-- End Google tag (gtag.js) snippet added by Site Kit -->';
		$extractor = $this->extractor( 'html', $html );

		$extractor->extract_and_update_urls();
		$body = $extractor->get_body();

		self::assertStringContainsString( '<!-- Google tag (gtag.js) snippet added by Site Kit -->', $body );
		self::assertStringContainsString( '<script>gtag("config","G-TEST");</script>', $body );
		self::assertStringContainsString( '<!-- End Google tag (gtag.js) snippet added by Site Kit -->', $body );
		self::assertStringNotContainsString( 'COMMENT_PLACEHOLDER', $body );
		self::assertStringNotContainsString( 'SCRIPT_PLACEHOLDER', $body );
	}

	public function test_preserves_html_closing_tags_inside_inline_scripts(): void {
		$script = '<script>const label = "<b>Important</b>"; document.body.dataset.label = label;</script>';
		$html   = '<html><head></head><body>' . $script . '</body></html>';
		$extractor = $this->extractor( 'html', $html );

		$extractor->extract_and_update_urls();
		$body = $extractor->get_body();

		self::assertStringContainsString( $script, $body );
		self::assertStringContainsString( '</b>', $body );
		self::assertStringNotContainsString( 'SCRIPT_PLACEHOLDER', $body );
	}

	public function test_relative_and_offline_destination_modes_produce_local_paths(): void {
		WpEnv::$options['simply-static']['destination_url_type'] = 'relative';
		WpEnv::$options['simply-static']['relative_path'] = '/';
		Options::reinstance();
		$relative = $this->extractor( 'html', '<a href="https://example.test/target/">target</a>' );
		self::assertSame( '/target/', $relative->convert_url( 'https://example.test/target/' ) );
		self::assertSame(
			'window.site = "/tc/";',
			$relative->force_replace( 'window.site = "https://example.test/tc/";' )
		);
		$relative->extract_and_update_urls();
		self::assertStringContainsString( 'href="/target/"', $relative->get_body() );
		self::assertStringNotContainsString( 'href="//target/"', $relative->get_body() );

		WpEnv::$options['simply-static']['relative_path'] = '/docs/';
		Options::reinstance();
		$mounted = $this->extractor( 'html', '<a href="https://example.test/target/">target</a>' );
		self::assertSame( '/docs/target/', $mounted->convert_url( 'https://example.test/target/' ) );

		WpEnv::$options['simply-static']['destination_url_type'] = 'offline';
		Options::reinstance();
		$offline = $this->extractor( 'html', '<a href="/target/">target</a>' );
		$offline->extract_and_update_urls();
		self::assertStringContainsString( 'target/index.html', $offline->get_body() );
	}

	public function test_relative_exports_preserve_wordpress_install_subdirectory_for_assets(): void {
		WpEnv::$home_url = 'https://example.test';
		WpEnv::$site_url = 'https://example.test/wordpress';
		WpEnv::$options['simply-static']['destination_url_type'] = 'relative';
		WpEnv::$options['simply-static']['relative_path'] = '/';
		WpEnv::$options['simply-static']['wp_content_directory'] = 'wp-content';
		WpEnv::$options['simply-static']['wp_includes_directory'] = 'wp-includes';
		Options::reinstance();

		$content_url  = 'https://example.test/wordpress/wp-content/themes/site/style.css';
		$includes_url = 'https://example.test/wordpress/wp-includes/js/jquery/jquery.min.js';

		// Redirect comparisons still normalize alternate WordPress URL bases.
		self::assertSame( '/wp-content/themes/site/style.css', Util::get_path_from_local_url( $content_url ) );
		self::assertSame( '/wp-includes/js/jquery/jquery.min.js', Util::get_path_from_local_url( $includes_url ) );

		// Export paths retain the WordPress Address suffix relative to the public Site Address.
		self::assertSame( '/wordpress/wp-content/themes/site/style.css', Util::get_public_path_from_local_url( $content_url ) );
		self::assertSame( '/wordpress/wp-includes/js/jquery/jquery.min.js', Util::get_public_path_from_local_url( $includes_url ) );

		$fetcher_ref = new \ReflectionClass( Url_Fetcher::class );
		$fetcher     = $fetcher_ref->newInstanceWithoutConstructor();
		$archive_dir = $fetcher_ref->getProperty( 'archive_dir' );
		$archive_dir->setAccessible( true );
		$archive_dir->setValue( $fetcher, $this->archive_dir );
		$asset_page = Page::initialize( array(
			'url'              => $content_url,
			'http_status_code' => 200,
			'content_type'     => 'text/css',
		) );

		self::assertSame(
			'wordpress/wp-content/themes/site/style.css',
			$fetcher->create_directories_for_static_page( $asset_page )
		);

		$relative = $this->extractor( 'html', '<link rel="stylesheet" href="' . $content_url . '"><script src="' . $includes_url . '"></script>' );
		self::assertSame( '/wordpress/wp-content/themes/site/style.css', $relative->convert_url( $content_url ) );
		self::assertSame( '/wordpress/wp-includes/js/jquery/jquery.min.js', $relative->convert_url( $includes_url ) );

		$relative->extract_and_update_urls();
		self::assertStringContainsString( 'href="/wordpress/wp-content/themes/site/style.css"', $relative->get_body() );
		self::assertStringContainsString( 'src="/wordpress/wp-includes/js/jquery/jquery.min.js"', $relative->get_body() );
	}

	public function test_subdirectory_asset_prefix_composes_with_hide_wordpress_directories(): void {
		WpEnv::$home_url = 'https://example.test';
		WpEnv::$site_url = 'https://example.test/wordpress';
		WpEnv::$options['simply-static']['wp_content_directory'] = 'assets';
		WpEnv::$options['simply-static']['wp_includes_directory'] = 'core';
		Options::reinstance();

		self::assertSame(
			'/wordpress/assets/themes/site/style.css',
			Util::get_public_path_from_local_url( 'https://example.test/wordpress/wp-content/themes/site/style.css' )
		);
		self::assertSame(
			'/wordpress/core/js/jquery/jquery.min.js',
			Util::get_public_path_from_local_url( 'https://example.test/wordpress/wp-includes/js/jquery/jquery.min.js' )
		);

		WpEnv::$home_url = 'https://example.test/wordpress';
		WpEnv::$options['simply-static']['wp_content_directory'] = 'wp-content';
		WpEnv::$options['simply-static']['wp_includes_directory'] = 'wp-includes';
		Options::reinstance();

		self::assertSame(
			'/wp-content/themes/site/style.css',
			Util::get_public_path_from_local_url( 'https://example.test/wordpress/wp-content/themes/site/style.css' )
		);
	}

	public function test_rewrites_unconfigured_runtime_origin_without_force_replace(): void {
		$runtime_origin = 'https://wp-runtime.example.test';
		$sprite_path    = '/wp-content/plugins/simple-social-icons/symbol-defs.svg';
		$portrait_path  = '/wp-content/uploads/story-portrait.jpg';
		$html           = '<html><head>'
			. '<link rel="preconnect" href="' . $runtime_origin . '">'
			. '<link rel="dns-prefetch" href="' . $runtime_origin . '">'
			. '</head><body>'
			. '<svg><use xlink:href="' . $runtime_origin . $sprite_path . '#social-facebook"></use></svg>'
			. '<amp-story publisher-logo-src="' . $runtime_origin . '/wp-content/uploads/logo.jpg" '
			. 'poster-portrait-src="' . $runtime_origin . $portrait_path . '"></amp-story>'
			. '<input type="hidden" name="page_url" value="' . $runtime_origin . '/blog/page/">'
			. '<p>Visit ' . $runtime_origin . ' or search '
			. 'https://external.test/?q=' . $runtime_origin . '/privacy-policy.</p>'
			. '</body></html>';

		$extractor = $this->extractor( 'html', $html, 'page.html', $runtime_origin . '/blog/page/' );
		$urls      = $extractor->extract_and_update_urls();
		$body      = $extractor->get_body();

		self::assertStringNotContainsString( $runtime_origin, $body );
		self::assertStringNotContainsString( 'rel="preconnect"', $body );
		self::assertStringNotContainsString( 'rel="dns-prefetch"', $body );
		self::assertStringContainsString( 'https://static.example.test' . $sprite_path . '#social-facebook', $body );
		self::assertStringContainsString( 'https://static.example.test' . $portrait_path, $body );
		self::assertStringContainsString( 'value="https://static.example.test/blog/page/"', $body );
		self::assertStringContainsString( 'https://external.test/?q=https://static.example.test/privacy-policy', $body );
		self::assertContains( $runtime_origin . $sprite_path, $urls );
		self::assertContains( $runtime_origin . $portrait_path, $urls );
		self::assertFalse( Util::is_local_url( $runtime_origin . '/after-extraction' ) );
	}

	public function test_rewrites_retired_studio_wordpress_origin_embedded_in_current_runtime_page(): void {
		$current_origin  = 'https://wp-dqwlo1s08duf7rn.onstatic.studio';
		$legacy_origin   = 'https://wp.ewx03qnbk7ve09k.static4.studio';
		$image_path      = '/wp-content/uploads/2025/11/hero2-1920x688.jpg';
		WpEnv::$home_url = $current_origin;
		WpEnv::$site_url = $current_origin;
		$html            = '<html><head>'
			. '<link rel="preconnect" href="' . $legacy_origin . '">'
			. '<script type="application/ld+json">'
			. '{"@type":"WebSite","url":"' . $current_origin . '",'
			. '"image":{"@type":"ImageObject","url":"' . $legacy_origin . $image_path . '"}}'
			. '</script></head><body>'
			. '<img src="' . $legacy_origin . $image_path . '" '
			. 'srcset="' . $legacy_origin . $image_path . ' 1920w, '
			. $current_origin . '/wp-content/uploads/2025/11/hero2-768x275.jpg 768w">'
			. '<a href="https://wp.example.org/support/">External WordPress host</a>'
			. '</body></html>';

		$extractor = $this->extractor( 'html', $html, 'index.html', $current_origin . '/' );
		$urls      = $extractor->extract_and_update_urls();
		$body      = $extractor->get_body();

		self::assertStringNotContainsString( $current_origin, $body );
		self::assertStringNotContainsString( $legacy_origin, $body );
		self::assertStringNotContainsString( 'rel="preconnect"', $body );
		self::assertStringContainsString( '"url":"https://static.example.test"', $body );
		self::assertStringContainsString( '"url":"https://static.example.test' . $image_path . '"', $body );
		self::assertStringContainsString( 'src="https://static.example.test' . $image_path . '"', $body );
		self::assertStringContainsString( 'href="https://wp.example.org/support/"', $body );
		self::assertContains( $current_origin . $image_path, $urls );
	}

	public function test_rewrites_managed_ls_static_aliases_without_rewriting_suffixed_hosts(): void {
		$current_origin    = 'https://wp-current123.ls-static.studio';
		$migrated_origin   = 'https://wp-migrated456.ls-static.studio';
		$attacker_origin   = $migrated_origin . '.attacker.test';
		$other_tenant      = 'https://wp-validtenant789.ls-static.studio';
		$escaped_origin    = addcslashes( $migrated_origin, '/' );
		$escaped_attacker  = addcslashes( $attacker_origin, '/' );
		WpEnv::$home_url   = $current_origin;
		WpEnv::$site_url   = $current_origin;
		$html              = '<script>window.OxygenFrontend = {"data":{'
			. '"homeUrl":"' . $escaped_origin . '",'
			. '"externalHomeUrl":"' . $escaped_attacker . '"'
			. '}};</script>'
			. '<script>window.BreakdanceFrontend = {"data":{'
			. '"homeUrl":"' . $migrated_origin . '",'
			. '"externalHomeUrl":"' . $attacker_origin . '"'
			. '}};</script>'
			. '<a href="' . $other_tenant . '/privacy/">Other Studio tenant</a>';
		$extractor         = $this->extractor( 'html', $html, 'index.html', $current_origin . '/' );

		$extractor->extract_and_update_urls();
		$body = $extractor->get_body();

		self::assertStringContainsString( '"homeUrl":"https:\/\/static.example.test"', $body );
		self::assertStringContainsString( '"homeUrl":"https://static.example.test"', $body );
		self::assertStringContainsString( '"externalHomeUrl":"' . $escaped_attacker . '"', $body );
		self::assertStringContainsString( '"externalHomeUrl":"' . $attacker_origin . '"', $body );
		self::assertStringContainsString( 'href="' . $other_tenant . '/privacy/"', $body );
	}

	public function test_preserves_generic_widget_home_url_for_another_ls_static_tenant(): void {
		$current_origin  = 'https://wp-current123.ls-static.studio';
		$builder_origin  = 'https://wp-migrated456.ls-static.studio';
		$widget_origin   = 'https://wp-widget789.ls-static.studio';
		WpEnv::$home_url = $current_origin;
		WpEnv::$site_url = $current_origin;
		$html            = '<script>'
			. 'window.OxygenFrontend = {"data":{"homeUrl":"' . $builder_origin . '"}};'
			. 'window.CustomerWidget = {"homeUrl":"' . $widget_origin . '","asset":"' . $widget_origin . '/app.js"};'
			. '</script>';
		$extractor       = $this->extractor( 'html', $html, 'index.html', $current_origin . '/' );

		$extractor->extract_and_update_urls();
		$body = $extractor->get_body();

		self::assertStringContainsString( '"homeUrl":"https://static.example.test"', $body );
		self::assertStringContainsString( '"homeUrl":"' . $widget_origin . '"', $body );
		self::assertStringContainsString( '"asset":"' . $widget_origin . '/app.js"', $body );
	}

	public function test_rewrites_only_data_home_url_inside_builder_frontend_objects(): void {
		$current_origin   = 'https://wp-current123.ls-static.studio';
		$data_origin      = 'https://wp-data456.ls-static.studio';
		$nested_origin    = 'https://wp-nested789.ls-static.studio';
		$direct_origin    = 'https://wp-direct012.ls-static.studio';
		$serialized_data  = 'https://wp-serialized345.ls-static.studio';
		$serialized_home  = 'https://wp-payload678.ls-static.studio';
		WpEnv::$home_url  = $current_origin;
		WpEnv::$site_url  = $current_origin;
		$html             = '<script>'
			. 'window.OxygenFrontend = {'
			. '"integration":{"homeUrl":"' . $nested_origin . '"},'
			. '"serialized":"data:{\\"homeUrl\\":\\"' . $serialized_data . '\\"}",'
			. '"data":{"homeUrl":"' . $data_origin . '",'
			. '"payload":"{\\"homeUrl\\":\\"' . $serialized_home . '\\"}"}'
			. '};'
			. 'window.BreakdanceFrontend.data = {"homeUrl":"' . $direct_origin . '"};'
			. '</script>';
		$extractor        = $this->extractor( 'html', $html, 'index.html', $current_origin . '/' );

		$extractor->extract_and_update_urls();
		$body = $extractor->get_body();

		self::assertSame( 2, substr_count( $body, '"homeUrl":"https://static.example.test"' ) );
		self::assertStringContainsString( '"homeUrl":"' . $nested_origin . '"', $body );
		self::assertStringContainsString( $serialized_data, $body );
		self::assertStringContainsString( $serialized_home, $body );
	}

	public function test_ignores_builder_assignment_text_inside_javascript_strings(): void {
		$current_origin = 'https://wp-current123.ls-static.studio';
		$real_origin    = 'https://wp-real456.ls-static.studio';
		$example_origin = 'https://wp-example789.ls-static.studio';
		WpEnv::$home_url = $current_origin;
		WpEnv::$site_url = $current_origin;
		$html            = '<script>'
			. "const example = 'window.OxygenFrontend = {\"data\":{\"homeUrl\":\"" . $example_origin . "\"}}';"
			. 'window.OxygenFrontend = {"data":{"homeUrl":"' . $real_origin . '"}};'
			. 'window.CustomerWidget = {"asset":"' . $example_origin . '/app.js"};'
			. '</script>';
		$extractor       = $this->extractor( 'html', $html, 'index.html', $current_origin . '/' );

		$extractor->extract_and_update_urls();
		$body = $extractor->get_body();

		self::assertStringContainsString( '"homeUrl":"https://static.example.test"', $body );
		self::assertStringContainsString( '"homeUrl":"' . $example_origin . '"', $body );
		self::assertStringContainsString( '"asset":"' . $example_origin . '/app.js"', $body );
	}

	public function test_rewrites_all_serialized_managed_alias_schemes_with_url_boundaries(): void {
		$current_origin   = 'https://wp-current123.ls-static.studio';
		$migrated_host    = 'wp-migrated456.ls-static.studio';
		$attacker_host    = $migrated_host . '.attacker.test';
		$destination      = 'https://static.example.test';
		$escaped_sources  = array(
			addcslashes( 'https://' . $migrated_host, '/' ),
			addcslashes( 'http://' . $migrated_host, '/' ),
			addcslashes( '//' . $migrated_host, '/' ),
		);
		$encoded_sources  = array(
			urlencode( 'https://' . $migrated_host ),
			urlencode( 'http://' . $migrated_host ),
			urlencode( '//' . $migrated_host ),
		);
		$escaped_attacker = addcslashes( 'https://' . $attacker_host, '/' );
		$encoded_attacker = urlencode( 'https://' . $attacker_host );
		WpEnv::$home_url  = $current_origin;
		WpEnv::$site_url  = $current_origin;
		$html             = '<script>window.OxygenFrontend = {"data":{'
			. '"homeUrl":"' . $escaped_sources[0] . '",'
			. '"escaped":[' . implode( ',', array_map( static function ( $origin ) { return '"' . $origin . '"'; }, array_slice( $escaped_sources, 1 ) ) ) . '],'
			. '"encoded":[' . implode( ',', array_map( static function ( $origin ) { return '"' . $origin . '"'; }, $encoded_sources ) ) . '],'
			. '"escapedExternal":"' . $escaped_attacker . '",'
			. '"encodedExternal":"' . $encoded_attacker . '"'
			. '}};</script>';
		$extractor        = $this->extractor( 'html', $html, 'index.html', $current_origin . '/' );

		$extractor->extract_and_update_urls();
		$body = $extractor->get_body();

		self::assertSame( 3, substr_count( $body, addcslashes( $destination, '/' ) ) );
		self::assertSame( 3, substr_count( $body, urlencode( $destination ) ) );
		self::assertStringContainsString( $escaped_attacker, $body );
		self::assertStringContainsString( $encoded_attacker, $body );
	}

	public function test_preserves_studio_wordpress_links_on_non_studio_exports(): void {
		$studio_origin = 'https://wp.example123.static4.studio';
		$image_url     = $studio_origin . '/wp-content/uploads/external.jpg';
		$html          = '<link rel="preconnect" href="' . $studio_origin . '">'
			. '<img src="' . $image_url . '">';
		$extractor     = $this->extractor( 'html', $html );

		$urls = $extractor->extract_and_update_urls();
		$body = $extractor->get_body();

		self::assertStringContainsString( 'href="' . $studio_origin . '/"', $body );
		self::assertStringContainsString( 'src="' . $image_url . '"', $body );
		self::assertNotContains( $image_url, $urls );
	}

	public function test_preserves_same_host_links_outside_configured_wordpress_path(): void {
		$origin_url   = 'https://kekacclserver.kek.jp/accl/sokendai/eng';
		$local_url    = $origin_url . '/course/';
		$external_url = 'https://kekacclserver.kek.jp/local/sokendailocaleng/corecurriculum/teacherslist_2026second';

		WpEnv::$home_url = $origin_url;
		WpEnv::$site_url = $origin_url;
		WpEnv::$options['simply-static']['destination_host'] = 'www2.kek.jp/accl/sokendai/eng/';
		Options::reinstance();

		$html = '<a href="' . $local_url . '">Local page</a>'
			. '<a href="' . $external_url . '">Separate WordPress site</a>';
		$extractor = $this->extractor( 'html', $html, 'page.html', $origin_url . '/page/' );

		$urls = $extractor->extract_and_update_urls();
		$body = $extractor->get_body();

		self::assertStringContainsString( 'href="https://www2.kek.jp/accl/sokendai/eng/course/"', $body );
		self::assertStringContainsString( 'href="' . $external_url . '"', $body );
		self::assertContains( $local_url, $urls );
		self::assertNotContains( $external_url, $urls );
	}

	public function test_preserves_excluded_php_form_actions_during_force_replace(): void {
		WpEnv::$options['simply-static']['force_replace_url'] = true;
		Options::reinstance();

		$endpoint  = 'https://example.test/wp-content/themes/site/download-ics.php';
		add_filter(
			'simply_static_content_before_save',
			static function ( $content ) use ( $endpoint ) {
				return str_replace( $endpoint, 'https://static.example.test/wp-content/themes/site/download-ics.php', $content );
			},
			PHP_INT_MAX
		);
		$html      = '<form action="' . $endpoint . '" method="post"></form>'
			. '<form action="https://example.test/contact/"></form>'
			. '<a href="' . $endpoint . '">download</a>';
		$extractor = $this->extractor( 'html', $html );

		$extractor->extract_and_update_urls();
		$body = $extractor->get_body();

		self::assertStringContainsString( 'action="' . $endpoint . '"', $body );
		self::assertStringContainsString( 'action="https://static.example.test/contact/"', $body );
		self::assertStringContainsString( 'href="https://static.example.test/wp-content/themes/site/download-ics.php"', $body );
		self::assertStringNotContainsString( 'SS_PRESERVED_FORM_ACTION_', $body );
	}

	public function test_preserves_excluded_php_form_actions_on_unconfigured_runtime_origin(): void {
		$runtime_origin = 'https://wp-runtime.example.test';
		$endpoint       = $runtime_origin . '/wp-content/themes/site/download-ics.php';
		$html           = '<form class="calendar" action=\'' . $endpoint . '\' method="post"></form>'
			. '<input type="hidden" value="' . $runtime_origin . '/event/">';
		$extractor      = $this->extractor( 'html', $html, 'page.html', $runtime_origin . '/store/' );

		$extractor->extract_and_update_urls();
		$body = $extractor->get_body();

		self::assertStringContainsString( 'action="' . $endpoint . '"', $body );
		self::assertStringContainsString( 'value="https://static.example.test/event/"', $body );
		self::assertStringNotContainsString( 'SS_PRESERVED_FORM_ACTION_', $body );
	}

	public function test_form_action_preservation_can_be_enabled_by_filter(): void {
		WpEnv::$options['simply-static']['force_replace_url'] = true;
		Options::reinstance();

		$endpoint = 'https://example.test/calendar/download';
		add_filter(
			'simply_static_preserve_form_action',
			static function ( $preserve, $action ) use ( $endpoint ) {
				return $preserve || $endpoint === $action;
			},
			10,
			2
		);

		$extractor = $this->extractor( 'html', '<form action="' . $endpoint . '"></form>' );
		$extractor->extract_and_update_urls();

		self::assertStringContainsString( 'action="' . $endpoint . '"', $extractor->get_body() );
	}

	private function extractor( string $type, string $body, string $file_path = 'page.html', string $page_url = 'https://example.test/blog/page' ): Url_Extractor {
		$unique_path = str_replace( '/', '-', uniqid( '', true ) ) . '-' . basename( $file_path );
		file_put_contents( $this->archive_dir . $unique_path, $body );

		$page = Page::initialize( array(
			'url'               => $page_url,
			'file_path'         => $unique_path,
			'http_status_code'  => 200,
			'content_type'      => ( false === strpos( $type, '/' ) ? 'text/' . $type : $type ) . '; charset=UTF-8',
		) );

		return new Url_Extractor( $page );
	}
}
