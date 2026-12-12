<?php

namespace Simply_Static;

use Exception;
use DOMDocument;
use DOMXPath;

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Simply Static URL extractor class
 *
 * Note that in addition to extracting URLs this class also makes modifications
 * to the Simply_Static\Url_Response that is passed into it: URLs in the body of
 * the response are updated to be absolute URLs.
 */
class Url_Extractor {

	/**
	 * The following pages were incredibly helpful:
	 * - http://stackoverflow.com/questions/2725156/complete-list-of-html-tag-attributes-which-have-a-url-value
	 * - http://nadeausoftware.com/articles/2008/01/php_tip_how_extract_urls_web_page
	 * - http://php.net/manual/en/book.dom.php
	 */

	protected static $match_tags = array(
		'a'       => array( 'href', 'urn', 'style' ),
		'base'    => array( 'href' ),
		'img'     => array(
			'src',
			'usemap',
			'longdesc',
			'dynsrc',
			'lowsrc',
			'srcset',
			'data-src',
			'data-srcset',
			'data-lazy-srcset',
			'data-bg'
		),
		'use'       => array( 'href', 'xlink:href' ),
		'picture'   => array( 'src', 'srcset', 'data-src', 'data-srcset', 'data-bg' ),
		'amp-img'   => array( 'src', 'srcset' ),
		'amp-story' => array( 'publisher-logo-src', 'poster-portrait-src', 'poster-square-src', 'poster-landscape-src' ),

		'applet' => array( 'code', 'codebase', 'archive', 'object' ),
		'area'   => array( 'href' ),
		'body'   => array( 'background', 'credits', 'instructions', 'logo' ),
		'input'  => array( 'src', 'usemap', 'dynsrc', 'lowsrc', 'formaction' ),

		'blockquote' => array( 'cite' ),
		'del'        => array( 'cite' ),
		'frame'      => array( 'longdesc', 'src' ),
		'iframe'     => array( 'src' ),
		'head'       => array( 'profile' ),
		'ins'        => array( 'cite' ),
		'object'     => array( 'archive', 'classid', 'codebase', 'data', 'usemap' ),
		'q'          => array( 'cite' ),
		'script'     => array( 'src' ),

		'audio'        => array( 'src', 'srcset' ),
		'figure'       => array( 'src', 'srcset' ),
		'command'      => array( 'icon' ),
		'embed'        => array( 'src', 'code', 'pluginspage' ),
		'event-source' => array( 'src' ),
		'html'         => array( 'manifest', 'background', 'xmlns' ),
		'source'       => array( 'src', 'srcset' ),
		'video'        => array( 'src', 'poster', 'srcset' ),
		'image'        => array( 'href', 'xlink:href', 'src', 'style', 'srcset' ),

		'bgsound' => array( 'src' ),
		'div'     => array( 'href', 'src', 'style', 'data-bg', 'data-thumbnail' ),
		'span'    => array( 'href', 'src', 'style', 'data-bg' ),
		'section' => array( 'style', 'data-bg' ),
		'footer'  => array( 'style' ),
		'header'  => array( 'style' ),
		'ilayer'  => array( 'src' ),
		'table'   => array( 'background' ),
		'td'      => array( 'background' ),
		'th'      => array( 'background' ),
		'layer'   => array( 'src' ),
		'xml'     => array( 'src' ),

		'button'   => array( 'formaction', 'style' ),
		'datalist' => array( 'data' ),
		'select'   => array( 'data' ),

		'access'   => array( 'path' ),
		'card'     => array( 'onenterforward', 'onenterbackward', 'ontimer' ),
		'go'       => array( 'href' ),
		'option'   => array( 'onpick' ),
		'template' => array( 'onenterforward', 'onenterbackward', 'ontimer' ),
		'wml'      => array( 'xmlns' ),

		'meta' => array( 'content' ),
		'link' => array( 'href', 'imagesrcset', 'data-pmdelayedstyle' ),
		'atom' => array( 'href' ),
	);

	/**
	 * The static page to extract URLs from
	 * @var \Simply_Static\Page
	 */
	protected $static_page;

	/**
	 * An instance of the options structure containing all options for this plugin
	 * @var \Simply_Static\Options
	 */
	protected $options = null;

	/**
	 * Array to temporarily store preserved xmp tags
	 * @var array
	 */
	private $xmp_tags = [];

	/**
	 * The url of the site
	 * @var array
	 */
	public $extracted_urls = array();

	/**
	 * Stores script tags extracted from HTML
	 * @var array
	 */
	private $script_tags = array();

	/**
	 * Array to temporarily store preserved SVG data URIs from style attributes
	 * @var array
	 */
	private $svg_data_uris = [];

	/**
	 * Form action values protected from broad URL replacement passes.
	 *
	 * @var array
	 */
	private $preserved_form_actions = array();

	/**
	 * Restore protected form actions after content filters have run.
	 *
	 * @var bool
	 */
	private $restore_form_actions_on_save = false;

	/**
	 * Origin of the page currently being processed.
	 *
	 * Managed and reverse-proxy environments can fetch a page from a runtime
	 * hostname that differs from WordPress home_url(), site_url(), and the
	 * configured Simply Static origin.
	 *
	 * @var string
	 */
	private $active_source_origin = '';

	/**
	 * Additional URL regexes that should still be followed during Enhanced Crawl.
	 *
	 * @var string[]|null
	 */
	private $additional_url_regexes = null;

	/**
	 * Runtime origins that should be treated as local for the current page.
	 *
	 * This can contain both the hostname used to fetch the page and retired
	 * Static Studio WordPress aliases still embedded in migrated content.
	 *
	 * @var array
	 */
	private $active_source_origins = array();

	/**
	 * Constructor
	 *
	 * @param string $static_page Simply_Static\Page to extract URLs from
	 */
	public function __construct( $static_page ) {
		$this->static_page = $static_page;
		$this->options     = Options::instance();
	}

	/**
	 * Fetch the content from our file
	 * @return string
	 */
	public function get_body() {
		// Setting the stream context to prevent an issue where non-latin
		// characters get converted to html codes like #1234; inappropriately
		// http://stackoverflow.com/questions/5600371/file-get-contents-converts-utf-8-to-iso-8859-1
		$opts    = array(
			'http' => array(
				'header' => "Accept-Charset: UTF-8"
			)
		);
		$context = stream_context_create( $opts );
		$path    = $this->options->get_archive_dir() . $this->static_page->file_path;

		$content = file_get_contents( $path, false, $context );

		return Util::strip_bom( $content );
	}

	/**
	 * Save a string back to our file (e.g. after having updated URLs)
	 *
	 * @param string $static_page Simply_Static\Page to extract URLs from
	 *
	 * @return int|false
	 */
	public function save_body( $content ) {
		// Ensure content is always a string before passing through filters.
		// Prevents null propagation from upstream callers or failing regex operations.
		if ( null === $content ) {
			$content = '';
		}

		$content = apply_filters( 'simply_static_content_before_save', $content, $this );

		// Guard against filters returning null (e.g. due to PCRE backtrack/recursion limit errors).
		if ( null === $content ) {
			$content = '';
		}

		if ( $this->restore_form_actions_on_save && ! empty( $this->preserved_form_actions ) ) {
			$content = str_replace(
				array_keys( $this->preserved_form_actions ),
				array_values( $this->preserved_form_actions ),
				$content
			);
		}

		// Restore script tags if they exist and there are placeholders in the content
		if ( ! empty( $this->script_tags ) && is_string( $content ) && strpos( $content, 'SCRIPT_PLACEHOLDER' ) !== false ) {
			$_result = preg_replace_callback( '/<!-- SCRIPT_PLACEHOLDER_(\d+) -->/', function ( $matches ) {
				$index = (int) $matches[1];
				if ( isset( $this->script_tags[ $index ] ) ) {
					return $this->script_tags[ $index ];
				} else {
					return '';
				}
			}, $content );
			if ( null !== $_result ) {
				$content = $_result;
			}
		}

		return file_put_contents( $this->options->get_archive_dir() . $this->static_page->file_path, $content );
	}

	/**
	 * Get the Static Page.
	 *
	 * @return \Simply_Static\Page|string
	 */
	public function get_static_page() {
		return $this->static_page;
	}

	/**
	 * Extracts URLs from the static_page and update them based on the dest. type
	 *
	 * Returns a list of unique URLs from the body of the static_page. It only
	 * extracts URLs from the same domain, either absolute urls or relative urls
	 * that are then converted to absolute urls.
	 *
	 * Note that no validation is performed on whether the URLs would actually
	 * return a 200/OK response.
	 *
	 * @return array
	 */
	public function extract_and_update_urls() {
		$source_origin               = $this->get_static_page_origin();
		$replacement_source_origins = $this->get_replacement_source_origins( $source_origin );
		$this->active_source_origin  = $source_origin;
		$this->active_source_origins = $replacement_source_origins;
		// Configured bases retain their install paths; adding a bare origin here
		// would incorrectly make sibling applications on the same host local.
		$register_source_origins     = ! empty( $replacement_source_origins );

		if ( $register_source_origins ) {
			add_filter( 'ss_local_url_bases', array( $this, 'add_active_source_origin_to_local_url_bases' ) );
		}

		try {
			return $this->extract_and_update_urls_for_source_origins( $replacement_source_origins );
		} finally {
			if ( $register_source_origins ) {
				remove_filter( 'ss_local_url_bases', array( $this, 'add_active_source_origin_to_local_url_bases' ) );
			}

			$this->active_source_origin  = '';
			$this->active_source_origins = array();
		}
	}

	/**
	 * Run URL extraction while all source origins are registered as local.
	 *
	 * @param array $source_origins Fetched and recognized legacy page origins.
	 *
	 * @return array
	 */
	private function extract_and_update_urls_for_source_origins( $source_origins ) {
		// Reset preserved tags for each extraction run
		$this->xmp_tags = [];
		$preserve_form_actions = $this->static_page->is_type( 'html' );

		if ( $preserve_form_actions ) {
			$this->preserve_excluded_form_actions();
		}

		try {
			if ( $this->static_page->is_type( 'html' ) ) {
				$this->save_body( $this->extract_and_replace_urls_in_html() );
				$body = apply_filters( 'ss_after_replace_urls_in_html', $this->get_body(), $this->static_page );
				$this->save_body( $body );
			}

			// Treat as CSS either by content-type or by file extension fallback (handles servers sending wrong or missing headers)
			$looks_like_css = $this->static_page->is_type( 'css' ) || ( isset( $this->static_page->file_path ) && substr( $this->static_page->file_path, - 4 ) === '.css' );
			if ( $looks_like_css ) {
				$this->save_body( $this->extract_and_replace_urls_in_css( $this->get_body() ) );
			}

			if ( $this->static_page->is_type( 'xml' ) || $this->static_page->is_type( 'xsl' ) ) {
				$this->save_body( $this->extract_and_replace_urls_in_xml() );
			}

			if ( $this->static_page->is_type( 'json' ) ) {
				// Check if the URL includes 'simply-static/configs'
				if ( strpos( $this->static_page->file_path, 'simply-static/configs' ) === false ) {
					// Proceed to replace the URL.
					$this->save_body( $this->extract_and_replace_urls_in_json() );
				}
			}

			if ( $this->static_page->is_type( 'html' ) || $this->static_page->is_type( 'css' ) || $this->static_page->is_type( 'xml' ) || $this->static_page->is_type( 'json' ) ) {
				// Check if the URL includes 'simply-static/configs'
				if ( strpos( $this->static_page->file_path, 'simply-static/configs' ) === false ) {
					// Replace encoded URLs.
					$this->replace_encoded_urls();
				}

				// If activated forced string/replace for URLs.
				if ( $this->options->get( 'force_replace_url' ) && ( ! $this->options->get( 'use_forms' ) && ! $this->options->get( 'use_comments' ) ) ) {
					$this->force_replace_urls();
				}

				foreach ( $source_origins as $source_origin ) {
					$this->replace_source_origin_urls( $source_origin );
				}
			}
		} finally {
			if ( $preserve_form_actions ) {
				$this->restore_preserved_form_actions();
			}
		}

		return array_unique( $this->extracted_urls );
	}

	/**
	 * Protect form actions that point to URLs excluded from the static export.
	 *
	 * Dynamic handlers such as PHP endpoints cannot be served by the static
	 * destination. Keep those actions on the WordPress origin while broad URL
	 * replacement continues to handle the rest of the document.
	 *
	 * @return void
	 */
	private function preserve_excluded_form_actions() {
		$content = $this->get_body();

		$this->preserved_form_actions = array();

		if ( ! is_string( $content ) || '' === $content || false === stripos( $content, '<form' ) ) {
			return;
		}

		$_result = preg_replace_callback(
			'/<form\b(?:[^>"\']+|"[^"]*"|\'[^\']*\')*>/is',
			function ( $form_match ) {
				$_form = preg_replace_callback(
					'/(\saction\s*=\s*)(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i',
					function ( $action_match ) {
						if ( isset( $action_match[2] ) && '' !== $action_match[2] ) {
							$action = $action_match[2];
							$quote  = '"';
						} elseif ( isset( $action_match[3] ) && '' !== $action_match[3] ) {
							$action = $action_match[3];
							$quote  = "'";
						} else {
							$action = isset( $action_match[4] ) ? $action_match[4] : '';
							$quote  = '';
						}

						$decoded_action = html_entity_decode( $action, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8' );
						$absolute_url   = Util::relative_to_absolute_url( $decoded_action, $this->static_page->url );
						$preserve       = is_string( $absolute_url ) && '' !== $absolute_url && Util::is_local_url( $absolute_url ) && Util::is_url_excluded( $absolute_url );
						$preserve       = (bool) apply_filters(
							'simply_static_preserve_form_action',
							$preserve,
							$decoded_action,
							$absolute_url,
							$this->static_page,
							$this
						);

						if ( ! $preserve ) {
							return $action_match[0];
						}

						$placeholder = 'SS_PRESERVED_FORM_ACTION_' . count( $this->preserved_form_actions );
						$this->preserved_form_actions[ $placeholder ] = $action;

						return $action_match[1] . $quote . $placeholder . $quote;
					},
					$form_match[0]
				);

				return null === $_form ? $form_match[0] : $_form;
			},
			$content
		);

		if ( null !== $_result && $_result !== $content ) {
			$this->save_body( $_result );
		}
	}

	/**
	 * Restore form action values after all broad URL replacement passes.
	 *
	 * @return void
	 */
	private function restore_preserved_form_actions() {
		if ( empty( $this->preserved_form_actions ) ) {
			return;
		}

		$content = $this->get_body();

		$this->restore_form_actions_on_save = true;

		try {
			if ( is_string( $content ) && '' !== $content ) {
				$this->save_body( $content );
			}
		} finally {
			$this->restore_form_actions_on_save = false;
			$this->preserved_form_actions       = array();
		}
	}

	/**
	 * Add the current page's source origins to the local URL bases for one extraction.
	 *
	 * @param array $bases Configured local URL bases.
	 *
	 * @return array
	 */
	public function add_active_source_origin_to_local_url_bases( $bases ) {
		$bases = (array) $bases;

		foreach ( $this->active_source_origins as $source_origin ) {
			if ( '' !== $source_origin ) {
				$bases[] = $source_origin;
			}
		}

		return array_values( array_unique( array_filter( $bases ) ) );
	}

	/**
	 * Get source origins that need local extraction and final replacement.
	 *
	 * The fetched page origin is included when WordPress does not already know
	 * about it. On Static Studio, also include managed WordPress aliases found in
	 * the page. Migrations can leave a retired Static Studio alias in post data
	 * even though the page is now fetched through a different managed runtime.
	 *
	 * @param string $source_origin Fetched page origin.
	 *
	 * @return array
	 */
	private function get_replacement_source_origins( $source_origin ) {
		$origins = array();

		if ( '' !== $source_origin && ! $this->is_configured_local_origin( $source_origin ) ) {
			$origins[] = $source_origin;
		}

		if ( ! $this->is_static_studio_export( $source_origin ) ) {
			return $origins;
		}

		$body = $this->get_body();
		if ( ! is_string( $body ) || '' === $body ) {
			return $origins;
		}

		// Normalize JSON-escaped slashes for detection only. The replacement pass
		// still operates on the original body and handles both representations.
		$body = str_replace( '\\/', '/', $body );
		// Retired onstatic/staticN aliases predate tenant-stable metadata and can
		// occur throughout migrated builder content.
		$retired_pattern = '~(?:https?:)?//(wp(?:-|\\.)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\\.(?:onstatic|static\\d*)\\.studio)(?=$|[/?#\\s<>"\'])~i';
		$matched         = preg_match_all( $retired_pattern, $body, $matches );
		if ( false !== $matched && 0 !== $matched ) {
			foreach ( $matches[1] as $host ) {
				$origins[] = 'https://' . strtolower( $host );
			}
		}

		// Current ls-static aliases are valid tenant URLs. Limit their discovery to
		// the exact Oxygen/Breakdance configuration object which owns homeUrl; a
		// generic widget may legitimately point its own homeUrl at another tenant.
		foreach ( $this->get_builder_home_url_origins( $body ) as $builder_origin ) {
			$origins[] = $builder_origin;
		}

		return array_values( array_unique( array_filter( $origins ) ) );
	}

	/**
	 * Find managed homeUrl origins inside Oxygen and Breakdance assignments.
	 *
	 * @param string $body Page body with JSON slash escapes normalized.
	 *
	 * @return array
	 */
	private function get_builder_home_url_origins( $body ) {
		$origins            = array();
		$assignment_pattern = '~(?:^|[^a-z0-9_$\\.])(?:window\\.)?(?:OxygenFrontend|BreakdanceFrontend)(\\s*\\.\\s*data)?\\s*=\\s*\\{~i';
		$matched            = preg_match_all( $assignment_pattern, $body, $assignments, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );

		if ( false === $matched || 0 === $matched ) {
			return $origins;
		}

		foreach ( $assignments as $assignment ) {
			$assignment_text   = $assignment[0][0];
			$assignment_offset = (int) $assignment[0][1];
			$identifier_offset = 0;
			if ( preg_match( '~(?:window\s*\.\s*)?(?:OxygenFrontend|BreakdanceFrontend)~i', $assignment_text, $identifier, PREG_OFFSET_CAPTURE ) ) {
				$identifier_offset = (int) $identifier[0][1];
			}
			if ( ! $this->is_javascript_code_offset( $body, $assignment_offset + $identifier_offset ) ) {
				continue;
			}
			$opening_brace     = $assignment_offset + strrpos( $assignment_text, '{' );
			$object            = $this->get_javascript_object_at_offset( $body, $opening_brace );

			if ( '' === $object ) {
				continue;
			}

			$is_data_assignment = isset( $assignment[1][0] ) && '' !== trim( $assignment[1][0] );
			$data_object        = $is_data_assignment ? $object : $this->get_top_level_javascript_object_property( $object, 'data' );
			if ( '' === $data_object ) {
				continue;
			}

			foreach ( $this->get_top_level_managed_home_url_origins( $data_object ) as $home_url_origin ) {
				$origins[] = $home_url_origin;
			}
		}

		return array_values( array_unique( $origins ) );
	}

	/**
	 * Confirm that a regex assignment candidate is executable script, not text.
	 *
	 * @param string $source Page or JavaScript source.
	 * @param int    $offset Candidate byte offset.
	 *
	 * @return bool
	 */
	private function is_javascript_code_offset( $source, $offset ) {
		$offset     = min( max( 0, (int) $offset ), strlen( $source ) );
		$scan_start = 0;
		$before     = substr( $source, 0, $offset );
		$script     = strripos( $before, '<script' );
		$end_script = strripos( $before, '</script' );

		if ( false !== $script && ( false === $end_script || $script > $end_script ) ) {
			$tag_end = strpos( $source, '>', $script );
			if ( false === $tag_end || $tag_end >= $offset ) {
				return false;
			}
			$scan_start = $tag_end + 1;
		}

		$script_source = substr( $source, $scan_start, $offset - $scan_start );

		return -1 !== $this->get_javascript_brace_depth_at_offset( $script_source, strlen( $script_source ) );
	}

	/**
	 * Get one top-level object-valued property from a JavaScript object.
	 *
	 * @param string $object JavaScript object source.
	 * @param string $property Property name.
	 *
	 * @return string
	 */
	private function get_top_level_javascript_object_property( $object, $property ) {
		$property_pattern = '~(?:["\']' . preg_quote( $property, '~' ) . '["\']|(?<![a-z0-9_$])' . preg_quote( $property, '~' ) . '(?![a-z0-9_$]))\\s*:\\s*\\{~i';
		$matched          = preg_match_all( $property_pattern, $object, $properties, PREG_OFFSET_CAPTURE );

		if ( false === $matched || 0 === $matched ) {
			return '';
		}

		foreach ( $properties[0] as $candidate ) {
			if ( 1 !== $this->get_javascript_brace_depth_at_offset( $object, (int) $candidate[1] ) ) {
				continue;
			}

			$opening_brace = (int) $candidate[1] + strrpos( $candidate[0], '{' );

			return $this->get_javascript_object_at_offset( $object, $opening_brace );
		}

		return '';
	}

	/**
	 * Get a managed homeUrl declared directly on a builder data object.
	 *
	 * @param string $data_object Builder data object source.
	 *
	 * @return array
	 */
	private function get_top_level_managed_home_url_origins( $data_object ) {
		$origins          = array();
		$home_url_pattern = '~["\']homeUrl["\']\\s*:\\s*["\'](?:https?:)?//(wp(?:-|\\.)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\\.ls-static\\.studio)(?=$|[/?#\\s<>"\'])~i';
		$matched          = preg_match_all( $home_url_pattern, $data_object, $home_urls, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );

		if ( false === $matched || 0 === $matched ) {
			return $origins;
		}

		foreach ( $home_urls as $home_url ) {
			if ( 1 !== $this->get_javascript_brace_depth_at_offset( $data_object, (int) $home_url[0][1] ) ) {
				continue;
			}

			$origins[] = 'https://' . strtolower( $home_url[1][0] );
		}

		return array_values( array_unique( $origins ) );
	}

	/**
	 * Calculate object-brace depth at one byte offset, ignoring quoted strings.
	 *
	 * @param string $source JavaScript source.
	 * @param int    $offset Byte offset.
	 *
	 * @return int
	 */
	private function get_javascript_brace_depth_at_offset( $source, $offset ) {
		$depth         = 0;
		$quote         = '';
		$escaped       = false;
		$line_comment  = false;
		$block_comment = false;
		$limit         = min( max( 0, (int) $offset ), strlen( $source ) );

		for ( $index = 0; $index < $limit; $index ++ ) {
			$character = $source[ $index ];
			$next      = $index + 1 < $limit ? $source[ $index + 1 ] : '';

			if ( $line_comment ) {
				if ( "\n" === $character || "\r" === $character ) {
					$line_comment = false;
				}
				continue;
			}

			if ( $block_comment ) {
				if ( '*' === $character && '/' === $next ) {
					$block_comment = false;
					$index ++;
				}
				continue;
			}

			if ( '' !== $quote ) {
				if ( $escaped ) {
					$escaped = false;
				} elseif ( '\\' === $character ) {
					$escaped = true;
				} elseif ( $quote === $character ) {
					$quote = '';
				}
				continue;
			}

			if ( '/' === $character && '/' === $next ) {
				$line_comment = true;
				$index ++;
			} elseif ( '/' === $character && '*' === $next ) {
				$block_comment = true;
				$index ++;
			} elseif ( '"' === $character || "'" === $character || '`' === $character ) {
				$quote = $character;
			} elseif ( '{' === $character ) {
				$depth ++;
			} elseif ( '}' === $character ) {
				$depth --;
			}
		}

		// A regex candidate inside a quoted payload is not an object member even
		// when the surrounding object's brace depth happens to be one.
		return '' === $quote && ! $line_comment && ! $block_comment ? $depth : -1;
	}

	/**
	 * Return one balanced JavaScript object starting at an opening brace.
	 *
	 * Builder frontend data is emitted as a JSON-compatible object. Tracking
	 * quoted strings keeps braces within values from terminating the assignment.
	 *
	 * @param string $body Page body.
	 * @param int    $opening_brace Opening-brace byte offset.
	 *
	 * @return string
	 */
	private function get_javascript_object_at_offset( $body, $opening_brace ) {
		$length  = strlen( $body );
		$depth   = 0;
		$quote   = '';
		$escaped = false;

		if ( $opening_brace < 0 || $opening_brace >= $length || '{' !== $body[ $opening_brace ] ) {
			return '';
		}

		for ( $index = $opening_brace; $index < $length; $index ++ ) {
			$character = $body[ $index ];

			if ( '' !== $quote ) {
				if ( $escaped ) {
					$escaped = false;
				} elseif ( '\\' === $character ) {
					$escaped = true;
				} elseif ( $quote === $character ) {
					$quote = '';
				}
				continue;
			}

			if ( '"' === $character || "'" === $character ) {
				$quote = $character;
			} elseif ( '{' === $character ) {
				$depth ++;
			} elseif ( '}' === $character ) {
				$depth --;
				if ( 0 === $depth ) {
					return substr( $body, $opening_brace, $index - $opening_brace + 1 );
				}
			}
		}

		return '';
	}

	/**
	 * Determine whether the current export is running inside Static Studio.
	 *
	 * @param string $source_origin Fetched page origin.
	 *
	 * @return bool
	 */
	private function is_static_studio_export( $source_origin ) {
		if ( defined( 'SSS_VERSION' ) || 'simply-static-studio' === $this->options->get( 'delivery_method' ) ) {
			return true;
		}

		$candidates = array_merge( array( $source_origin ), Util::local_url_bases() );
		foreach ( $candidates as $candidate ) {
			$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $candidate ) : parse_url( $candidate );
			$host  = is_array( $parts ) && ! empty( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';

			if ( preg_match( '/^wp(?:-|\\.)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\\.(?:ls-static|onstatic|static\\d*)\\.studio$/', $host ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get the security origin of the page being processed.
	 *
	 * @return string
	 */
	private function get_static_page_origin() {
		$url_parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $this->static_page->url ) : parse_url( $this->static_page->url );

		if (
			! is_array( $url_parts )
			|| empty( $url_parts['scheme'] )
			|| empty( $url_parts['host'] )
			|| isset( $url_parts['user'] )
			|| isset( $url_parts['pass'] )
		) {
			return '';
		}

		$scheme = strtolower( (string) $url_parts['scheme'] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return '';
		}

		$host = strtolower( (string) $url_parts['host'] );
		if ( false !== strpos( $host, ':' ) && '[' !== substr( $host, 0, 1 ) ) {
			$host = '[' . $host . ']';
		}

		$port = isset( $url_parts['port'] ) ? ':' . (int) $url_parts['port'] : '';

		return $scheme . '://' . $host . $port;
	}

	/**
	 * Determine whether an origin is already represented by WordPress settings.
	 *
	 * @param string $origin Source origin.
	 *
	 * @return bool
	 */
	private function is_configured_local_origin( $origin ) {
		if ( '' === $origin ) {
			return false;
		}

		foreach ( Util::local_url_bases() as $base ) {
			if ( Util::is_same_origin_url( $origin, $base ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Remove residual references to a runtime/proxy source origin.
	 *
	 * Structured URL extraction handles normal attributes. This final pass also
	 * covers visible URL text, form values, nested query parameters, and encoded
	 * URLs that otherwise leak a managed WordPress runtime into static output.
	 *
	 * @param string $source_origin Source origin.
	 *
	 * @return void
	 */
	private function replace_source_origin_urls( $source_origin ) {
		$response_body   = $this->get_body();
		$destination_url = $this->options->get_destination_url();

		if ( ! is_string( $response_body ) || '' === $response_body ) {
			return;
		}

		$source_parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $source_origin ) : parse_url( $source_origin );
		if ( ! is_array( $source_parts ) || empty( $source_parts['host'] ) ) {
			return;
		}

		$host = (string) $source_parts['host'];
		if ( false !== strpos( $host, ':' ) && '[' !== substr( $host, 0, 1 ) ) {
			$host = '[' . $host . ']';
		}
		$authority = $host . ( isset( $source_parts['port'] ) ? ':' . (int) $source_parts['port'] : '' );

		$pattern = '~(?:https?:)?//' . preg_quote( $authority, '~' ) . '(?=$|[/?#\\s<>"\'])~i';
		$_result = preg_replace_callback(
			$pattern,
			static function () use ( $destination_url ) {
				return $destination_url;
			},
			$response_body
		);
		if ( null !== $_result ) {
			$response_body = $_result;
		}

		$escaped_destination = addcslashes( untrailingslashit( $destination_url ), '/' );
		// Match HTTPS, HTTP, and protocol-relative JSON strings without treating a
		// managed hostname as a prefix of an unrelated suffixed hostname.
		$escaped_pattern     = '~(?:(?:https?:)?\\\\/\\\\/)' . preg_quote( $authority, '~' ) . '(?=$|\\\\/|[/?#\s<>"\'])~i';
		$_result             = preg_replace_callback(
			$escaped_pattern,
			static function () use ( $escaped_destination ) {
				return $escaped_destination;
			},
			$response_body
		);
		if ( null !== $_result ) {
			$response_body = $_result;
		}

		$encoded_authority = urlencode( $authority );
		// Encoded origins need the same authority boundary as plain and JSON URLs.
		$encoded_pattern   = '~(?:(?:https?%3A)?%2F%2F)' . preg_quote( $encoded_authority, '~' ) . '(?=$|%2F|%3F|%23|%22|%27|%20|%26|[/?#\s<>"\'])~i';
		$_result           = preg_replace_callback(
			$encoded_pattern,
			static function () use ( $destination_url ) {
				return urlencode( $destination_url );
			},
			$response_body
		);
		if ( null !== $_result ) {
			$response_body = $_result;
		}

		$this->save_body( $response_body );
	}

	/**
	 * Check if a string is valid JSON
	 *
	 * @param string $string The string to check
	 *
	 * @return bool Whether the string is valid JSON
	 */
	private function is_valid_json( $string ) {
		if ( ! is_string( $string ) ) {
			return false;
		}

		// Quick pre-check to avoid expensive decode attempts on non-JSON strings
		$trimmed = trim( $string );
		if ( $trimmed === '' ) {
			return false;
		}
		$first = $trimmed[0];
		if ( $first !== '{' && $first !== '[' && strpos( $trimmed, '{' ) === false && strpos( $trimmed, '[' ) === false ) {
			return false;
		}

		// Create a safe, normalized copy for detection only (do not mutate the original)
		// Decode HTML entities (including quotes) so JSON can be recognized reliably
		$normalized = html_entity_decode( $trimmed, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8' );

		// Attempt to decode
		$json_data = json_decode( $normalized, true );

		return $json_data !== null && ( is_array( $json_data ) || is_object( $json_data ) );
	}

	/**
	 * Flag for preserving attributes.
	 *
	 * @return mixed|null
	 */
	protected function can_preserve_attributes() {
		return apply_filters( 'ss_extract_html_preserve_attributes', true );
	}

	/**
	 * Preserve attributes in HTML content
	 *
	 * @param string $content The HTML content
	 *
	 * @return array An array containing the modified content and the preserved JSON attributes
	 */
	private function preserve_attributes( $content ) {

		if ( ! $this->can_preserve_attributes() || false === strpos( $content, '&' ) ) {
			return $content;
		}

		// Protect both named and numeric (decimal/hex) entities commonly used within attributes
		// so that subsequent global decoding steps won't turn them into raw characters and break markup.
		$entity_variants = [
			'quote'     => [ '&quot;', '&#34;', '&#x22;', '&#X22;' ],
			'apos'      => [ '&apos;', '&#39;', '&#x27;', '&#X27;' ],
			'lessthan'  => [ '&lt;', '&#60;', '&#x3C;', '&#X3C;' ],
			'greatthan' => [ '&gt;', '&#62;', '&#x3E;', '&#X3E;' ],
			'ampersand' => [ '&amp;', '&#38;', '&#x26;', '&#X26;' ],
		];

		foreach ( $entity_variants as $placeholder_name => $variants ) {
			$placeholder = strtoupper( $placeholder_name ) . '_PLACEHOLDER';
			foreach ( $variants as $entity ) {
				if ( strpos( $content, $entity ) !== false ) {
					$content = str_replace( $entity, $placeholder, $content );
				}
			}
		}


		return $content;
	}

	/**
	 * Restore attributes in HTML content
	 *
	 * @param string $content The HTML content with placeholders
	 *
	 * @return string The HTML content with restored attributes
	 */
	private function restore_attributes( $content ) {

		if ( ! $this->can_preserve_attributes() || false === strpos( $content, '_PLACEHOLDER' ) ) {
			return $content;
		}

		// Restore placeholders back to safe, named entities for consistency
		$restore_map = [
			'QUOTE_PLACEHOLDER'     => '&quot;',
			'APOS_PLACEHOLDER'      => '&apos;',
			'LESSTHAN_PLACEHOLDER'  => '&lt;',
			'GREATTHAN_PLACEHOLDER' => '&gt;',
			'AMPERSAND_PLACEHOLDER' => '&amp;',
		];

		foreach ( $restore_map as $placeholder => $entity ) {
			if ( strpos( $content, $placeholder ) !== false ) {
				$content = str_replace( $placeholder, $entity, $content );
			}
		}

		return $content;
	}

	/**
	 * Preserve SVG data URIs to prevent DOMDocument from mangling them.
	 *
	 * DOMDocument parses raw <svg>...</svg> markup inside attribute values and
	 * <style> tag content as actual elements, which strips closing tags like </svg>.
	 * This method encodes them before DOM processing.
	 *
	 * @param string $content The HTML content
	 *
	 * @return string The modified content with encoded SVG data URIs
	 */
	private function preserve_svg_data_uris( $content ) {
		$this->svg_data_uris = [];
		if ( false === stripos( $content, 'data:image/svg+xml' ) ) {
			return $content;
		}

		// Match style attributes whose value contains an SVG data URI with raw markup.
		// We match style="..." or style='...' and check for data:image/svg+xml with <svg inside.
		$_result = preg_replace_callback(
			'/(<[^>]+\s)style\s*=\s*"([^"]*data:image\/svg\+xml[^"]*<svg[^"]*)"/is',
			function ( $matches ) {
				$index                 = count( $this->svg_data_uris );
				$this->svg_data_uris[] = $matches[2];

				return $matches[1] . 'style="SS_SVG_DATA_URI_PLACEHOLDER_' . $index . '"';
			},
			$content
		);
		if ( null !== $_result ) {
			$content = $_result;
		}

		// Same for single-quoted style attributes
		$_result = preg_replace_callback(
			"/(<[^>]+\s)style\s*=\s*'([^']*data:image\/svg\+xml[^']*<svg[^']*)'/is",
			function ( $matches ) {
				$index                 = count( $this->svg_data_uris );
				$this->svg_data_uris[] = $matches[2];

				return $matches[1] . "style='SS_SVG_DATA_URI_PLACEHOLDER_" . $index . "'";
			},
			$content
		);
		if ( null !== $_result ) {
			$content = $_result;
		}

		// Preserve SVG data URIs inside CSS url() constructs (typically found in <style> blocks).
		// DOMDocument would otherwise parse <svg>...</svg> inside these as real SVG elements
		// and strip the closing </svg> tag, breaking the inline SVG image.

		// Double-quoted url("data:image/svg+xml......</svg>")
		$_result = preg_replace_callback(
			"/url\(\s*\"(data:image\/svg\+xml(?:[^\"\\\\]|\\\\.)*<\/svg>)\"\s*\)/is",
			function ( $matches ) {
				$index                 = count( $this->svg_data_uris );
				$this->svg_data_uris[] = $matches[0];

				return 'SS_SVG_DATA_URI_PLACEHOLDER_' . $index;
			},
			$content
		);
		if ( null !== $_result ) {
			$content = $_result;
		}

		// Single-quoted url('data:image/svg+xml......</svg>')
		$_result = preg_replace_callback(
			"/url\(\s*'(data:image\/svg\+xml(?:[^'\\\\]|\\\\.)*<\/svg>)'\s*\)/is",
			function ( $matches ) {
				$index                 = count( $this->svg_data_uris );
				$this->svg_data_uris[] = $matches[0];

				return 'SS_SVG_DATA_URI_PLACEHOLDER_' . $index;
			},
			$content
		);
		if ( null !== $_result ) {
			$content = $_result;
		}

		return $content;
	}

	/**
	 * Restore preserved SVG data URIs in style attributes after DOM processing.
	 *
	 * @param string $content The HTML content with placeholders
	 *
	 * @return string The HTML content with restored SVG data URIs
	 */
	private function restore_svg_data_uris( $content ) {
		if ( empty( $this->svg_data_uris ) ) {
			return $content;
		}

		$restored = preg_replace_callback( '/SS_SVG_DATA_URI_PLACEHOLDER_(\d+)/', function ( $matches ) {
			return $this->svg_data_uris[ $matches[1] ] ?? $matches[0];
		}, $content );

		return $restored ?? $content;
	}

	/**
	 * Extract and preserve <xmp> tags to prevent corruption during processing
	 *
	 * @param string $content The HTML content
	 *
	 * @return string The modified content with placeholders
	 */
	private function preserve_xmp_tags( $content ) {
		// The <xmp> tag is deprecated but still used by some plugins like Elementor Code Highlight
		// Using a non-comment placeholder format to avoid being captured by comment extraction
		$placeholder = '<ss-xmp-placeholder data-index="%d"></ss-xmp-placeholder>';
		$regex       = '/<xmp\b[^>]*>.*?<\/xmp>/is';

		$content = preg_replace_callback( $regex, function ( $matches ) use ( $placeholder ) {
			$index            = count( $this->xmp_tags );
			$this->xmp_tags[] = $matches[0]; // Store the entire xmp tag unchanged

			return sprintf( $placeholder, $index );
		}, $content );

		return $content;
	}

	/**
	 * Restore preserved <xmp> tags in HTML content
	 *
	 * @param string $content The HTML content with placeholders
	 *
	 * @return string The HTML content with restored xmp tags
	 */
	private function restore_xmp_tags( $content ) {
		if ( empty( $this->xmp_tags ) ) {
			return $content;
		}

		$content = preg_replace_callback( '/<ss-xmp-placeholder data-index="(\d+)"><\/ss-xmp-placeholder>/', function ( $matches ) {
			$index = (int) $matches[1];
			if ( isset( $this->xmp_tags[ $index ] ) ) {
				return $this->xmp_tags[ $index ];
			} else {
				return '';
			}
		}, $content );

		return $content;
	}

	/**
	 * Repair HTML structure to match browser (HTML5 parser) behavior before DOMDocument.
	 *
	 * When a sectioning element (e.g. <section>) is closed with </section> but contains
	 * unclosed child elements (e.g. <div>), browsers implicitly close those children.
	 * DOMDocument (libxml2 HTML4 parser) does NOT — it keeps the child open and reparents
	 * subsequent sibling elements into the unclosed child, breaking the page layout.
	 *
	 * This method scans through the HTML with a tag stack and inserts the missing closing
	 * tags before each sectioning closing tag, matching browser behavior.
	 *
	 * @param string $html The HTML string to repair.
	 *
	 * @return string The repaired HTML string.
	 */
	private function repair_html_structure( $html ) {
		if ( empty( $html ) ) {
			return $html;
		}

		$void_elements  = array_flip( [ 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr' ] );
		$sectioning     = array_flip( [ 'section', 'article', 'aside', 'nav', 'main', 'header', 'footer' ] );
		$stack          = [];
		$result         = '';
		$offset         = 0;

		// Regex to match HTML tags. Uses a pattern that handles quoted attributes properly
		// to avoid matching '>' inside attribute values.
		$tag_pattern = '/<(\/?)([a-zA-Z][a-zA-Z0-9]*)(\s[^>]*)?\/?>/s';

		while ( preg_match( $tag_pattern, $html, $match, PREG_OFFSET_CAPTURE, $offset ) ) {
			$tag_full       = $match[0][0];
			$tag_pos        = $match[0][1];
			$is_closing     = ( $match[1][0] === '/' );
			$tag_name       = strtolower( $match[2][0] );
			$is_self_close  = ( substr( rtrim( $tag_full ), -2 ) === '/>' );

			// Append content before this tag.
			$result .= substr( $html, $offset, $tag_pos - $offset );
			$offset  = $tag_pos + strlen( $tag_full );

			// Skip void and self-closing elements.
			if ( isset( $void_elements[ $tag_name ] ) || $is_self_close ) {
				$result .= $tag_full;
				continue;
			}

			if ( $is_closing ) {
				if ( isset( $sectioning[ $tag_name ] ) ) {
					// Closing a sectioning element: close all unclosed children first.
					$close_tags = '';
					while ( ! empty( $stack ) ) {
						$top = end( $stack );

						if ( $top === $tag_name ) {
							// Found the matching opening sectioning tag — pop it and stop.
							array_pop( $stack );
							break;
						}

						// Pop and emit a closing tag for this unclosed child element.
						array_pop( $stack );
						$close_tags .= "</{$top}>";
					}

					$result .= $close_tags . $tag_full;
				} else {
					// Regular closing tag — find and remove its matching opener from the stack.
					for ( $i = count( $stack ) - 1; $i >= 0; $i-- ) {
						if ( $stack[ $i ] === $tag_name ) {
							array_splice( $stack, $i, 1 );
							break;
						}
					}

					$result .= $tag_full;
				}
			} else {
				// Opening tag — push onto the stack.
				$stack[] = $tag_name;
				$result .= $tag_full;
			}
		}

		// Append any remaining content after the last tag.
		$result .= substr( $html, $offset );

		return $result;
	}

	/**
	 * Replaces origin URL with destination URL in response body
	 *
	 * This is a function of last resort for URL replacement. Ideally it was
	 * already done in one of the extract_and_replace_urls_in_x functions.
	 *
	 * This catches instances of WordPress URLs and replaces them with the
	 * destinaton_url. This generally works fine for absolute and relative URL
	 * generation. It'll produce sub-optimal results for offline URLs, in that
	 * it's only replacing the host and not adjusting the path according to the
	 * current page. The point of this is more to remove any traces of the
	 * WordPress URL than anything else.
	 *
	 * @return void
	 */
	public function replace_encoded_urls() {
		$destination_url = $this->options->get_destination_url();
		$response_body   = $this->get_body();

		// Preserve JSON attributes before replacement
		$response_body = $this->preserve_attributes( $response_body );

		// Preserve <xmp> tags
		$response_body = $this->preserve_xmp_tags( $response_body );

		// replace wp_json_encode'd urls, as used by WP's `concatemoji`
		$response_body = preg_replace( '/' . Util::json_escaped_origin_url_pattern() . '/i', addcslashes( untrailingslashit( $destination_url ), '/' ), $response_body );

		// replace encoded URLs, as found in query params
		$response_body = preg_replace( '/(https?%3A)?%2F%2F' . Util::origin_host_pattern( true ) . '/i', urlencode( $destination_url ), $response_body );

		// Restore preserved <xmp> tags
		$response_body = $this->restore_xmp_tags( $response_body );

		// Restore preserved JSON attributes
		$response_body = $this->restore_attributes( $response_body );

		$this->save_body( $response_body );
	}


	/**
	 * Force Replace the origin URL from the content with the destination URL.
	 *
	 * @param string $content Content.
	 *
	 * @return array|string|string[]
	 */
	public function force_replace( $content ) {
		$destination_url = $this->options->get_destination_url();

		// Preserve JSON attributes before replacement
		$content = $this->preserve_attributes( $content );

		// Preserve <xmp> tags
		$content = $this->preserve_xmp_tags( $content );

		// replace any instance of the origin url, whether it starts with https://, http://, or //.
		$content = preg_replace( '/(https?:)?\/\/' . Util::origin_host_pattern() . '/i', $destination_url, $content );

		// replace wp_json_encode'd urls, as used by WP's `concatemoji`.
		// e.g. {"concatemoji":"http:\/\/www.example.org\/wp-includes\/js\/wp-emoji-release.min.js?ver=4.6.1"}.
		$content = preg_replace( '/' . Util::json_escaped_origin_url_pattern() . '/i', addcslashes( untrailingslashit( $destination_url ), '/' ), $content );

		// Restore preserved <xmp> tags
		$content = $this->restore_xmp_tags( $content );

		// Restore preserved JSON attributes
		$content = $this->restore_attributes( $content );

		return $content;
	}

	/**
	 * Replace origin URLs found in data-* attributes across all DOM elements.
	 *
	 * Scans every element for attributes whose name starts with "data-" and
	 * whose value contains the origin host. When found, the origin URL is
	 * replaced with the destination URL. This catches custom plugin attributes
	 * like data-pmdelayedstyle, data-lazy-src, etc. that are not listed in
	 * the static $match_tags array.
	 *
	 * @param \DOMXPath $xpath The XPath instance for the current DOM.
	 *
	 * @return void
	 */
	private function replace_origin_urls_in_data_attributes( $xpath ) {
		$origin_host = Util::origin_host();

		// Query all elements that have at least one attribute (performance guard).
		$elements = $xpath->query( '//*[@*]' );

		if ( ! $elements || $elements->length === 0 ) {
			return;
		}

		foreach ( $elements as $element ) {
			if ( ! $element->hasAttributes() ) {
				continue;
			}

			// Iterate over a snapshot of attribute names to avoid issues when mutating.
			$attrs_to_check = [];
			foreach ( $element->attributes as $attr ) {
				if ( strpos( $attr->name, 'data-' ) === 0 ) {
					$attrs_to_check[] = $attr->name;
				}
			}

			foreach ( $attrs_to_check as $attr_name ) {
				$value = $element->getAttribute( $attr_name );

				if ( empty( $value ) || stripos( $value, $origin_host ) === false ) {
					continue;
				}

				// Skip if the attribute value is valid JSON (e.g. Elementor data-settings).
				if ( $this->is_valid_json( $value ) ) {
					continue;
				}

				$should_extract_url = $this->should_extract_data_attribute_url( $attr_name, $element );

				// Handle srcset-like data attributes (e.g. data-lazy-srcset, data-srcset)
				// by processing each entry individually instead of treating the whole value as one URL.
				if ( preg_match( '/srcset$/i', $attr_name ) ) {
					$updated_entries = array();
					foreach ( preg_split( '/,(?:\s*(?=https?:\/\/|\/\/|\/[^\/])|\s+)/', $value ) as $srcset_entry ) {
						$srcset_entry = trim( $srcset_entry );
						if ( $srcset_entry === '' ) {
							continue;
						}
						// Separate the URL from the optional width/density descriptor (e.g. "1500w", "2x").
						$descriptor = '';
						$url_part   = $srcset_entry;
						if ( preg_match( '/^(.*\S)\s+([\d.]+[xw])\s*$/i', $srcset_entry, $entry_match ) ) {
							$url_part   = $entry_match[1];
							$descriptor = ' ' . $entry_match[2];
						}
						// Skip pure-number artifacts (bare descriptors parsed without a URL).
						if ( preg_match( '/^\d+$/', trim( $url_part ) ) ) {
							continue;
						}
						$updated_url       = $should_extract_url ? $this->add_to_extracted_urls( $url_part ) : $this->convert_url_without_extraction( $url_part );
						$updated_entries[] = ( ! is_null( $updated_url ) && $updated_url !== '' ? $updated_url : $url_part ) . $descriptor;
					}
					$element->setAttribute( $attr_name, implode( ', ', $updated_entries ) );
					continue;
				}

				// Try to process as a URL and replace with the destination.
				$updated_url = $should_extract_url ? $this->add_to_extracted_urls( $value ) : $this->convert_url_without_extraction( $value );

				if ( ! is_null( $updated_url ) ) {
					$element->setAttribute( $attr_name, $updated_url );
				}
			}
		}
	}

	/**
	 * Determine whether a generic data-* URL should be added to the export queue.
	 *
	 * Some data attributes contain metadata URLs rather than resources used by the page.
	 * WordPress image data-permalink values point to attachment permalinks, which can
	 * redirect to uploads and should not create static page folders during extraction.
	 *
	 * @param string     $attr_name Attribute name.
	 * @param DOMElement $element   DOM element containing the attribute.
	 *
	 * @return bool
	 */
	private function should_extract_data_attribute_url( $attr_name, $element ) {
		$excluded_attributes = apply_filters(
			'ss_data_attributes_without_url_discovery',
			array( 'data-permalink' ),
			$element,
			$this
		);

		$excluded_attributes = array_map( 'strtolower', (array) $excluded_attributes );
		$should_extract      = ! in_array( strtolower( $attr_name ), $excluded_attributes, true );

		return (bool) apply_filters(
			'ss_extract_data_attribute_url',
			$should_extract,
			$attr_name,
			$element,
			$this
		);
	}

	/**
	 * Convert a discovered URL for output without adding it to the export queue.
	 *
	 * @param string $extracted_url Relative or absolute URL extracted from markup.
	 *
	 * @return string|null
	 */
	private function convert_url_without_extraction( $extracted_url ) {
		$url = Util::relative_to_absolute_url( $extracted_url, $this->static_page->url );

		if ( $url ) {
			$url = Util::normalize_url( $url );
		}

		if ( $url && Util::is_local_url( $url ) ) {
			return $this->convert_url( $url );
		}

		return $url;
	}

	/**
	 * Replaces origin URL with destination URL in response body
	 *
	 * This is a function of last resort for URL replacement. Ideally it was
	 * already done in one of the extract_and_replace_urls_in_x functions.
	 *
	 * This catches instances of WordPress URLs and replaces them with the
	 * destinaton_url. This generally works fine for absolute and relative URL
	 * generation. It'll produce sub-optimal results for offline URLs, in that
	 * it's only replacing the host and not adjusting the path according to the
	 * current page. The point of this is more to remove any traces of the
	 * WordPress URL than anything else.
	 *
	 * @return void
	 */
	public function force_replace_urls() {
		$response_body = $this->get_body();
		$response_body = $this->force_replace( $response_body );
		$response_body = apply_filters( 'simply_static_force_replaced_urls_body', $response_body, $this->static_page );

		$this->save_body( $response_body );
	}

	/**
	 * Extract URLs and convert URLs to absolute URLs for each tag
	 *
	 * The tag is passed by reference, so it's updated directly and nothing is
	 * returned from this function.
	 *
	 * @param DOMElement $tag DOM element node
	 * @param string $tag_name name of the tag
	 * @param array $attributes array of attribute notes
	 *
	 * @return void
	 */
	private function extract_urls_and_update_tag( &$tag, $tag_name, $attributes ) {
		// Handle style attribute
		if ( $tag->hasAttribute( 'style' ) ) {
			$style_value = $tag->getAttribute( 'style' );
			$updated_css = $this->extract_and_replace_urls_in_css( $style_value );
			$tag->setAttribute( 'style', $updated_css );
		}

		// Handle link tags with data: URIs containing CSS (e.g., inline stylesheets)
		if ( 'link' === $tag_name && $tag->hasAttribute( 'href' ) ) {
			$href_value = $tag->getAttribute( 'href' );
			if ( stripos( $href_value, 'data:' ) === 0 && stripos( $href_value, 'text/css' ) !== false ) {
				$updated_href = $this->process_data_uri_css( $href_value );
				$tag->setAttribute( 'href', $updated_href );
				// Remove href from attributes to avoid double processing
				$attributes = array_diff( $attributes, array( 'href' ) );
			}
		}

		// Feed readers request the advertised URL directly and generally do not
		// execute the HTML/JavaScript redirect stored at /feed/index.html. Point
		// feed discovery links at the XML file that the exporter actually writes.
		if ( 'link' === $tag_name && $this->is_feed_discovery_link( $tag ) ) {
			if ( ! $this->options->get( 'add_feeds' ) ) {
				if ( $tag->parentNode ) {
					$tag->parentNode->removeChild( $tag );
				}

				return;
			}

			$feed_url         = $tag->getAttribute( 'href' );
			$updated_feed_url = $this->add_to_extracted_urls( $feed_url );
			if ( is_string( $updated_feed_url ) && '' !== $updated_feed_url ) {
				$tag->setAttribute( 'href', $this->get_exported_feed_url( $feed_url, $updated_feed_url ) );
			}

			// The feed URL was handled above; do not process href a second time in
			// the generic attribute loop.
			$attributes = array_diff( $attributes, array( 'href' ) );
		}

		// Remove local resource hints. They are useless in static output and can
		// expose a hidden WordPress/staging host in proxy/custom-domain setups.
		if ( 'link' === $tag_name && $tag->hasAttribute( 'rel' ) && $tag->hasAttribute( 'href' ) ) {
			$rel  = $tag->getAttribute( 'rel' );
			$href = $tag->getAttribute( 'href' );

			if ( $this->is_local_resource_hint( $rel, $href ) || $this->is_current_wordpress_resource_hint( $rel, $href ) ) {
				$tag->parentNode->removeChild( $tag );

				return;
			}
		}

		foreach ( $attributes as $attribute_name ) {
			if ( $tag->hasAttribute( $attribute_name ) ) {
				$extracted_urls  = array();
				$attribute_value = $tag->getAttribute( $attribute_name );

				// Skip processing any attribute that contains valid JSON to prevent breaking JSON structure
				if ( $this->is_valid_json( $attribute_value ) ) {
					// This attribute contains JSON, don't process it as a URL
					continue;
				}

				// we need to verify that the meta tag is a URL.
				if ( 'meta' === $tag_name ) {
					$runtime_path = $this->convert_runtime_local_path( $attribute_value );

					if ( $runtime_path !== $attribute_value ) {
						$tag->setAttribute( $attribute_name, $runtime_path );
						continue;
					}

					if ( filter_var( $attribute_value, FILTER_VALIDATE_URL ) ) {
						$extracted_urls[] = $attribute_value;
					}
 			} else {
 				// srcset is a fair bit different from most html
 				if ( preg_match( '/srcset$/i', $attribute_name ) ) {
 					// Process each srcset entry individually and reconstruct the attribute.
 					// This avoids str_replace substring collisions that would corrupt Cloudinary
 					// transformation parameters like f_auto,q_auto or w_300,h_195,c_scale which
 					// contain commas that must be preserved verbatim inside each URL.
 					$strict_url_validation_srcset = apply_filters( 'simply_static_strict_url_validation', false );
 					$updated_entries              = array();
 					foreach ( preg_split( '/,(?:\s*(?=https?:\/\/|\/\/|\/[^\/])|\s+)/', $attribute_value ) as $srcset_entry ) {
 						$srcset_entry = trim( $srcset_entry );
 						if ( $srcset_entry === '' ) {
 							continue;
 						}
 						// Separate the URL from the optional width/density descriptor (e.g. "1500w", "2x").
 						$descriptor = '';
 						$url_part   = $srcset_entry;
 						if ( preg_match( '/^(.*\S)\s+([\d.]+[xw])\s*$/i', $srcset_entry, $entry_match ) ) {
 							$url_part   = $entry_match[1];
 							$descriptor = ' ' . $entry_match[2];
 						}
 						// Skip pure-number artifacts (bare descriptors parsed without a URL).
 						if ( preg_match( '/^\d+$/', trim( $url_part ) ) ) {
 							continue;
 						}
 						if ( $strict_url_validation_srcset && ! filter_var( $url_part, FILTER_VALIDATE_URL ) ) {
 							$updated_entries[] = $url_part . $descriptor;
 							continue;
 						}
 						$updated_url       = $this->add_to_extracted_urls( $url_part );
 						$updated_entries[] = ( ! is_null( $updated_url ) && $updated_url !== '' ? $updated_url : $url_part ) . $descriptor;
 					}
 					$tag->setAttribute( $attribute_name, implode( ', ', $updated_entries ) );
 					continue; // Srcset fully handled above; skip the generic str_replace loop.
 				} else {
 					$extracted_urls[] = $attribute_value;
 				}
 			}

				$strict_url_validation = apply_filters( 'simply_static_strict_url_validation', false );

				foreach ( $extracted_urls as $extracted_url ) {
					if ( $strict_url_validation && ! filter_var( $extracted_url, FILTER_VALIDATE_URL ) ) {
						continue;
					}

					if ( $extracted_url !== '' ) {
						$updated_extracted_url = $this->add_to_extracted_urls( $extracted_url );

						if ( ! is_null( $updated_extracted_url ) ) {
							$attribute_value = str_replace( $extracted_url, $updated_extracted_url, $attribute_value );
						}
					}
				}
				$tag->setAttribute( $attribute_name, $attribute_value );
			}
		}
	}

	/**
	 * Determine whether a link element advertises an RSS or Atom feed.
	 *
	 * @param \DOMElement $link Link element.
	 *
	 * @return bool
	 */
	private function is_feed_discovery_link( $link ) {
		if ( ! $link->hasAttribute( 'rel' ) || ! $link->hasAttribute( 'href' ) ) {
			return false;
		}

		$rel_tokens = preg_split( '/\s+/', strtolower( trim( $link->getAttribute( 'rel' ) ) ) );
		$rel_tokens = is_array( $rel_tokens ) ? array_filter( $rel_tokens ) : array();
		if ( ! in_array( 'alternate', $rel_tokens, true ) ) {
			return false;
		}

		$content_type = strtolower( trim( $link->getAttribute( 'type' ) ) );
		if ( ! in_array(
			$content_type,
			array( 'application/rss+xml', 'application/atom+xml', 'application/rdf+xml' ),
			true
		) ) {
			return false;
		}

		$url = Util::relative_to_absolute_url( $link->getAttribute( 'href' ), $this->static_page->url );

		return is_string( $url ) && '' !== $url && Util::is_local_url( $url );
	}

	/**
	 * Remove WordPress REST discovery links when REST routes are not exported.
	 *
	 * @param DOMXPath $xpath XPath instance for the current document.
	 *
	 * @return void
	 */
	private function remove_unexported_rest_discovery_links( $xpath ) {
		if ( $this->options->get( 'add_rest_api' ) ) {
			return;
		}

		$links = $xpath->query( '//link[@rel]' );
		if ( ! $links ) {
			return;
		}

		$links_to_remove = array();
		foreach ( $links as $link ) {
			if ( $this->is_rest_discovery_link( $link ) ) {
				$links_to_remove[] = $link;
			}
		}

		foreach ( $links_to_remove as $link ) {
			if ( $link->parentNode ) {
				$link->parentNode->removeChild( $link );
			}
		}
	}

	/**
	 * Determine whether a link element advertises a WordPress REST endpoint.
	 *
	 * @param \DOMElement $link Link element.
	 *
	 * @return bool
	 */
	private function is_rest_discovery_link( $link ) {
		$rel_tokens = preg_split( '/\s+/', strtolower( trim( $link->getAttribute( 'rel' ) ) ) );
		$rel_tokens = is_array( $rel_tokens ) ? array_filter( $rel_tokens ) : array();

		if ( in_array( 'https://api.w.org/', $rel_tokens, true ) || in_array( 'https://api.w.org', $rel_tokens, true ) ) {
			return true;
		}

		if ( ! in_array( 'alternate', $rel_tokens, true ) || ! $link->hasAttribute( 'href' ) ) {
			return false;
		}

		$content_type = strtolower( trim( $link->getAttribute( 'type' ) ) );
		if ( ! in_array( $content_type, array( 'application/json', 'application/json+oembed', 'text/xml+oembed' ), true ) ) {
			return false;
		}

		return $this->is_wordpress_rest_url( $link->getAttribute( 'href' ) );
	}

	/**
	 * Determine whether a URL resolves to a local WordPress REST route.
	 *
	 * @param string $href Link URL.
	 *
	 * @return bool
	 */
	private function is_wordpress_rest_url( $href ) {
		$url = Util::relative_to_absolute_url( html_entity_decode( (string) $href, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $this->static_page->url );
		if ( ! is_string( $url ) || '' === $url || ! Util::is_local_url( $url ) ) {
			return false;
		}

		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url );
		if ( ! is_array( $parts ) ) {
			return false;
		}

		$path = isset( $parts['path'] ) ? (string) $parts['path'] : '';
		if ( 1 === preg_match( '#(?:^|/)wp-json(?:/|$)#i', $path ) ) {
			return true;
		}

		if ( empty( $parts['query'] ) ) {
			return false;
		}

		$query_args = array();
		parse_str( html_entity_decode( (string) $parts['query'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $query_args );

		return array_key_exists( 'rest_route', $query_args );
	}

	/**
	 * Determine if a link element is a local resource hint that should not be
	 * emitted in the static export.
	 *
	 * @param string $rel  Link rel attribute.
	 * @param string $href Link href attribute.
	 *
	 * @return bool
	 */
	private function is_local_resource_hint( $rel, $href ) {
		$rel_tokens = preg_split( '/\s+/', strtolower( trim( (string) $rel ) ) );
		$rel_tokens = is_array( $rel_tokens ) ? array_filter( $rel_tokens ) : array();

		if ( ! array_intersect( $rel_tokens, array( 'preconnect', 'dns-prefetch' ) ) ) {
			return false;
		}

		$href = trim( (string) $href );
		if ( '' === $href ) {
			return false;
		}

		$url = Util::relative_to_absolute_url( $href, $this->static_page->url );
		if ( ! is_string( $url ) || '' === $url ) {
			return false;
		}

		if ( 0 === strpos( $url, '//' ) ) {
			$url = Util::origin_scheme() . ':' . $url;
		}

		if ( function_exists( 'wp_parse_url' ) ) {
			$url_parts = wp_parse_url( $url );
		} else {
			$url_parts = parse_url( $url );
		}

		if ( ! is_array( $url_parts ) || empty( $url_parts['host'] ) ) {
			return false;
		}

		return Util::is_local_url( $url );
	}

	/**
	 * Determine if a resource hint points at a current WordPress host.
	 *
	 * The hint may be only scheme + host, so it cannot be detected as a local
	 * asset URL by the normal path-based checks.
	 *
	 * @param string $rel  Link rel attribute.
	 * @param string $href Link href attribute.
	 *
	 * @return bool
	 */
	private function is_current_wordpress_resource_hint( $rel, $href ) {
		$rel_tokens = preg_split( '/\s+/', strtolower( trim( (string) $rel ) ) );
		$rel_tokens = is_array( $rel_tokens ) ? array_filter( $rel_tokens ) : array();

		if ( ! array_intersect( $rel_tokens, array( 'preconnect', 'dns-prefetch' ) ) ) {
			return false;
		}

		$href = trim( (string) $href );
		if ( '' === $href ) {
			return false;
		}

		$url = Util::relative_to_absolute_url( $href, $this->static_page->url );
		if ( ! is_string( $url ) || '' === $url ) {
			return false;
		}

		if ( 0 === strpos( $url, '//' ) ) {
			$url = Util::origin_scheme() . ':' . $url;
		}

		$url_parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url );
		$host      = is_array( $url_parts ) && ! empty( $url_parts['host'] ) ? strtolower( (string) $url_parts['host'] ) : '';

		$is_current_wordpress_host = Util::is_current_wordpress_host( $host );

		return (bool) apply_filters(
			'ss_remove_current_wordpress_resource_hint',
			$is_current_wordpress_host,
			$url,
			$rel,
			$this->static_page,
			$this
		);
	}

	/**
	 * Loop through elements of interest in the DOM to pull out URLs
	 *
	 * There are specific html tags and -- more precisely -- attributes that
	 * we're looking for. We loop through tags with attributes we care about,
	 * which the attributes for URLs, extract and update any URLs we find, and
	 * then return the updated HTML.
	 * @return string The HTML with all URLs made absolute
	 */
	private function extract_and_replace_urls_in_html() {
		$html_string = $this->get_body();
		$match_tags  = apply_filters( 'ss_match_tags', self::$match_tags );

		// Preserve JSON attributes before processing
		$html_string = $this->preserve_attributes( $html_string );

		// Extract and preserve <xmp> tags to prevent DOMDocument from corrupting their content
		$html_string = $this->preserve_xmp_tags( $html_string );

		// Preserve SVG data URIs in style attributes before DOMDocument mangles them
		$html_string = $this->preserve_svg_data_uris( $html_string );

		// Extract and preserve non-conditional HTML comments to avoid altering their content (e.g., commented-out scripts)
		$html_comments                 = [];
		$comment_placeholder           = '<!-- COMMENT_PLACEHOLDER_%d -->';
		$non_conditional_comment_regex = '/<!--(?!\s*\[if).*?-->/s';
		$_result = preg_replace_callback( $non_conditional_comment_regex, function ( $matches ) use ( &$html_comments, &$comment_placeholder ) {
			$index           = count( $html_comments );
			$html_comments[] = $matches[0];

			return sprintf( $comment_placeholder, $index );
		}, $html_string );
		if ( null !== $_result ) {
			$html_string = $_result;
		}

		// Next, extract and save all script tags using regex to ensure they're preserved
		$this->script_tags  = []; // Reset the array for each call
		$script_placeholder = '<!-- SCRIPT_PLACEHOLDER_%d -->';
		$script_regex       = '/<script\b[^>]*>.*?<\/script>/is';

		// Extract and preserve conditional comments
		$conditional_comments    = [];
		$conditional_placeholder = '<!-- CONDITIONAL_COMMENT_PLACEHOLDER_%d -->';
		// Match conditional comments with a simpler, more direct approach
		// First pattern: match complete conditional comments (with closing tags)
		$complete_conditional_regex = '/<!--\[if[^\]]*\]>.*?<!\[endif\]-->/s';
		// Second pattern: match incomplete conditional comments (without closing tags)
		$incomplete_conditional_regex = '/<!--\[if[^\]]*\]>((?!<!--\[if).)*?(?=<!--|$)/s';

		// Use regex method to ensure script tags are preserved
		// Extract script tags, process them for URL replacement, and replace them with placeholders
		$_result = preg_replace_callback( $script_regex, function ( $matches ) use ( &$script_placeholder ) {
			$index      = count( $this->script_tags );
			$script_tag = $matches[0]; // The entire script tag

			// Process script tag for URL replacement
			// Replace URLs in src attribute
			$script_tag = preg_replace_callback( '/<script\b([^>]*)src=(["\'])([^"\']+)(["\'])([^>]*)>/i', function ( $src_matches ) {
				$before_src  = $src_matches[1];
				$quote_start = $src_matches[2];
				$src_url     = $src_matches[3];
				$quote_end   = $src_matches[4];
				$after_src   = $src_matches[5];

				// Process the URL
				$updated_url = $this->add_to_extracted_urls( $src_url );

				return "<script{$before_src}src={$quote_start}{$updated_url}{$quote_end}{$after_src}>";
			}, $script_tag );

			// Replace URLs in script content
			$script_tag = preg_replace_callback( '/<script\b[^>]*>(.*?)<\/script>/is', function ( $content_matches ) {
				$script_content = $content_matches[1];
				if ( ! empty( $script_content ) ) {
					// Process the script content
					$updated_content = $this->extract_and_replace_urls_in_script( $script_content );

					return str_replace( $script_content, $updated_content, $content_matches[0] );
				}

				return $content_matches[0];
			}, $script_tag );

			// Save the processed script tag
			$this->script_tags[] = $script_tag;

			return sprintf( $script_placeholder, $index );
		}, $html_string );
		if ( null !== $_result ) {
			$html_string = $_result;
		}

		// First, extract and preserve complete conditional comments
		$_result = preg_replace_callback( $complete_conditional_regex, function ( $matches ) use ( &$conditional_placeholder, &$conditional_comments ) {
			$index               = count( $conditional_comments );
			$conditional_comment = $matches[0]; // The complete conditional comment

			// Process URLs in the conditional comment if needed
			$conditional_comment = preg_replace_callback( '/<script\b([^>]*)src=(["\'])([^"\']+)(["\'])([^>]*)>/i', function ( $src_matches ) {
				$before_src  = $src_matches[1];
				$quote_start = $src_matches[2];
				$src_url     = $src_matches[3];
				$quote_end   = $src_matches[4];
				$after_src   = $src_matches[5];

				// Process the URL
				$updated_url = $this->add_to_extracted_urls( $src_url );

				return "<script{$before_src}src={$quote_start}{$updated_url}{$quote_end}{$after_src}>";
			}, $conditional_comment );

			// Save the processed conditional comment
			$conditional_comments[] = $conditional_comment;

			return sprintf( $conditional_placeholder, $index );
		}, $html_string );
		if ( null !== $_result ) {
			$html_string = $_result;
		}

		// Then, extract and fix incomplete conditional comments
		$_result = preg_replace_callback( $incomplete_conditional_regex, function ( $matches ) use ( &$conditional_placeholder, &$conditional_comments ) {
			$index               = count( $conditional_comments );
			$conditional_comment = $matches[0]; // The incomplete conditional comment

			// Check if this is actually an incomplete conditional comment
			if ( strpos( $conditional_comment, '<!--[if' ) === 0 && strpos( $conditional_comment, '<![endif]-->' ) === false ) {
				// Process URLs in the conditional comment if needed
				$conditional_comment = preg_replace_callback( '/<script\b([^>]*)src=(["\'])([^"\']+)(["\'])([^>]*)>/i', function ( $src_matches ) {
					$before_src  = $src_matches[1];
					$quote_start = $src_matches[2];
					$src_url     = $src_matches[3];
					$quote_end   = $src_matches[4];
					$after_src   = $src_matches[5];

					// Process the URL
					$updated_url = $this->add_to_extracted_urls( $src_url );

					return "<script{$before_src}src={$quote_start}{$updated_url}{$quote_end}{$after_src}>";
				}, $conditional_comment );

				// Add the missing closing tag
				$conditional_comment .= '<![endif]-->';

				// Save the processed and fixed conditional comment
				$conditional_comments[] = $conditional_comment;

				return sprintf( $conditional_placeholder, $index );
			}

			// If it's not actually an incomplete conditional comment, return it unchanged
			return $conditional_comment;
		}, $html_string );
		if ( null !== $_result ) {
			$html_string = $_result;
		}

		// If there's no HTML to process, return early to avoid DOM warnings/errors
		if ( ! is_string( $html_string ) || trim( $html_string ) === '' ) {
			return $html_string;
		}

		// Repair unclosed elements inside sectioning tags before DOMDocument parsing.
		// Browsers (HTML5 parser) implicitly close open child elements (e.g. <div>) when
		// encountering a parent's closing tag (e.g. </section>), but DOMDocument (libxml2
		// HTML4 parser) does not — it keeps the child open and reparents subsequent
		// sibling elements inside it, breaking the intended page structure.
		$html_string = $this->repair_html_structure( $html_string );

		// Use PHP's native DOMDocument
		$dom = new DOMDocument();

		// Suppress errors from malformed HTML
		libxml_use_internal_errors( true );

		// Determine site charset (fallback to UTF-8)
		$charset = \get_bloginfo( 'charset' );
		if ( empty( $charset ) ) {
			$charset = 'UTF-8';
		}

		// Prepare HTML for DOM via helper (prefers mb_encode_numericentity; legacy fallback for PHP < 8.2)
		$prepared     = Html_Encoding_Helper::prepare_html_for_dom( $html_string, $charset, $this );
		$html_for_dom = is_array( $prepared ) && isset( $prepared['html'] ) ? $prepared['html'] : $html_string;
		$dom_encoding = is_array( $prepared ) && isset( $prepared['encoding'] ) ? $prepared['encoding'] : $charset;

		// Load the HTML, preserving whitespace and silencing libxml warnings
		$dom->preserveWhiteSpace = true;
		$dom->formatOutput       = false;

		// Hint DOMDocument about the expected encoding
		$dom->encoding = $dom_encoding;
		$dom->loadHTML( $html_for_dom, LIBXML_NOWARNING | LIBXML_NOERROR );

		// Clear any errors
		libxml_clear_errors();

		// Ensure body classes are preserved (fix for YoastSEO/Astra schema attributes)
		$body_elements = $dom->getElementsByTagName( 'body' );

		if ( $body_elements->length > 0 ) {
			$body  = $body_elements->item( 0 );
			$regex = '/<body\b[^>]*?\sclass\s*=\s*(["\'])(.*?)\1[^>]*>/is';

			if ( preg_match( $regex, $html_string, $matches ) ) {
				$class_string = $matches[2];
				$body->setAttribute( 'class', $class_string );
			}
		}

		// Create a DOMXPath object to query the DOM
		$xpath = new DOMXPath( $dom );

		// return the original html string if dom is blank or couldn't be parsed
		if ( ! $dom->documentElement ) {
			return $this->restore_html_placeholders( $html_string, $conditional_comments, $html_comments );
		} else {
			$this->remove_unexported_rest_discovery_links( $xpath );

			// handle tags with attributes
			foreach ( $match_tags as $tag_name => $attributes ) {
				$elements = $xpath->query( '//' . $tag_name );

				if ( $elements ) {
					foreach ( $elements as $element ) {
						$this->extract_urls_and_update_tag( $element, $tag_name, $attributes );
					}
				}
			}

			// Replace origin URLs in data-* attributes across all elements.
			// Some plugins use custom data attributes (e.g. data-pmdelayedstyle, data-lazy-src)
			// that contain URLs pointing to the origin. These are not covered by $match_tags
			// and would otherwise leak the WordPress origin URL in the static export.
			$this->replace_origin_urls_in_data_attributes( $xpath );

			// handle 'style' tag differently, since we need to parse the content.
			$parse_inline_style = apply_filters( 'ss_parse_inline_style', true );

			if ( $parse_inline_style ) {
				$style_tags = $xpath->query( '//style' );

				if ( $style_tags ) {
					foreach ( $style_tags as $tag ) {
						// Check if valid content exists.
						try {
							$content          = $tag->textContent;
							$updated_css      = $this->extract_and_replace_urls_in_css( $content );
							$tag->textContent = $updated_css;
						} catch ( Exception $e ) {
							// If not skip the result.
							continue;
						}
					}
				}
			}

			do_action(
				'ss_after_extract_and_replace_urls_in_html',
				$dom,
				$this
			);

			// Further manipulate Dom?
			$dom = apply_filters( 'ss_dom_before_save', $dom, $this->static_page->url );

			// A filter may serialize the DOM. Run the serialized string through the same
			// finalization path as DOMDocument::saveHTML() so raw-text content such as CSS
			// does not retain numeric or named entities introduced during DOM processing.
			if ( is_string( $dom ) ) {
				return $this->finalize_html_after_dom( $dom, $conditional_comments, $html_comments, $charset );
			}

			// Ensure a proper <meta charset> is present as the first child of <head>
			try {
				$charset = is_string( $charset ) && $charset !== '' ? $charset : \get_bloginfo( 'charset' );
				if ( empty( $charset ) ) {
					$charset = 'UTF-8';
				}
				$head_nodes = $dom->getElementsByTagName( 'head' );
				$head       = $head_nodes && $head_nodes->length > 0 ? $head_nodes->item( 0 ) : null;
				if ( ! $head ) {
					// Create <head> if missing
					$head         = $dom->createElement( 'head' );
					$html_el_list = $dom->getElementsByTagName( 'html' );
					$html_el      = $html_el_list && $html_el_list->length > 0 ? $html_el_list->item( 0 ) : null;
					if ( $html_el ) {
						if ( $html_el->firstChild ) {
							$html_el->insertBefore( $head, $html_el->firstChild );
						} else {
							$html_el->appendChild( $head );
						}
					}
				}
				if ( $head ) {
					// Find existing <meta charset>
					$existing_meta = null;
					foreach ( $head->getElementsByTagName( 'meta' ) as $m ) {
						if ( $m->hasAttribute( 'charset' ) ) {
							$existing_meta = $m;
							break;
						}
					}
					if ( $existing_meta ) {
						$existing_meta->setAttribute( 'charset', $charset );
						// Move to top of <head>
						if ( $head->firstChild && $head->firstChild !== $existing_meta ) {
							$head->insertBefore( $existing_meta, $head->firstChild );
						}
					} else {
						$meta = $dom->createElement( 'meta' );
						$meta->setAttribute( 'charset', $charset );
						if ( $head->firstChild ) {
							$head->insertBefore( $meta, $head->firstChild );
						} else {
							$head->appendChild( $meta );
						}
					}
				}
			} catch ( \Throwable $e ) {
				// If anything goes wrong here, continue without blocking the export
			}

			// Save the HTML document
			$html = $dom->saveHTML();

			return $this->finalize_html_after_dom( $html, $conditional_comments, $html_comments, $charset );
		}
	}

	/**
	 * Finalize HTML after DOM processing, including when a filter serialized the DOM early.
	 *
	 * @param string $html                 Serialized HTML.
	 * @param array  $conditional_comments Preserved conditional comments.
	 * @param array  $html_comments        Preserved non-conditional comments.
	 * @param string $charset              Site charset.
	 *
	 * @return string
	 */
	private function finalize_html_after_dom( $html, $conditional_comments, $html_comments, $charset ) {

		// Remove closing tags for HTML5 void elements that DOMDocument incorrectly adds.
		// PHP's DOMDocument does not recognize newer HTML5 void elements like <source>,
		// so saveHTML() may output e.g. </source>, causing W3C validation errors.
		$html5_void_elements = array( 'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr' );
		$html = preg_replace( '#</(' . implode( '|', $html5_void_elements ) . ')>#i', '', $html );

		$html = $this->restore_html_placeholders( $html, $conditional_comments, $html_comments );

		// Decode HTML entities across the final HTML using the site's charset so non-Latin text (e.g., Japanese/Arabic)
		// is preserved as real characters instead of numeric entities. To avoid breaking complex attribute values
		// (e.g., Elementor's data-settings JSON that may contain encoded SVG like &lt;svg&gt;), we protect attributes
		// by replacing key entities with placeholders before decoding, then restore them afterwards.
		$charset = is_string( $charset ) && '' !== $charset ? $charset : \get_bloginfo( 'charset' );

		if ( empty( $charset ) ) {
			$charset = 'UTF-8';
		}
		$should_decode_final = apply_filters( 'simply_static_decode_final_html', true, $this );

		if ( $should_decode_final ) {
			// Protect attribute content that must remain entity-encoded during the global decode
			$html = $this->preserve_attributes( $html );
			$html = html_entity_decode( $html, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, $charset );
			// Restore the protected attribute content back to entities to keep markup valid
			$html = $this->restore_attributes( $html );
		}

		$html = apply_filters( 'ss_html_after_restored_attributes', $html, $this );

		// Use regex to double-check <style> attributes for things like @font-face URLs.
		$origin_host = Util::origin_host();

		if ( strpos( $html, $origin_host ) !== false ) {
			$_result = preg_replace_callback(
				'/<style\b[^>]*>(.*?)<\/style>/is',
				function ( $style_match ) use ( $origin_host ) {
					if ( strpos( $style_match[1], $origin_host ) === false ) {
						return $style_match[0];
					}
					$updated_css = $this->extract_and_replace_urls_in_css( $style_match[1] );

					return str_replace( $style_match[1], $updated_css, $style_match[0] );
				},
				$html
			);
			if ( null !== $_result ) {
				$html = $_result;
			}
		}

		return $html;
	}

	/**
	 * Restore content protected while an HTML document is processed.
	 *
	 * @param string $html                 Processed HTML.
	 * @param array  $conditional_comments Preserved conditional comments.
	 * @param array  $html_comments        Preserved non-conditional comments.
	 *
	 * @return string
	 */
	private function restore_html_placeholders( $html, $conditional_comments, $html_comments ) {
		$_result = preg_replace_callback( '/<!-- SCRIPT_PLACEHOLDER_(\d+) -->/', function ( $matches ) {
			$index = (int) $matches[1];

			return isset( $this->script_tags[ $index ] ) ? $this->script_tags[ $index ] : '';
		}, $html );
		if ( null !== $_result ) {
			$html = $_result;
		}

		$html = $this->restore_xmp_tags( $html );
		$html = $this->restore_svg_data_uris( $html );

		$_result = preg_replace_callback( '/<!-- CONDITIONAL_COMMENT_PLACEHOLDER_(\d+) -->/', function ( $matches ) use ( $conditional_comments ) {
			$index = (int) $matches[1];

			return isset( $conditional_comments[ $index ] ) ? $conditional_comments[ $index ] : '';
		}, $html );
		if ( null !== $_result ) {
			$html = $_result;
		}

		$_result = preg_replace_callback( '/<!-- COMMENT_PLACEHOLDER_(\d+) -->/', function ( $matches ) use ( $html_comments ) {
			$index = (int) $matches[1];

			return isset( $html_comments[ $index ] ) ? $html_comments[ $index ] : '';
		}, $html );
		if ( null !== $_result ) {
			$html = $_result;
		}

		return $this->restore_attributes( $html );
	}

	/**
	 * Extract URLs from the srcset attribute
	 *
	 * @param string $srcset Value of the srcset attribute
	 *
	 * @return array  Array of extracted URLs
	 */
	private function extract_urls_from_srcset( $srcset ) {
		$extracted_urls = array();

		// Split srcset entries on commas, but only when:
		//   (a) the comma is followed (with optional whitespace) by a URL start: https://, //, or /path
		//   (b) OR the comma is followed by at least one whitespace (catches bare relative URLs)
		// This preserves commas that are INSIDE Cloudinary transformation params like
		// f_auto,q_auto or w_300,h_195,c_scale, which never start with a URL scheme or slash.
		foreach ( preg_split( '/,(?:\s*(?=https?:\/\/|\/\/|\/[^\/])|\s+)/', $srcset ) as $url_and_descriptor ) {
			// remove the (optional) descriptor
			// https://developer.mozilla.org/en-US/docs/Web/HTML/Element/img#attr-srcset
			$url_without_descriptor = trim( preg_replace( '/[\d\.]+[xw]\s*$/', '', $url_and_descriptor ) );
			// Check if the URL consists of only numbers - this fixes issue where SS detects srcset descriptor such as 100 150w as a URL which
			// is then replaced with relative URL for current post, this creates 5-10 additional "URLs" to be exported per article
			if ( preg_match( '/^\d+$/', trim( $url_without_descriptor ) ) ) {
				// If it does, skip it
				continue;
			}

			$extracted_urls[] = $url_without_descriptor;
		}

		return $extracted_urls;
	}

	/**
	 * Process a data: URI containing CSS content
	 *
	 * Decodes the CSS content from the data URI, processes URLs within it,
	 * and re-encodes it back to a data URI format.
	 *
	 * @param string $data_uri The data: URI containing CSS
	 *
	 * @return string The processed data: URI with URLs replaced
	 */
	private function process_data_uri_css( $data_uri ) {
		// Parse the data URI format: data:[<mediatype>][;base64],<data>
		// Example: data:text/css;charset=UTF-8,<css content>
		// Or URL-encoded: data://text/css%3Bcharset%3DUTF-8,%0D%0A<encoded css>

		// First, try to match the data URI pattern
		if ( ! preg_match( '/^data:([^,]*),(.*)$/is', $data_uri, $matches ) ) {
			// Try URL-encoded format (data://)
			if ( preg_match( '/^data:\/\/([^,]*),(.*)$/is', $data_uri, $matches ) ) {
				// URL-encoded format detected
				$media_type  = urldecode( $matches[1] );
				$css_content = urldecode( $matches[2] );

				// Process URLs in the CSS content
				$processed_css = $this->force_replace( $css_content );

				// Re-encode and return
				return 'data://' . urlencode( $media_type ) . ',' . urlencode( $processed_css );
			}

			return $data_uri; // Return unchanged if pattern doesn't match
		}

		$media_type  = $matches[1];
		$css_content = $matches[2];
		$is_base64   = false;

		// Check if content is base64 encoded
		if ( stripos( $media_type, ';base64' ) !== false ) {
			$is_base64   = true;
			$media_type  = str_ireplace( ';base64', '', $media_type );
			$css_content = base64_decode( $css_content );
		} else {
			// URL-decode the content
			$css_content = urldecode( $css_content );
		}

		// Process URLs in the CSS content using force_replace to handle origin URLs
		$processed_css = $this->force_replace( $css_content );

		// Re-encode the CSS content
		if ( $is_base64 ) {
			$encoded_css = base64_encode( $processed_css );

			return 'data:' . $media_type . ';base64,' . $encoded_css;
		} else {
			// URL-encode the content, preserving the original format
			$encoded_css = rawurlencode( $processed_css );

			return 'data:' . $media_type . ',' . $encoded_css;
		}
	}

	/**
	 * Use regex to extract URLs on CSS pages
	 *
	 * URLs in CSS follow three basic patterns:
	 * - @import "common.css" screen, projection;
	 * - @import url("fineprint.css") print;
	 * - background-image: url(image.png);
	 *
	 * URLs are either contained within url(), part of an @import statement,
	 * or both.
	 *
	 * @param string $text The CSS to extract URLs from
	 *
	 * @return string The CSS with all URLs converted
	 */
	private function extract_and_replace_urls_in_css( $text ) {
		$charset        = \get_bloginfo( 'charset' ) ?: 'UTF-8';
		$escaped_origin = preg_quote( Util::origin_host(), '/' );
		$fix_entities   = apply_filters( 'simply_static_fix_css_content_entities', true, $this->static_page, $this );

		// Keep comments verbatim, including example declarations in core's cropper.css.
		// Quoted strings, escapes and unquoted URL tokens can contain literal /* characters.
		$parts = array( $text );
		if ( false !== strpos( $text, '/*' ) ) {
			$comments = <<<'REGEX'
~(?: "(?:[^"\\]*+(?:\\.[^"\\]*+)*+)" | '(?:[^'\\]*+(?:\\.[^'\\]*+)*+)' | \\.
   | \burl\(\s*(?:[^"'()\s\\]++|\\.)*+\s*\) ) (*SKIP)(*F) | (/\*.*?(?:\*/|\z))~isx
REGEX;
			$parts = preg_split( $comments, $text, -1, PREG_SPLIT_DELIM_CAPTURE );
			if ( false === $parts ) {
				return $text;
			}
		}
		for ( $i = 0; $i < count( $parts ); $i += 2 ) {
			if ( '' !== $parts[ $i ] ) {
				$parts[ $i ] = $this->replace_active_css_urls( $parts[ $i ], $charset, $escaped_origin, $fix_entities );
			}
		}
		return implode( '', $parts );
	}

	private function replace_active_css_urls( $text, $charset, $escaped_origin, $fix_entities ) {
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, $charset );

		// Pass 1: Handle url(...) constructs with quoted or unquoted values, including relative URLs.
		// Pattern breakdown:
		// - url( optional whitespace
		// - prefer a complete quoted value, allowing escaped quotes and parentheses
		// - otherwise capture an unquoted value up to its closing parenthesis
		// - normalize quote placeholders inside
		//   the callback. This prevents preserved entities like APOS_PLACEHOLDER
		//   from being appended to extracted Gutenberg background-image URLs. Matching
		//   the complete quoted value also prevents functions inside SVG data URIs
		//   (for example rgb(...)) from being mistaken for the end of url(...). The
		//   quote-specific branches consume ordinary characters in chunks so large
		//   inline SVGs do not exhaust PCRE's backtracking or JIT stack limits.
		$_result = preg_replace_callback(
			'~url\(\s*(?:(?<double_quote>")(?<double>[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+)"|(?<single_quote>\')(?<single>[^\'\\\\]*+(?:\\\\.[^\'\\\\]*+)*+)\'|(?<unquoted>[^)\\\\]*+(?:\\\\.[^)\\\\]*+)*+))\s*\)~is',
			function ( $m ) use ( $charset ) {
				if ( isset( $m['double_quote'] ) && $m['double_quote'] === '"' ) {
					$quote = '"';
					$raw   = isset( $m['double'] ) ? $m['double'] : '';
				} else if ( isset( $m['single_quote'] ) && $m['single_quote'] === "'" ) {
					$quote = "'";
					$raw   = isset( $m['single'] ) ? $m['single'] : '';
				} else {
					$quote = '';
					$raw   = isset( $m['unquoted'] ) ? $m['unquoted'] : '';
				}

				$raw   = trim( $raw );
				$val   = $raw;

				if ( $quote === '' && $raw !== '' ) {
					$first_char = $raw[0];
					$last_char  = substr( $raw, -1 );

					if ( ( $first_char === '"' || $first_char === "'" ) && $last_char === $first_char ) {
						$quote = $first_char;
						$val   = substr( $raw, 1, -1 );
					} else if ( 0 === strpos( $raw, 'APOS_PLACEHOLDER' ) && substr( $raw, -16 ) === 'APOS_PLACEHOLDER' ) {
						$quote = "'";
						$val   = substr( $raw, 16, -16 );
					} else if ( 0 === strpos( $raw, 'QUOTE_PLACEHOLDER' ) && substr( $raw, -17 ) === 'QUOTE_PLACEHOLDER' ) {
						$quote = '"';
						$val   = substr( $raw, 17, -17 );
					}
				}

				$val = html_entity_decode( $this->restore_attributes( trim( $val ) ), ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, $charset );

				// Skip data URIs or empty
				if ( $val === '' || stripos( $val, 'data:' ) === 0 ) {
					return $m[0];
				}

				$updated = $this->add_to_extracted_urls( $val );
				if ( empty( $updated ) ) {
					return $m[0];
				}

				// Reconstruct preserving original quote style if present
				if ( $quote === '"' || $quote === "'" ) {
					return 'url(' . $quote . $updated . $quote . ')';
				}

				return 'url(' . $updated . ')';
			},
			$text
		);
		if ( null !== $_result ) {
			$text = $_result;
		}

		// Pass 2: Fallback - replace any remaining bare local absolute or protocol-relative URLs by converting them.
		$_result = preg_replace_callback(
			'/((?:https?:)?\/\/' . $escaped_origin . ')[^"\')\s;,]+/i',
			function ( $m ) {
				$matched_url = $m[0];
				$updated     = $this->add_to_extracted_urls( $matched_url );

				return $updated ?: $matched_url;
			},
			$text
		);
		if ( null !== $_result ) {
			$text = $_result;
		}

		// Pass 3: Fix HTML numeric entities used inside CSS content strings (e.g., content: "&#61710;" from Elementor/EAEL)
		// Browsers do not decode HTML entities inside CSS. Convert these to proper CSS escapes like \f10e.
		if ( $fix_entities ) {
			$text = $this->convert_css_content_entities_to_escapes( $text );
		}

		return $text;
	}

	/**
	 * Convert HTML numeric entities within CSS content property string literals
	 * into CSS escape sequences so icon fonts (e.g., Font Awesome) render correctly.
	 *
	 * Examples:
	 *   content: "&#61710;"  => content: "\f10e"
	 *   content: '\xF10E'    => unchanged
	 *   content: "\f10e"    => unchanged
	 *
	 * Supports both decimal (&#61710;) and hexadecimal (&#xF10E; / &#Xf10e;).
	 */
	private function convert_css_content_entities_to_escapes( string $css ): string {
		// Only process quoted values of the content property to avoid false positives
		return preg_replace_callback(
			'/(content\s*:\s*)(["\'])((?:\\\\.|(?!\2).)*?)(\2)/is',
			function ( $m ) {
				$prefix = $m[1];
				$quote  = $m[2];
				$value  = $m[3];

				// If value already contains a CSS escape (e.g., \f10e), leave those intact
				// Convert hex entities first: &#xHHHH; or &#Xhhhh;
				$value = preg_replace_callback(
					'/&#x([0-9a-fA-F]+);/i',
					function ( $hm ) {
						$hex = strtolower( $hm[1] );

						// Ensure it is prefixed with a single backslash as a CSS escape
						return '\\' . $hex;
					},
					$value
				);

				// Convert decimal entities: &#DDDDD;
				$value = preg_replace_callback(
					'/&#([0-9]+);/',
					function ( $dm ) {
						$dec = (int) $dm[1];
						if ( $dec <= 0 ) {
							return $dm[0];
						}
						$hex = dechex( $dec );

						return '\\' . strtolower( $hex );
					},
					$value
				);

				return $prefix . $quote . $value . $quote;
			},
			$css
		);
	}

	private function extract_and_replace_urls_in_script( $text ) {
		$charset = \get_bloginfo( 'charset' );
		if ( empty( $charset ) ) {
			$charset = 'UTF-8';
		}
		if ( $this->is_valid_json( $text ) ) {
			$decoded_text = html_entity_decode( $text, ENT_NOQUOTES | ENT_HTML5 | ENT_SUBSTITUTE, $charset );
		} else {
			$decoded_text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, $charset );
		}

		$decoded_text = apply_filters( 'simply_static_decoded_urls_in_script', $decoded_text, $this->static_page, $this );

		// Check if this is an importmap script
		$is_importmap = $this->is_valid_json( $decoded_text ) && strpos( $decoded_text, '"imports"' ) !== false;

		// Get the appropriate replacement URL based on destination URL type
		switch ( $this->options->get( 'destination_url_type' ) ) {
			case 'absolute':
			case 'relative':
				$convert_to = $this->options->get_destination_url();
				break;
			default:
				// Offline mode
				$convert_to = '/';

				// For importmap scripts in offline mode, we need to add './' prefix
				if ( $is_importmap ) {
					$convert_to = './' . $convert_to;
				}
		}

		$destination_path_guard         = $this->get_script_destination_path_guard();
		$escaped_destination_path_guard = $this->get_script_destination_path_guard( true );

		// Replace URLs in the script content
		// First, replace protocol-relative URLs (//example.com)
		$text = preg_replace( '/(["\'(])\/\/' . Util::origin_host_pattern() . $destination_path_guard . '/i', '$1' . $convert_to, $decoded_text );

		// Then replace absolute URLs (http://example.com or https://example.com)
		$text = preg_replace( '/(["\'(])(https?:)?\/\/' . Util::origin_host_pattern() . $destination_path_guard . '/i', '$1' . $convert_to, $text );

		// Also replace JSON-encoded URLs
		$text = preg_replace( '/' . Util::json_escaped_origin_url_pattern() . $escaped_destination_path_guard . '/i', addcslashes( untrailingslashit( $convert_to ), '/' ), $text );

		// Replace a bare origin hostname when it is stored as a complete string value.
		// Google Site Kit uses this form for its linker domains configuration.
		$text = $this->replace_bare_origin_host_in_script( $text );

		// Replace URLs in sourceURL and sourceMappingURL comments (used for debugging)
		// Handles both //# and //@ formats (the latter is deprecated but still used)
		$text = preg_replace( '/(\/\/[#@]\s*(?:sourceURL|sourceMappingURL)\s*=\s*)(https?:)?\/\/' . Util::origin_host_pattern() . $destination_path_guard . '/i', '$1' . $convert_to, $text );

		$text = $this->extract_and_replace_script_asset_urls( $text );
		$text = $this->replace_runtime_local_paths_in_script( $text );

		return $text;
	}

	/**
	 * Replace a quoted, hostname-only origin value in inline JavaScript.
	 *
	 * Full URLs are handled above, but some scripts store the current host without
	 * a protocol. Only exact quoted values are replaced so text containing the
	 * hostname, email addresses, and similarly prefixed domains remain unchanged.
	 *
	 * @param string $text JavaScript or JSON content.
	 *
	 * @return string
	 */
	private function replace_bare_origin_host_in_script( $text ) {
		if ( 'absolute' !== $this->options->get( 'destination_url_type' ) ) {
			return $text;
		}

		$origin_parts      = function_exists( 'wp_parse_url' ) ? wp_parse_url( Util::origin_url() ) : parse_url( Util::origin_url() );
		$destination_parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $this->options->get_destination_url() ) : parse_url( $this->options->get_destination_url() );

		if ( ! is_array( $origin_parts ) || ! is_array( $destination_parts ) || empty( $origin_parts['host'] ) || empty( $destination_parts['host'] ) ) {
			return $text;
		}

		$origin_host      = (string) $origin_parts['host'];
		$destination_host = (string) $destination_parts['host'];

		if ( 0 === strcasecmp( $origin_host, $destination_host ) ) {
			return $text;
		}

		$pattern = '/(["\'])' . preg_quote( $origin_host, '/' ) . '\\1/i';

		$replaced = preg_replace_callback(
			$pattern,
			function ( $matches ) use ( $destination_host ) {
				return $matches[1] . $destination_host . $matches[1];
			},
			$text
		);

		return is_string( $replaced ) ? $replaced : $text;
	}

	/**
	 * Prevent an already-mounted destination URL from being rewritten twice.
	 *
	 * @param bool $escaped Whether the guard is for a JSON-escaped URL.
	 *
	 * @return string Regex lookahead fragment.
	 */
	private function get_script_destination_path_guard( $escaped = false ) {
		if ( 'absolute' !== $this->options->get( 'destination_url_type' ) ) {
			return '';
		}

		$origin_parts      = function_exists( 'wp_parse_url' ) ? wp_parse_url( Util::origin_url() ) : parse_url( Util::origin_url() );
		$destination_parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $this->options->get_destination_url() ) : parse_url( $this->options->get_destination_url() );

		if ( ! is_array( $origin_parts ) || ! is_array( $destination_parts ) || empty( $origin_parts['host'] ) || empty( $destination_parts['host'] ) ) {
			return '';
		}

		if ( 0 !== strcasecmp( $origin_parts['host'], $destination_parts['host'] ) ) {
			return '';
		}

		$origin_port      = isset( $origin_parts['port'] ) ? (int) $origin_parts['port'] : null;
		$destination_port = isset( $destination_parts['port'] ) ? (int) $destination_parts['port'] : null;
		if ( $origin_port !== $destination_port ) {
			return '';
		}

		$origin_path      = isset( $origin_parts['path'] ) ? untrailingslashit( $origin_parts['path'] ) : '';
		$destination_path = isset( $destination_parts['path'] ) ? untrailingslashit( $destination_parts['path'] ) : '';

		if ( '' === $destination_path || '/' === $destination_path || $destination_path === $origin_path ) {
			return '';
		}

		if ( '' !== $origin_path && '/' !== $origin_path && 0 !== strpos( $destination_path . '/', trailingslashit( $origin_path ) ) ) {
			return '';
		}

		$destination_suffix = substr( $destination_path, strlen( $origin_path ) );
		if ( $escaped ) {
			$destination_suffix = addcslashes( $destination_suffix, '/' );
		}
		$path_separator = $escaped ? '\\/' : '/';
		$boundary       = '(?:' . preg_quote( $path_separator, '/' ) . '|[?#]|$)';

		return '(?!' . preg_quote( $destination_suffix, '/' ) . $boundary . ')';
	}

	/**
	 * Extract local asset URLs stored in quoted JavaScript or JSON strings.
	 *
	 * Inline configuration such as WordPress's wp-emoji settings is rewritten
	 * separately from normal HTML attributes. Queue its asset URLs here so the
	 * referenced files are included in the generated site as well.
	 *
	 * @param string $text JavaScript or JSON content.
	 *
	 * @return string
	 */
	private function extract_and_replace_script_asset_urls( $text ) {
		// Handle JSON-escaped URLs such as https:\/\/example.com\/asset.js first.
		$text = preg_replace_callback(
			'~(["\'])((?:https?:)?(?:\\\\/){2}(?:\\\\/|[^"\'<>\s])+?)\1~i',
			function ( $matches ) {
				$url     = str_replace( '\\/', '/', $matches[2] );
				$updated = $this->extract_script_asset_url( $url );

				return $matches[1] . ( $updated === $url ? $matches[2] : addcslashes( $updated, '/' ) ) . $matches[1];
			},
			$text
		);

		// Handle normal absolute and protocol-relative URLs in quoted strings.
		$text = preg_replace_callback(
			'~(["\'])((?:https?:)?//[^"\'<>\\\\\s]+?)\1~i',
			function ( $matches ) {
				return $matches[1] . $this->extract_script_asset_url( $matches[2] ) . $matches[1];
			},
			$text
		);

		return $text;
	}

	/**
	 * Add one local script asset URL to the extraction queue and rewrite it.
	 *
	 * @param string $url URL found inside a script string.
	 *
	 * @return string
	 */
	private function extract_script_asset_url( $url ) {
		$absolute_url = Util::relative_to_absolute_url( $url, $this->static_page->url );

		if ( $absolute_url ) {
			$absolute_url = Util::normalize_url( $absolute_url );
			$absolute_url = $this->normalize_destination_asset_url( $absolute_url );
		}

		if ( ! $absolute_url || ! Util::is_local_asset_url( $absolute_url ) ) {
			return $url;
		}

		$updated_url = $this->add_to_extracted_urls( $url );

		return $updated_url ?: $url;
	}

	/**
	 * Replace root-relative WordPress runtime paths inside JS string literals.
	 *
	 * Some plugins expose asset bases in inline config, for example Elementor's
	 * `elementorFrontendConfig.urls.assets`. Those values may be root-relative
	 * (`/wp-content/...`) or JSON-escaped (`\/wp-content\/...`). Under file://,
	 * root-relative paths resolve against the filesystem root, so convert them
	 * relative to the current exported HTML page. Unlike normal page URLs, these
	 * runtime paths can be asset directories and must not receive /index.html.
	 *
	 * @param string $text Script content.
	 *
	 * @return string
	 */
	private function replace_runtime_local_paths_in_script( $text ) {
		$_result = preg_replace_callback(
			'/(["\'])((?:(?:\\\\\/){1,2}|\/{1,2})(?:wp-admin|wp-content|wp-includes|wp-json)(?:\\\\.|(?!\1).)*)\1/s',
			function ( $matches ) {
				$updated_path = $this->convert_runtime_local_path( $matches[2] );

				return $matches[1] . $updated_path . $matches[1];
			},
			$text
		);

		if ( null !== $_result ) {
			$text = $_result;
		}

		$_result = preg_replace_callback(
			'/(\/\/[#@]\s*(?:sourceURL|sourceMappingURL)\s*=\s*)((?:(?:\\\\\/){1,2}|\/{1,2})(?:wp-admin|wp-content|wp-includes|wp-json)[^\s]+)/i',
			function ( $matches ) {
				return $matches[1] . $this->convert_runtime_local_path( $matches[2] );
			},
			$text
		);

		return null !== $_result ? $_result : $text;
	}

	/**
	 * Convert a root-relative WordPress runtime path for static output.
	 *
	 * @param string $path Root-relative path, optionally JSON-escaped.
	 *
	 * @return string
	 */
	private function convert_runtime_local_path( $path ) {
		if ( ! is_string( $path ) || '' === $path ) {
			return $path;
		}

		$uses_escaped_slashes = strpos( $path, '\\/' ) !== false;
		$normalized_path     = str_replace( '\\/', '/', $path );

		if ( strpos( $normalized_path, '*' ) !== false ) {
			return $path;
		}

		if ( preg_match( '~^//(?:wp-admin|wp-content|wp-includes|wp-json)(?:[/?#]|$)~i', $normalized_path ) ) {
			$normalized_path = '/' . ltrim( $normalized_path, '/' );
		}

		if ( ! preg_match( '~^/(?:wp-admin|wp-content|wp-includes|wp-json)(?:[/?#]|$)~i', $normalized_path ) ) {
			return $path;
		}

		$url = Util::relative_to_absolute_url( $normalized_path, $this->static_page->url );

		if ( $url ) {
			$url = Util::normalize_url( $url );
		}

		if ( ! $url || ! Util::is_local_url( $url ) ) {
			return $path;
		}

		$converted_path = $this->convert_runtime_local_url( $url );

		if ( $uses_escaped_slashes ) {
			return addcslashes( $converted_path, '/' );
		}

		return $converted_path;
	}

	/**
	 * Convert a local runtime URL without adding page index filenames.
	 *
	 * @param string $url Absolute local URL.
	 *
	 * @return string
	 */
	private function convert_runtime_local_url( $url ) {
		if ( $this->options->get( 'destination_url_type' ) == 'absolute' ) {
			return $this->convert_absolute_url( $url );
		} else if ( $this->options->get( 'destination_url_type' ) == 'relative' ) {
			return $this->convert_relative_url( $url );
		}

		$page_path           = Util::get_public_path_from_local_url( $this->static_page->url );
		$sanitized_page_path = Util::sanitize_local_path( $page_path );

		$runtime_path           = Util::get_public_path_from_local_url( $url );
		$sanitized_runtime_path = Util::sanitize_local_path( $runtime_path );

		return Util::create_offline_path( $sanitized_runtime_path, $sanitized_page_path );
	}


	/**
	 * Check whether a given string is a valid JSON representation.
	 *
	 * This is a legacy method, use is_valid_json() instead.
	 *
	 * @param string $argument String to evaluate.
	 * @param bool $ignore_scalars Optional. Whether to ignore scalar values.
	 *                               Defaults to true.
	 *
	 * @return bool Whether the provided string is a valid JSON representation.
	 * @deprecated Use is_valid_json() instead
	 */
	protected function is_json( $argument, $ignore_scalars = true ) {
		// For backward compatibility, maintain the original behavior
		if ( ! is_string( $argument ) || '' === $argument ) {
			return false;
		}

		if ( $ignore_scalars && ! in_array( $argument[0], [ '{', '[' ], true ) ) {
			return false;
		}

		return $this->is_valid_json( $argument );
	}

	/**
	 * callback function for preg_replace in extract_and_replace_urls_in_css
	 *
	 * Takes the match, extracts the URL, adds it to the list of URLs, converts
	 * the URL to a destination URL.
	 *
	 * @param array $matches Array of preg_replace matches
	 *
	 * @return string An updated string for the text that was originally matched
	 */
	public function css_matches( $matches ) {
		$full_match    = $matches[0];
		$extracted_url = $matches[1];

		if ( isset( $extracted_url ) && $extracted_url !== '' ) {
			$updated_extracted_url = $this->add_to_extracted_urls( $extracted_url );
			$full_match            = str_ireplace( $extracted_url, $updated_extracted_url, $full_match );
		}

		return $full_match;
	}

	/**
	 * Use regex to extract URLs from XML docs (e.g. /feed/)
	 * @return string The XML with all of the URLs converted
	 */
	private function extract_and_replace_urls_in_xml() {
		$xml_string = $this->get_body();
		if ( $this->is_feed_document() && false === stripos( $xml_string, '<!DOCTYPE' ) ) {
			// Some WordPress feed extensions emit HTML named entities in XML text.
			// Keep markup literals, CDATA, and valid XML references exactly as supplied.
			$xml_string = preg_replace_callback(
				'~(?:<!\[CDATA\[.*?\]\]>|<!--.*?-->|<\?.*?\?>)(*SKIP)(*F)|&(?!amp;|lt;|gt;|quot;|apos;)[a-zA-Z][a-zA-Z0-9]*;~s',
				static function ( $match ) {
					$decoded = html_entity_decode( $match[0], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					return $decoded === $match[0] ? $match[0] : htmlspecialchars( $decoded, ENT_QUOTES | ENT_XML1, 'UTF-8' );
				},
				$xml_string
			) ?? $xml_string;
		}

		// A base64 payload can contain // and wrap across lines inside a quoted SVG attribute.
		// Unquoted data URIs, such as CSS url() values, end at whitespace or a closing parenthesis.
		$base64_uri = '(?i:\bdata:[^,\s"\'<>]*;base64,)';
		$pattern    = '~(?:["\']\s*+' . $base64_uri . '[^"\'<>]*+|' . $base64_uri . '[^\s"\'<>)]*+)(*SKIP)(*F)'
			. '|(?:https?:)?//[^\s"\'<]+?(?=[\s"\'<]|\z|\]\]>)~';

		return preg_replace_callback( $pattern, array( $this, 'xml_matches' ), $xml_string ) ?? $xml_string;
	}

	/**
	 * Use regex to extract URLs from JSON files (e.g. /feed/)
	 * @return string The JSON with all the URLs converted
	 */
	private function extract_and_replace_urls_in_json() {
		$json_string = $this->get_body();
		// match anything starting with http/s or // plus all following characters
		// except: [space] " ' <
		$pattern = '/(?:https?:)?\/\/[^\s"\'\<\>]+/';


		$text = preg_replace_callback( $pattern, array( $this, 'json_matches' ), $json_string );

		return $text;
	}

	/**
	 * Callback function for preg_replace in extract_and_replace_urls_in_xml
	 *
	 * Takes the match, adds it to the list of URLs, converts the URL to a
	 * destination URL.
	 *
	 * @param array $matches Array of regex matches found in the XML doc
	 *
	 * @return string         The extracted, converted URL
	 */
	private function xml_matches( $matches ) {
		$extracted_url = $matches[0];

		if ( isset( $extracted_url ) && $extracted_url !== '' ) {
			$updated_extracted_url = $this->add_to_extracted_urls( $extracted_url );

			// WordPress feed documents use their pretty /feed/ URL as the Atom
			// self-reference. The static artifact lives at index.xml, so make the
			// self-reference match the resource consumed by validators and readers.
			if (
				$this->is_feed_document()
				&& $this->is_current_document_url( $extracted_url )
				&& is_string( $updated_extracted_url )
			) {
				$updated_extracted_url = $this->get_exported_feed_url( $extracted_url, $updated_extracted_url );
			}
		}

		return $updated_extracted_url;
	}

	/**
	 * Check whether the current XML page is an RSS, Atom, or RDF feed.
	 *
	 * @return bool
	 */
	private function is_feed_document() {
		if ( $this->static_page->is_type( 'rss' ) || $this->static_page->is_type( 'atom' ) || $this->static_page->is_type( 'rdf' ) ) {
			return true;
		}

		$body = ltrim( (string) $this->get_body() );

		return 1 === preg_match( '/^(?:<\?xml\b[^>]*>\s*)?(?:<rss\b|<feed\b|<rdf:RDF\b)/i', $body );
	}

	/**
	 * Check whether a URL identifies the XML document currently being exported.
	 *
	 * @param string $url Candidate URL.
	 *
	 * @return bool
	 */
	private function is_current_document_url( $url ) {
		$current   = Util::remove_fragment( (string) $this->static_page->url );
		$candidate = Util::relative_to_absolute_url( $url, $this->static_page->url );

		if ( ! is_string( $candidate ) || '' === $candidate ) {
			return false;
		}

		$candidate = Util::remove_fragment( $candidate );

		return 0 === strcasecmp( untrailingslashit( $current ), untrailingslashit( $candidate ) );
	}

	/**
	 * Return the public URL of the XML file written for a WordPress feed URL.
	 *
	 * @param string $source_url    Original WordPress feed URL.
	 * @param string $converted_url Normally converted URL used as a safe fallback.
	 *
	 * @return string
	 */
	private function get_exported_feed_url( $source_url, $converted_url ) {
		$feed_path = Util::get_static_feed_path( $source_url );
		if ( null === $feed_path ) {
			return $converted_url;
		}

		$feed_file_url = trailingslashit( Util::origin_url() ) . ltrim( $feed_path, '/' );

		return $this->convert_url( $feed_file_url );
	}

	/**
	 * Callback function for preg_replace in extract_and_replace_urls_in_json
	 *
	 * Takes the match, adds it to the list of URLs, converts the URL to a
	 * destination URL.
	 *
	 * @param array $matches Array of regex matches found in the JSON file
	 *
	 * @return string         The extracted, converted URL
	 */
	private function json_matches( $matches ) {
		$extracted_url = $matches[0];

		if ( isset( $extracted_url ) && $extracted_url !== '' ) {
			$updated_extracted_url = $this->add_to_extracted_urls( $extracted_url );
		}

		return $updated_extracted_url;
	}

	/**
	 * Add a URL to the extracted URLs array and convert to absolute/relative/offline
	 *
	 * URLs are first converted to absolute URLs. Then they're checked to see if
	 * they are local URLs; if they are, they're added to the extracted URLs
	 * queue.
	 *
	 * If the destination URL type requested was absolute, the WordPress scheme/
	 * host is swapped for the destination scheme/host. If the destination URL
	 * type is relative/offline, the URL is converted to that format. Then the
	 * URL is returned.
	 *
	 * @return string The URL that should be added to the list of extracted URLs
	 * @return string The URL, converted to an absolute/relative/offline URL
	 */
	public function add_to_extracted_urls( $extracted_url ) {
		$url = Util::relative_to_absolute_url( $extracted_url, $this->static_page->url );

		// Normalize URL to handle posts with URL-encoded post_name values
		if ( $url ) {
			$url = Util::normalize_url( $url );
			$url = $this->normalize_destination_asset_url( $url );
			$url = $this->normalize_retired_source_url( $url );
		}

		if ( $url && Util::is_local_url( $url ) ) {
			// Smart Crawl handles broad URL discovery, but directly referenced
			// local assets and links explicitly selected by an Additional URLs
			// regex must still be queued. Regex matches can represent virtual
			// routes that WordPress object crawlers cannot enumerate.
			$queue_url         = Util::remove_params_and_fragment( $url );
			$should_follow_url = ! $this->options->get( 'smart_crawl' )
				|| Util::is_local_asset_url( $url )
				|| $this->matches_additional_url_regex( $queue_url );

			if ( $should_follow_url ) {
				$this->extracted_urls[] = apply_filters(
					'simply_static_extracted_url',
					$queue_url,
					$url,
					$this->static_page
				);
			}

			$url = $this->convert_url( $url );
		}

		return $url;
	}

	/**
	 * Determine whether a discovered URL matches an Additional URLs regex.
	 *
	 * The setup task can resolve regexes against known WordPress objects, but
	 * runtime-generated rewrite endpoints only become known when linked from an
	 * exported page. Reuse setup's archive-scoped regexes without rerunning
	 * providers whose setup hooks may generate files or query large catalogs.
	 *
	 * @param string $url Absolute local URL.
	 *
	 * @return bool
	 */
	private function matches_additional_url_regex( $url ) {
		if ( null === $this->additional_url_regexes ) {
			$identity = array(
				'deploy_id'    => $this->options->get( 'archive_deploy_id' ),
				'archive_name' => $this->options->get( 'archive_name' ),
				'started_at'   => $this->options->get( 'archive_start_time' ),
				'blog_id'      => get_current_blog_id(),
			);
			$has_identity = true;
			foreach ( array( 'deploy_id', 'archive_name', 'started_at' ) as $key ) {
				if ( ! is_string( $identity[ $key ] ) || '' === trim( $identity[ $key ] ) ) {
					$has_identity = false;
				}
			}
			$snapshot = $this->options->get( 'archive_additional_url_regexes' );
			if ( $has_identity && ! $this->options->get( 'archive_end_time' )
				&& is_array( $snapshot ) && isset( $snapshot['identity'], $snapshot['regexes'] )
				&& $identity === $snapshot['identity'] && is_array( $snapshot['regexes'] )
				&& count( $snapshot['regexes'] ) === count( array_filter( $snapshot['regexes'], 'is_string' ) )
			) {
				$this->additional_url_regexes = $snapshot['regexes'];
			} else {
				// Legacy jobs and standalone extraction have no trustworthy setup
				// snapshot. Follow configured regexes without replaying providers.
				$patterns = Util::parse_patterns( Util::string_to_array( $this->options->get( 'additional_urls' ) ) );
				$this->additional_url_regexes = (array) $patterns['regex'];
			}
		}

		foreach ( $this->additional_url_regexes as $pattern ) {
			if ( 1 === @preg_match( $pattern, $url ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Point a URL from a retired runtime alias at the hostname used to fetch the
	 * current page. This keeps the exported public path unchanged while ensuring
	 * the crawler does not try to download an asset from a decommissioned host.
	 *
	 * @param string $url Absolute URL.
	 *
	 * @return string
	 */
	private function normalize_retired_source_url( $url ) {
		if ( empty( $this->active_source_origins ) || ! is_string( $url ) || '' === $url || '' === $this->active_source_origin ) {
			return $url;
		}

		$url_parts    = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url );
		$source_parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $this->active_source_origin ) : parse_url( $this->active_source_origin );

		if (
			! is_array( $url_parts )
			|| ! is_array( $source_parts )
			|| empty( $url_parts['host'] )
			|| empty( $source_parts['host'] )
			|| isset( $url_parts['user'] )
			|| isset( $url_parts['pass'] )
		) {
			return $url;
		}

		$url_host    = strtolower( trim( (string) $url_parts['host'], '.' ) );
		$source_host = strtolower( trim( (string) $source_parts['host'], '.' ) );
		if ( $url_host === $source_host ) {
			return $url;
		}

		$is_retired_source = false;
		foreach ( $this->active_source_origins as $source_origin ) {
			$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $source_origin ) : parse_url( $source_origin );
			if ( is_array( $parts ) && ! empty( $parts['host'] ) && 0 === strcasecmp( $url_host, trim( (string) $parts['host'], '.' ) ) ) {
				$is_retired_source = true;
				break;
			}
		}

		if ( ! $is_retired_source ) {
			return $url;
		}

		$canonical_url = $this->active_source_origin;
		$canonical_url .= isset( $url_parts['path'] ) ? $url_parts['path'] : '/';

		if ( ! empty( $url_parts['query'] ) ) {
			$canonical_url .= '?' . $url_parts['query'];
		}

		if ( ! empty( $url_parts['fragment'] ) ) {
			$canonical_url .= '#' . $url_parts['fragment'];
		}

		return $canonical_url;
	}

	/**
	 * Convert an already-rewritten destination asset URL back to the origin URL
	 * used by the fetcher. This handles mounted exports where markup contains
	 * assets like https://example.com/blog/wp-content/... during extraction.
	 *
	 * @param string $url Absolute URL.
	 *
	 * @return string
	 */
	private function normalize_destination_asset_url( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return $url;
		}

		if ( 'absolute' !== $this->options->get( 'destination_url_type' ) ) {
			return $url;
		}

		$destination_url = untrailingslashit( (string) $this->options->get_destination_url() );
		if ( '' === $destination_url || './' === $destination_url ) {
			return $url;
		}

		$url_parts  = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url );
		$dest_parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $destination_url ) : parse_url( $destination_url );

		if ( ! is_array( $url_parts ) || ! is_array( $dest_parts ) || empty( $url_parts['host'] ) || empty( $dest_parts['host'] ) ) {
			return $url;
		}

		if ( 0 !== strcasecmp( $url_parts['host'], $dest_parts['host'] ) ) {
			return $url;
		}

		$url_path  = isset( $url_parts['path'] ) ? $url_parts['path'] : '/';
		$dest_path = isset( $dest_parts['path'] ) ? untrailingslashit( $dest_parts['path'] ) : '';

		if ( '' !== $dest_path && '/' !== $dest_path ) {
			if ( $url_path !== $dest_path && 0 !== strpos( $url_path . '/', trailingslashit( $dest_path ) ) ) {
				return $url;
			}

			$url_path = substr( $url_path, strlen( $dest_path ) );
			$url_path = '' === $url_path ? '/' : $url_path;
		}

		if ( ! Util::is_wordpress_asset_path( $url_path ) ) {
			return $url;
		}

		$source_url = untrailingslashit( Util::origin_url() ) . '/' . ltrim( $url_path, '/' );

		if ( ! empty( $url_parts['query'] ) ) {
			$source_url .= '?' . $url_parts['query'];
		}

		if ( ! empty( $url_parts['fragment'] ) ) {
			$source_url .= '#' . $url_parts['fragment'];
		}

		return Util::is_local_asset_url( $source_url ) ? $source_url : $url;
	}

	/**
	 * Convert URL to absolute URL at desired host or to a relative or offline URL
	 *
	 * @param string $url Absolute URL to convert
	 *
	 * @return string      Converted URL
	 */
	public function convert_url( $url ) {

		$url = apply_filters( 'simply_static_pre_converted_url', $url, $this->static_page, $this );

		if ( $this->options->get( 'destination_url_type' ) == 'absolute' ) {
			$url = $this->convert_absolute_url( $url );
		} else if ( $this->options->get( 'destination_url_type' ) == 'relative' ) {
			$url = $this->convert_relative_url( $url );
		} else if ( $this->options->get( 'destination_url_type' ) == 'offline' ) {
			$url = $this->convert_offline_url( $url );
		}

		$url = remove_query_arg( 'simply_static_page', $url );

		return apply_filters( 'simply_static_converted_url', $url, $this->static_page, $this );
	}

	/**
	 * Convert a WordPress URL to a URL at the destination scheme/host
	 *
	 * @param string $url Absolute URL to convert
	 *
	 * @return string      URL at destination scheme/host
	 */
	private function convert_absolute_url( $url ) {
		$destination_url = $this->options->get_destination_url();

		if ( Util::is_local_url( $url ) ) {
			$path           = Util::get_public_path_from_local_url( $url );
			$sanitized_path = Util::sanitize_local_path( $path );

			return untrailingslashit( $destination_url ) . $sanitized_path;
		}

		return $url;
	}

	/**
	 * Convert a WordPress URL to a relative path
	 *
	 * @param string $url Absolute URL to convert
	 *
	 * @return string      Relative path for the URL
	 */
	private function convert_relative_url( $url ) {
		$path           = Util::get_public_path_from_local_url( $url );
		$sanitized_path = Util::sanitize_local_path( $path );
		$relative_path  = $this->options->get_destination_url();

		return Util::safe_join_url( $relative_path, $sanitized_path );
	}

	/**
	 * Convert a WordPress URL to a path for offline usage
	 *
	 * This function compares current page's URL to the provided URL and
	 * creates a path for getting from one page to the other. It also attaches
	 * /index.html onto the end of any path that isn't a file, before any
	 * fragments or params.
	 *
	 * Example:
	 *   static_page->url: http://static-site.dev/2013/01/11/page-a/
	 *               $url: http://static-site.dev/2013/01/10/page-b/
	 *               path: ./../../10/page-b/index.html
	 *
	 * @param string $url Absolute URL to convert
	 *
	 * @return string      Converted path
	 */
	private function convert_offline_url( $url ) {
		// remove the scheme/host from the url
		$page_path           = Util::get_public_path_from_local_url( $this->static_page->url );
		$sanitized_page_path = Util::sanitize_local_path( $page_path );

		$extracted_path           = Util::get_public_path_from_local_url( $url );
		$sanitized_extracted_path = Util::sanitize_local_path( $extracted_path );

		// create a path from one page to the other
		$path = Util::create_offline_path( $sanitized_extracted_path, $sanitized_page_path );

		$path_info = Util::url_path_info( $url );
		if ( $path_info['extension'] === '' ) {
			// If there's no extension, we need to add a /index.html,
			// and do so before any params or fragments.
			$clean_path = Util::remove_params_and_fragment( $path );
			$fragment   = substr( $path, strlen( $clean_path ) );

			$path = trailingslashit( $clean_path );
			$path .= 'index.html' . $fragment;
		}

		return $path;
	}
}
