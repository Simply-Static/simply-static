<?php
namespace Simply_Static;

class Pro_Integration extends Integration {

	protected $products = 'both';

	public function js_object() {
		return array_merge( parent::js_object(), [ 'products' => $this->products ] );
	}

	public function is_pro() {
		return true;
	}

	public function can_run() {
		return false;
	}

}