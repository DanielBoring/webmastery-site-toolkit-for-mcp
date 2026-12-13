<?php

defined( 'ABSPATH' ) || exit;

/**
 * Google Site Kit status, modules, permissions and PageSpeed abilities.
 *
 * @phpstan-type PluginStatus array{installed: bool, active: bool, version: string|null}
 * @phpstan-type SiteKitRoute array{endpoint: array<string, mixed>, url_params: array<string, string>}
 * @phpstan-type ModuleRecord array{slug: string, name: string, available: true, active: bool, connected: bool, shareable: bool, dependencies: list<string>, dependants: list<string>}
 * @phpstan-type PermissionsRecord array{permissions: array<string, bool>, modules: array<string, array{read_shared_data: bool, manage_sharing_options: bool, delegate_sharing_management: bool}>}
 * @phpstan-type FieldData array{overall_category: string|null, metrics: array<string, array{percentile: float|null, category: string}>}
 * @phpstan-type PagespeedRecord array{requested_url: string, strategy: string, id: string, analysis_timestamp: string, field_data: FieldData, categories: array<string, array{score: float|null}>, audits: array<string, array{score: float|null, numeric_value: float|null, numeric_unit: string, display_value: string}>}
 */
class Webmastery_MCP_Site_Kit {

	private const REST_ROOT                   = '/google-site-kit/v1';
	private const PLUGIN_FILE                 = 'google-site-kit/google-site-kit.php';
	private const PERMISSIONS_MINIMUM_VERSION = '1.82.0';
	private const FORBIDDEN_GUIDANCE          = 'Google Site Kit denied this request. Possible causes include missing Dashboard sharing access or a Google account sign-in/reauthentication requirement. An authorized administrator can review access for this user\'s role to the relevant service using the sharing icon in the Site Kit dashboard header. Eligible users can sign in to Google in Site Kit as this WordPress user. For diagnosis, use get-site-kit-status (requires manage_options) and get-site-kit-permissions where permitted.';
	private const BASE_PERMISSIONS            = [ 'authenticate', 'setup', 'view_posts_insights', 'view_dashboard', 'manage_options', 'update_plugins', 'view_splash', 'view_authenticated_dashboard', 'view_wp_dashboard_widget', 'view_admin_bar_menu', 'view_shared_dashboard' ];
	private const META_PERMISSIONS            = [
		'read_shared_module_data'            => 'read_shared_data',
		'manage_module_sharing_options'      => 'manage_sharing_options',
		'delegate_module_sharing_management' => 'delegate_sharing_management',
	];

	public static function register(): void {
		foreach ( [
			[ 'get-site-kit-status', 'Status', 'Inspect Google Site Kit availability, version, site connection, setup, and current-user authentication status.', 'status' ],
			[ 'list-site-kit-modules', 'Modules', 'List Google Site Kit modules with safe availability, activation, connection, sharing, and dependency states.', 'modules' ],
			[ 'get-site-kit-permissions', 'Permissions', 'Return the current user\'s effective Google Site Kit permission matrix, including module dashboard sharing.', 'permissions' ],
		] as [ $slug, $label, $desc, $op ] ) {
			wp_register_ability( "webmastery-site-toolkit-for-mcp/{$slug}", \Webmastery_MCP_Tool::def( "Google Site Kit: {$label}", $desc, [ self::class, "execute_{$op}" ], [ self::class, "permission_{$op}" ] ) );
		}

		wp_register_ability( 'webmastery-site-toolkit-for-mcp/get-site-kit-pagespeed', \Webmastery_MCP_Tool::def(
			'Google Site Kit: PageSpeed',
			'Fetch a safe PageSpeed Insights summary through Google Site Kit for a URL on the current site.',
			[ self::class, 'execute_pagespeed' ],
			[ self::class, 'permission_pagespeed' ],
			\Webmastery_MCP_Tool::VOLATILE_READ,
			\Webmastery_MCP_Tool::optional_input( [
				'url'      => [ 'type' => 'string', 'format' => 'uri', 'description' => 'Same-site URL to analyze. Defaults to the site home URL.' ],
				'strategy' => [ 'type' => 'string', 'enum' => [ 'mobile', 'desktop' ], 'default' => 'mobile', 'description' => 'PageSpeed device strategy. Defaults to mobile.' ],
			] )
		) );
	}

	public static function permission_status(): bool|\WP_Error {
		$permission = Webmastery_MCP_Permissions::check( 'manage_options' );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		return self::plugin_status()['active'] ? self::check_route_permission( self::REST_ROOT . '/core/site/data/connection' ) : true;
	}

	public static function permission_modules(): bool|\WP_Error {
		return self::check_read_route( self::REST_ROOT . '/core/modules/data/list' );
	}

	public static function permission_permissions(): bool|\WP_Error {
		return self::check_read_route( self::REST_ROOT . '/core/user/data/permissions', [], self::PERMISSIONS_MINIMUM_VERSION );
	}

	/**
	 * Permission callback for get-site-kit-pagespeed.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return true|\WP_Error
	 */
	public static function permission_pagespeed( $input = [] ) {
		$permission = Webmastery_MCP_Permissions::check( 'read' );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$validated = self::normalize_pagespeed_input( $input );
		return is_wp_error( $validated ) ? $validated : self::check_route_permission( self::REST_ROOT . '/modules/pagespeed-insights/data/pagespeed', $validated );
	}

	/**
	 * Report Site Kit availability, connection and authentication status.
	 *
	 * @return array{success: true, data: array{plugin: PluginStatus, connection: array{connected: bool, setup_completed: bool}|null, authentication: array{authenticated: bool, needs_reauthentication: bool}|null, compatibility: array{status: string, note: string}}}|\WP_Error
	 */
	public static function execute_status() {
		$plugin = self::plugin_status();
		if ( ! $plugin['active'] ) {
			return Webmastery_MCP_Response::ok( [
				'plugin'         => $plugin,
				'connection'     => null,
				'authentication' => null,
				'compatibility'  => [ 'status' => 'unavailable', 'note' => 'Google Site Kit must be active to inspect connection and authentication status.' ],
			] );
		}
		$connection = self::dispatch_route( self::REST_ROOT . '/core/site/data/connection' );
		if ( is_wp_error( $connection ) ) {
			return $connection;
		}
		$authentication = self::dispatch_route( self::REST_ROOT . '/core/user/data/authentication' );
		if ( is_wp_error( $authentication ) ) {
			return $authentication;
		}
		return Webmastery_MCP_Response::ok( [
			'plugin'         => $plugin,
			'connection'     => [ 'connected' => (bool) ( $connection['connected'] ?? false ), 'setup_completed' => (bool) ( $connection['setupCompleted'] ?? false ) ],
			'authentication' => [ 'authenticated' => (bool) ( $authentication['authenticated'] ?? false ), 'needs_reauthentication' => (bool) ( $authentication['needsReauthentication'] ?? false ) ],
			'compatibility'  => [ 'status' => 'supported', 'note' => 'Uses Google Site Kit internal REST routes as a compatibility adapter.' ],
		] );
	}

	/**
	 * List Site Kit modules with their safe states.
	 *
	 * @return array{success: true, data: array{items: list<ModuleRecord>, total: int}}|\WP_Error
	 */
	public static function execute_modules() {
		$modules = self::dispatch_read_route( self::REST_ROOT . '/core/modules/data/list' );
		if ( is_wp_error( $modules ) ) {
			return $modules;
		}
		$items = self::normalize_modules( $modules );
		return Webmastery_MCP_Response::ok( [ 'items' => $items, 'total' => count( $items ) ] );
	}

	/**
	 * Return the current user's Site Kit permission matrix.
	 *
	 * @return array{success: true, data: PermissionsRecord}|\WP_Error
	 */
	public static function execute_permissions() {
		$permissions = self::dispatch_read_route( self::REST_ROOT . '/core/user/data/permissions', [], self::PERMISSIONS_MINIMUM_VERSION );
		return is_wp_error( $permissions ) ? $permissions : Webmastery_MCP_Response::ok( self::normalize_permissions( $permissions ) );
	}

	/**
	 * Fetch a PageSpeed Insights summary through Site Kit.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array{success: true, data: PagespeedRecord}|\WP_Error
	 */
	public static function execute_pagespeed( $input = [] ) {
		$permission = Webmastery_MCP_Permissions::check( 'read' );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$validated = self::normalize_pagespeed_input( $input );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}
		if ( '' === $validated['url'] || ! self::is_same_site_url( $validated['url'] ) ) {
			return Webmastery_MCP_Response::local_error( 'invalid_url', 'PageSpeed URL must be an HTTP or HTTPS URL on the current site.' );
		}
		$modules = self::dispatch_route( self::REST_ROOT . '/core/modules/data/list', [], '', true );
		if ( is_wp_error( $modules ) ) {
			return $modules;
		}
		$module = array_column( self::normalize_modules( $modules ), null, 'slug' )['pagespeed-insights'] ?? null;
		if ( null === $module ) {
			return Webmastery_MCP_Response::local_error( 'site_kit_module_unavailable', 'The Site Kit PageSpeed Insights module is unavailable.' );
		}
		if ( ! $module['active'] ) {
			return Webmastery_MCP_Response::local_error( 'site_kit_module_inactive', 'The Site Kit PageSpeed Insights module is not active.' );
		}
		if ( ! $module['connected'] ) {
			return Webmastery_MCP_Response::local_error( 'site_kit_module_not_connected', 'The Site Kit PageSpeed Insights module is not connected.' );
		}
		$result = self::dispatch_route( self::REST_ROOT . '/modules/pagespeed-insights/data/pagespeed', $validated, '', true );
		return is_wp_error( $result ) ? $result : Webmastery_MCP_Response::ok( self::normalize_pagespeed( $result, $validated ) );
	}

	/**
	 * Check read capability and Site Kit route permission.
	 *
	 * @param string               $path            REST route path.
	 * @param array<string, mixed> $params          Query parameters.
	 * @param string               $minimum_version Minimum Site Kit version.
	 * @return true|\WP_Error
	 */
	private static function check_read_route( string $path, array $params = [], string $minimum_version = '' ): bool|\WP_Error {
		$permission = Webmastery_MCP_Permissions::check( 'read' );
		return is_wp_error( $permission ) ? $permission : self::check_route_permission( $path, $params, $minimum_version );
	}

	/**
	 * Check read capability and dispatch a Site Kit route with required permission callback.
	 *
	 * @param string               $path            REST route path.
	 * @param array<string, mixed> $params          Query parameters.
	 * @param string               $minimum_version Minimum Site Kit version.
	 * @return array<mixed>|\WP_Error
	 */
	private static function dispatch_read_route( string $path, array $params = [], string $minimum_version = '' ): array|\WP_Error {
		$permission = Webmastery_MCP_Permissions::check( 'read' );
		return is_wp_error( $permission ) ? $permission : self::dispatch_route( $path, $params, $minimum_version, true );
	}

	/**
	 * Installation, activation and version state of Google Site Kit.
	 *
	 * @return PluginStatus
	 */
	private static function plugin_status(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$plugins = function_exists( 'get_plugins' ) ? get_plugins() : [];
		$active  = ( function_exists( 'is_plugin_active' ) && is_plugin_active( self::PLUGIN_FILE ) )
			|| ( function_exists( 'is_plugin_active_for_network' ) && is_plugin_active_for_network( self::PLUGIN_FILE ) )
			|| defined( 'GOOGLESITEKIT_VERSION' )
			|| class_exists( 'Google\\Site_Kit\\Plugin' );
		$version = defined( 'GOOGLESITEKIT_VERSION' ) ? (string) GOOGLESITEKIT_VERSION : (string) ( $plugins[ self::PLUGIN_FILE ]['Version'] ?? '' );
		return [
			'installed' => isset( $plugins[ self::PLUGIN_FILE ] ) || $active,
			'active'    => $active,
			'version'   => '' !== $version ? sanitize_text_field( $version ) : null,
		];
	}

	/**
	 * Apply defaults to PageSpeed input and validate the strategy.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array{url: string, strategy: 'mobile'|'desktop'}|\WP_Error
	 */
	private static function normalize_pagespeed_input( array $input ): array|\WP_Error {
		$strategy = array_key_exists( 'strategy', $input ) ? $input['strategy'] : 'mobile';
		if ( ! in_array( $strategy, [ 'mobile', 'desktop' ], true ) ) {
			return Webmastery_MCP_Response::local_error( 'invalid_strategy', 'Strategy must be mobile or desktop.' );
		}
		return [ 'url' => empty( $input['url'] ) ? home_url( '/' ) : esc_url_raw( $input['url'] ), 'strategy' => $strategy ];
	}

	private static function is_same_site_url( string $url ): bool {
		$u = wp_parse_url( $url );
		$h = wp_parse_url( home_url( '/' ) );
		if ( ! is_array( $u ) || ! is_array( $h )
			|| ! in_array( strtolower( $u['scheme'] ?? '' ), [ 'http', 'https' ], true )
			|| isset( $u['user'] ) || isset( $u['pass'] ) || isset( $u['fragment'] )
			|| strtolower( $u['host'] ?? '' ) !== strtolower( $h['host'] ?? '' ) ) {
			return false;
		}
		$port = static fn( array $p ): int => isset( $p['port'] ) ? (int) $p['port'] : ( 'https' === strtolower( (string) ( $p['scheme'] ?? '' ) ) ? 443 : 80 );
		return $port( $u ) === $port( $h );
	}

	/**
	 * Run the permission callback of a Site Kit REST route for the current user.
	 *
	 * @param string               $path            REST route path.
	 * @param array<string, mixed> $params          Query parameters.
	 * @param string               $minimum_version Minimum Site Kit version.
	 * @return true|\WP_Error
	 */
	private static function check_route_permission( string $path, array $params = [], string $minimum_version = '' ): bool|\WP_Error {
		$route = self::find_route( $path, 'GET', $minimum_version );
		if ( is_wp_error( $route ) ) {
			return $route;
		}
		$callback = $route['endpoint']['permission_callback'] ?? null;
		if ( ! is_callable( $callback ) ) {
			return Webmastery_MCP_Response::local_error( 'site_kit_unsupported', 'The required Site Kit route has no usable permission check.' );
		}
		$allowed = call_user_func( $callback, self::build_request( $path, $params, $route['url_params'] ) );
		return is_wp_error( $allowed ) || false === $allowed || null === $allowed
			? Webmastery_MCP_Response::local_error( 'forbidden', self::FORBIDDEN_GUIDANCE )
			: true;
	}

	/**
	 * Dispatch a GET request to a Site Kit REST route and return its decoded data.
	 *
	 * @param string               $path                        REST route path.
	 * @param array<string, mixed> $params                      Query parameters.
	 * @param string               $minimum_version             Minimum Site Kit version.
	 * @param bool                 $require_permission_callback Whether the route must define a permission callback.
	 * @return array<mixed>|\WP_Error
	 */
	private static function dispatch_route( string $path, array $params = [], string $minimum_version = '', bool $require_permission_callback = false ): array|\WP_Error {
		$route = self::find_route( $path, 'GET', $minimum_version );
		if ( is_wp_error( $route ) ) {
			return $route;
		}
		if ( $require_permission_callback && ! is_callable( $route['endpoint']['permission_callback'] ?? null ) ) {
			return Webmastery_MCP_Response::local_error( 'site_kit_unsupported', 'The required Site Kit route has no usable permission check.' );
		}
		$response = rest_do_request( self::build_request( $path, $params, $route['url_params'] ) );
		if ( is_wp_error( $response ) ) {
			return Webmastery_MCP_Response::local_error( 'site_kit_request_failed', 'Google Site Kit could not complete the request.' );
		}
		if ( $response->is_error() ) {
			$error  = $response->as_error();
			$status = (int) $response->get_status();
			$code   = in_array( $status, [ 401, 403 ], true ) ? 'forbidden' : 'site_kit_request_failed';
			$data   = [ 'status' => $status ] + ( is_wp_error( $error ) && $error->get_error_code() ? [ 'upstream_code' => sanitize_key( $error->get_error_code() ) ] : [] );
			return Webmastery_MCP_Response::local_error( $code, 'forbidden' === $code ? self::FORBIDDEN_GUIDANCE : 'Google Site Kit could not complete the request.', $data );
		}
		$data = $response->get_data();
		if ( is_object( $data ) ) {
			$encoded = wp_json_encode( $data );
			$data    = false !== $encoded ? json_decode( $encoded, true ) : null;
		}
		return is_array( $data ) ? $data : Webmastery_MCP_Response::local_error( 'site_kit_invalid_response', 'Google Site Kit returned an unexpected response.' );
	}

	/**
	 * Build a GET REST request for a matched route.
	 *
	 * @param string                $path       REST route path.
	 * @param array<string, mixed>  $params     Query parameters.
	 * @param array<string, string> $url_params Captured URL parameters.
	 * @return \WP_REST_Request
	 */
	private static function build_request( string $path, array $params, array $url_params ) {
		$request = new WP_REST_Request( 'GET', $path );
		$request->set_query_params( $params );
		$request->set_url_params( $url_params );
		return $request;
	}

	/**
	 * Find the registered REST route and endpoint matching a path and method.
	 *
	 * @param string $path            REST route path.
	 * @param string $method          HTTP method.
	 * @param string $minimum_version Minimum Site Kit version.
	 * @return SiteKitRoute|\WP_Error
	 */
	private static function find_route( string $path, string $method, string $minimum_version = '' ): array|\WP_Error {
		$plugin = self::plugin_status();
		if ( ! $plugin['active'] ) {
			return Webmastery_MCP_Response::local_error( 'site_kit_unavailable', 'Google Site Kit is not active.' );
		}
		if ( ! function_exists( 'rest_get_server' ) ) {
			return Webmastery_MCP_Response::local_error( 'site_kit_unavailable', 'The WordPress REST server is unavailable.' );
		}
		foreach ( rest_get_server()->get_routes() as $pattern => $endpoints ) {
			if ( 1 !== preg_match( '@^' . $pattern . '$@i', $path, $matches ) ) {
				continue;
			}
			$url_params = array_filter( $matches, 'is_string', ARRAY_FILTER_USE_KEY );
			foreach ( $endpoints as $endpoint ) {
				$methods = $endpoint['methods'] ?? [];
				$allows  = is_string( $methods )
					? in_array( $method, array_map( 'trim', explode( ',', strtoupper( $methods ) ) ), true )
					: ( is_array( $methods ) && ( ! empty( $methods[ $method ] ) || in_array( $method, $methods, true ) ) );
				if ( $allows ) {
					return [ 'endpoint' => $endpoint, 'url_params' => $url_params ];
				}
			}
		}
		$version = $plugin['version'];
		if ( $minimum_version && $version && version_compare( $version, $minimum_version, '<' ) ) {
			return Webmastery_MCP_Response::local_error( 'site_kit_unsupported', "Google Site Kit {$minimum_version} or later is required.", [ 'detected_version' => $version, 'minimum_version' => $minimum_version ] );
		}
		return Webmastery_MCP_Response::local_error( 'site_kit_unsupported', 'The active Google Site Kit version does not expose a required compatibility route.', [ 'detected_version' => $version ] );
	}

	/**
	 * Reduce the Site Kit module list to safe module records.
	 *
	 * @param array<mixed> $modules Decoded module list from Site Kit.
	 * @return list<ModuleRecord>
	 */
	private static function normalize_modules( array $modules ): array {
		$slugs = static fn( $values ): array => is_array( $values ) ? array_values( array_unique( array_filter( array_map( 'sanitize_key', $values ) ) ) ) : [];
		$items = [];
		foreach ( $modules as $module ) {
			$slug = is_array( $module ) ? sanitize_key( $module['slug'] ?? '' ) : '';
			if ( '' === $slug ) {
				continue;
			}
			$items[] = [
				'slug'         => $slug,
				'name'         => sanitize_text_field( $module['name'] ?? $slug ),
				'available'    => true,
				'active'       => (bool) ( $module['active'] ?? false ),
				'connected'    => (bool) ( $module['connected'] ?? false ),
				'shareable'    => (bool) ( $module['shareable'] ?? false ),
				'dependencies' => $slugs( $module['dependencies'] ?? [] ),
				'dependants'   => $slugs( $module['dependants'] ?? [] ),
			];
		}
		return $items;
	}

	/**
	 * Group Site Kit capability results into base and per-module permissions.
	 *
	 * @param array<mixed> $permissions Capability results keyed by capability name.
	 * @return PermissionsRecord
	 */
	private static function normalize_permissions( array $permissions ): array {
		$base    = array_fill_keys( self::BASE_PERMISSIONS, false );
		$modules = [];
		foreach ( $permissions as $capability => $allowed ) {
			if ( str_starts_with( (string) $capability, 'googlesitekit_' ) ) {
				$name = substr( (string) $capability, 14 );
				if ( array_key_exists( $name, $base ) ) {
					$base[ $name ] = (bool) $allowed;
					continue;
				}
			}
			if ( ! preg_match( '/^googlesitekit_([a-z_]+)::(.+)$/', (string) $capability, $matches ) || ! isset( self::META_PERMISSIONS[ $matches[1] ] ) ) {
				continue;
			}
			$slug = sanitize_key( json_decode( $matches[2], true )[0] ?? '' );
			if ( '' !== $slug ) {
				$modules[ $slug ]                                        ??= array_fill_keys( array_values( self::META_PERMISSIONS ), false );
				$modules[ $slug ][ self::META_PERMISSIONS[ $matches[1] ] ] = (bool) $allowed;
			}
		}
		ksort( $modules );
		return [ 'permissions' => $base, 'modules' => $modules ];
	}

	/**
	 * Reduce a PageSpeed Insights result to a safe summary.
	 *
	 * @param array<mixed>                                     $result Decoded PageSpeed response from Site Kit.
	 * @param array{url: string, strategy: 'mobile'|'desktop'} $input  Validated PageSpeed input.
	 * @return PagespeedRecord
	 */
	private static function normalize_pagespeed( array $result, array $input ): array {
		$pick       = static function ( array $source, array $keys, callable $map ): array {
			$out = [];
			foreach ( $keys as $key ) {
				if ( is_array( $source[ $key ] ?? null ) ) {
					$out[ $key ] = $map( $source[ $key ] );
				}
			}
			return $out;
		};
		$lighthouse = is_array( $result['lighthouseResult'] ?? null ) ? $result['lighthouseResult'] : [];
		$experience = $result['loadingExperience'] ?? [];

		return [
			'requested_url'      => $input['url'],
			'strategy'           => $input['strategy'],
			'id'                 => esc_url_raw( $result['id'] ?? $input['url'] ),
			'analysis_timestamp' => sanitize_text_field( $result['analysisUTCTimestamp'] ?? '' ),
			'field_data'         => is_array( $experience ) ? [
				'overall_category' => sanitize_key( $experience['overall_category'] ?? '' ),
				'metrics'          => $pick(
					is_array( $experience['metrics'] ?? null ) ? $experience['metrics'] : [],
					[ 'LARGEST_CONTENTFUL_PAINT_MS', 'FIRST_CONTENTFUL_PAINT_MS', 'CUMULATIVE_LAYOUT_SHIFT_SCORE', 'INTERACTION_TO_NEXT_PAINT', 'EXPERIMENTAL_TIME_TO_FIRST_BYTE' ],
					static fn( $v ) => [ 'percentile' => isset( $v['percentile'] ) ? (float) $v['percentile'] : null, 'category' => sanitize_key( $v['category'] ?? '' ) ]
				),
			] : [ 'overall_category' => null, 'metrics' => [] ],
			'categories'         => $pick(
				is_array( $lighthouse['categories'] ?? null ) ? $lighthouse['categories'] : [],
				[ 'performance', 'accessibility', 'best-practices', 'seo' ],
				static fn( $v ) => [ 'score' => isset( $v['score'] ) ? (float) $v['score'] : null ]
			),
			'audits'             => $pick(
				is_array( $lighthouse['audits'] ?? null ) ? $lighthouse['audits'] : [],
				[ 'first-contentful-paint', 'largest-contentful-paint', 'cumulative-layout-shift', 'total-blocking-time', 'speed-index', 'interaction-to-next-paint' ],
				static fn( $v ) => [
					'score'         => isset( $v['score'] ) ? (float) $v['score'] : null,
					'numeric_value' => isset( $v['numericValue'] ) ? (float) $v['numericValue'] : null,
					'numeric_unit'  => sanitize_key( $v['numericUnit'] ?? '' ),
					'display_value' => sanitize_text_field( $v['displayValue'] ?? '' ),
				]
			),
		];
	}
}
