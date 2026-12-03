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

		// Pro's Forms editor offers webhooks (static), live embeds (headless), or both.
		// SureForms supplies its embed-only card through the integrations registry.
		$providers = array(
			'bricks-forms' => array(
				'Bricks Forms', defined( 'BRICKS_VERSION' ) || function_exists( 'bricks_is_builder' ), 'static',
				__( 'Sends submissions from the Bricks Form element on exported pages to your webhook.', 'simply-static' ),
			),
			'contact-form-7' => array(
				'Contact Form 7', isset( $active['contact-form-7'] ), 'both',
				__( 'Sends Contact Form 7 submissions to your webhook or embeds the live form so WordPress can handle delivery.', 'simply-static' ),
			),
			'elementor-forms' => array(
				'Elementor Forms', isset( $active['elementor'], $active['elementor-pro'] ), 'static',
				__( 'Connects the Elementor Pro Form widget to your webhook so visitors can submit it from an exported page.', 'simply-static' ),
			),
			'fluentform' => array(
				'Fluent Forms', isset( $active['fluentform'] ), 'both',
				__( 'Delivers Fluent Forms submissions to your webhook or embeds the live form for processing in WordPress.', 'simply-static' ),
			),
			'forminator' => array(
				'Forminator', isset( $active['forminator'] ) || isset( $active['forminator-pro'] ), 'both',
				__( 'Connects a Forminator form to your webhook or embeds it so Forminator can process entries in WordPress.', 'simply-static' ),
			),
			'gravityforms' => array(
				'Gravity Forms', isset( $active['gravityforms'] ), 'both',
				__( 'Sends Gravity Forms entries to your webhook or embeds the live form to use its WordPress validation and notifications.', 'simply-static' ),
			),
			'kadence-forms' => array(
				'Kadence Forms', isset( $active['kadence-blocks'] ), 'static',
				__( 'Routes submissions from a Kadence form block on the static site to your webhook.', 'simply-static' ),
			),
			'ninja-forms' => array(
				'Ninja Forms', isset( $active['ninja-forms'] ), 'both',
				__( 'Sends Ninja Forms submissions to your webhook or embeds the live form to run its configured actions in WordPress.', 'simply-static' ),
			),
			'oxygen-forms' => array(
				'Oxygen Forms', isset( $active['breakdance-forms-for-oxygen'] ), 'static',
				__( 'Sends submissions from Breakdance Forms for Oxygen to your webhook when visitors use the exported page.', 'simply-static' ),
			),
			'wpforms' => array(
				'WPForms', isset( $active['wpforms-lite'] ) || isset( $active['wpforms'] ), 'both',
				__( 'Connects WPForms submissions to your webhook or embeds the live form to use its configured notifications.', 'simply-static' ),
			),
			'ws-form' => array(
				'WS Form', isset( $active['ws-form'] ) || isset( $active['ws-form-pro'] ), 'static',
				__( 'Sends fields submitted through WS Form on the static site to your webhook.', 'simply-static' ),
			),
		);

		$cards = array();
		foreach ( $providers as $id => list( $name, $detected, $site_mode, $description ) ) {
			$cards[ $id ] = array(
				'id'          => $id,
				'name'        => $name,
				'description' => $description,
				'category'    => 'forms',
				'site_mode'   => $site_mode,
				'pro'         => true,
				'products'    => 'both',
				'can_run'     => $detected,
			);
		}
		return $cards;
	}
}
