<?php

defined( 'ABSPATH' ) || exit;

class Webmastery_MCP_Site_Info {

	public static function register(): void {
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/get-site-info', \Webmastery_MCP_Tool::def(
			'Get Site Info',
			'Get stable, non-sensitive WordPress site details for MCP workflows.',
			[ self::class, 'get_site_info' ],
			[ self::class, 'permission' ]
		) );

		wp_register_ability( 'webmastery-site-toolkit-for-mcp/get-user-info', \Webmastery_MCP_Tool::def(
			'Get Current User Info',
			'Get stable profile and capability summary details for the authenticated WordPress user.',
			[ self::class, 'get_user_info' ],
			[ self::class, 'permission' ]
		) );

		wp_register_ability( 'webmastery-site-toolkit-for-mcp/get-environment-info', \Webmastery_MCP_Tool::def(
			'Get Environment Info',
			'Get administrative WordPress runtime details without filesystem paths or secrets.',
			[ self::class, 'get_environment_info' ],
			[ self::class, 'admin_permission' ]
		) );
	}

	public static function permission(): bool|\WP_Error {
		return Webmastery_MCP_Permissions::check( 'read' );
	}

	public static function admin_permission(): bool|\WP_Error {
		return Webmastery_MCP_Permissions::check( 'manage_options' );
	}

	/**
	 * Site details.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_site_info(): array {
		$tz = get_option( 'timezone_string' );
		if ( ! is_string( $tz ) || '' === $tz ) {
			$offset  = (float) get_option( 'gmt_offset', 0 );
			$minutes = (int) round( abs( $offset ) * 60 );
			$tz      = sprintf( 'UTC%s%02d:%02d', $offset < 0 ? '-' : '+', intdiv( $minutes, 60 ), $minutes % 60 );
		}
		return \Webmastery_MCP_Response::ok( [
			'blog_name'           => get_bloginfo( 'name' ),
			'tagline'             => get_bloginfo( 'description' ),
			'site_url'            => site_url(),
			'home_url'            => home_url(),
			'language'            => get_bloginfo( 'language' ),
			'active_theme'        => [ 'name' => wp_get_theme()->get( 'Name' ) ],
			'timezone'            => $tz,
			'is_multisite'        => is_multisite(),
			'permalink_structure' => (string) get_option( 'permalink_structure', '' ),
		] );
	}

	/**
	 * Current user details.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_user_info(): array {
		$user = wp_get_current_user();
		$caps = [];
		foreach ( [ 'read', 'edit_posts', 'edit_pages', 'upload_files', 'manage_categories', 'moderate_comments', 'list_users', 'activate_plugins', 'manage_options' ] as $cap ) {
			$caps[ $cap ] = current_user_can( $cap );
		}
		return \Webmastery_MCP_Response::ok( [
			'id'           => (int) $user->ID,
			'login'        => $user->user_login,
			'display_name' => $user->display_name,
			'email'        => $user->user_email,
			'roles'        => array_values( array_map( 'strval', (array) $user->roles ) ),
			'capabilities' => $caps,
		] );
	}

	/**
	 * Environment details.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_environment_info(): array {
		global $wpdb;
		$theme = wp_get_theme();
		return \Webmastery_MCP_Response::ok( [
			'php_version'         => PHP_VERSION,
			'mysql_version'       => (string) $wpdb->db_version(),
			'wordpress_version'   => get_bloginfo( 'version' ),
			'active_theme'        => [ 'name' => $theme->get( 'Name' ), 'version' => $theme->get( 'Version' ) ],
			'wp_environment_type' => wp_get_environment_type(),
			'locale'              => get_locale(),
		] );
	}
}
