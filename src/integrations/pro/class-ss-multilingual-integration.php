<?php
namespace Simply_Static;

class Multilingual_Integration extends Pro_Integration {
	/**
	 * A string ID of integration.
	 *
	 * @var string
	 */
	protected $id = 'multilingual';

	public function __construct() {
		$this->name = __( 'Multilingual', 'simply-static' );
		$this->description = __( 'Supports WPML, Polylang, TranslatePress, GTranslate and Google Language Translator on static sites.', 'simply-static' );
	}

	public function dependency_active() {
		return is_plugin_active( 'sitepress-multilingual-cms/sitepress.php' ) ||
		       is_plugin_active( 'polylang/polylang.php' ) ||
		       is_plugin_active( 'polylang-pro/polylang.php' ) ||
		       is_plugin_active( 'translatepress-multilingual/index.php' ) ||
		       is_plugin_active( 'gtranslate/gtranslate.php' ) ||
		       is_plugin_active( 'google-language-translator/google-language-translator.php' );
	}

}