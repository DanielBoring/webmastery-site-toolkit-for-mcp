<?php

defined( 'ABSPATH' ) || exit;

class Webmastery_MCP_Database_Health {

	private const AUTOLOAD_THRESHOLD_BYTES = 921600;
	private const CORE_TABLES              = [
		'posts',
		'comments',
		'links',
		'options',
		'postmeta',
		'terms',
		'term_taxonomy',
		'term_relationships',
		'termmeta',
		'commentmeta',
		'users',
		'usermeta',
		'blogs',
		'blogmeta',
		'signups',
		'site',
		'sitemeta',
		'registration_log',
	];

	public static function register(): void {
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/database-health', \Webmastery_MCP_Tool::def(
			'Database Health',
			'Audit WordPress database bloat indicators including revisions, orphaned post meta, expired transients, autoloaded options, and table sizes.',
			[ self::class, 'execute' ],
			[ self::class, 'permission' ],
			\Webmastery_MCP_Tool::READ,
			\Webmastery_MCP_Tool::optional_input( [
				'include_table_names' => [
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'Deliberately send raw database table identifiers, including the configured prefix and plugin/custom names, to the model provider. Administrator diagnostics only; omitted or false uses private labels.',
				],
			] )
		) );
	}

	public static function permission(): bool|\WP_Error {
		return Webmastery_MCP_Permissions::check( 'manage_options' );
	}

	/**
	 * Audit database bloat indicators.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array{success: true, data: array<string, mixed>}|WP_Error
	 */
	public static function execute( $input = [] ) {
		$permission = self::permission();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		if ( ! is_array( $input ) || ( array_key_exists( 'include_table_names', $input ) && ! is_bool( $input['include_table_names'] ) ) ) {
			return Webmastery_MCP_Response::local_error( 'invalid_input', 'include_table_names must be a boolean.' );
		}
		$include_table_names = $input['include_table_names'] ?? false;

		$sections = [
			'post_revisions'     => static fn() => self::get_revision_report(),
			'orphaned_post_meta' => static fn() => self::get_orphaned_post_meta_report(),
			'expired_transients' => static fn() => self::get_expired_transients_report(),
			'autoloaded_options' => static fn() => self::get_autoloaded_options_report(),
			'table_sizes'        => static fn() => self::get_table_sizes( $include_table_names ),
		];
		$data     = [];
		foreach ( $sections as $key => $runner ) {
			$result = $runner();
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$data[ $key ] = $result;
		}
		return Webmastery_MCP_Response::ok( $data );
	}

	private static function query_var( string $sql, string $context ): int|\WP_Error {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared administrator database health audit query.
		$value = $wpdb->get_var( $sql );
		return '' !== $wpdb->last_error ? self::database_error( $context ) : absint( $value );
	}

	/**
	 * Count post revisions and estimate their size.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	private static function get_revision_report(): array|\WP_Error {
		global $wpdb;

		$count = self::query_var( $wpdb->prepare( "SELECT COUNT(1) FROM {$wpdb->posts} WHERE post_type = %s", 'revision' ), 'post revisions' );
		if ( is_wp_error( $count ) ) {
			return $count;
		}
		$avg = self::query_var(
			$wpdb->prepare( 'SELECT AVG_ROW_LENGTH FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s LIMIT 1', $wpdb->dbname, $wpdb->posts ),
			'post revision size estimate'
		);
		if ( is_wp_error( $avg ) ) {
			return $avg;
		}

		$defined          = defined( 'WP_POST_REVISIONS' );
		$raw_limit        = $defined ? constant( 'WP_POST_REVISIONS' ) : null;
		$limit_value      = ! $defined ? null : ( is_bool( $raw_limit ) ? $raw_limit : ( is_numeric( $raw_limit ) ? (int) $raw_limit : (string) $raw_limit ) );
		$limit_configured = false === $limit_value || ( is_int( $limit_value ) && $limit_value >= 0 );

		return [
			'count'                     => $count,
			'estimated_bytes'           => $count * $avg,
			'wp_post_revisions_defined' => $defined,
			'wp_post_revisions_value'   => $limit_value,
			'revision_limit_configured' => $limit_configured,
			'limit_not_configured'      => ! $limit_configured,
		];
	}

	/**
	 * Count post meta rows whose post no longer exists.
	 *
	 * @return array{count: int}|WP_Error
	 */
	private static function get_orphaned_post_meta_report(): array|\WP_Error {
		global $wpdb;
		$count = self::query_var( "SELECT COUNT(pm.meta_id) FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL", 'orphaned post meta' );
		return is_wp_error( $count ) ? $count : [ 'count' => $count ];
	}

	/**
	 * Count expired transient timeout rows.
	 *
	 * @return array{count: int}|WP_Error
	 */
	private static function get_expired_transients_report(): array|\WP_Error {
		global $wpdb;
		$count = self::query_var(
			$wpdb->prepare(
				"SELECT COUNT(1) FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d",
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				time()
			),
			'expired transients'
		);
		return is_wp_error( $count ) ? $count : [ 'count' => $count ];
	}

	/**
	 * Measure the size of autoloaded options against the threshold.
	 *
	 * @return array{total_bytes: int, threshold_bytes: int, over_threshold: bool}|WP_Error
	 */
	private static function get_autoloaded_options_report(): array|\WP_Error {
		global $wpdb;

		$autoload_values = function_exists( 'wp_autoload_values_to_autoload' )
			? array_values( array_map( 'strval', wp_autoload_values_to_autoload() ) )
			: [ 'yes', 'on', 'auto-on', 'auto' ];
		$placeholders    = implode( ', ', array_fill( 0, count( $autoload_values ), '%s' ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholder count is generated from the sanitized autoload value list.
		$query = $wpdb->prepare(
			"SELECT COALESCE(SUM(LENGTH(option_name) + LENGTH(option_value)), 0) FROM {$wpdb->options} WHERE autoload IN ({$placeholders})",
			...$autoload_values
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$total_bytes = self::query_var( $query, 'autoloaded options' );
		if ( is_wp_error( $total_bytes ) ) {
			return $total_bytes;
		}
		return [
			'total_bytes'     => $total_bytes,
			'threshold_bytes' => self::AUTOLOAD_THRESHOLD_BYTES,
			'over_threshold'  => $total_bytes > self::AUTOLOAD_THRESHOLD_BYTES,
		];
	}

	/**
	 * Report table sizes, with private labels unless raw names were requested.
	 *
	 * @param bool $include_table_names Whether to return raw table identifiers.
	 * @return list<array{table: string, is_core_table: bool, rows: int, data_bytes: int, index_bytes: int, total_bytes: int}>|WP_Error
	 */
	private static function get_table_sizes( bool $include_table_names ): array|\WP_Error {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Reads table metadata for administrator diagnostics.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT TABLE_NAME AS table_name, COALESCE(TABLE_ROWS, 0) AS row_count, COALESCE(DATA_LENGTH, 0) AS data_bytes, COALESCE(INDEX_LENGTH, 0) AS index_bytes, COALESCE(DATA_LENGTH, 0) + COALESCE(INDEX_LENGTH, 0) AS total_bytes FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME LIKE %s ORDER BY total_bytes DESC, TABLE_NAME ASC',
				$wpdb->dbname,
				$wpdb->esc_like( $wpdb->prefix ) . '%'
			),
			ARRAY_A
		);
		if ( '' !== $wpdb->last_error ) {
			return self::database_error( 'table sizes' );
		}

		// Only core logical labels are public; match wpdb's physical mapping, not a suffix.
		$core_tables  = array_flip( array_intersect_key( $wpdb->tables( 'all', true ), array_fill_keys( self::CORE_TABLES, true ) ) );
		$custom_index = 0;

		return array_map(
			static function ( $row ) use ( $include_table_names, $core_tables, &$custom_index ) {
				$name    = (string) $row['table_name'];
				$is_core = isset( $core_tables[ $name ] );
				return [
					'table'         => $include_table_names ? $name : ( $is_core ? $core_tables[ $name ] : 'custom_table_' . ( ++$custom_index ) ),
					'is_core_table' => $is_core,
					'rows'          => absint( $row['row_count'] ),
					'data_bytes'    => absint( $row['data_bytes'] ),
					'index_bytes'   => absint( $row['index_bytes'] ),
					'total_bytes'   => absint( $row['total_bytes'] ),
				];
			},
			(array) $rows
		);
	}

	private static function database_error( string $context ): \WP_Error {
		return Webmastery_MCP_Response::local_error( 'database_health_query_failed', sprintf( 'Database health query failed while reading %s.', $context ) );
	}
}
