<?php

declare(strict_types=1);

namespace Simply_Static\Tests\Unit;

use Simply_Static\Elementor_Search_Widget;
use Simply_Static\Tests\Support\UnitTestCase;

abstract class ElementorWidgetBaseStub {
	public function get_settings_for_display(): array {
		return array();
	}

	public function render_content(): void {
		$this->render();
	}
}

final class ElementorSearchWidgetTest extends UnitTestCase {

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @dataProvider searchQueries
	 */
	public function test_search_value_is_literal_text_during_shortcode_processing( string $query ): void {
		class_alias( ElementorWidgetBaseStub::class, 'Elementor\Widget_Base' );
		$this->requireSource( 'src/class-ss-plugin.php' );
		$this->requireSource( 'src/class-ss-options.php' );
		$this->requireSource( 'src/integrations/elementor/class-ss-search-widget.php' );
		add_filter( 'get_search_query', static function () use ( $query ) {
			return $query;
		} );

		ob_start();
		try {
			( new Elementor_Search_Widget() )->render_content();
			$html = ob_get_contents();
		} finally {
			ob_end_clean();
		}

		self::assertSame( 1, preg_match( '/<input\b[^>]*\bvalue="([^"]*)"/', $html, $matches ) );
		self::assertStringNotContainsString( '[', $matches[1] );
		self::assertStringNotContainsString( ']', $matches[1] );
		self::assertSame( $query, html_entity_decode( $matches[1], ENT_QUOTES, 'UTF-8' ) );
	}

	public static function searchQueries(): array {
		return array(
			'shortcode with attributes' => array( '[example key=value]' ),
			'literal brackets and HTML' => array( 'Café [1] & "tea" <hot>' ),
			'ordinary search'           => array( 'search terms' ),
			'empty search'              => array( '' ),
		);
	}
}
