<?php

namespace Simply_Static;

use WpOrg\Requests\Transport\Curl;

class Fetch_Pool {
	private $limit;
	private $width = 2;
	private $deploy_id;
	private $pending = array();
	private $overlap = 0.0;

	public static function unavailable_reason() {
		if ( PHP_VERSION_ID < 80100 || ! class_exists( 'Fiber' ) ) {
			return __( 'Parallel fetching requires PHP 8.1 or later with Fibers enabled.', 'simply-static' );
		}
		if ( ! class_exists( Curl::class ) || ! function_exists( 'curl_version' ) || ! function_exists( 'curl_setopt' ) || ! function_exists( 'curl_getinfo' )
			|| ! is_callable( array( Curl::class, 'test' ) ) || ! Curl::test( array( 'ssl' => true ) )
			|| ! method_exists( Curl::class, 'get_subrequest_handle' ) || ! method_exists( Curl::class, 'process_response' ) ) {
			return __( 'Parallel fetching requires the WordPress Requests library and cURL with SSL support.', 'simply-static' );
		}
		foreach ( array( 'init', 'add_handle', 'exec', 'select', 'info_read', 'remove_handle' ) as $operation ) {
			if ( ! function_exists( 'curl_multi_' . $operation ) ) {
				return __( 'Your host needs to enable cURL multi for parallel fetching.', 'simply-static' );
			}
		}
		if ( has_filter( 'pre_http_request' ) || has_action( 'http_api_curl' ) || has_action( 'requests-curl.before_send' ) || has_action( 'requests-requests.before_request' )
			|| has_action( 'requests-curl.after_send' ) || defined( 'WP_PROXY_HOST' ) ) {
			return __( 'A proxy or custom WordPress HTTP handler prevents parallel fetching.', 'simply-static' );
		}
		return '';
	}

	public static function create( $limit, $deploy_id ) {
		if ( $limit < 2 || ! $deploy_id || get_transient( 'simply_static_serial_fetch' ) === $deploy_id ) {
			return null;
		}
		$reason = self::unavailable_reason();
		if ( $reason ) {
			Util::debug_log( 'Using serial fetching: ' . $reason );
			return null;
		}
		return new self( $limit, $deploy_id );
	}

	protected function __construct( $limit, $deploy_id ) {
		$this->limit     = min( 4, (int) $limit );
		$this->deploy_id = $deploy_id;
	}

	public function overlap() {
		return $this->overlap;
	}

	public function has_pending() {
		return ! empty( $this->pending );
	}

	public function accepts( $page ) {
		return $this->width > 1 && $page instanceof Page && ! $page->fetch_attempts
			&& Page_Handler::class === $page->get_handler_class() && ! Util::is_local_asset_url( $page->url );
	}

	public function submit( $page, $process ) {
		$fiber = new \Fiber( $process );
		$select = function ( $url, $headers, $data, $type, &$options ) use ( $fiber, $page ) {
			if ( \Fiber::getCurrent() === $fiber && 'GET' === $type && ! $options['transport'] && ! $options['proxy']
				&& $options['blocking'] && ! $options['follow_redirects'] && $options['filename'] && is_writable( $options['filename'] )
				&& ( 0 === stripos( $url, 'http://' ) || ( $options['verify'] && $options['verifyname'] ) )
				&& Util::is_local_origin_url( $url ) && preg_match( '/[?&]simply_static_page=' . (int) $page->id . '(?:&|$)/', $url ) ) {
				$options['transport'] = $this;
			}
		};
		add_action( 'requests-requests.before_request', $select, PHP_INT_MAX, 5 );
		try {
			$request = $fiber->start( $page );
		} finally {
			remove_action( 'requests-requests.before_request', $select, PHP_INT_MAX );
		}
		if ( $fiber->isSuspended() ) {
			$this->pending[] = array( 'fiber' => $fiber, 'request' => $request, 'paused' => microtime( true ) );
			if ( count( $this->pending ) >= $this->width ) {
				$this->flush();
			}
		}
	}

	public function request( $url, $headers, $data, $options ) {
		return \Fiber::suspend( compact( 'url', 'headers', 'data', 'options' ) );
	}

	private function back_off() {
		if ( $this->width > 1 ) {
			$this->width = 1;
			set_transient( 'simply_static_serial_fetch', $this->deploy_id, DAY_IN_SECONDS );
			Util::debug_log( 'Switching to serial fetching for this export.' );
		}
	}

	public function flush() {
		if ( ! $this->pending ) {
			return;
		}
		$pending = $this->pending;
		$this->pending = array();
		$started = microtime( true );
		try {
			$responses = $this->transfer( $pending );
		} catch ( \Throwable $error ) {
			$this->back_off();
			$responses = array();
		}
		$duration = microtime( true ) - $started;
		Util::debug_log( sprintf( 'Fetch group: %d page(s) in %.2f ms', count( $pending ), $duration * 1000 ) );
		if ( $duration >= 2 ) {
			$this->back_off();
		} elseif ( count( $pending ) === $this->width && $this->width < $this->limit ) {
			$this->width++;
		}
		foreach ( $pending as $index => $entry ) {
			$fiber = $entry['fiber'];
			if ( $index ) {
				$this->overlap += microtime( true ) - $entry['paused'];
			}
			if ( ! isset( $responses[ $index ] ) ) {
				$this->back_off();
				$fiber->throw( new \WpOrg\Requests\Exception( 'Parallel transfer failed; retrying serially.', 'curlerror' ) );
			} else {
				$code = $responses[ $index ]['code'];
				if ( $code >= 500 || 429 === $code || 408 === $code || ! $code ) {
					$this->back_off();
				}
				$fiber->resume( $responses[ $index ]['headers'] );
			}
		}
	}

	protected function transfer( $pending ) {
		$multi = curl_multi_init();
		$handles = $clients = $responses = array();
		try {
			foreach ( $pending as $index => $entry ) {
				$request = $entry['request'];
				$options = $request['options'];
				$clients[ $index ] = new Curl();
				$handle = $clients[ $index ]->get_subrequest_handle( $request['url'], $request['headers'], $request['data'], $options );
				if ( is_string( $options['verify'] ) && ! curl_setopt( $handle, CURLOPT_CAINFO, $options['verify'] ) ) {
					throw new \RuntimeException( 'Cannot configure CA bundle.' );
				}
				if ( CURLM_OK !== curl_multi_add_handle( $multi, $handle ) ) {
					throw new \RuntimeException( 'Cannot start parallel transfer.' );
				}
				$handles[ $index ] = $handle;
			}
			do {
				if ( CURLM_OK !== curl_multi_exec( $multi, $running ) ) {
					throw new \RuntimeException( 'Cannot run parallel transfer.' );
				}
				if ( $running && -1 === curl_multi_select( $multi, 0.2 ) ) {
					usleep( 1000 );
				}
			} while ( $running );
			while ( $info = curl_multi_info_read( $multi ) ) {
				$index = array_search( $info['handle'], $handles, true );
				$code = curl_getinfo( $info['handle'], CURLINFO_RESPONSE_CODE );
				try {
					$response = $clients[ $index ]->process_response( '', $pending[ $index ]['request']['options'] );
					if ( CURLE_OK === $info['result'] ) {
						$responses[ $index ] = array( 'code' => $code, 'headers' => $response );
					}
				} catch ( \WpOrg\Requests\Exception $error ) {
					$this->back_off();
				}
			}
			return $responses;
		} finally {
			foreach ( $handles as $handle ) {
				curl_multi_remove_handle( $multi, $handle );
				curl_setopt( $handle, CURLOPT_HEADERFUNCTION, null );
				curl_setopt( $handle, CURLOPT_WRITEFUNCTION, null );
			}
		}
	}
}
