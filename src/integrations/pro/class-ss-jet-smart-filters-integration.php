<?php
namespace Simply_Static;

class JetSmartFilters_Integration extends Pro_Integration {
	protected $id = 'jet-smart-filters';

	public function __construct() {
		$this->name        = __( 'JetSmartFilters', 'simply-static' );
		$this->description = __( 'Use JetSmartFilters AJAX search and filters on your static site. WordPress must stay online and accept public AJAX requests.', 'simply-static' );
	}

	public function dependency_active() {
		return function_exists( 'jet_smart_filters' ) || class_exists( 'Jet_Smart_Filters' );
	}
}
