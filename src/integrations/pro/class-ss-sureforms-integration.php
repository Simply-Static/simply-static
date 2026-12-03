<?php

namespace Simply_Static;

class SureForms_Integration extends Pro_Integration {

	protected $id = 'sureforms';

	public function __construct() {
		$this->name        = __( 'SureForms', 'simply-static' );
		$this->description = __( 'Embeds live WordPress forms on the static site so SureForms can validate submissions and record entries.', 'simply-static' );
	}

	public function dependency_active() {
		return is_plugin_active( 'sureforms/sureforms.php' );
	}
}
