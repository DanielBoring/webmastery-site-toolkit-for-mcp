<?php

defined( 'ABSPATH' ) || exit;

class Webmastery_MCP_Performance_Status {

	private const KNOWN_PAGE_CACHE_PLUGINS = [
		'wp-super-cache/wp-cache.php'                                 => 'WP Super Cache',
		'w3-total-cache/w3-total-cache.php'                           => 'W3 Total Cache',
		'wp-rocket/wp-rocket.php'                                     => 'WP Rocket',
		'litespeed-cache/litespeed-cache.php'                         => 'LiteSpeed Cache',
		'nginx-helper/nginx-helper.php'                               => 'Nginx Helper',
		'wp-fastest-cache/wpFastestCache.php'                         => 'WP Fastest Cache',
		'wp-optimize/wp-optimize.php'                                 => 'WP-Optimize',
		'cache-enabler/cache-enabler.php'                             => 'Cache Enabler',
		'autoptimize/autoptimize.php'                                 => 'Autoptimize',
		'breeze/breeze.php'                                           => 'Breeze',
		'comet-cache/comet-cache.php'                                 => 'Comet Cache',
		'hummingbird-performance/wp-hummingbird.php'                  => 'Hummingbird',
		'sg-cachepress/sg-cachepress.php'                             => 'Speed Optimizer',
		'wp-cloudflare-page-cache/wp-cloudflare-super-page-cache.php' => 'Super Page Cache for Cloudflare',
	];

	public static function register(): void {
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/performance-status', \Webmastery_MCP_Tool::def(
			'Performance Status',
			'Inspect WordPress caching and performance-related configuration including object cache, page cache plugins, memory limits, revision limits, autosave interval, and script concatenation.',
			[ self::class, 'execute' ],
			[ self::class, 'permission' ]
		) );
	}

	public static function permission(): bool|\WP_Error {
		return Webmastery_MCP_Permissions::check( 'manage_options' );
	}

	/**
	 * Inspect caching and performance configuration.
	 *
	 * @param array<string, mixed> $input Ability input (unused).
	 * @return array<string, mixed>
	 */
	public static function execute( $input = [] ): array {
		$active_plugins = self::get_active_plugin_basenames();
		$cache_plugins  = [];
		foreach ( self::KNOWN_PAGE_CACHE_PLUGINS as $basename => $name ) {
			if ( in_array( $basename, $active_plugins, true ) ) {
				$cache_plugins[] = [ 'name' => $name, 'basename' => $basename ];
			}
		}
		$server_memory = ini_get( 'memory_limit' );
		$const_value   = static function ( string $name ) {
			if ( ! defined( $name ) ) {
				return null;
			}
			$v = constant( $name );
			return is_bool( $v ) || is_int( $v ) || is_float( $v ) || is_string( $v ) || null === $v ? $v : (string) $v;
		};

		return \Webmastery_MCP_Response::ok( [
			'object_cache'        => [
				'external_object_cache_active' => wp_using_ext_object_cache(),
				'object_cache_dropin_present'  => file_exists( WP_CONTENT_DIR . '/object-cache.php' ),
			],
			'page_cache'          => [
				'known_page_cache_active'       => [] !== $cache_plugins,
				'active_known_plugins'          => $cache_plugins,
				'advanced_cache_dropin_present' => file_exists( WP_CONTENT_DIR . '/advanced-cache.php' ),
			],
			'memory'              => [
				'wp_memory_limit'     => defined( 'WP_MEMORY_LIMIT' ) ? (string) WP_MEMORY_LIMIT : null,
				'server_memory_limit' => false === $server_memory ? null : (string) $server_memory,
			],
			'post_revisions'      => [
				'defined' => defined( 'WP_POST_REVISIONS' ),
				'value'   => $const_value( 'WP_POST_REVISIONS' ),
			],
			'autosave'            => [
				'defined'          => defined( 'AUTOSAVE_INTERVAL' ),
				'interval_seconds' => defined( 'AUTOSAVE_INTERVAL' ) ? absint( AUTOSAVE_INTERVAL ) : 60,
			],
			'concatenate_scripts' => [
				'defined'  => defined( 'CONCATENATE_SCRIPTS' ),
				'value'    => $const_value( 'CONCATENATE_SCRIPTS' ),
				'disabled' => defined( 'CONCATENATE_SCRIPTS' ) && ! (bool) CONCATENATE_SCRIPTS,
			],
		] );
	}

	/**
	 * Active plugin basenames.
	 *
	 * @return array<int, string>
	 */
	private static function get_active_plugin_basenames(): array {
		return Webmastery_MCP_Plugins::active_basenames();
	}
}
