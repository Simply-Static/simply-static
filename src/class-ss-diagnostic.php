<?php

namespace Simply_Static;

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Simply Static Diagnostic class
 *
 * Checks to ensure that the user's server and WP installation meet a set of
 * minimum requirements.
 */
class Diagnostic {

	/** @const */
	protected static $min_version = array(
		'php'  => '7.4',
		'curl' => '7.4'
	);

	/**
	 * Assoc. array of categories, and then functions to check
	 * @var array
	 */
	protected $checks = array();

	/**
	 * Assoc. array of results of the diagnostic check
	 * @var array
	 */
	public $results = array();

	/**
	 * List of incompatible plugins
	 * @var array
	 */
	public $incompatible_plugins = array();

	/**
	 * An instance of the options structure containing all options for this plugin
	 * @var Simply_Static\Options
	 */
	protected $options = null;

	public function __construct() {
		$this->options = Options::instance();
		$sections      = array(
			'urls'       => __( 'URLs', 'simply-static' ),
			'server'     => __( 'Server', 'simply-static' ),
			'wordpress'  => __( 'WordPress', 'simply-static' ),
			'plugins'    => __( 'Plugins', 'simply-static' ),
			'filesystem' => __( 'Filesystem', 'simply-static' ),
			'mysql'      => __( 'MySQL', 'simply-static' ),
		);

		$this->checks = array(
			$sections['urls']       => array(),
			$sections['server']     => array(
				__( 'PHP Version', 'simply-static' ) => $this->php_version(),
				__( 'Basic Auth', 'simply-static' )  => $this->check_basic_auth_status(),
				__( 'php-xml', 'simply-static' )     => $this->is_xml_active(),
				__( 'cURL', 'simply-static' )        => $this->has_curl(),
				__( 'Docker', 'simply-static' )      => $this->docker_environment_check(),
			),
			$sections['wordpress']  => array(
				__( 'Permalinks', 'simply-static' ) => $this->is_permalink_structure_set(),
				__( 'Indexable', 'simply-static' )  => $this->is_set_to_index(),
				__( 'Caching', 'simply-static' )    => $this->is_cache_set(),
				__( 'WP-CRON', 'simply-static' )    => $this->is_wp_cron_running(),
			),
			$sections['plugins']    => array(),
			$sections['filesystem'] => array(
				__( 'Temp dir readable', 'simply-static' )  => $this->is_temp_files_dir_readable(),
				__( 'Temp dir writable', 'simply-static' ) => $this->is_temp_files_dir_writeable(),
			),
			$sections['mysql']      => array(
				__( 'DELETE', 'simply-static' ) => $this->user_can_delete(),
				__( 'INSERT', 'simply-static' ) => $this->user_can_insert(),
				__( 'SELECT', 'simply-static' ) => $this->user_can_select(),
				__( 'CREATE', 'simply-static' ) => $this->user_can_create(),
				__( 'ALTER', 'simply-static' )  => $this->user_can_alter(),
				__( 'DROP', 'simply-static' )   => $this->user_can_drop(),
			)
		);

		if ( $this->options->get( 'destination_url_type' ) == 'absolute' ) {
			$this->checks[ $sections['urls'] ][ __( 'Destination URL', 'simply-static' ) ] = $this->is_destination_host_a_valid_url();
		}

		if ( $this->options->get( 'delivery_method' ) == 'local' ) {
			$this->checks[ $sections['filesystem'] ][ __( 'Local Dir', 'simply-static' ) ] = $this->is_local_dir_writeable();
		}

		$additional_urls = Util::string_to_array( $this->options->get( 'additional_urls' ) );

		foreach ( $additional_urls as $url ) {
			$this->checks[ $sections['urls'] ][ $url ] = $this->is_additional_url_valid( $url );
		}

		$additional_files = Util::string_to_array( $this->options->get( 'additional_files' ) );
		foreach ( $additional_files as $file ) {
			$this->checks[ $sections['filesystem'] ][ $file ] = $this->is_additional_file_valid( $file );
		}

		// Check if URLs checks are empty.
		if ( empty( $this->checks[ $sections['urls'] ] ) ) {
			unset( $this->checks[ $sections['urls'] ] );
		}

		// Check for incompatible plugins.
		$plugins           = get_plugins();
		$active_plugins    = Util::get_all_active_plugins();
		$plugin_count      = 0;
		$activated_plugins = array();

		foreach ( $active_plugins as $plugin ) {
			if ( isset( $plugins[ $plugin ] ) ) {
				$activated_plugins[] = $plugins[ $plugin ];
			}
		}

		$this->incompatible_plugins = apply_filters( 'ss_incompatible_plugins', $this->get_incompatible_plugins() );

		foreach ( $activated_plugins as $plugin ) {
			// Integrations can report their effective compatibility on this site.
			$check = apply_filters( 'ss_diagnostic_plugin_check_' . $plugin['TextDomain'], null );
			if ( is_array( $check ) && isset( $check['test'] ) ) {
				$this->checks[ $sections['plugins'] ][ $plugin['Name'] ] = $check;
				if ( ! $check['test'] ) {
					++$plugin_count;
				}
			} elseif ( in_array( $plugin['TextDomain'], $this->incompatible_plugins, true ) ) {
				$this->checks[ $sections['plugins'] ][ $plugin['Name'] ] = $this->is_incompatible_plugin( $plugin );
				$plugin_count ++;
			}
		}

		if ( $plugin_count === 0 ) {
			/* translators: %d: number of incompatible plugins. */
			$incompatible_plugins_error = sprintf( __( '%d incompatible plugins are active', 'simply-static' ), $plugin_count );
			$this->checks[ $sections['plugins'] ][ __( 'Incompatible Plugins', 'simply-static' ) ] = array(
				'test'        => true,
				'description' => __( 'No incompatible plugins are active on your website!', 'simply-static' ),
				'error'       => $incompatible_plugins_error,
			);
		}

		$this->checks = $this->filter_checks( $this->checks );

		// Set transient for checks.
		if ( ! get_transient( 'simply_static_checks' ) ) {
			set_transient( 'simply_static_checks', $this->checks, 5 * MINUTE_IN_SECONDS );
		}

		// Set transient for failed tests.
		if ( ! get_transient( 'simply_static_failed_tests' ) ) {
			$failed_tests = 0;

			foreach ( $this->checks as $test ) {
				foreach ( $test as $key => $value ) {
					if ( ! $value['test'] ) {
						$failed_tests ++;
					}
				}
			}
			set_transient( 'simply_static_failed_tests', $failed_tests, 5 * MINUTE_IN_SECONDS );
		}
	}

	public function get_checks() {
		return $this->checks;
	}

	/**
	 * Allow extensions to add their own diagnostic checks.
	 *
	 * @param array $checks Diagnostic sections and checks.
	 *
	 * @return array
	 */
	protected function filter_checks( array $checks ): array {
		/**
		 * Filters the diagnostic sections and checks before they are cached.
		 *
		 * @param array      $checks      Diagnostic sections and checks.
		 * @param Diagnostic $diagnostic Current diagnostic instance.
		 */
		$filtered_checks = apply_filters( 'ss_diagnostic_checks', $checks, $this );

		return is_array( $filtered_checks ) ? $filtered_checks : $checks;
	}

	public function is_destination_host_a_valid_url() {
		$destination_scheme = $this->options->get( 'destination_scheme' );
		$destination_host   = $this->options->get( 'destination_host' );
		$destination_url    = $destination_scheme . $destination_host;
		/* translators: %s: destination URL. */
		$valid_message      = sprintf( __( 'Destination URL %s is valid', 'simply-static' ), $destination_url );
		/* translators: %s: destination URL. */
		$invalid_message    = sprintf( __( 'Destination URL %s is not valid', 'simply-static' ), $destination_url );

		return array(
			'test'        => filter_var( $destination_url, FILTER_VALIDATE_URL ) !== false,
			'description' => $valid_message,
			'error'       => $invalid_message,
		);
	}

	public function is_additional_url_valid( $url ) {
		$response = Url_Fetcher::remote_get( $url );
		$infos    = $this->check_error_from_response( $response );

		return array(
			'test'        => $infos['test'],
			'description' => __( 'Is a valid URL.', 'simply-static' ),
			'error'       => __( 'Is not a valid URL.', 'simply-static' )
		);
	}

	public function is_additional_file_valid( $file ) {
		$patterns = Util::parse_patterns( array( $file ) );

		// Keep diagnostics aligned with the setup task, which accepts valid regex patterns.
		if ( ! empty( $patterns['regex'] ) ) {
			$test    = true;
			$message = null;
		} elseif ( stripos( $file, get_home_path() ) !== 0 && stripos( $file, WP_PLUGIN_DIR ) !== 0 && stripos( $file, WP_CONTENT_DIR ) !== 0 ) {
			$test    = false;
			$message = __( 'Not a valid path', 'simply-static' );
		} elseif ( ! is_readable( $file ) ) {
			$test    = false;
			$message = __( 'Not readable', 'simply-static' );;
		} else {
			$test    = true;
			$message = null;
		}

		/* translators: %s: additional file or directory path. */
		$valid_message = sprintf( __( 'Additional File/Dir %s is valid', 'simply-static' ), $file );

		return array(
			'test'        => $test,
			'description' => $valid_message,
			'error'       => $message
		);
	}

	public function is_permalink_structure_set() {
		return array(
			'test'        => strlen( get_option( 'permalink_structure' ) ) !== 0,
			'description' => __( 'WordPress permalink structure is set', 'simply-static' ),
			'error'       => __( 'WordPress permalink structure is not set', 'simply-static' ),
		);
	}

	public function is_set_to_index() {
		return array(
			'test'        => get_option( 'blog_public' ) === '1',
			'description' => __( 'Discourage search engines from indexing this site is disabled', 'simply-static' ),
			'error'       => __( 'Discourage search engines from indexing this site is enabled', 'simply-static' ),
		);
	}

	public function is_wp_cron_running() {
		$server_cron = $this->options->get( 'server_cron' );

		if ( ! defined( 'DISABLE_WP_CRON' ) || DISABLE_WP_CRON !== true || defined( 'SS_CRON' ) || $server_cron ) {
			$is_cron = true;
		} else {
			$is_cron = false;
		}

		return array(
			'test'        => $is_cron,
			'description' => __( 'WordPress cron is available and running', 'simply-static' ),
			'error'       => __( 'WordPress cron is not available and not running', 'simply-static' ),
		);
	}

	public function is_cache_set() {
		$incompatible_plugins = $this->get_incompatible_plugins();

		$response = array(
			'test'        => true,
			'description' => __( 'Caching is disabled, great!', 'simply-static' ),
			'error'       => __( 'Please disable caching before running a static export', 'simply-static' ),
		);

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		// W3 Total Cache.
		if ( defined( 'W3TC_VERSION' ) && is_plugin_active( 'w3-total-cache/w3-total-cache.php' ) && in_array( 'w3-total-cache', $incompatible_plugins ) ) {
			$response['test']  = false;
			/* translators: %s: caching plugin name. */
			$response['error'] = sprintf( esc_html__( 'Please disable caching (%s) before running a static export.', 'simply-static' ), esc_html( 'W3 Total Cache' ) );
		}

		// WP Fastest Cache.
		if ( defined( 'WPFC_WP_PLUGIN_DIR' ) && is_plugin_active( 'wp-fastest-cache/wpFastestCache.php' ) && in_array( 'wp-fastest-cache', $incompatible_plugins ) ) {
			$response['test']  = false;
			$response['error'] = sprintf( esc_html__( 'Please disable caching (%s) before running a static export.', 'simply-static' ), esc_html( 'WP Fastest Cache' ) );
		}

		// WP Rocket.
		if ( defined( 'WP_ROCKET_VERSION' ) && is_plugin_active( 'wp-rocket/wp-rocket.php' ) && in_array( 'wp-rocket', $incompatible_plugins ) ) {
			$response['test']  = false;
			$response['error'] = sprintf( esc_html__( 'Please disable caching (%s) before running a static export.', 'simply-static' ), esc_html( 'WP Rocket' ) );
		}

		// Litespeed Cache.
		if ( defined( 'LSCWP_V' ) && is_plugin_active( 'litespeed-cache/litespeed-cache.php' ) && in_array( 'litespeed-cache', $incompatible_plugins ) ) {
			$response['test']  = false;
			$response['error'] = sprintf( esc_html__( 'Please disable caching (%s) before running a static export.', 'simply-static' ), esc_html( 'LiteSpeed Cache' ) );
		}

		// Speed Optimizer (Siteground)
		if ( defined( 'SiteGround_Optimizer\VERSION' ) && is_plugin_active( 'sg-cachepress/sg-cachepress.php' ) && in_array( 'sg-cachepress', $incompatible_plugins ) ) {
			$response['test']  = false;
			$response['error'] = sprintf( esc_html__( 'Please disable caching (%s) before running a static export.', 'simply-static' ), esc_html( 'Speed Optimizer' ) );
		}

		// WP Super Cache.
		if ( defined( 'WPSC_VERSION' ) && is_plugin_active( 'wp-super-cache/wp-cache.php' ) && in_array( 'wp-super-cache', $incompatible_plugins ) ) {
			$response['test']  = false;
			$response['error'] = sprintf( esc_html__( 'Please disable caching (%s) before running a static export.', 'simply-static' ), esc_html( 'WP Super Cache' ) );
		}

		// Hummingbird.
		if ( defined( 'WPHB_VERSION' ) && is_plugin_active( 'hummingbird-performance/wp-hummingbird.php' ) && in_array( 'hummingbird-performance', $incompatible_plugins ) ) {
			$response['test']  = false;
			$response['error'] = sprintf( esc_html__( 'Please disable caching (%s) before running a static export.', 'simply-static' ), esc_html( 'Hummingbird' ) );
		}

		// Autoptimize.
		if ( defined( 'AUTOPTIMIZE_PLUGIN_VERSION' ) && is_plugin_active( 'autoptimize/autoptimize.php' ) && in_array( 'autoptimize', $incompatible_plugins ) ) {
			$response['test']  = false;
			$response['error'] = sprintf( esc_html__( 'Please disable caching (%s) before running a static export.', 'simply-static' ), esc_html( 'Autoptimize' ) );
		}

		// Breeze (Cloudways)
		if ( defined( 'BREEZE_VERSION' ) && is_plugin_active( 'breeze/breeze.php' ) && in_array( 'breeze', $incompatible_plugins ) ) {
			$response['test']  = false;
			$response['error'] = sprintf( esc_html__( 'Please disable caching (%s) before running a static export.', 'simply-static' ), esc_html( 'Breeze' ) );
		}

		// Cache Enabler.
		if ( defined( 'CACHE_ENABLER_VERSION' ) && is_plugin_active( 'cache-enabler/cache-enabler.php' ) && in_array( 'cache-enabler', $incompatible_plugins ) ) {
			$response['test']  = false;
			$response['error'] = sprintf( esc_html__( 'Please disable caching (%s) before running a static export.', 'simply-static' ), esc_html( 'Cache Enabler' ) );
		}

		// Redis Object Cache.
		if ( defined( 'WP_REDIS_VERSION' ) && is_plugin_active( 'redis-cache/redis-cache.php' ) && in_array( 'wp-redis', $incompatible_plugins ) ) {
			$response['test']  = false;
			$response['error'] = sprintf( esc_html__( 'Please disable caching (%s) before running a static export.', 'simply-static' ), esc_html( 'Redis Object Cache' ) );
		}

		// Cloudflare.
		if ( defined( 'CLOUDFLARE_PLUGIN_DIR' ) && is_plugin_active( 'cloudflare/cloudflare.php' ) && in_array( 'cloudflare', $incompatible_plugins ) ) {
			$response['test']  = false;
			$response['error'] = sprintf( esc_html__( 'Please disable caching (%s) before running a static export.', 'simply-static' ), esc_html( 'Cloudflare' ) );
		}

		return $response;
	}

	/**
	 * Get incompatible plugins.
	 * @return array
	 */
	public function get_incompatible_plugins() {
		$whitelist_plugins = Util::string_to_array( $this->options->get( 'whitelist_plugins' ) );

		$incompatible_plugins = [
			'autoptimize',
			'wp-fastest-cache',
			'wp-rocket',
			'wp-search-with-algolia',
			'w3-total-cache',
			'coming-soon',
			'wp-super-cache',
			'hummingbird-performance',
			'cache-enabler',
			'cloudflare',
			'fluentcrm',
			'happyforms',
			'real-cookie-banner',
			'borlabs-cookie',
			'redis-cache',
			'wp-redis',
			'woocommerce',
			'popup-maker',
			'wpcf7-redirect',
			'weforms',
			'booking-system',
			'yet-another-stars-rating',
			'mailpoet',
			'buddypress',
			'lifterlms',
			'wp-job-manager',
			'learnpress',
			'sg-security',
			'ajax-load-more',
			'wp-statistics',
			'wp-slimstat',
			'wp-power-stats',
			'nitropack',
			'ultimate-member',
			'paid-memberships-pro',
			'wp-members',
			'wp-private-content-plus',
			'catch-infinite-scroll',
			'ultimate-post',
			'facetwp',
			'wp-ultimate-post-grid',
			'searchwp',
			'relevanssi',
			'siteorigin-panels',
			'wp-user-frontend',
			'optinmonster',
			'mailoptin',
			'wp-original-media-path',
		];

		if ( ! empty( $whitelist_plugins ) && is_array( $whitelist_plugins ) ) {
			// A saved exception can outlive a plugin's entry on the incompatible list.
			$incompatible_plugins = array_diff( $incompatible_plugins, $whitelist_plugins );
		}

		return $incompatible_plugins;
	}

	/**
	 * Check if plugins is compatible.
	 *
	 * @param string $plugin given plugin slug.
	 *
	 * @return array
	 */
	public function is_incompatible_plugin( $plugin ) {
		/* translators: %s: plugin name. */
		$error_message = sprintf( __( '%s is not compatible with Simply Static.', 'simply-static' ), $plugin['Name'] );

		return array(
			'test'  => false,
			'error' => $error_message,
		);
	}

	public function is_temp_files_dir_readable() {
		$temp_files_dir = Util::get_temp_dir();
		/* translators: %s: temporary files directory path. */
		$readable_message = sprintf( __( 'Web server can read from Temp Files Directory: %s', 'simply-static' ), $temp_files_dir );
		/* translators: %s: temporary files directory path. */
		$unreadable_message = sprintf( __( "Web server can't read from Temp Files Directory: %s", 'simply-static' ), $temp_files_dir );

		return array(
			'test'        => is_readable( $temp_files_dir ),
			'description' => $readable_message,
			'error'       => $unreadable_message,
		);
	}

	public function is_temp_files_dir_writeable() {
		$temp_files_dir = Util::get_temp_dir();
		/* translators: %s: temporary files directory path. */
		$writable_message = sprintf( __( 'Web server can write to Temp Files Directory: %s', 'simply-static' ), $temp_files_dir );
		/* translators: %s: temporary files directory path. */
		$unwritable_message = sprintf( __( "Web server can't write to Temp Files Directory: %s", 'simply-static' ), $temp_files_dir );

		return array(
			'test'        => is_writable( $temp_files_dir ),
			'description' => $writable_message,
			'error'       => $unwritable_message,
		);
	}

	public function is_local_dir_writeable() {
		$local_dir = $this->options->get( 'local_dir' );
		/* translators: %s: local destination directory path. */
		$writable_message = sprintf( __( 'Web server can write to Local Directory: %s', 'simply-static' ), $local_dir );
		/* translators: %s: local destination directory path. */
		$unwritable_message = sprintf( __( 'Web server can not write to Local Directory: %s', 'simply-static' ), $local_dir );

		return array(
			'test'        => is_string( $local_dir ) && Util::is_path_allowed_by_open_basedir( $local_dir ) && is_writable( $local_dir ),
			'description' => $writable_message,
			'error'       => $unwritable_message,
		);
	}

	public function user_can_delete() {
		return array(
			'test'        => Sql_Permissions::instance()->can( 'delete' ),
			'description' => __( 'MySQL user has DELETE privilege', 'simply-static' ),
			'error'       => __( 'MySQL user has no DELETE privilege', 'simply-static' )
		);
	}

	public function user_can_insert() {
		return array(
			'test'        => Sql_Permissions::instance()->can( 'insert' ),
			'description' => __( 'MySQL user has INSERT privilege', 'simply-static' ),
			'error'       => __( 'MySQL user has no INSERT privilege', 'simply-static' )
		);
	}

	public function user_can_select() {
		return array(
			'test'        => Sql_Permissions::instance()->can( 'select' ),
			'description' => __( 'MySQL user has SELECT privilege', 'simply-static' ),
			'error'       => __( 'MySQL user has no SELECT privilege', 'simply-static' )
		);
	}

	public function user_can_create() {
		return array(
			'test'        => Sql_Permissions::instance()->can( 'create' ),
			'description' => __( 'MySQL user has CREATE privilege', 'simply-static' ),
			'error'       => __( 'MySQL user has no CREATE privilege', 'simply-static' )
		);
	}

	public function user_can_alter() {
		return array(
			'test'        => Sql_Permissions::instance()->can( 'alter' ),
			'description' => __( 'MySQL user has ALTER privilege', 'simply-static' ),
			'error'       => __( 'MySQL user has no ALTER privilege', 'simply-static' )
		);
	}

	public function user_can_drop() {
		return array(
			'test'        => Sql_Permissions::instance()->can( 'drop' ),
			'description' => __( 'MySQL user has DROP privilege', 'simply-static' ),
			'error'       => __( 'MySQL user has no DROP privilege', 'simply-static' )
		);
	}

	public function php_version() {
		/* translators: %s: minimum supported PHP version. */
		$supported_message = sprintf( __( 'PHP version is >= %s', 'simply-static' ), self::$min_version['php'] );
		/* translators: %s: minimum supported PHP version. */
		$unsupported_message = sprintf( __( 'PHP version < %s', 'simply-static' ), self::$min_version['php'] );

		return array(
			'test'        => version_compare( phpversion(), self::$min_version['php'], '>=' ),
			'description' => $supported_message,
			'error'       => $unsupported_message,
		);
	}

	public function is_xml_active() {
		return array(
			'test'        => extension_loaded( 'xml' ) ? true : false,
			'description' => __( 'php-xml is available', 'simply-static' ),
			'error'       => __( 'php-xml is not available', 'simply-static' )
		);
	}

	public function has_curl() {
		if ( is_callable( 'curl_version' ) ) {
			$version = curl_version();
			$test    = version_compare( $version['version'], self::$min_version['curl'], '>=' );
		} else {
			$test = false;
		}

		/* translators: %s: minimum supported cURL version. */
		$version_error = sprintf( __( 'cURL version < %s', 'simply-static' ), self::$min_version['curl'] );

		return array(
			'test'        => $test,
			'description' => __( 'cURL is available', 'simply-static' ),
			'error'       => $version_error,
		);
	}

	/**
	 * Detect Docker environment and flag common URL misconfiguration.
	 *
	 * Many users run WordPress via Docker and access it on the host with a non-standard port
	 * like http://localhost:8000. From inside the container, that URL is not reachable.
	 * This check warns in that scenario and links to our docs with the fix.
	 *
	 * @return array
	 */
	public function docker_environment_check() {
		// Best-effort Docker detection.
		$is_docker = file_exists( '/.dockerenv' ) || getenv( 'DOCKER_CONTAINER' ) || getenv( 'AM_I_IN_A_DOCKER_CONTAINER' );

		// If not Docker, pass the check.
		if ( ! $is_docker ) {
			return array(
				'test'        => true,
				'description' => __( 'Docker not detected', 'simply-static' ),
				'error'       => __( 'Docker misconfiguration detected', 'simply-static' ), // never shown when test is true
			);
		}

		$home   = home_url();
		$parsed = wp_parse_url( $home );
		$host   = isset( $parsed['host'] ) ? $parsed['host'] : '';
		$scheme = isset( $parsed['scheme'] ) ? $parsed['scheme'] : 'http';
		$port   = isset( $parsed['port'] ) ? intval( $parsed['port'] ) : ( $scheme === 'https' ? 443 : 80 );
		$server_port = isset( $_SERVER['SERVER_PORT'] ) ? intval( $_SERVER['SERVER_PORT'] ) : null;

		$docs_url = 'https://docs.simplystatic.com/article/151-working-with-docker-environments';
		$docs_url = esc_url( $docs_url );

		$likely_misconfig = false;
		$error_message    = '';

		// Typical problematic setup: site is configured as localhost with a non-standard port
		// which is only available on the host, not from inside the container.
		if ( in_array( $host, array( 'localhost', '127.0.0.1' ), true ) && ! in_array( $port, array( 80, 443 ), true ) ) {
			$likely_misconfig = true;
			$error_message    = sprintf(
			/* translators: 1: current site url, 2: example of host.docker.internal with port, 3: docs url */
				__( 'Your WordPress Address appears to be %1$s which is usually not reachable from inside the container. Consider using %2$s (and map host.docker.internal), or the container service name, or adjust your Site URL. See instructions: %3$s', 'simply-static' ),
				esc_url( $home ),
				esc_html( sprintf( '%s://host.docker.internal:%d', $scheme, $port ) ),
				$docs_url
			);
		}

		// Another hint: localhost with a different server port.
		if ( ! $likely_misconfig && in_array( $host, array( 'localhost', '127.0.0.1' ), true ) && $server_port && $port !== $server_port ) {
			$likely_misconfig = true;
			$error_message    = sprintf(
			/* translators: 1: current site url, 2: server port, 3: docs url */
				__( 'Site URL %1$s uses a different port than the web server (%2$d). This is often unreachable from within the container. See Docker guide: %3$s', 'simply-static' ),
				esc_url( $home ),
				$server_port,
				$docs_url
			);
		}

		if ( $likely_misconfig ) {
			return array(
				'test'        => false,
				'description' => __( 'Site URL looks reachable.', 'simply-static' ), // not shown when test is false
				'error'       => $error_message,
			);
		}

		/* translators: %s: URL of the Docker setup guide. */
		$review_message = sprintf( __( 'If exports fail, please review: %s', 'simply-static' ), $docs_url );

		return array(
			'test'        => true,
			'description' => __( 'Site URL looks fine for container access.', 'simply-static' ),
			'error'       => $review_message,
		);
	}

	public function check_basic_auth_status() {
		$test    = true;
		$message = __( 'Basic Auth is not enabled.', 'simply-static' );

		// Determine server type for basic auth check.
		$server_type   = isset( $_SERVER['SERVER_SOFTWARE'] ) && is_string( $_SERVER['SERVER_SOFTWARE'] )
			? wp_unslash( $_SERVER['SERVER_SOFTWARE'] )
			: '';
		$basic_auth_on = false;

		switch ( true ) {
			case false !== stripos( $server_type, 'Apache' ):
				if ( isset( $_SERVER['PHP_AUTH_USER'] ) && is_string( $_SERVER['PHP_AUTH_USER'] ) && '' !== $_SERVER['PHP_AUTH_USER'] ) {
					$basic_auth_on = true;
				}
				break;
			case false !== stripos( $server_type, 'nginx' ):
				if ( isset( $_SERVER['REMOTE_USER'] ) && is_string( $_SERVER['REMOTE_USER'] ) && '' !== $_SERVER['REMOTE_USER'] ) {
					$basic_auth_on = true;
				}
				break;
			case false !== stripos( $server_type, 'IIS' ):
				if ( isset( $_SERVER['AUTH_USER'] ) && is_string( $_SERVER['AUTH_USER'] ) && '' !== $_SERVER['AUTH_USER'] ) {
					$basic_auth_on = true;
				}
				break;
		}

		// Check for NGINX, Apache, and IIS basic auth.
		if ( $basic_auth_on ) {
			$basic_auth_user = $this->options->get( 'http_basic_auth_username' );
			$basic_auth_pass = $this->options->get( 'http_basic_auth_password' );

			if ( ! is_string( $basic_auth_user ) || ! is_string( $basic_auth_pass ) || '' === $basic_auth_user || '' === $basic_auth_pass ) {
				$test    = false;
				$message = __( 'Basic Auth is enabled, but no username or password is set in Simply Static → Settings → Basic Auth', 'simply-static' );
			} else {
				$message = __( 'Basic Auth is enabled, and username and password are set in Simply Static → Settings → Basic Auth', 'simply-static' );
			}
		}

		return array(
			'test'        => $test,
			'description' => $message,
			'error'       => $message
		);
	}

	/**
	 * Check status from response
	 *
	 * @param array $response given response.
	 *
	 * @return array
	 */
	public function check_error_from_response( $response ) {
		if ( is_wp_error( $response ) ) {
			$test    = false;
			$message = __( 'Not a valid URL.', 'simply-static' );
		} else {
			$code = $response['response']['code'];

			if ( $code == 200 ) {
				$test    = true;
				$message = $code;
			} else if ( in_array( $code, Page::$processable_status_codes ) ) {
				$test    = false;
				$message = sprintf(
					/* translators: %s: HTTP status code. */
					__( 'Received a %s response. This might indicate a problem.', 'simply-static' ),
					$code
				);
			} else {
				$test    = true;
				$message = sprintf(
					/* translators: %s: HTTP status code. */
					__( 'Received a %s response.', 'simply-static' ),
					$code
				);
			}
		}

		return array(
			'test'        => $test,
			'description' => $message,
			'error'       => $message
		);
	}
}
