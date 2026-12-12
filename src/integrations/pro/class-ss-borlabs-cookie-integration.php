<?php

namespace Simply_Static;

class Borlabs_Cookie_Integration extends Pro_Integration {
	protected $id = 'borlabs-cookie';

	public function __construct() {
		$this->name        = __( 'Borlabs Cookie', 'simply-static' );
		$this->description = __( 'Serve the Borlabs Cookie 3 banner locally. Studio queues consent logs and statistics while WordPress is offline and shows recent choices in this browser. Other hosts require a live WordPress REST API.', 'simply-static' );
	}

	public function dependency_active() {
		return is_plugin_active( 'borlabs-cookie/borlabs-cookie.php' );
	}
}
