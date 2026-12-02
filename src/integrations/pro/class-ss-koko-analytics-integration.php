<?php

namespace Simply_Static;

class Koko_Analytics_Integration extends Pro_Integration {

	protected $id       = 'koko-analytics';
	protected $products = 'pro';

	public function __construct() {
		$this->name        = __( 'Koko Analytics', 'simply-static' );
		$this->description = __( 'Track static pageviews with Koko Analytics and send browser events to its native collector.', 'simply-static' );
	}

	public function dependency_active() {
		return defined( 'KOKO_ANALYTICS_VERSION' );
	}
}
