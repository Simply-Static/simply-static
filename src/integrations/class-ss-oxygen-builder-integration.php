<?php

namespace Simply_Static;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Oxygen_Builder_Integration extends Automatic_Builder_Integration {
	protected $id = 'oxygen-builder';

	public function __construct() {
		$this->name        = __( 'Oxygen Builder', 'simply-static' );
		$this->description = __( 'Exports pages built with Oxygen and the stylesheets and scripts they use.', 'simply-static' );
	}

	public function dependency_active() {
		return defined( 'CT_VERSION' ) || defined( 'OXYGEN_VERSION' )
			|| ( defined( 'BREAKDANCE_MODE' ) && 'oxygen' === BREAKDANCE_MODE );
	}
}
