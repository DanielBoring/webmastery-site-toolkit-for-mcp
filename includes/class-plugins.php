<?php

defined( 'ABSPATH' ) || exit;

/**
 * Plugin listing, audit, activation and deactivation abilities.
 *
 * @phpstan-type PluginRecord array{plugin: string, name: string, version: string, active: bool, network_active: bool, update_available: bool}
 * @phpstan-type PluginAuditRecord array{plugin: string, name: string, slug: string, version: string, active: bool, update_available: bool, new_version: string|null, tested_up_to: string|null, requires_wp: string|null, abandoned: bool, days_since_update: int|null, critical_update: bool}
 * @phpstan-type PluginCriticalUpdate array{plugin: string, name: string, slug: string, version: string, new_version: string|null}
 * @phpstan-type PluginDeprecation array{field: string, replacement: string, removal: string, reason: string}
 */
class Webmastery_MCP_Plugins {

	/**
	 * Basenames of active plugins, including network-activated ones on multisite.
	 *
	 * @return list<string>
	 */
	public static function active_basenames(): array {
		$active = get_option( 'active_plugins', [] );
		$active = is_array( $active ) ? $active : [];
		if ( is_multisite() ) {
			$network = get_site_option( 'active_sitewide_plugins', [] );
			if ( is_array( $network ) ) {
				$active = array_merge( $active, array_keys( $network ) );
			}
		}
		return array_values( array_unique( array_map( 'strval', $active ) ) );
	}

	public static function register(): void {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		self::register_list();
		self::register_audit();
		self::register_activate();
		self::register_deactivate();
	}

	/**
	 * Permission callback shared by the plugin abilities.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return true|\WP_Error
	 */
	public static function permission( $input = [] ) {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return Webmastery_MCP_Response::legacy_wp_error( 'missing_capability', 'Requires activate_plugins capability.', [ 'capability' => 'activate_plugins' ], 403 );
		}
		if ( ! empty( $input['network_wide'] ) ) {
			if ( ! is_multisite() ) {
				return Webmastery_MCP_Response::legacy_wp_error( 'invalid_context', 'Network-wide plugin management is only available on multisite installations.', [ 'network_wide' => true ], 400 );
			}
			if ( ! current_user_can( 'manage_network_plugins' ) ) {
				return Webmastery_MCP_Response::legacy_wp_error( 'network_admin_required', 'Network-wide plugin management requires manage_network_plugins capability.', [ 'capability' => 'manage_network_plugins' ], 403 );
			}
		}
		return true;
	}

	/**
	 * List installed plugins and their activation state.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array{success: true, data: array{items: list<PluginRecord>}}|\WP_Error
	 */
	public static function list_plugins( $input = [] ) {
		$permission = self::permission( $input );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$plugins = self::get_plugins();
		$updates = $plugins ? self::get_update_plugins_transient() : null;
		$items   = [];
		foreach ( $plugins as $plugin => $plugin_data ) {
			$items[] = self::normalize_plugin( $plugin, $plugin_data, $updates );
		}
		return Webmastery_MCP_Response::ok( [ 'items' => $items ] );
	}

	/**
	 * Audit installed plugins for inactive, outdated and potentially abandoned entries.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array{success: true, data: array{inactive_count: int, updates_available_count: int, potentially_abandoned_count: int, critical_updates: list<PluginCriticalUpdate>, deprecations: list<PluginDeprecation>, items: list<PluginAuditRecord>}}|\WP_Error
	 */
	public static function plugin_audit( $input = [] ) {
		$permission = self::permission( $input );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$updates        = self::get_update_plugins_transient();
		$items          = [];
		$critical_items = [];
		$inactive       = 0;
		$available      = 0;
		$abandoned      = 0;
		foreach ( self::get_plugins() as $plugin => $plugin_data ) {
			$item       = self::normalize_plugin_audit( $plugin, $plugin_data, $updates );
			$items[]    = $item;
			$inactive  += (int) ! $item['active'];
			$available += (int) $item['update_available'];
			$abandoned += (int) $item['abandoned'];
			if ( $item['critical_update'] ) {
				$critical_items[] = array_intersect_key( $item, array_flip( [ 'plugin', 'name', 'slug', 'version', 'new_version' ] ) );
			}
		}
		$reason = 'WordPress.org update data does not identify security releases, so this is false or empty unless a third-party update source sets a security flag. Do not read it as "no security updates pending".';
		return Webmastery_MCP_Response::ok( [
			'inactive_count'              => $inactive,
			'updates_available_count'     => $available,
			'potentially_abandoned_count' => $abandoned,
			'critical_updates'            => $critical_items,
			'deprecations'                => [
				[ 'field' => 'critical_updates', 'replacement' => 'updates_available_count and items[].update_available', 'removal' => '4.0.0', 'reason' => $reason ],
				[ 'field' => 'items[].critical_update', 'replacement' => 'items[].update_available', 'removal' => '4.0.0', 'reason' => $reason ],
			],
			'items'                       => $items,
		] );
	}

	/**
	 * Activate a plugin resolved from the input.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array{success: true, data: PluginRecord}|\WP_Error
	 */
	public static function activate_plugin( $input = [] ) {
		$target = self::resolve_target( $input );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		[ $plugin, $plugins, $network_wide ] = $target;
		if ( ! self::is_active( $plugin, $network_wide ) && is_wp_error( activate_plugin( $plugin, '', $network_wide, false ) ) ) {
			return Webmastery_MCP_Response::legacy_wp_error( 'dependency_failure', 'The plugin could not be activated because a dependency or activation check failed.', [ 'plugin' => $plugin, 'network_wide' => $network_wide ], 409 );
		}
		return Webmastery_MCP_Response::ok( self::normalize_plugin( $plugin, $plugins[ $plugin ] ) );
	}

	/**
	 * Deactivate a plugin resolved from the input.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array{success: true, data: PluginRecord}|\WP_Error
	 */
	public static function deactivate_plugin( $input = [] ) {
		$target = self::resolve_target( $input );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		[ $plugin, $plugins, $network_wide ] = $target;
		$protected                           = [ plugin_basename( dirname( __DIR__ ) . '/webmastery-site-toolkit-for-mcp.php' ), 'mcp-adapter/mcp-adapter.php' ];
		if ( in_array( $plugin, $protected, true ) && empty( $input['force'] ) ) {
			return Webmastery_MCP_Response::legacy_wp_error( 'precondition_failed', 'Deactivation is blocked for this protected plugin unless force is true.', [ 'plugin' => $plugin, 'force_required' => true ], 409 );
		}
		if ( is_multisite() && ! $network_wide && is_plugin_active_for_network( $plugin ) ) {
			return Webmastery_MCP_Response::legacy_wp_error( 'network_context_required', 'This plugin is network active. Deactivate it with network_wide=true from a network admin context.', [ 'plugin' => $plugin ], 409 );
		}
		if ( self::is_active( $plugin, $network_wide ) ) {
			deactivate_plugins( $plugin, false, $network_wide );
			if ( self::is_active( $plugin, $network_wide ) ) {
				return Webmastery_MCP_Response::legacy_wp_error( 'precondition_failed', 'Plugin could not be deactivated.', [ 'plugin' => $plugin, 'network_wide' => $network_wide ], 409 );
			}
		}
		return Webmastery_MCP_Response::ok( self::normalize_plugin( $plugin, $plugins[ $plugin ] ) );
	}

	private static function register_list(): void {
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/list-plugins', \Webmastery_MCP_Tool::def( 'List Plugins', 'List installed WordPress plugins and their activation state.', [ self::class, 'list_plugins' ], [ self::class, 'permission' ] ) );
	}

	private static function register_audit(): void {
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/plugin-audit', \Webmastery_MCP_Tool::def( 'Plugin Audit', 'Audit installed WordPress plugins for inactive plugins, cached update availability, compatibility metadata, and potentially abandoned plugins.', [ self::class, 'plugin_audit' ], [ self::class, 'permission' ] ) );
	}

	private static function register_activate(): void {
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/activate-plugin', \Webmastery_MCP_Tool::def( 'Activate Plugin', 'Activate a WordPress plugin by canonical plugin basename.', [ self::class, 'activate_plugin' ], [ self::class, 'permission' ], \Webmastery_MCP_Tool::IDEMPOTENT_WRITE, self::plugin_action_schema( false ) ) );
	}

	private static function register_deactivate(): void {
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/deactivate-plugin', \Webmastery_MCP_Tool::def( 'Deactivate Plugin', 'Deactivate a WordPress plugin by canonical plugin basename.', [ self::class, 'deactivate_plugin' ], [ self::class, 'permission' ], \Webmastery_MCP_Tool::IDEMPOTENT_DESTRUCTIVE, self::plugin_action_schema( true ) ) );
	}

	/**
	 * Input schema for activate-plugin and deactivate-plugin.
	 *
	 * @param bool $include_force Whether to include the force flag.
	 * @return array<string, mixed>
	 */
	private static function plugin_action_schema( bool $include_force ): array {
		$properties = [
			'plugin' => [ 'type' => 'string', 'description' => 'Canonical plugin basename, for example akismet/akismet.php.' ],
			'slug'   => [ 'type' => 'string', 'description' => 'Optional plugin slug when it resolves to exactly one installed plugin.' ],
		];
		if ( $include_force ) {
			$properties['force'] = [ 'type' => 'boolean', 'default' => false, 'description' => 'Allow deactivation of protected plugins when the caller is permitted to manage plugins.' ];
		}
		$properties['network_wide'] = [ 'type' => 'boolean', 'default' => false ];
		return [ 'type' => 'object', 'properties' => $properties ];
	}

	/**
	 * Installed plugins sorted by basename.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function get_plugins(): array {
		$plugins = get_plugins();
		ksort( $plugins );
		return $plugins;
	}

	/**
	 * Whether a plugin is active in the requested scope.
	 *
	 * @phpstan-impure
	 *
	 * @param string $plugin       Plugin basename.
	 * @param bool   $network_wide Whether to check network activation.
	 */
	private static function is_active( string $plugin, bool $network_wide ): bool {
		return $network_wide ? is_plugin_active_for_network( $plugin ) : is_plugin_active( $plugin );
	}

	/**
	 * Check permission and resolve the target plugin basename.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array{0: string, 1: array<string, array<string, mixed>>, 2: bool}|\WP_Error
	 */
	private static function resolve_target( array $input ) {
		$permission = self::permission( $input );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$plugins = self::get_plugins();
		$plugin  = self::resolve_plugin_basename( $input, $plugins );
		return is_wp_error( $plugin ) ? $plugin : [ $plugin, $plugins, ! empty( $input['network_wide'] ) ];
	}

	/**
	 * Resolve a plugin basename from plugin or slug input.
	 *
	 * @param array<string, mixed>                $input   Ability input.
	 * @param array<string, array<string, mixed>> $plugins Installed plugins keyed by basename.
	 * @return string|\WP_Error
	 */
	private static function resolve_plugin_basename( array $input, array $plugins ) {
		if ( ! empty( $input['plugin'] ) ) {
			$identifier = trim( wp_normalize_path( sanitize_text_field( $input['plugin'] ) ) );
			$plugin     = plugin_basename( $identifier );
			if ( isset( $plugins[ $identifier ] ) ) {
				return $identifier;
			}
			return isset( $plugins[ $plugin ] )
				? $plugin
				: Webmastery_MCP_Response::legacy_wp_error( 'plugin_not_found', 'No installed plugin matches the provided plugin basename.', [ 'plugin' => $identifier ], 404 );
		}
		if ( ! empty( $input['slug'] ) ) {
			$slug    = sanitize_key( $input['slug'] );
			$matches = array_values( array_filter( array_keys( $plugins ), static function ( string $plugin ) use ( $slug ): bool {
				$parts = explode( '/', $plugin );
				return basename( $plugin, '.php' ) === $slug || ( count( $parts ) > 1 && $parts[0] === $slug );
			} ) );
			if ( 1 === count( $matches ) ) {
				return $matches[0];
			}
			return $matches
				? Webmastery_MCP_Response::legacy_wp_error( 'invalid_identifier', 'Plugin slug is ambiguous. Use the canonical plugin basename instead.', [ 'slug' => $slug, 'matches' => $matches ], 400 )
				: Webmastery_MCP_Response::legacy_wp_error( 'plugin_not_found', 'No installed plugin matches the provided plugin slug.', [ 'slug' => $slug ], 404 );
		}
		return Webmastery_MCP_Response::legacy_wp_error( 'invalid_identifier', 'Provide a plugin basename in plugin or an unambiguous slug in slug.', [ 'accepted_fields' => [ 'plugin', 'slug' ] ], 400 );
	}

	/**
	 * Build the list record for one installed plugin.
	 *
	 * @param string               $plugin      Plugin basename.
	 * @param array<string, mixed> $plugin_data Plugin header data.
	 * @param object|null          $updates     Update snapshot.
	 * @return PluginRecord
	 */
	private static function normalize_plugin( string $plugin, array $plugin_data, ?object $updates = null ): array {
		$updates ??= self::get_update_plugins_transient();
		return [
			'plugin'           => $plugin,
			'name'             => $plugin_data['Name'] ?? $plugin,
			'version'          => $plugin_data['Version'] ?? '',
			'active'           => is_plugin_active( $plugin ),
			'network_active'   => is_multisite() && is_plugin_active_for_network( $plugin ),
			'update_available' => isset( $updates->response[ $plugin ] ),
		];
	}

	/**
	 * Build the audit record for one installed plugin.
	 *
	 * @param string               $plugin      Plugin basename.
	 * @param array<string, mixed> $plugin_data Plugin header data.
	 * @param object               $updates     Update data.
	 * @return PluginAuditRecord
	 */
	private static function normalize_plugin_audit( string $plugin, array $plugin_data, object $updates ): array {
		$update       = $updates->response[ $plugin ] ?? null;
		$no_update    = isset( $updates->no_update ) && is_array( $updates->no_update ) ? ( $updates->no_update[ $plugin ] ?? null ) : null;
		$no_update    = is_array( $no_update ) ? (object) $no_update : ( is_object( $no_update ) ? $no_update : null );
		$records      = [ $update, $no_update ];
		$first_scalar = static function ( string $prop ) use ( $records ): ?string {
			foreach ( $records as $record ) {
				if ( is_object( $record ) && ! empty( $record->{$prop} ) && is_scalar( $record->{$prop} ) ) {
					return (string) $record->{$prop};
				}
			}
			return null;
		};
		$raw_slug     = $first_scalar( 'slug' );
		$parts        = explode( '/', $plugin );
		$slug         = sanitize_key( $raw_slug ?? ( count( $parts ) > 1 ? $parts[0] : basename( $plugin, '.php' ) ) );
		$raw_req      = $first_scalar( 'requires' ) ?? ( ! empty( $plugin_data['RequiresWP'] ) ? (string) $plugin_data['RequiresWP'] : null );
		$tested_up_to = self::get_plugin_tested_up_to( $plugin, is_object( $update ) ? $update : null, $no_update );
		$critical     = is_object( $update ) && ( ! empty( $update->security ) || ! empty( $update->security_update ) || ! empty( $update->is_security_update ) );

		return [
			'plugin'            => $plugin,
			'name'              => $plugin_data['Name'] ?? $plugin,
			'slug'              => $slug,
			'version'           => $plugin_data['Version'] ?? '',
			'active'            => is_plugin_active( $plugin ),
			'update_available'  => null !== $update,
			'new_version'       => null !== $update && isset( $update->new_version ) ? (string) $update->new_version : null,
			'tested_up_to'      => $tested_up_to,
			'requires_wp'       => null !== $raw_req ? sanitize_text_field( $raw_req ) : null,
			'abandoned'         => self::is_potentially_abandoned( $tested_up_to ),
			'days_since_update' => self::get_days_since_update( $plugin ),
			'critical_update'   => $critical,
		];
	}

	private static function get_update_plugins_transient(): object {
		$updates = get_site_transient( 'update_plugins' );
		$updates = is_object( $updates ) ? $updates : (object) [];
		if ( ! isset( $updates->response ) || ! is_array( $updates->response ) ) {
			$updates->response = [];
		}
		return $updates;
	}

	private static function get_plugin_tested_up_to( string $plugin, ?object $update, ?object $no_update ): ?string {
		foreach ( [ $update, $no_update ] as $record ) {
			foreach ( is_object( $record ) ? [ 'tested', 'tested_up_to' ] : [] as $property ) {
				$version = isset( $record->{$property} ) ? self::sanitize_version_string( $record->{$property} ) : null;
				if ( null !== $version ) {
					return $version;
				}
			}
		}
		$version = self::sanitize_version_string( self::get_readme_tested_up_to( $plugin ) );
		if ( null !== $version ) {
			return $version;
		}
		$path = WP_PLUGIN_DIR . '/' . $plugin;
		if ( ! file_exists( $path ) ) {
			return null;
		}
		$headers = get_file_data( $path, [ 'TestedUpTo' => 'Tested up to' ], 'plugin' );
		return isset( $headers['TestedUpTo'] ) ? self::sanitize_version_string( sanitize_text_field( $headers['TestedUpTo'] ) ) : null;
	}

	/**
	 * Accept only short dotted numeric version strings.
	 *
	 * @param mixed $value Raw version value.
	 */
	private static function sanitize_version_string( $value ): ?string {
		if ( ! is_string( $value ) && ! is_int( $value ) && ! is_float( $value ) ) {
			return null;
		}
		$value = trim( (string) $value );
		return strlen( $value ) <= 20 && 1 === preg_match( '/^\d+(?:\.\d+){0,3}$/D', $value ) ? $value : null;
	}

	private static function get_readme_tested_up_to( string $plugin ): ?string {
		$directory    = dirname( $plugin );
		$plugins_root = in_array( $directory, [ '.', '', '/', '\\' ], true ) ? false : realpath( WP_PLUGIN_DIR );
		$plugin_root  = false !== $plugins_root ? realpath( $plugins_root . '/' . $directory ) : false;
		if ( false === $plugins_root || false === $plugin_root || ! self::is_path_inside( $plugin_root, $plugins_root ) ) {
			return null;
		}
		foreach ( [ 'readme.txt', 'README.txt', 'Readme.txt', 'README.TXT' ] as $filename ) {
			$readme = realpath( $plugin_root . '/' . $filename );
			if ( false === $readme || ! is_file( $readme ) || ! self::is_path_inside( $readme, $plugin_root ) ) {
				continue;
			}
			$headers = get_file_data( $readme, [ 'TestedUpTo' => 'Tested up to' ] );
			return isset( $headers['TestedUpTo'] ) && '' !== $headers['TestedUpTo'] ? (string) $headers['TestedUpTo'] : null;
		}
		return null;
	}

	private static function is_path_inside( string $path, string $root ): bool {
		return 0 === strpos( $path, rtrim( $root, '/\\' ) . DIRECTORY_SEPARATOR );
	}

	private static function is_potentially_abandoned( ?string $tested_up_to ): bool {
		if ( empty( $tested_up_to ) ) {
			return false;
		}
		$index   = static fn( string $v ): ?int => preg_match( '/^(\d+)(?:\.(\d+))?/', $v, $m ) ? ( absint( $m[1] ) * 10 ) + ( isset( $m[2] ) ? absint( $m[2] ) : 0 ) : null;
		$current = $index( (string) get_bloginfo( 'version' ) );
		$tested  = $index( $tested_up_to );
		return null !== $current && null !== $tested && ( $current - $tested ) >= 2;
	}

	private static function get_days_since_update( string $plugin ): ?int {
		$path = WP_PLUGIN_DIR . '/' . $plugin;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_filemtime -- Read-only audit of an installed plugin's local file timestamp.
		$modified = file_exists( $path ) ? filemtime( $path ) : false;
		return false === $modified ? null : max( 0, (int) floor( ( time() - $modified ) / DAY_IN_SECONDS ) );
	}
}
