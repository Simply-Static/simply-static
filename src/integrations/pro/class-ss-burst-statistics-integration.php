<?php

namespace Simply_Static;

class Burst_Statistics_Integration extends Pro_Integration {

	protected $id       = 'burst-statistics';
	protected $products = 'pro';

	public function __construct() {
		$this->name        = __( 'Burst Statistics', 'simply-static' );
		$this->description = __( 'Track static pageviews, engagement, goals, and browser events with Burst Statistics 3.7.6 or later.', 'simply-static' );
	}

	public function dependency_active() {
		return defined( 'BURST_VERSION' ) && version_compare( BURST_VERSION, '3.7.6', '>=' );
	}
}
