<?php

namespace Simply_Static;

class Termageddon_Integration extends Pro_Integration {

	protected $id = 'termageddon-usercentrics';

	public function __construct() {
		$this->name        = __( 'Termageddon + Usercentrics', 'simply-static' );
		$this->description = __( 'Preserves the consent banner, geolocation settings and consent-controlled scripts during static export.', 'simply-static' );
	}

	public function dependency_active() {
		return is_plugin_active( 'termageddon-usercentrics/termageddon-usercentrics.php' );
	}
}
