<?php

namespace Simply_Static;

/** Display-only provider cards for the Forms feature in Pro and Studio. */
class Form_Provider_Catalog {

	public static function cards( array $active_plugins ): array {
		$active = array();
		foreach ( $active_plugins as $file => $plugin ) {
			$active[ dirname( $file ) ]      = true;
			$active[ $plugin['TextDomain'] ] = true;
			if ( 0 === stripos( $plugin['Name'], 'Breakdance Forms for Oxygen' ) ) {
				$active['breakdance-forms-for-oxygen'] = true;
			}
		}

		// SureForms already supplies its card through the integrations registry.
		$providers = array(
			'bricks-forms'    => array( 'Bricks Forms', defined( 'BRICKS_VERSION' ) || function_exists( 'bricks_is_builder' ) ),
			'contact-form-7'  => array( 'Contact Form 7', isset( $active['contact-form-7'] ) ),
			'elementor-forms' => array( 'Elementor Forms', isset( $active['elementor'], $active['elementor-pro'] ) ),
			'fluentform'      => array( 'Fluent Forms', isset( $active['fluentform'] ) ),
			'forminator'      => array( 'Forminator', isset( $active['forminator'] ) || isset( $active['forminator-pro'] ) ),
			'gravityforms'    => array( 'Gravity Forms', isset( $active['gravityforms'] ) ),
			'kadence-forms'   => array( 'Kadence Forms', isset( $active['kadence-blocks'] ) ),
			'ninja-forms'     => array( 'Ninja Forms', isset( $active['ninja-forms'] ) ),
			'oxygen-forms'    => array( 'Oxygen Forms', isset( $active['breakdance-forms-for-oxygen'] ) ),
			'wpforms'         => array( 'WPForms', isset( $active['wpforms-lite'] ) || isset( $active['wpforms'] ) ),
			'ws-form'         => array( 'WS Form', isset( $active['ws-form'] ) || isset( $active['ws-form-pro'] ) ),
		);

		$cards = array();
		foreach ( $providers as $id => list( $name, $detected ) ) {
			$cards[ $id ] = array(
				'id'       => $id,
				'name'     => $name,
				'category' => 'forms',
				'pro'      => true,
				'products' => 'both',
				'can_run'  => $detected,
			);
		}
		return $cards;
	}
}
