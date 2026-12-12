<?php

namespace Simply_Static;

class Plugin_Compatibility {
	/**
	 * Slug for simply-static-compatible.
	 *
	 * @var string
	 */
	const SS_COMPATIBLE = 'simply-static-compatible';

	/**
	 * Assets handle.
	 *
	 * @var string
	 */
	const ASSET_HANDLE = 'ss-plugin-install';

	/**
	 * List of Simply Static plugins.
	 *
	 * @var array
	 */
	protected $plugins = null;

	/** @var array|null Filtered records before expansion into plugin cards. */
	private $records = null;

	/** @var array|null Compatibility status by WordPress plugin slug. */
	private $statuses = null;

	/**
	 * Contains instance or null
	 *
	 * @var object|null
	 */
	private static $instance = null;

	/**
	 * Returns instance of Compatibility.
	 *
	 * @return object
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Run the integration.
	 *
	 * @return void
	 */
	public function __construct() {
		add_filter( 'install_plugins_table_api_args_' . self::SS_COMPATIBLE, [
			$this,
			'filter_plugins_table_api_args'
		] );
		add_filter( 'plugin_install_action_links', [ $this, 'filter_action_links' ], 10, 2 );
		add_filter( 'plugin_install_description', [ $this, 'add_compatibility_signet' ], 10, 2 );
		add_filter( 'plugin_row_meta', [ $this, 'filter_plugin_row_meta' ], 10, 3 );

		add_action( 'install_plugins_' . self::SS_COMPATIBLE, 'display_plugins_table' );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_scripts' ] );
	}

	/**
	 * Register the catalog record and installed-plugin check for a Headless analytics provider.
	 */
	public static function register_headless_analytics( $slug, $name, $description, $is_enabled ) {
		$is_borlabs = 'borlabs-cookie' === $slug;
		add_filter( 'ss_diagnostic_plugin_check_' . $slug, static function () use ( $name, $is_enabled, $is_borlabs ) {
			return array(
				'test'        => (bool) $is_enabled(),
				'description' => sprintf( __( 'The %s integration is enabled for static pages.', 'simply-static' ), $name ),
				'error'       => $is_borlabs
					? __( 'Enable the Borlabs Cookie Headless integration in Pro or Studio. Studio queues consent logs and statistics while WordPress is offline.', 'simply-static' )
					: sprintf( __( '%s is compatible with Simply Static Pro. To track static pages, install a supported plugin version and enable its Headless integration.', 'simply-static' ), $name ),
			);
		} );
		add_filter( 'ss_compatible_plugins', static function ( $plugins ) use ( $slug, $name, $description, $is_borlabs ) {
			$plugins = is_array( $plugins ) ? $plugins : array();
			$record  = array(
				'slug'                => $slug,
				'name'                => $name,
				'status'              => 'compatible_with_config',
				'config_notes'        => $description,
				'recommended_product' => $is_borlabs ? 'both' : 'pro',
				'wporg'               => ! $is_borlabs,
			);
			foreach ( $plugins as $key => $plugin ) {
				if ( ( $plugin['slug'] ?? '' ) === $slug ) {
					$plugins[ $key ] = array_merge( $plugin, $record );
					return $plugins;
				}
			}
			$plugins[] = $record;
			return $plugins;
		} );
	}

	/**
	 * Get list of Simply Static plugins.
	 *
	 * @return array List of Simply Static plugins.
	 */
	public function get_plugins() {

		if ( null === $this->plugins ) {
			$this->plugins = array_map( [ self::class, 'normalize_plugin_data' ], $this->get_records() );

			usort(
				$this->plugins,
				static function ( $a, $b ) {
					return strcasecmp( $a['name'], $b['name'] );
				}
			);
		}

		return $this->plugins;
	}

	private function get_records() {
		if ( null === $this->records ) {
			$records       = apply_filters( 'ss_compatible_plugins', Compatibility_API_Client::get_plugins() );
			$this->records = is_array( $records ) ? $records : array();
		}

		return $this->records;
	}

	/** Look up a label without expanding thousands of records into full plugin cards. */
	private function get_compatibility_label( $slug, $text_domain = '' ) {
		if ( null === $this->statuses ) {
			$this->statuses = array();
			foreach ( $this->get_records() as $record ) {
				if ( ! empty( $record['slug'] ) ) {
					$this->statuses[ $record['slug'] ] = $record['status'] ?? 'fully_compatible';
				}
			}
		}

		switch ( $this->statuses[ $slug ] ?? $this->statuses[ $text_domain ] ?? '' ) {
			case 'fully_compatible':
				return __( 'Compatible with Simply Static', 'simply-static' );
			case 'compatible_with_config':
				return __( 'Compatible with Simply Static (requires configuration)', 'simply-static' );
			default:
				return '';
		}
	}

	/**
	 * Normalize plugin data.
	 *
	 * @param array $plugin Plugin data.
	 *
	 * @return array Normalized plugin data.
	 */
	public static function normalize_plugin_data( $plugin = [] ) {

		$default = [
			'name'                     => '',
			'slug'                     => '',
			'status'                   => 'fully_compatible',
			'config_notes'             => '',
			'version'                  => '',
			'author'                   => '',
			'author_profile'           => '',
			'requires'                 => '',
			'tested'                   => '',
			'requires_php'             => '',
			'rating'                   => 0,
			'ratings'                  => [
				1 => 0,
				2 => 0,
				3 => 0,
				4 => 0,
				5 => 0,
			],
			'num_ratings'              => 0,
			'support_threads'          => 0,
			'support_threads_resolved' => 0,
			'active_installs'          => 0,
			'downloaded'               => 0,
			'last_updated'             => '',
			'added'                    => '',
			'homepage'                 => '',
			'short_description'        => '',
			'description'              => '',
			'download_link'            => '',
			'tags'                     => [],
			'donate_link'              => '',
			'icons'                    => [
				'1x'  => '',
				'2x'  => '',
				'svg' => '',
			],
			'wporg'                    => false,
		];

		$plugin['ratings'] = ( ! empty( $plugin['ratings'] ) && is_array( $plugin['ratings'] ) ) ? $plugin['ratings'] : [];
		$plugin['ratings'] = $plugin['ratings'] + $default['ratings'];

		$plugin['icons'] = ( ! empty( $plugin['icons'] ) && is_array( $plugin['icons'] ) ) ? $plugin['icons'] : [];
		$plugin['icons'] = wp_parse_args( $plugin['icons'], $default['icons'] );

		return wp_parse_args( $plugin, $default );
	}

	/**
	 * Enqueue style for plugin install page.
	 *
	 * @return void
	 */
	public function enqueue_scripts() {
		$screen = get_current_screen();

		if ( in_array( $screen->id, [
			'plugin-install',
			'plugin-install-network'
		], true ) ) {
			wp_enqueue_style(
				self::ASSET_HANDLE,
				SIMPLY_STATIC_URL . '/assets/install-plugins/build/style-index.css',
				[],
				SIMPLY_STATIC_VERSION
			);
		}
	}

	/**
	 * Modify args for the plugins_api query on the Simply Static-compatible tab in plugin install screen.
	 *
	 * @return array
	 */
	public function filter_plugins_table_api_args() {

		$per_page   = 36;
		$total_page = ceil( count( $this->get_records() ) / $per_page );
		$pagenum    = isset( $_REQUEST['paged'] ) ? (int) $_REQUEST['paged'] : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$pagenum    = ( $pagenum > $total_page ) ? $total_page : $pagenum;
		$page       = max( 1, $pagenum );

		return [
			self::SS_COMPATIBLE => true,
			'per_page'          => $per_page,
			'page'              => $page,
		];
	}

	/**
	 * Update action links for plugin card in plugin install screen.
	 *
	 * @param array $actions List of action button's markup for plugin card.
	 * @param array $plugin Plugin detail.
	 *
	 * @return array List of action button's markup for plugin card.
	 */
	public function filter_action_links( $actions, $plugin ) {

		if ( isset( $plugin['wporg'] ) && true !== $plugin['wporg'] ) {
			$actions       = [];
			$external_icon = '<span aria-hidden="true" class="dashicons dashicons-external"></span>';

			if ( ! empty( $plugin['homepage'] ) ) {
				$actions[] = sprintf(
					'<a href="%s" target="_blank" rel="noopener noreferrer" aria-label="%s">%s<span class="screen-reader-text">%s</span>%s</a>',
					esc_url( $plugin['homepage'] ),
					esc_attr(
					/* translators: %s: Plugin name */
						sprintf( __( 'Site link of %s', 'simply-static' ), $plugin['name'] )
					),
					esc_html__( 'Visit site', 'simply-static' ),
					esc_html__( '(opens in a new tab)', 'simply-static' ),
					$external_icon
				);
			}
		}

		return $actions;
	}

	/**
	 * Add plugin metadata for Simply Static compatibility in plugin listing page.
	 *
	 * @param string[] $plugin_meta An array of the plugin's metadata, including
	 *                              the version, author, author URI, and plugin URI.
	 * @param string $plugin_file Path to the plugin file relative to the plugins directory.
	 * @param array $plugin_data An array of plugin data.
	 *
	 * @return string[] An array of the plugin's metadata
	 */
	public function filter_plugin_row_meta( $plugin_meta, $plugin_file, $plugin_data ) {
		// WordPress does not always supply update metadata with a directory slug.
		$slug = $plugin_data['slug'] ?? '';
		if ( '' === $slug ) {
			$parts = explode( '/', $plugin_file, 2 );
			$slug  = isset( $parts[1] ) ? $parts[0] : basename( $plugin_file, '.php' );
		}

		// A premium edition may share its free edition's text domain.
		$label = $this->get_compatibility_label( $slug, $plugin_data['TextDomain'] ?? '' );
		if ( '' !== $label ) {
			$plugin_meta[] = esc_html( $label );
		}

		return $plugin_meta;
	}

	/** WordPress uses this same card markup for the initial list and AJAX searches. */
	public function add_compatibility_signet( $description, $plugin ) {
		$label = $this->get_compatibility_label( $plugin['slug'] ?? '' );
		if ( '' === $label ) {
			return $description;
		}

		return $description . sprintf(
			'<span class="ss-extension-card-message" role="img" aria-label="%1$s" title="%1$s"><span class="ss-logo-icon" aria-hidden="true"></span></span>',
			esc_attr( $label )
		);
	}
}
