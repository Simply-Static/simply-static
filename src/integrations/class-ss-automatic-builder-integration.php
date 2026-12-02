<?php

namespace Simply_Static;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * List built-in builder support independently of the saved integration toggles.
 */
abstract class Automatic_Builder_Integration extends Integration {
	protected $always_active = true;
	protected $hidden        = false;

	public function can_run() {
		return $this->dependency_active();
	}
}
