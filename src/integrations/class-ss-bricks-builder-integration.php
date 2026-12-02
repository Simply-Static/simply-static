<?php

namespace Simply_Static;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Bricks_Builder_Integration extends Automatic_Builder_Integration {
	// Pro registers its separate query-loop pagination integration under "bricks".
	protected $id = 'bricks-builder';

	public function __construct() {
		$this->name        = __( 'Bricks Builder', 'simply-static' );
		$this->description = __( 'Exports pages built with the Bricks theme and the stylesheets and scripts they use.', 'simply-static' );
	}

	public function dependency_active() {
		return defined( 'BRICKS_VERSION' );
	}
}
