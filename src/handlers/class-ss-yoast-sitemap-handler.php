<?php

namespace Simply_Static;

class Yoast_Sitemap_Handler extends Page_Handler {

	/**
	 * Return the stylesheet shipped by the installed version of Yoast SEO.
	 *
	 * @return string|null
	 */
	public static function get_main_stylesheet() {
		if ( defined( 'WPSEO_FILE' ) ) {
			foreach ( array( 'main-sitemap.css', 'main-sitemap.xsl' ) as $filename ) {
				if ( is_readable( dirname( WPSEO_FILE ) . '/css/' . $filename ) ) {
					return $filename;
				}
			}
		}

		return null;
	}

	/**
	 * Fetch the index as XML under both public filenames. Each queued page then
	 * has its own file and content hash, regardless of worker order.
	 */
	public function prepare_url( $url ) {
		if ( \WPSEO_Sitemaps_Router::get_base_url( 'sitemap.xml' ) === $url ) {
			$url = \WPSEO_Sitemaps_Router::get_base_url( 'sitemap_index.xml' );
		}

		return parent::prepare_url( $url );
	}

	public function run_hooks() {
		add_filter( 'wpseo_stylesheet_url', array( $this, 'stylesheet_url' ) );
	}

	/**
	 * Point Yoast's own stylesheet at the export root. Add-ons and custom
	 * stylesheets supply their own processing instructions through this filter.
	 */
	public function stylesheet_url( $stylesheet ) {
		if ( ! is_string( $stylesheet ) || ! preg_match( '~\shref\s*=\s*(["\'])([^"\']+)\1~i', $stylesheet, $matches ) ) {
			return $stylesheet;
		}

		$href = Util::remove_params_and_fragment( $matches[2] );
		$name = basename( $href );
		if ( ! in_array( $name, array( 'main-sitemap.css', 'main-sitemap.xsl' ), true ) ) {
			return $stylesheet;
		}

		$filename = self::get_main_stylesheet();
		if ( null === $filename ) {
			return $stylesheet;
		}

		$url = Util::strip_protocol_from_url( Util::relative_to_absolute_url( $href, $this->page->url ) );
		if ( Util::strip_protocol_from_url( plugin_dir_url( WPSEO_FILE ) . 'css/' . $name ) !== $url
			&& Util::strip_protocol_from_url( home_url( $name ) ) !== $url ) {
			return $stylesheet;
		}

		return $this->main_stylesheet_instruction( $filename );
	}

	private function main_stylesheet_instruction( $filename ) {
		$type = 'main-sitemap.css' === $filename ? 'text/css' : 'text/xsl';

		return '<?xml-stylesheet type="' . $type . '" href="' . esc_attr( trailingslashit( Util::origin_url() ) . $filename ) . '"?>';
	}

	/**
	 * Fix the fetched sitemap before the exporter hashes it. XML can be fetched
	 * without the request hook (e.g. from a page cache).
	 */
	public function after_file_fetch( $destination_dir ) {
		$filename = self::get_main_stylesheet();
		if ( null !== $filename ) {
			$source = dirname( WPSEO_FILE ) . '/css/' . $filename;
			$target = Util::combine_path( $destination_dir, $filename );
			if ( ! is_file( $target ) && ! copy( $source, $target ) ) {
				Util::debug_log( 'Cannot copy ' . $source . ' to ' . $target );
			}
		}

		$path = Util::combine_path( $destination_dir, (string) $this->page->file_path );
		if ( 'xml' === pathinfo( $path, PATHINFO_EXTENSION ) && is_file( $path ) ) {
			$this->update_sitemap( $path, $filename );
		}
	}

	private function update_sitemap( $path, $filename ) {
		$xml = file_get_contents( $path );
		if ( false === $xml || '' === $xml ) {
			return;
		}

		$updated = preg_replace_callback(
			'~<\?xml-stylesheet\s[^>]*\?>~i',
			function ( $matches ) {
				return $this->stylesheet_url( $matches[0] );
			},
			$xml,
			1,
			$count
		);

		// Yoast 28.9 ships CSS but omits the processing instruction and its filter.
		if ( 0 === $count && 'main-sitemap.css' === $filename && defined( 'WPSEO_VERSION' ) && version_compare( WPSEO_VERSION, '29.0', '<' ) ) {
			$updated = preg_replace_callback(
				'~^(\s*<\?xml\s[^>]*\?>\s*)(?=<(?:sitemapindex|urlset)\b)~',
				function ( $matches ) use ( $filename ) {
					return $matches[1] . $this->main_stylesheet_instruction( $filename ) . "\n";
				},
				$xml,
				1
			);
		}

		$updated = Util::replace_origin_urls_in_text( $updated );
		if ( is_string( $updated ) && $updated !== $xml && false === file_put_contents( $path, $updated ) ) {
			Util::debug_log( 'Cannot update Yoast sitemap ' . $path );
		}
	}
}
