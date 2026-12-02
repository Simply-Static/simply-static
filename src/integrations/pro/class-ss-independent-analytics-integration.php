<?php

namespace Simply_Static;

class Independent_Analytics_Integration extends Pro_Integration {

	protected $id       = 'independent-analytics';
	protected $products = 'pro';

	public function __construct() {
		$this->name        = __( 'Independent Analytics', 'simply-static' );
		$this->description = __( 'Track static pageviews in Independent Analytics. Its Pro edition also tracks campaigns and configured link clicks.', 'simply-static' );
	}

	public function dependency_active() {
		return defined( 'IAWP_VERSION' );
	}
}
