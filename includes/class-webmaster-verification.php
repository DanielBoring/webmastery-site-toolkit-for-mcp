<?php

defined( 'ABSPATH' ) || exit;

class Webmastery_MCP_Webmaster_Verification {

	public static function register(): void {
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/webmaster-verification-status', \Webmastery_MCP_Tool::def(
			'Webmaster Verification Status',
			'Check public Google and Bing webmaster verification signals without Google or Bing API credentials.',
			[ self::class, 'execute' ],
			[ self::class, 'permission' ],
			\Webmastery_MCP_Tool::VOLATILE_READ
		) );
	}

	public static function permission(): bool|\WP_Error {
		return Webmastery_MCP_Permissions::check( 'read' );
	}

	/**
	 * Report public webmaster verification signals.
	 *
	 * @param array<string, mixed> $input Ability input (unused).
	 * @return array{success: true, data: array<string, mixed>}|WP_Error
	 */
	public static function execute( $input = [] ) {
		$permission = self::permission();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		$home_url = home_url( '/' );
		$public   = self::public_checks( $home_url );
		$checks   = $public['checks'];
		$google   = [];
		if ( current_user_can( 'activate_plugins' ) ) {
			$site_kit           = self::check_google_site_kit();
			$checks             = [ 'google_site_kit' => $site_kit ] + $checks;
			$google['site_kit'] = $site_kit;
		}

		$summary = [ 'pass' => 0, 'warn' => 0, 'unknown' => 0 ];
		foreach ( $checks as $check ) {
			$status = $check['status'] ?? 'unknown';
			++$summary[ isset( $summary[ $status ] ) ? $status : 'unknown' ];
		}

		return \Webmastery_MCP_Response::ok( [
			'home_url'             => $home_url,
			'home_reached'         => $public['home_reached'],
			'summary'              => $summary,
			'checks'               => $checks,
			'google'               => $google + [
				'homepage_meta'        => $checks['google_homepage_meta'],
				'account_verification' => $checks['account_verification'],
			],
			'bing'                 => [
				'homepage_meta'        => $checks['bing_homepage_meta'],
				'site_auth_xml'        => $checks['bing_site_auth_xml'],
				'account_verification' => $checks['account_verification'],
			],
			'dns_txt'              => $checks['dns_txt_verification'],
			'robots_txt'           => $checks['robots_txt'],
			'sitemap_reachability' => $checks['sitemap_reachability'],
			'sitemaps'             => $checks['sitemap_reachability']['items'] ?? [],
			'limitations'          => [
				'This ability checks public and WordPress-visible proof only.',
				'It does not confirm ownership inside Google Search Console or Bing Webmaster Tools accounts.',
			],
		] );
	}

	/**
	 * Run the public checks, cached briefly per site and home URL.
	 *
	 * @param string $home_url Home URL.
	 * @return array{home_reached: bool, checks: array<string, array<string, mixed>>}
	 */
	private static function public_checks( string $home_url ): array {
		// The schema version and site/home scope keep shared public results separate.
		$cache_key = 'webmastery_mcp_verification_v1_' . hash( 'sha256', get_current_blog_id() . ':' . $home_url );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		$home_response = self::request_url( $home_url );
		$checks        = [
			'google_homepage_meta' => self::check_meta_tag( $home_response, 'google-site-verification', 'Google homepage verification meta tag' ),
			'bing_homepage_meta'   => self::check_meta_tag( $home_response, 'msvalidate.01', 'Bing homepage verification meta tag' ),
			'bing_site_auth_xml'   => self::check_bing_site_auth_xml(),
			'dns_txt_verification' => self::check_dns_txt_records(),
			'robots_txt'           => self::check_robots_txt(),
			'account_verification' => self::result(
				'unknown',
				'Google Search Console and Bing Webmaster Tools account verification cannot be confirmed from public signals.',
				'API-backed account confirmation would require OAuth/API credentials and a separate security model.'
			),
		];
		$public        = [
			'home_reached' => self::is_success_response( $home_response ),
			'checks'       => $checks + [ 'sitemap_reachability' => self::check_sitemaps( $checks['robots_txt']['sitemap_urls'] ) ],
		];

		// Cache failures too, but never cache private checks or a caller's summary.
		set_transient( $cache_key, $public, 60 );
		return $public;
	}

	/**
	 * Check whether Google Site Kit is installed and active.
	 *
	 * @return array<string, mixed>
	 */
	private static function check_google_site_kit(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$plugin_file = 'google-site-kit/google-site-kit.php';
		$installed   = array_key_exists( $plugin_file, get_plugins() );
		$active      = function_exists( 'is_plugin_active' ) && is_plugin_active( $plugin_file );
		$message     = $active
			? 'Google Site Kit is installed and active.'
			: ( $installed ? 'Google Site Kit is installed but inactive.' : 'Google Site Kit is not installed.' );

		return self::result( $active ? 'pass' : 'warn', $message, null, [ 'installed' => $installed, 'active' => $active, 'plugin' => $plugin_file ] );
	}

	/**
	 * Check the homepage HTML for a verification meta tag.
	 *
	 * @param array{error: WP_Error|null, status_code: int|null, body: string} $home_response Homepage response.
	 * @param string                                                           $meta_name     Meta tag name.
	 * @param string                                                           $label         Human-readable check label.
	 * @return array<string, mixed>
	 */
	private static function check_meta_tag( array $home_response, string $meta_name, string $label ): array {
		if ( is_wp_error( $home_response['error'] ) ) {
			return self::result( 'unknown', $label . ' could not be checked because the homepage request failed.', $home_response['error']->get_error_message() );
		}
		if ( ! self::is_success_response( $home_response ) ) {
			return self::result( 'unknown', $label . ' could not be checked because the homepage did not return a successful response.', 'HTTP status: ' . $home_response['status_code'], [ 'status_code' => $home_response['status_code'] ] );
		}

		$pattern = '/<meta\b(?=[^>]*\bname=["\']' . preg_quote( $meta_name, '/' ) . '["\'])(?=[^>]*\bcontent=["\']([^"\']+)["\'])[^>]*>/i';
		$content = '' !== $home_response['body'] && preg_match( $pattern, $home_response['body'], $matches )
			? sanitize_text_field( html_entity_decode( $matches[1], ENT_QUOTES ) )
			: null;
		if ( null === $content ) {
			return self::result( 'warn', $label . ' was not found on the rendered homepage.', null, [ 'found' => false ] );
		}
		return self::result( 'pass', $label . ' is present on the rendered homepage.', null, [ 'found' => true, 'content' => $content ] );
	}

	/**
	 * Check whether BingSiteAuth.xml is publicly reachable.
	 *
	 * @return array<string, mixed>
	 */
	private static function check_bing_site_auth_xml(): array {
		$url      = home_url( '/BingSiteAuth.xml' );
		$response = self::request_url( $url, 'HEAD' );
		if ( is_wp_error( $response['error'] ) ) {
			return self::result( 'unknown', 'BingSiteAuth.xml reachability could not be checked.', $response['error']->get_error_message(), [ 'url' => $url ] );
		}
		$ok = self::is_success_response( $response );
		return self::result(
			$ok ? 'pass' : 'warn',
			$ok ? 'BingSiteAuth.xml is publicly reachable.' : 'BingSiteAuth.xml is not publicly reachable.',
			$ok ? null : 'HTTP status: ' . $response['status_code'],
			[ 'url' => $url, 'status_code' => $response['status_code'] ]
		);
	}

	/**
	 * Look for Google and Bing verification records among the host's DNS TXT records.
	 *
	 * @return array<string, mixed>
	 */
	private static function check_dns_txt_records(): array {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return self::result( 'unknown', 'DNS TXT records could not be checked because the site host is unavailable.' );
		}
		if ( ! function_exists( 'dns_get_record' ) || ! defined( 'DNS_TXT' ) ) {
			return self::result( 'unknown', 'DNS TXT records could not be checked because this PHP environment does not support TXT lookups.', null, [ 'host' => $host ] );
		}
		$records = dns_get_record( $host, DNS_TXT );
		if ( false === $records ) {
			return self::result( 'unknown', 'DNS TXT records could not be read for the site host.', null, [ 'host' => $host ] );
		}

		$record_count   = 0;
		$google_records = [];
		$bing_records   = [];
		foreach ( $records as $record ) {
			$txt = $record['txt'] ?? null;
			if ( ! is_string( $txt ) ) {
				continue;
			}
			++$record_count;
			if ( str_starts_with( $txt, 'google-site-verification=' ) ) {
				$google_records[] = $txt;
			} elseif ( 0 === stripos( $txt, 'MS=ms' ) ) {
				$bing_records[] = $txt;
			}
		}

		$detected = [] !== $google_records || [] !== $bing_records;
		return self::result(
			$detected ? 'pass' : 'warn',
			$detected ? 'Visible DNS TXT webmaster verification records were found.' : 'No visible Google or Bing DNS TXT webmaster verification records were found.',
			null,
			[
				'host'                  => $host,
				'record_count'          => $record_count,
				'google_records'        => $google_records,
				'bing_records'          => $bing_records,
				'verification_detected' => $detected,
			]
		);
	}

	/**
	 * Check robots.txt reachability and the sitemap URLs it declares.
	 *
	 * @return array<string, mixed>
	 */
	private static function check_robots_txt(): array {
		$url      = home_url( '/robots.txt' );
		$response = self::request_url( $url );
		if ( is_wp_error( $response['error'] ) ) {
			return self::result( 'unknown', 'robots.txt could not be checked.', $response['error']->get_error_message(), [ 'url' => $url, 'sitemap_urls' => [] ] );
		}
		if ( ! self::is_success_response( $response ) ) {
			return self::result( 'warn', 'robots.txt is not publicly reachable.', 'HTTP status: ' . $response['status_code'], [ 'url' => $url, 'status_code' => $response['status_code'], 'sitemap_urls' => [] ] );
		}

		$urls = [];
		foreach ( preg_split( '/\r\n|\r|\n/', $response['body'] ) as $line ) {
			if ( preg_match( '/^\s*Sitemap\s*:\s*(\S+)\s*$/i', $line, $matches ) ) {
				$urls[] = esc_url_raw( $matches[1] );
			}
		}
		$sitemap_urls = array_values( array_unique( array_filter( $urls ) ) );
		return self::result(
			[] === $sitemap_urls ? 'warn' : 'pass',
			[] === $sitemap_urls ? 'robots.txt is reachable but does not declare sitemap URLs.' : 'robots.txt is reachable and declares sitemap URLs.',
			null,
			[ 'url' => $url, 'status_code' => $response['status_code'], 'sitemap_urls' => $sitemap_urls ]
		);
	}

	/**
	 * Check the reachability of the sitemap URLs declared in robots.txt.
	 *
	 * @param array<int, string> $sitemap_urls Sitemap URLs.
	 * @return array<string, mixed>
	 */
	private static function check_sitemaps( array $sitemap_urls ): array {
		if ( [] === $sitemap_urls ) {
			return self::result( 'unknown', 'Sitemap reachability could not be checked because robots.txt did not declare sitemap URLs.', null, [ 'items' => [] ] );
		}

		$home_host       = wp_parse_url( home_url(), PHP_URL_HOST );
		$items           = [];
		$reachable_count = 0;
		$has_unknown     = false;
		foreach ( $sitemap_urls as $url ) {
			$sitemap_host = wp_parse_url( $url, PHP_URL_HOST );
			if ( $home_host && $sitemap_host && strtolower( $home_host ) !== strtolower( $sitemap_host ) ) {
				$item = [ 'url' => $url, 'status' => 'unknown', 'message' => 'Sitemap URL is declared on a different host, so reachability was not checked.' ];
			} else {
				$response = self::request_url( $url, 'HEAD' );
				if ( is_wp_error( $response['error'] ) ) {
					$item = [ 'url' => $url, 'status' => 'unknown', 'message' => $response['error']->get_error_message() ];
				} else {
					$ok   = self::is_success_response( $response );
					$item = [
						'url'         => $url,
						'status'      => $ok ? 'pass' : 'warn',
						'status_code' => $response['status_code'],
						'message'     => $ok ? 'Sitemap is reachable.' : 'Sitemap is not reachable.',
					];
				}
			}
			$items[] = $item;
			if ( 'pass' === $item['status'] ) {
				++$reachable_count;
			} elseif ( 'unknown' === $item['status'] ) {
				$has_unknown = true;
			}
		}

		$status  = $reachable_count > 0 ? 'pass' : ( $has_unknown ? 'unknown' : 'warn' );
		$message = $reachable_count > 0
			? 'At least one declared sitemap is reachable.'
			: ( $has_unknown ? 'Declared sitemap reachability could not be fully checked.' : 'No declared sitemaps are reachable.' );
		return self::result( $status, $message, null, [ 'items' => $items, 'reachable_count' => $reachable_count ] );
	}

	/**
	 * Request a URL and reduce the response to its status and body.
	 *
	 * @param string $url    URL to request.
	 * @param string $method HTTP method.
	 * @return array{error: WP_Error|null, status_code: int|null, body: string}
	 */
	private static function request_url( string $url, string $method = 'GET' ): array {
		$response = wp_remote_request( $url, [ 'method' => $method, 'timeout' => 5, 'redirection' => 3 ] );
		if ( is_wp_error( $response ) ) {
			return [ 'error' => $response, 'status_code' => null, 'body' => '' ];
		}
		return [
			'error'       => null,
			'status_code' => (int) wp_remote_retrieve_response_code( $response ),
			'body'        => (string) wp_remote_retrieve_body( $response ),
		];
	}

	/**
	 * Whether a response has a 2xx status code.
	 *
	 * @param array{error: WP_Error|null, status_code: int|null, body: string} $response Response from request_url().
	 * @return bool
	 */
	private static function is_success_response( array $response ): bool {
		return isset( $response['status_code'] ) && $response['status_code'] >= 200 && $response['status_code'] < 300;
	}

	/**
	 * Build a check result.
	 *
	 * @param string               $status  Check status: pass, warn or unknown.
	 * @param string               $message Summary message.
	 * @param string|null          $detail  Optional detail text.
	 * @param array<string, mixed> $extra   Additional fields merged into the result.
	 * @return array<string, mixed>
	 */
	private static function result( string $status, string $message, ?string $detail = null, array $extra = [] ): array {
		$result = [ 'status' => $status, 'message' => $message ] + $extra;
		if ( null !== $detail ) {
			$result['detail'] = $detail;
		}
		return $result;
	}
}
