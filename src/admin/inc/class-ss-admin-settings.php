<?php

namespace Simply_Static;

require_once __DIR__ . '/class-ss-form-provider-catalog.php';

class Admin_Settings {

    /**
     * Trigger a 404-only export via REST.
     *
     * @return \WP_REST_Response|array|string
     */
    public function export_404() {
		$job = Plugin::instance()->get_archive_creation_job();
		if ( $job->is_running() || $job->is_paused() ) {
			return array(
				'success' => false,
				'message' => __( 'The 404 export cannot start while another export is active or paused.', 'simply-static' ),
			);
		}

		$flag_names = array(
			'simply-static-404-only',
			'simply-static-use-single',
			'simply-static-use-build',
			'simply-static-use-language',
		);
		$missing       = new \stdClass();
		$previous_flags = array();
		foreach ( $flag_names as $flag_name ) {
			$previous_flags[ $flag_name ] = get_option( $flag_name, $missing );
		}
		$restore_flags = static function () use ( $flag_names, $previous_flags, $missing ) {
			foreach ( $flag_names as $flag_name ) {
				if ( $previous_flags[ $flag_name ] === $missing ) {
					delete_option( $flag_name );
				} else {
					update_option( $flag_name, $previous_flags[ $flag_name ], false );
				}
			}
		};

		try {
			$prepare_export = static function () {
				// Mutate the 404 scope only after Core owns the atomic export start gate.
				update_option( 'simply-static-404-only', 1, false );
				delete_option( 'simply-static-use-single' );
				delete_option( 'simply-static-use-build' );
				delete_option( 'simply-static-use-language' );

				return 'export';
			};
			$started = Plugin::instance()->run_static_export( 0, 'export', $prepare_export, $restore_flags );
			if ( ! $started ) {
				return array(
					'success' => false,
					'message' => __( 'The 404 export could not be started because another export is active or an export preflight check failed.', 'simply-static' ),
				);
			}

			return [ 'success' => true ];
		} catch ( \Throwable $e ) {
			return [ 'success' => false, 'message' => $e->getMessage() ];
		}
	}

    /**
     * Contains the number of failed tests.
     *
     * @var int
     */
    public int $failed_tests = 0;

    /**
     * Contains instance or null
     *
     * @var object|null
     */
    private static $instance = null;

    /**
     * Returns instance of SS_Admin_Settings.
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
     * Setting up admin fields
     *
     * @return void
     */
    public function __construct() {
        add_action( 'admin_menu', array( $this, 'add_menu' ) );
        // REST route registration moved to Admin_Rest. Keep method for BC, but do not hook here.
        // Prevent WP core from altering the admin URL with history.replaceState on Simply Static pages.
        // This avoids a SecurityError when Basic Auth credentials are present in the URL.
        add_action( 'admin_head', array( $this, 'maybe_disable_admin_canonical' ), 1 );

        // Ensure the "View Site" link points to the static site even if the admin bar integration is disabled.
        add_action( 'admin_bar_menu', array( $this, 'filter_view_site_link' ), 200 );

        // Keep export progress in the browser tab for logged-in users using toolbar integrations.
        add_action( 'wp_ajax_ss_export_progress_title_status', array( $this, 'get_export_progress_title_status' ) );
        add_action( 'admin_footer', array( $this, 'print_export_progress_title_assets' ) );
        add_action( 'wp_footer', array( $this, 'print_export_progress_title_assets' ) );

        // Handle cancel via URL param as a fallback when REST API is unavailable.
        add_action( 'admin_init', array( $this, 'maybe_handle_cancel_export' ) );

        // Multisite: Free shows only an upgrade notice; full lock management lives in Pro.
        if ( ! defined( 'SIMPLY_STATIC_PRO_VERSION' ) ) {
            // Guard against fatal if method is unavailable in older installs/caches.
            if ( method_exists( $this, 'render_network_lock_upgrade_notice' ) && is_callable( [
                            $this,
                            'render_network_lock_upgrade_notice'
                    ] ) ) {
                add_action( 'network_admin_notices', array( $this, 'render_network_lock_upgrade_notice' ) );
            }
        }

        $this->failed_tests = intval( get_transient( 'simply_static_failed_tests' ) );

        Admin_Meta::get_instance();
    }

    /**
     * Register submenu page.
     *
     * @return void
     */
    public function add_menu() {
        $hide_menu  = apply_filters( 'ss_hide_admin_menu', (bool) Options::instance()->get( 'ss_tools_submenu' ) );

        $menu_title = apply_filters( 'ss_menu_title', __( 'Simply Static', 'simply-static' ) );
        $menu_icon  = apply_filters( 'ss_menu_icon', SIMPLY_STATIC_URL . '/assets/simply-static-icon.svg' );

        // Generate settings page.
        add_menu_page(
                $menu_title,
                $menu_title,
                apply_filters( 'ss_user_capability', 'publish_pages', 'generate' ),
                'simply-static-generate',
                array( $this, 'render_settings' ),
                $menu_icon,
                apply_filters( 'ss_menu_position', 100 )
        );

        $generate_suffix = add_submenu_page(
                'simply-static-generate',
                __( 'Dashboard', 'simply-static' ),
                __( 'Dashboard', 'simply-static' ),
                apply_filters( 'ss_user_capability', 'publish_pages', 'generate' ),
                'simply-static-generate',
                array( $this, 'render_settings' )
        );

        add_action( "admin_print_scripts-{$generate_suffix}", array( $this, 'add_settings_scripts' ) );

        if ( ! is_network_admin() ) {
            // Add settings page.
            $settings_suffix = add_submenu_page(
                    'simply-static-generate',
                    __( 'Settings', 'simply-static' ),
                    __( 'Settings', 'simply-static' ),
                    apply_filters( 'ss_user_capability', 'manage_options', 'settings' ),
                    'simply-static-settings',
                    array( $this, 'render_settings' ),
                    5
            );

            add_action( "admin_print_scripts-{$settings_suffix}", array( $this, 'add_settings_scripts' ) );

            // The workspace header links to diagnostics. Keep its old URL and an entry point for diagnostics-only roles.
            $diagnostics_suffix = add_submenu_page(
                    $generate_suffix || $settings_suffix ? '' : 'simply-static-generate',
                    __( 'Diagnostics', 'simply-static' ),
                    __( 'Diagnostics', 'simply-static' ),
					apply_filters( 'ss_user_capability', 'manage_options', 'diagnostics' ),
                    'simply-static-diagnostics',
                    array( $this, 'render_settings' ),
                    10
            );

            add_action( "admin_print_scripts-{$diagnostics_suffix}", array( $this, 'add_settings_scripts' ) );
        }

        // Keep the original screens registered so existing dashboard links continue to work.
        if ( $hide_menu ) {
            add_action( 'admin_head', function () {
                echo '<style>#toplevel_page_simply-static-generate{display:none!important;}</style>';
            } );

            // Register a Tools submenu that links directly to the original page.
            global $submenu;
            $submenu['tools.php'][] = array(
                $menu_title,
                apply_filters( 'ss_user_capability', 'publish_pages', 'generate' ),
                admin_url( 'admin.php?page=simply-static-generate' ),
            );

            // Make the Tools menu open and Simply Static highlighted when on any SS page.
            add_filter( 'parent_file', function ( $parent_file ) {
                $screen = get_current_screen();
                if ( $screen && isset( $_GET['page'] ) && strpos( $_GET['page'], 'simply-static' ) === 0 ) {
                    return 'tools.php';
                }
                return $parent_file;
            } );

            add_filter( 'submenu_file', function ( $submenu_file, $parent_file ) {
                if ( isset( $_GET['page'] ) && strpos( $_GET['page'], 'simply-static' ) === 0 ) {
                    return admin_url( 'admin.php?page=simply-static-generate' );
                }
                return $submenu_file;
            }, 10, 2 );

            // Force the Tools menu open via JS when on any SS page (handles WP menu state conflicts).
            if ( isset( $_GET['page'] ) && strpos( $_GET['page'], 'simply-static' ) === 0 ) {
                add_action( 'admin_footer', function () {
                    ?>
                    <script type="text/javascript">
                        (function(){
                            // Remove active state from the hidden SS top-level menu.
                            var ssMenu = document.getElementById('toplevel_page_simply-static-generate');
                            if (ssMenu) {
                                ssMenu.className = ssMenu.className
                                    .replace(/wp-has-current-submenu/g, 'wp-not-current-submenu')
                                    .replace(/wp-menu-open/g, '');
                            }
                            // Add active/open state to the Tools menu.
                            var toolsMenu = document.getElementById('menu-tools');
                            if (toolsMenu) {
                                toolsMenu.className = toolsMenu.className
                                    .replace(/wp-not-current-submenu/g, '')
                                    .replace(/wp-menu-open/g, '');
                                toolsMenu.className += ' wp-has-current-submenu wp-menu-open';
                            }
                        })();
                    </script>
                    <?php
                } );
            }
        }
    }

    public function maybe_disable_admin_canonical() {
        // Only run in admin and on Simply Static pages.
        if ( ! is_admin() ) {
            return;
        }
        $page      = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
        $our_pages = array(
                'simply-static-generate',
                'simply-static-settings',
                'simply-static-diagnostics',
                'simply-static-forms',
                'simply-static-builds',
        );
        if ( in_array( $page, $our_pages, true ) ) {
            // Remove the core canonical URL handler that uses history.replaceState on admin pages.
            remove_action( 'admin_head', 'wp_admin_canonical_url' );
        }
    }

	/**
	 * Return the small settings subset required by the Generate UI.
	 *
	 * @param array $settings Complete plugin settings.
	 * @return array
	 */
	public function get_generate_only_settings( $settings ) {
		$settings = is_array( $settings ) ? $settings : array();
		$integrations = isset( $settings['integrations'] ) && is_array( $settings['integrations'] )
			? array_values( array_map( 'sanitize_key', array_filter( $settings['integrations'], 'is_scalar' ) ) )
			: array();

		return array(
			'debugging_mode' => false,
			'integrations'   => $integrations,
		);
	}

	/**
	 * Enforce the capability boundary on the localized admin bootstrap object.
	 *
	 * This is intentionally applied after extension filters and after Pro and
	 * multisite data are added so restricted values cannot be reintroduced.
	 *
	 * @param array $args                  Bootstrap arguments.
	 * @param array $all_settings          Complete plugin settings.
	 * @param bool  $can_manage_settings   Whether settings are accessible.
	 * @param bool  $can_view_activity_log Whether activity logs are accessible.
	 * @param bool  $can_view_diagnostics  Whether diagnostics are accessible.
	 * @return array
	 */
	public function apply_admin_bootstrap_capability_boundary( $args, $all_settings, $can_manage_settings, $can_view_activity_log, $can_view_diagnostics, $form_pages = array() ) {
		$args = is_array( $args ) ? $args : array();
		// A settings-args filter may deliberately reduce an administrator's
		// effective access (for example, Pro's password-gated operations mode).
		// Never promote that explicit denial back to full access when this
		// boundary is re-applied after extensions add their bootstrap data.
		$filter_allows_settings = ! array_key_exists( 'can_manage_settings', $args ) || (bool) $args['can_manage_settings'];
		$can_manage_settings = (bool) $can_manage_settings && $filter_allows_settings;
		$can_view_activity_log = (bool) $can_view_activity_log;
		$can_view_diagnostics = (bool) $can_view_diagnostics;

		$args['can_manage_settings'] = $can_manage_settings;
		$args['can_view_activity_log'] = $can_view_activity_log;
		$args['can_view_diagnostics'] = $can_view_diagnostics;

		if ( $can_manage_settings ) {
			return $args;
		}

		$allowed_pages = $can_view_diagnostics ? array( '/', '/diagnostics' ) : array( '/' );
		$allowed_pages = array_merge( $allowed_pages, $form_pages );
		$args = Util::remove_sensitive_options( $args );
		$args['can_manage_settings'] = false;
		$args['can_view_activity_log'] = $can_view_activity_log;
		$args['can_view_diagnostics'] = $can_view_diagnostics;
		$args['current_settings'] = $this->get_generate_only_settings( $all_settings );
		$args['allowed_pages'] = array_values( array_intersect(
			isset( $args['allowed_pages'] ) && is_array( $args['allowed_pages'] ) ? $args['allowed_pages'] : array(),
			$allowed_pages
		) );
		$args['home_path'] = '';
		$args['admin_email'] = '';
		$args['temp_files_dir'] = '';

		$connection_status = isset( $args['connect'] ) && is_array( $args['connect'] ) && ! empty( $args['connect']['is_connected'] );
		$has_connection_status = isset( $args['connect'] );

		unset(
			$args['log_file'],
			$args['debug_file'],
			$args['debug_log_url'],
			$args['local_dir'],
			$args['form_connection_url'],
			$args['studio_migrate_active'],
			$args['studio_migrate_url'],
			$args['sites'],
			$args['selectable_sites'],
			$args['connect']
		);

		if ( $has_connection_status ) {
			$args['connect'] = array( 'is_connected' => $connection_status );
		}

		return $args;
	}

	/**
	 * Register the JSX runtime on WordPress versions that do not provide it.
	 *
	 * WordPress added this script handle in 6.6. Feature detection also avoids
	 * replacing a compatible runtime registered by WordPress or Gutenberg.
	 */
	public function register_react_jsx_runtime_polyfill() {
		if ( wp_script_is( 'react-jsx-runtime', 'registered' ) ) {
			return;
		}

		wp_register_script(
			'react-jsx-runtime',
			SIMPLY_STATIC_URL . '/assets/react-jsx-runtime.js',
			array( 'react' ),
			SIMPLY_STATIC_VERSION,
			true
		);
	}

    /** Dashboard form routes contributed by installed integrations, scoped to this user and site. */
    public static function get_dashboard_form_pages() {
        if ( is_network_admin() ) {
            return array();
        }
        $pages = array();
        foreach ( (array) apply_filters( 'ss_dashboard_form_capabilities', array() ) as $route => $capability ) {
            if ( in_array( $route, array( '/form-connections', '/form-entries' ), true ) &&
                is_string( $capability ) && '' !== $capability && current_user_can( $capability ) ) {
                $pages[ $route ] = $capability;
            }
        }
        return $pages;
    }

    /** Pro supplies the definition-management capability when Builds is available on this site. */
    public static function get_dashboard_build_capability() {
        $cap = apply_filters( 'ss_dashboard_build_capability', null );
        return ! is_network_admin() && is_string( $cap ) && '' !== $cap && current_user_can( $cap ) ? $cap : null;
    }

    public function add_settings_scripts() {
        $screen  = get_current_screen();
        $options = Options::reinstance();
		$settings_capability = apply_filters( 'ss_user_capability', 'manage_options', 'settings' );
		$activity_capability = apply_filters( 'ss_user_capability', 'manage_options', 'activity-log' );
		$diagnostics_capability = apply_filters( 'ss_user_capability', 'manage_options', 'diagnostics' );
		$can_manage_settings = current_user_can( $settings_capability );
		$can_view_activity_log = current_user_can( $activity_capability );
		$can_view_diagnostics = current_user_can( $diagnostics_capability );
		$generate_only_pages = $can_view_diagnostics ? array( '/', '/diagnostics' ) : array( '/' );

        $form_pages = array_keys( self::get_dashboard_form_pages() );
        $extension_pages = $form_pages;
        if ( self::get_dashboard_build_capability() ) {
            $extension_pages[] = '/builds';
        }
        $generate_only_pages = array_merge( $generate_only_pages, $extension_pages );

        // Load the asset manifest generated by wp-scripts for content-hash based cache busting.
        $asset_file = SIMPLY_STATIC_PATH . '/src/admin/build/index.asset.php';
        $asset      = file_exists( $asset_file ) ? require $asset_file : array( 'dependencies' => array(), 'version' => SIMPLY_STATIC_VERSION );

        // Merge explicit dependencies with those from the asset manifest.
        $dependencies = array_unique( array_merge(
                $asset['dependencies'],
                array(
                        'wp-api',
                        'wp-components',
                        'wp-element',
                        'wp-api-fetch',
                        'wp-data',
                        'wp-i18n',
                        'wp-block-editor',
                        'react',
                        'react-dom',
                        'react-jsx-runtime',
                )
        ) );

        $asset_version = isset( $asset['version'] ) ? $asset['version'] : SIMPLY_STATIC_VERSION;

		$this->register_react_jsx_runtime_polyfill();



        // Determine initial screen.
        $initial = '/';

        if ( 'simply-static_page_simply-static-settings' === $screen->base ) {
            $initial = '/general';
        }

        // Maybe switch to Diagnostics.
        if ( str_ends_with( $screen->base, '_page_simply-static-diagnostics' ) ) {
            $initial = '/diagnostics';
        }

		// Only settings administrators receive the complete settings payload.
		// Generate-only users need a tiny, credential-free subset for UI state.
		$all_settings = $this->get_settings();
		$current_settings = $all_settings;
		$temp_dir = '';
		$fetch_pool = array();
		if ( $can_manage_settings ) {
			require_once dirname( __DIR__, 2 ) . '/tasks/class-ss-fetch-pool.php';
			$fetch_pool = array(
				'unavailable' => Fetch_Pool::unavailable_reason(),
				'filtered'    => has_filter( 'simply_static_fetch_concurrency' ) || defined( 'SIMPLY_STATIC_FETCH_CONCURRENCY' ),
			);
			// Check if the configured directory exists, creating it if necessary.
			$temp_dir = Util::get_temp_dir();
		} else {
			$current_settings = $this->get_generate_only_settings( $all_settings );
		}

        // Determine if the UAM integration is enabled (supports Pro override)
        $uam_enabled = false;
        try {
            $uam_object = Plugin::instance()->get_integration( 'ss-uam' );
            if ( $uam_object && method_exists( $uam_object, 'is_enabled' ) ) {
                $uam_enabled = (bool) $uam_object->is_enabled();
            }
        } catch ( \Throwable $e ) {
            $uam_enabled = false;
        }

        // Compute default allowed pages (Free baseline). Pro/UAM may override via filter below.
		$allowed_pages_default = $can_manage_settings ? array(
                '/',
                '/diagnostics',
                '/general',
                '/deployment',
                '/forms',
                '/search',
                '/optimize',
                '/basic-auth',
                '/hide-wp',
                '/workflow',
                '/utilities',
                '/integrations',
                '/debug',
		) : $generate_only_pages;
        if ( $can_manage_settings ) {
            $allowed_pages_default = array_merge( $allowed_pages_default, $extension_pages );
        }

        // Let integrations (e.g., UAM in Pro) refine the allowed pages list. They may also add '/uam'.
		$allowed_pages = apply_filters( 'ss_allowed_pages', $allowed_pages_default, $all_settings );
		if ( ! is_array( $allowed_pages ) ) {
			$allowed_pages = $allowed_pages_default;
		}
		if ( ! $can_manage_settings ) {
			$allowed_pages = array_values( array_intersect( $allowed_pages, $generate_only_pages ) );
		}
        $can_export_languages = $this->can_show_languages();

        $args = apply_filters(
                'ss_settings_args',
                array(
                        'screen'           => 'simplystatic-settings',
                        'integration_logos_url' => SIMPLY_STATIC_URL . '/assets/integrations',
                        'version'          => SIMPLY_STATIC_VERSION,
                        'logo'             => apply_filters( 'ss_admin_logo', add_query_arg( 'ver', $asset_version, SIMPLY_STATIC_URL . '/assets/simply-static-sign.svg' ) ),
                        'plan'             => 'free',
                        'initial'          => $initial,
                        'home'             => home_url(),
                        'link_formats'     => Options::get_link_format_options(),
                        'fetch_pool'       => $fetch_pool,
                        'static_site_url'  => apply_filters( 'ss_enable_view_static_site_link', true ) ? esc_url_raw( Util::get_static_site_url(), array( 'http', 'https' ) ) : '',
                        'can_generate'     => current_user_can( apply_filters( 'ss_user_capability', 'publish_pages', 'generate' ) ),
						'home_path'        => $can_manage_settings ? get_home_path() : '',
						'admin_email'      => $can_manage_settings ? get_bloginfo( 'admin_email' ) : '',
                        'temp_files_dir'   => $temp_dir,
                        'blog_id'          => get_current_blog_id(),
						'is_network'       => is_network_admin(),
						'is_multisite'     => is_multisite(),
                        'need_upgrade'     => 'no',
                        'builds'           => array(),
                        'languages'        => $this->get_languages(),
                        'can_export_languages' => $can_export_languages,
						'can_manage_settings' => $can_manage_settings,
						'can_view_activity_log' => $can_view_activity_log,
						'can_view_diagnostics' => $can_view_diagnostics,
                        'hidden_settings'  => apply_filters( 'ss_hidden_settings', array() ),
						'allow_studio_deployment_settings' => apply_filters( 'ss_allow_studio_deployment_settings', false, $all_settings ),
                        'last_export_end'  => $options->get( 'archive_end_time' ),
                    // Build integrations as an associative array keyed by integration ID
                    // to make lookups reliable in the admin app (no numeric reindexing).
                        'integrations'     => ( function () {
                            $out   = array();
                            $items = Plugin::instance()->get_integrations(); // [ id => class ]
                            foreach ( $items as $id => $class ) {
                                $object = new $class();
                                $js     = $object->js_object();
                                // Ensure the id is present and matches the key
                                $js['id']   = isset( $js['id'] ) && $js['id'] ? $js['id'] : $id;
                                $out[ $id ] = $js;
                            }

                            $active_plugins = array_filter( get_plugins(), 'is_plugin_active', ARRAY_FILTER_USE_KEY );
                            return $out + Form_Provider_Catalog::cards( $active_plugins );
                        } )(),
                    // Add the current settings to the args
                        'current_settings' => $current_settings,
                        'allowed_pages'    => $allowed_pages,
                        'uam_enabled'      => $uam_enabled,
                )
        );

		// Filters can extend the bootstrap object, but cannot promote a
		// generate-only user to a settings administrator or restore secrets.
		$args = $this->apply_admin_bootstrap_capability_boundary(
			$args,
			$all_settings,
			$can_manage_settings,
			$can_view_activity_log,
			$can_view_diagnostics,
			$extension_pages
		);

        if ( defined( 'SIMPLY_STATIC_PRO_VERSION' ) ) {
            // Mark plan as Pro when the Pro plugin is active so the admin UI can enable Pro-only features/toggles.
            $args['plan']        = 'pro';
            $args['version_pro'] = SIMPLY_STATIC_PRO_VERSION;
            if ( ! defined( 'SIMPLY_STATIC_PRO_DASHBOARD_API_VERSION' ) && ! defined( 'SSS_VERSION' ) && current_user_can( 'update_plugins' )
                && version_compare( SIMPLY_STATIC_PRO_VERSION, Pro_Compatibility::required_pro_version( SIMPLY_STATIC_VERSION ), '>=' ) ) {
                $args['pro_dashboard_update_url'] = network_admin_url( 'update-core.php' );
            }

            // Pass in additional data.
            $data = get_option( 'fs_accounts' );

            if ( ! empty( $data['plugin_data']['simply-static-pro'] ) ) {
                if ( isset( $data['plugin_data']['simply-static-pro']['connectivity_test'] ) ) {
                    $args['connect'] = $data['plugin_data']['simply-static-pro']['connectivity_test'];
                }
            }
        }

        if ( defined( 'SSS_VERSION' ) ) {
            $args['version_studio'] = SSS_VERSION;
        }

        $args['woocommerce_addon_active'] = class_exists( \Simply_Static_WooCommerce\Integrations::class, false );

        // Multisite?
		if ( is_multisite() && current_user_can( 'manage_network_options' ) && function_exists( 'get_sites' ) ) {
            $sites            = [];
            $selectable_sites = [];
            // Allow filtering of get_sites() args, e.g., to set 'number' => 0 to list all sites.
            $public_sites_args = apply_filters( 'ss_multisite_get_sites_args', [ 'public' => true ], 'settings_sites' );
            $public_sites      = get_sites( $public_sites_args );

            if ( $public_sites ) {
                foreach ( $public_sites as $site ) {
                    $sites[] = [
                            'blog_id'          => $site->blog_id,
                            'name'             => wp_specialchars_decode( $site->blogname, ENT_QUOTES | ENT_HTML5 ),
                            'url'              => $site->siteurl,
                            'settings_url'     => esc_url( get_admin_url( $site->blog_id ) . 'admin.php?page=simply-static-settings' ),
                            'activity_log_url' => esc_url( get_admin_url( $site->blog_id ) . 'admin.php?page=simply-static-generate' )
                    ];

                    if ( $site->blog_id != get_current_blog_id() ) {
                        $selectable_sites[] = [
                                'blog_id' => $site->blog_id,
                                'name'    => wp_specialchars_decode( $site->blogname, ENT_QUOTES | ENT_HTML5 ),
                        ];
                    }
                }
            }

            $args['sites']            = $sites;
            $args['selectable_sites'] = $selectable_sites;
        }

        // Check if debug log exists.
        $debug_file = Util::get_debug_log_filename();

		if ( $can_manage_settings && file_exists( $debug_file ) ) {
            $uploads_dir       = wp_upload_dir();
            $simply_static_dir = $uploads_dir['baseurl'] . DIRECTORY_SEPARATOR . 'simply-static' . DIRECTORY_SEPARATOR;
            $args['log_file']  = $simply_static_dir . $options->get( 'encryption_key' ) . '-debug.txt';
        }

        // Maybe show migration notice.
        $version = $options->get( 'version' );

        if ( floatval( $version ) < floatval( '3.0.4' ) ) {
            $args['need_upgrade'] = 'yes';
        }

        // Forms enabled?
        if ( ! empty( $options->get( 'use_forms' ) ) ) {
            if ( ! has_filter( 'ss_dashboard_form_capabilities' ) ) {
                $args['form_connection_url'] = esc_url( get_admin_url() . 'post-new.php?post_type=ssp-form' );
            }
        }

        // Studio migration plugin status.
        $studio_migrate_slug          = 'simply-static-studio-backup-migrate/simply-static-studio-backup-migrate.php';
        $args['studio_migrate_active'] = is_plugin_active( $studio_migrate_slug );
        $args['studio_migrate_url']    = admin_url( 'tools.php?page=studio-backup' );

		// Re-apply the generate-only boundary after all core and Pro extensions
		// have contributed data to the bootstrap object.
		$args = $this->apply_admin_bootstrap_capability_boundary(
			$args,
			$all_settings,
			$can_manage_settings,
			$can_view_activity_log,
			$can_view_diagnostics,
			$form_pages
		);

        $active_form_pages = array_values( array_intersect( $form_pages, $args['allowed_pages'] ) );
        // The standalone entry point for form-only roles must not expose other workspace routes.
        if ( 'toplevel_page_simply-static-forms' === $screen->base ) {
            $args['allowed_pages'] = $active_form_pages;
        }
        if ( str_ends_with( $screen->base, '_page_simply-static-forms' ) ) {
            $args['initial'] = $active_form_pages[0] ?? '/';
        }
        if ( str_ends_with( $screen->base, '_page_simply-static-builds' ) && in_array( '/builds', $args['allowed_pages'], true ) ) {
            $args['initial'] = '/builds';
            if ( 'toplevel_page_simply-static-builds' === $screen->base ) {
                $args['allowed_pages'] = array( '/builds' );
            }
        }
        do_action( 'ss_dashboard_enqueue_form_screens', $active_form_pages );
        if ( $args['can_manage_settings'] && ! is_network_admin() ) {
            /**
             * Load add-on Settings UI before the dashboard bundle. Add the route via
             * ss_allowed_pages, then enqueue its wp-hooks script only if the final
             * list includes it. The add-on owns its settings and save permissions.
             *
             * @param string[] $allowed_pages Allowed dashboard paths for this user.
             */
            do_action( 'ss_dashboard_enqueue_settings_screens', $args['allowed_pages'] );
        }
        wp_enqueue_script( 'simplystatic-settings', SIMPLY_STATIC_URL . '/src/admin/build/index.js', $dependencies, $asset_version, true );
        wp_localize_script( 'simplystatic-settings', 'options', $args );

        // Make the blocks translatable.
        if ( function_exists( 'wp_set_script_translations' ) ) {
            wp_set_script_translations( 'simplystatic-settings', 'simply-static', SIMPLY_STATIC_PATH . '/languages' );
        }

        wp_enqueue_style( 'simplystatic-settings-style', SIMPLY_STATIC_URL . '/src/admin/build/index.css', array( 'wp-components' ), $asset_version );
        wp_style_add_data( 'simplystatic-settings-style', 'rtl', 'replace' );
    }

    /**
     * Get active multilingual languages for the admin app.
     *
     * @return array
     */
    private function get_languages() {
        if ( ! $this->can_show_languages() ) {
            return array();
        }

        $languages = array();

        $wpml_languages = apply_filters( 'wpml_active_languages', null, array(
                'skip_missing' => 0,
                'orderby'      => 'code',
        ) );

        if ( empty( $wpml_languages ) && function_exists( 'icl_get_languages' ) ) {
            $wpml_languages = icl_get_languages( 'skip_missing=0&orderby=code' );
        }

        if ( is_array( $wpml_languages ) && ! empty( $wpml_languages ) ) {
            foreach ( $wpml_languages as $code => $language ) {
                $languages[] = array(
                        'label' => ! empty( $language['native_name'] ) ? $language['native_name'] : $this->get_language_label( $code ),
                        'value' => ! empty( $language['language_code'] ) ? $language['language_code'] : $code,
                );
            }
        } else if ( $this->is_wpml_active() ) {
            $wpml_settings = get_option( 'icl_sitepress_settings' );

            if ( is_array( $wpml_settings ) && ! empty( $wpml_settings['active_languages'] ) && is_array( $wpml_settings['active_languages'] ) ) {
                foreach ( $wpml_settings['active_languages'] as $code => $language ) {
                    $language = is_string( $language ) ? $language : $code;

                    if ( is_numeric( $language ) || empty( $language ) ) {
                        continue;
                    }

                    $languages[] = array(
                            'label' => $this->get_language_label( $language ),
                            'value' => $language,
                    );
                }
            } else if ( defined( 'ICL_LANGUAGE_CODE' ) ) {
                $languages[] = array(
                        'label' => $this->get_language_label( ICL_LANGUAGE_CODE ),
                        'value' => ICL_LANGUAGE_CODE,
                );
            }
        } else if ( function_exists( 'pll_the_languages' ) ) {
            $polylang_languages = pll_the_languages( array( 'raw' => 1 ) );

            if ( is_array( $polylang_languages ) ) {
                foreach ( $polylang_languages as $language ) {
                    $languages[] = array(
                            'label' => ! empty( $language['name'] ) ? $language['name'] : $language['slug'],
                            'value' => $language['slug'],
                    );
                }
            }
        } else {
            $trp_settings = get_option( 'trp_settings' );

            if ( is_array( $trp_settings ) && ! empty( $trp_settings['publish-languages'] ) && is_array( $trp_settings['publish-languages'] ) ) {
                foreach ( $trp_settings['publish-languages'] as $language ) {
                    $languages[] = array(
                            'label' => $this->get_language_label( $language ),
                            'value' => $language,
                    );
                }
            }
        }

        if ( empty( $languages ) ) {
            $current_language = $this->get_current_language();

            if ( ! empty( $current_language ) ) {
                $languages[] = array(
                        'label' => $this->get_language_label( $current_language ),
                        'value' => $current_language,
                );
            }
        }

        return apply_filters( 'ss_admin_languages', $this->normalize_languages( $languages ) );
    }

    /**
     * Check whether WPML appears to be active.
     *
     * @return bool
     */
    private function is_wpml_active() {
        return defined( 'ICL_SITEPRESS_VERSION' ) || defined( 'ICL_LANGUAGE_CODE' ) || has_filter( 'wpml_active_languages' );
    }

    /**
     * Check whether language export options should be exposed to the admin app.
     *
     * @return bool
     */
    private function can_show_languages() {
        if ( ! function_exists( 'is_plugin_active' ) ) {
            include_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $has_multilingual_plugin = is_plugin_active( 'sitepress-multilingual-cms/sitepress.php' ) ||
                                   is_plugin_active( 'polylang/polylang.php' ) ||
                                   is_plugin_active( 'polylang-pro/polylang.php' ) ||
                                   is_plugin_active( 'translatepress-multilingual/index.php' );

        if ( ! apply_filters( 'ss_has_language_export_provider', $has_multilingual_plugin ) ) {
            return false;
        }

        $settings = get_option( 'simply-static' );

        if ( is_array( $settings ) && array_key_exists( 'integrations', $settings ) ) {
            return is_array( $settings['integrations'] ) && in_array( 'multilingual', $settings['integrations'], true );
        }

        return true;
    }

    /**
     * Check whether a multilingual plugin appears to be active.
     *
     * @return bool
     */
    private function has_multilingual_plugin() {
        if ( $this->is_wpml_active() || function_exists( 'pll_the_languages' ) ) {
            return true;
        }

        $trp_settings = get_option( 'trp_settings' );

        return is_array( $trp_settings );
    }

    /**
     * Get the currently active language code.
     *
     * @return string
     */
    private function get_current_language() {
        if ( defined( 'ICL_LANGUAGE_CODE' ) ) {
            return ICL_LANGUAGE_CODE;
        }

        if ( function_exists( 'pll_current_language' ) ) {
            $language = pll_current_language( 'slug' );

            if ( $language ) {
                return $language;
            }
        }

        return substr( get_locale(), 0, 2 );
    }

    /**
     * Normalize language rows and remove duplicates.
     *
     * @param array $languages Languages.
     *
     * @return array
     */
    private function normalize_languages( $languages ) {
        $normalized = array();

        foreach ( $languages as $language ) {
            if ( empty( $language['value'] ) ) {
                continue;
            }

            $value = sanitize_key( $language['value'] );

            if ( isset( $normalized[ $value ] ) ) {
                continue;
            }

            $normalized[ $value ] = array(
                    'label' => ! empty( $language['label'] ) ? $language['label'] : $value,
                    'value' => $value,
            );
        }

        return array_values( $normalized );
    }

    /**
     * Get a readable label for a language code.
     *
     * @param string $language Language code.
     *
     * @return string
     */
    private function get_language_label( $language ) {
        if ( function_exists( 'locale_get_display_name' ) ) {
            $label = locale_get_display_name( $language, get_locale() );

            if ( $label ) {
                return $label;
            }
        }

        return $language;
    }

    public function render_settings() {
        ?>
        <div id="simplystatic-settings"></div>
        <?php
    }

	/**
	 * Validate the query parameters and capability for the GET cancel fallback.
	 *
	 * @param array $query Request query parameters.
	 * @return bool
	 */
	public function is_authorized_get_cancel_request( $query ) {
		$query = is_array( $query ) ? $query : array();
		$page = isset( $query['page'] ) ? sanitize_text_field( wp_unslash( $query['page'] ) ) : '';
		if ( 'simply-static-generate' !== $page ) {
			return false;
		}

		$cancel = isset( $query['cancel-export'] ) ? sanitize_text_field( wp_unslash( $query['cancel-export'] ) ) : '';
		if ( 'true' !== $cancel ) {
			return false;
		}

		$nonce = isset( $query['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $query['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'simply-static-cancel-export' ) ) {
			return false;
		}

		return current_user_can( apply_filters( 'ss_user_capability', 'publish_pages', 'generate' ) );
	}

    /**
     * Fallback: handle cancel export via URL param when REST API is unavailable.
     * Example: /wp-admin/admin.php?page=simply-static-generate&cancel-export=true
     */
    public function maybe_handle_cancel_export() {
        // Only run in admin and on our Generate page.
        if ( ! is_admin() ) {
            return;
        }
		if ( ! $this->is_authorized_get_cancel_request( $_GET ) ) {
			return;
		}

        // Trigger same actions as REST endpoint without relying on REST.
        $blog_id = 0;
        do_action( 'ss_before_perform_archive_action', $blog_id, 'cancel', Plugin::instance()->get_archive_creation_job() );
        Plugin::instance()->cancel_static_export();
        do_action( 'ss_after_perform_archive_action', $blog_id, 'cancel', Plugin::instance()->get_archive_creation_job() );

        // Redirect to remove the query parameter and avoid re-triggering on refresh.
		$redirect_url = remove_query_arg( array( 'cancel-export', '_wpnonce' ) );
        wp_safe_redirect( $redirect_url );
        exit;
    }

    /**
     * Delegate legacy callers to the canonical REST controller.
     *
	 * @deprecated REST routes are owned by Admin_Rest.
     * @return void
     */
    public function rest_api_init() {
        Admin_Rest::get_instance()->rest_api_init();
    }

    public function check_if_can_run_export() {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->check_if_can_run_export();
    }

    /**
     * Get settings via Rest API.
     *
     * @deprecated 2.0.3 Moved to Admin_Rest::get_settings(). This is a thin wrapper for BC.
     * @return array
     */
    public function get_settings() {
        return Admin_Rest::get_instance()->get_settings();
    }

    /**
     * Return settings sanitized for export: remove site-specific/sensitive options.
     * Uses filterable list from get_export_excluded_options().
     *
     * @return false|string
     */
    public function get_settings_export() {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->get_settings_export();
    }

    /**
     * Get System Status via Rest API.
     *
     * @return array[]
     */
    public function get_system_status() {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->get_system_status();
    }

    /**
     * Clear transient for diagnostics.
     *
     * @return string
     */
    public function reset_diagnostics() {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->reset_diagnostics();
    }

    /**
     * All diagnostics passed?
     *
     * @return false|string
     */
    public function check_system_status_passed() {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->check_system_status_passed();
    }

    /**
     * Save settings via REST API.
     *
     * @deprecated 2.0.3 Moved to Admin_Rest::save_settings(). This is a thin wrapper for BC.
     * @param object $request The REST request.
     * @return false|string JSON-encoded response
     */
    public function save_settings( $request ) {
        return Admin_Rest::get_instance()->save_settings( $request );
    }

    /**
     * Return a list of admin-only plugin slugs (directory names) that should never be
     * included in the Enhanced Crawl "Plugins to Include" setting.
     *
     * These are typically development or admin utilities that don't add front-end assets
     * relevant to the static export. Keep the defaults conservative; site owners and
     * integrations can extend/override via the `ss_admin_only_plugins` filter.
     *
     * Example values: query-monitor, debug-bar, health-check, user-switching, wp-crontrol
     *
     * @return string[] Array of plugin directory slugs.
     */
    private function get_admin_only_plugins() {
        $defaults = array(
                'advanced-custom-fields',
                'secure-custom-fields',
                'query-monitor',
                'debug-bar',
                'health-check',
                'user-switching',
                'wp-crontrol',
                'theme-check',
                'regenerate-thumbnails',
                'wp-migrate-db',
                'wp-migrate-db-pro',
                'wp-staging',
                'wp-staging-pro',
                'rollback',
                'wp-rollback',
                'classic-editor',
                'artiss-transient-cleaner',
                'updraftplus',
                'user-switchting',
                'view-admin-as',
                'wp-beta-tester',
                'wp-downgrade',
                'wp-rest-cache',
                'wp-reset',
                'wpvidid-backuprestore',
                'duplicate-post'
        );

        /**
         * Filter the list of admin-only plugin slugs that should be excluded from Enhanced Crawl.
         *
         * @param string[] $defaults Directory slugs of admin-only plugins.
         */
        $list = apply_filters( 'ss_admin_only_plugins', $defaults );

        if ( ! is_array( $list ) ) {
            return $defaults;
        }
        // Sanitize values to simple slugs.
        $list = array_map( 'sanitize_title', array_filter( array_map( 'strval', $list ) ) );

        return array_values( array_unique( $list ) );
    }

    /**
     * Return a filterable list of option keys that should not be included in exported settings JSON.
     *
     * @return string[]
     */
    private function get_export_excluded_options() {
        $defaults = array(
                'temp_files_dir',
                'local_dir',
                'http_basic_auth_username',
                'http_basic_auth_password',
                'tiiny_email',
                'cdn_pull_zone',
                'cdn_storage_zone',
                'github_repository',
                'aws_bucket',
                's3_bucket',
                'algolia_index',
                'sftp_folder',
				'ftp_folder',
                'archive_status_messages',
                'pages_status',
                'archive_name',
                'archive_start_time',
                'archive_end_time',
                'http_basic_auth_on',
                'plugins_to_include',
                'themes_to_include',
                'ss_single_pages',
        );

        /**
         * Filter the list of option keys excluded from settings export.
         *
         * @param string[] $defaults Option keys to exclude from export.
         */
        $list = apply_filters( 'ss_export_excluded_options', $defaults );
        if ( ! is_array( $list ) ) {
            return $defaults;
        }
        $list = array_map( 'sanitize_key', array_filter( array_map( 'strval', $list ) ) );

        return array_values( array_unique( $list ) );
    }

    /**
     * Get public taxonomies for settings UI.
     *
     * @return array
     */
    public function get_taxonomies() {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->get_taxonomies();
    }

    /**
     * Reset settings to default values via rest API.
     *
     * @param object $request given request.
     *
     * @return false|string
     */
    public function reset_settings( $request ) {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->reset_settings( $request );
    }


    /**
     * Reset database via rest API.
     *
     * @return false|string
     */
    public function reset_database() {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->reset_database();
    }

    /**
     * Reset the background queue (delete all batches, status, locks and clear cron).
     * Useful when the export is stuck with message: "There is already an export running".
     *
     * @return false|string
     */
    public function reset_background_queue() {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->reset_background_queue();
    }

    /**
     * Save settings via rest API from another subsite in the network.
     *
     * @param object $request given request.
     *
     * @return false|string
     */
    public function update_from_network( $request ) {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->update_from_network( $request );
    }

    /**
     * Get pages for settings.
     * @return array
     */
    public function get_pages() {
        $args = array(
                'post_type'   => 'page',
                'post_status' => 'publish',
                'numberposts' => - 1,
        );

        $pages = get_posts( $args );

        // Build selectable pages array.
        $selectable_pages = array();

        foreach ( $pages as $page ) {
            $selectable_pages[] = array( 'label' => $page->post_title, 'value' => $page->ID );
        }

        return $selectable_pages;
    }

    /**
     * Get pages slugs for settings.
     * @return array
     */
    public function get_pages_slugs() {
        $args = array(
                'post_type'   => 'page',
                'post_status' => 'publish',
                'numberposts' => - 1,
        );

        $pages = get_posts( $args );

        // Build selectable pages array.
        $selectable_pages = array();

        foreach ( $pages as $page ) {
            $permalink = get_permalink( $page->ID );

            $selectable_pages[] = array( 'label' => $page->post_title, 'value' => $permalink );
        }

        return $selectable_pages;
    }

    /**
     * Migrate settings via rest API.
     *
     * @return false|string
     */
    public function migrate_settings() {
        Migrate_Settings::migrate();

        return json_encode( [ 'status' => 200, 'message' => "Ok" ] );
    }

    /**
     * Clear log file.
     *
     * @return false|string
     */
    public function clear_log() {
        Util::clear_debug_log();

        return json_encode( [ 'status' => 200, 'message' => "Ok" ] );
    }

    /**
     * Get Activity Log.
     *
     * @return false|string
     */
    public function get_activity_log( $request ) {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->get_activity_log( $request );
    }

    /**
     * Get Export Log
     *
     * @return false|string
     */
    public function get_export_log( $request ) {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->get_export_log( $request );
    }

    /**
     * Get Export Type
     *
     * @return false|string
     */
    public function get_export_type() {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->get_export_type();
    }

    /**
     * Start Export
     *
     * @return false|string
     */
    public function start_export( $request ) {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->start_export( $request );
    }

    /**
     * Cancel Export
     *
     * @return false|string
     */
    public function cancel_export( $request ) {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->cancel_export( $request );
    }

    /**
     * Clear temporary, generated static files via REST.
     *
     * @return false|string JSON-encoded response
     */
    public function clear_temp_files() {
        // Moved to Admin_Rest; keep as thin BC wrapper.
        return Admin_Rest::get_instance()->clear_temp_files();
    }

    /**
     * Is running
     *
     * @return false|string
     */
    public function is_running( $request ) {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->is_running( $request );
    }

    /**
     * Pause Export
     *
     * @return false|string
     */
    public function pause_export( $request ) {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->pause_export( $request );
    }

    /**
     * Resume Export
     *
     * @return false|string
     */
    public function resume_export( $request ) {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->resume_export( $request );
    }

    /**
     * Trigger CRON for specific site
     *
     * @return false|string
     */
    public function trigger_cron( $request ) {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->trigger_cron( $request );
    }

    /**
     * Get crawlers for JS
     *
     * @return false|string
     */
    public function get_crawlers() {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->get_crawlers();
    }

    public function get_sites() {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->get_sites();
    }

    /**
     * Return list of active plugins (id = plugin directory, label = plugin name)
     *
     * @return false|string
     */
    public function get_active_plugins() {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->get_active_plugins();
    }

    /**
     * Return list of active theme slugs (child and parent if applicable)
     *
     * @return false|string
     */
    public function get_active_themes() {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->get_active_themes();
    }

    /**
     * Get post types for JS
     *
     * @return false|string
     */
    public function get_post_types() {
        // Deprecated: moved to Admin_Rest
        return Admin_Rest::get_instance()->get_post_types();
    }

    /**
     * Filter the default "View Site" admin bar link to point to the static site.
     * This is registered here so it remains active even if the Admin Bar integration is disabled.
     *
     * @param \WP_Admin_Bar $admin_bar
     *
     * @return void
     */
    public function filter_view_site_link( $admin_bar ) {
        // Allow disabling this behavior via filter.
        if ( ! apply_filters( 'ss_enable_view_static_site_link', true ) ) {
            return;
        }

        // Only proceed if admin bar is visible.
        if ( ! function_exists( 'is_admin_bar_showing' ) || ! is_admin_bar_showing() ) {
            return;
        }

        // Ensure we have the default node to modify.
        $node = $admin_bar->get_node( 'view-site' );
        if ( ! $node ) {
            return;
        }

        $target_url = Util::get_static_site_url();
        if ( $target_url === '' ) {
            return; // Nothing to change or not configured.
        }

        // Update node title and href.
        $node->title = __( 'View Static Site', 'simply-static' );
        $node->href  = esc_url( $target_url );
        // Open in a new tab for convenience and safety.
        if ( ! isset( $node->meta ) || ! is_array( $node->meta ) ) {
            $node->meta = [];
        }
        $node->meta['target'] = '_blank';
        $node->meta['rel']    = 'noopener noreferrer';

        $admin_bar->add_node( (array) $node );
    }

    /**
     * Return export progress for the browser tab title indicator.
     *
     * @return void
     */
    public function get_export_progress_title_status() {
        if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( $_POST['security'], 'ss-export-progress-title-nonce' ) ) {
            wp_die( esc_html__( 'Security check failed', 'simply-static' ) );
        }

        $cap_generate = apply_filters( 'ss_user_capability', 'publish_pages', 'generate' );
        if ( ! current_user_can( $cap_generate ) ) {
            wp_send_json_error( [ 'status' => 'forbidden' ], 403 );
        }

        try {
            $job      = Plugin::instance()->get_archive_creation_job();
            $progress = method_exists( $job, 'get_progress' ) ? $job->get_progress() : 0;
            $status   = 'idle';

            if ( method_exists( $job, 'is_running' ) && $job->is_running() ) {
                $status = 'running';
            } elseif ( method_exists( $job, 'is_paused' ) && $job->is_paused() ) {
                $status = 'waiting';
            }

            wp_send_json_success( [
                'status'   => $status,
                'progress' => $progress,
            ] );
        } catch ( \Throwable $e ) {
            wp_send_json_error( [ 'status' => 'error' ] );
        }
    }

    /**
     * Print the browser tab title progress indicator.
     *
     * This is intentionally independent from the Admin Bar integration so the
     * Command Center integration can provide the same background-export signal.
     *
     * @return void
     */
    public function print_export_progress_title_assets() {
        if ( ! is_user_logged_in() || ! $this->is_export_progress_title_enabled() ) {
            return;
        }

        $cap_generate = apply_filters( 'ss_user_capability', 'publish_pages', 'generate' );
        if ( ! current_user_can( $cap_generate ) ) {
            return;
        }

        $ajax_url     = admin_url( 'admin-ajax.php' );
        $nonce        = wp_create_nonce( 'ss-export-progress-title-nonce' );
        $title_prefix = esc_js( __( 'Simply Static', 'simply-static' ) );
        ?>
        <script id="ss-export-progress-title-js">
        (function(){
            if(window.simplyStaticExportProgressTitleLoaded) return;
            window.simplyStaticExportProgressTitleLoaded = true;

            var originalTitle = document.title;
			var pollTimer = null;

			function schedule(delay){
				if(pollTimer) window.clearTimeout(pollTimer);
				pollTimer = window.setTimeout(fetchStatus, delay);
			}

            function normalizeProgress(progress){
                progress = parseInt(progress, 10);
                if(isNaN(progress)) return 0;
                return Math.max(0, Math.min(100, progress));
            }

            function updateTitle(status, progress){
                progress = normalizeProgress(progress);
                if(status === 'running' || status === 'waiting'){
                    document.title = '(' + progress + '%) <?php echo $title_prefix; ?> - ' + originalTitle;
                    return;
                }
                document.title = originalTitle;
            }

            function fetchStatus(){
				if(document.hidden){
					schedule(30000);
					return;
				}
                var xhr = new XMLHttpRequest();
                xhr.open('POST','<?php echo esc_url( $ajax_url ); ?>');
                xhr.setRequestHeader('Content-Type','application/x-www-form-urlencoded; charset=UTF-8');
                xhr.onload = function(){
                    try{
                        var res = JSON.parse(xhr.responseText);
                        var data = res && res.data ? res.data : {};
						var status = data.status || 'idle';
						updateTitle(status, data.progress || 0);
						schedule(status === 'running' || status === 'waiting' ? 5000 : 30000);
					}catch(e){ schedule(60000); }
                };
				xhr.onerror = function(){ schedule(60000); };
                xhr.send('action=ss_export_progress_title_status&security=<?php echo esc_attr( $nonce ); ?>');
            }

            fetchStatus();
			document.addEventListener('visibilitychange', function(){
				if(!document.hidden) schedule(0);
			});
        })();
        </script>
        <?php
    }

    /**
     * Whether a toolbar integration should enable browser tab export progress.
     *
     * @return bool
     */
    private function is_export_progress_title_enabled() {
        $integrations = Options::instance()->get( 'integrations' );

		if ( null === $integrations ) {
            return true;
        }

        if ( ! is_array( $integrations ) ) {
            return false;
        }

        return in_array( 'ss-adminbar', $integrations, true ) || in_array( 'ss-command-center', $integrations, true );
    }

    /**
     * Free (no Pro): Show an upgrade notice in Network Admin if a multisite export lock is detected.
     */
    public function render_network_lock_upgrade_notice() {
        if ( defined( 'SIMPLY_STATIC_PRO_VERSION' ) ) {
            return; // Pro handles full UI.
        }
        if ( ! is_multisite() || ! function_exists( 'is_network_admin' ) || ! is_network_admin() ) {
            return;
        }
        $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
        if ( 'simply-static-settings' !== $page && 'simply-static-generate' !== $page ) {
            return;
        }
        $running = get_site_option( Plugin::SLUG . '_multisite_export_running', false );
        if ( empty( $running ) ) {
            return; // No lock set.
        }
        $upgrade_url = 'https://simplystatic.com/plugin/?utm_source=plugin&utm_medium=settings&utm_campaign=pro&utm_content=network-dashboard-export-lock-notice';
        ?>
        <div class="notice notice-info">
            <p>
                <?php echo esc_html__( 'A multisite export lock is currently set. Resetting the lock and using queued exports are available in Simply Static Pro.', 'simply-static' ); ?>
                <a href="<?php echo esc_url( $upgrade_url ); ?>" target="_blank"
                   rel="noopener noreferrer"><?php echo esc_html__( 'Learn more about Pro', 'simply-static' ); ?></a>
            </p>
        </div>
        <?php
    }

}
