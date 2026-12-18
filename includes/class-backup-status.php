<?php

defined( 'ABSPATH' ) || exit;

class Webmastery_MCP_Backup_Status {

	private const KNOWN_BACKUP_PLUGINS = [
		'updraftplus/updraftplus.php'                         => 'UpdraftPlus',
		'backwpup/backwpup.php'                               => 'BackWPup',
		'duplicator/duplicator.php'                           => 'Duplicator',
		'all-in-one-wp-migration/all-in-one-wp-migration.php' => 'All-in-One WP Migration',
		'blogvault-real-time-backup/blogvault.php'            => 'BlogVault',
		'wpvivid-backuprestore/wpvivid-backuprestore.php'     => 'WPvivid Backup & Migration',
		'vaultpress/vaultpress.php'                           => 'VaultPress',
		'jetpack-backup/jetpack-backup.php'                   => 'Jetpack VaultPress Backup',
		'backupbuddy/backupbuddy.php'                         => 'Solid Backups (BackupBuddy)',
	];

	// Plugins that can run backups but are often active for other features.
	private const BACKUP_CAPABLE_PLUGINS = [
		'jetpack/jetpack.php' => 'Jetpack',
		'worker/init.php'     => 'ManageWP Worker',
	];

	private const WPVIVID_SCHEDULES = [
		'wpvivid_12hours'     => 'every12hours',
		'twicedaily'          => 'every12hours',
		'wpvivid_daily'       => 'daily',
		'daily'               => 'daily',
		'onceday'             => 'daily',
		'wpvivid_weekly'      => 'weekly',
		'weekly'              => 'weekly',
		'wpvivid_fortnightly' => 'fortnightly',
		'fortnightly'         => 'fortnightly',
		'wpvivid_monthly'     => 'monthly',
		'monthly'             => 'monthly',
		'montly'              => 'monthly',
	];

	public static function register(): void {
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/backup-status', \Webmastery_MCP_Tool::def(
			'Backup Status',
			'Detect active known WordPress backup plugins and report accessible last-backup and schedule details.',
			[ self::class, 'execute' ],
			[ self::class, 'permission' ]
		) );
	}

	public static function permission(): bool|\WP_Error {
		return Webmastery_MCP_Permissions::check( 'manage_options' );
	}

	/**
	 * Report active known backup plugins with last-backup and schedule details.
	 *
	 * @param array<string, mixed> $input Ability input (unused).
	 * @return array{success: true, data: array<string, mixed>}
	 */
	public static function execute( $input = [] ): array {
		$active_plugins = self::get_active_plugin_basenames();
		$plugins        = [];
		// Dedicated backup plugins come first so one of them becomes the primary.
		foreach ( [ [ self::KNOWN_BACKUP_PLUGINS, true ], [ self::BACKUP_CAPABLE_PLUGINS, false ] ] as [ $known, $verified ] ) {
			foreach ( $known as $basename => $name ) {
				if ( in_array( $basename, $active_plugins, true ) ) {
					$plugins[] = [
						'name'            => $name,
						'basename'        => $basename,
						'last_backup'     => self::last_backup_for( $basename ),
						'schedule'        => self::schedule_for( $basename ),
						'backup_verified' => $verified,
					];
				}
			}
		}

		if ( [] === $plugins ) {
			return \Webmastery_MCP_Response::ok( [
				'backup_plugin_detected' => false,
				'plugin_name'            => null,
				'last_backup'            => null,
				'schedule'               => null,
				'warning'                => 'No known active WordPress backup plugin was detected. Configure and verify a reliable backup solution for this site.',
				'active_known_plugins'   => [],
			] );
		}

		$primary = $plugins[0];
		if ( ! $primary['backup_verified'] ) {
			return \Webmastery_MCP_Response::ok( [
				'backup_plugin_detected' => false,
				'plugin_name'            => null,
				'last_backup'            => null,
				'schedule'               => null,
				'warning'                => sprintf(
					'A backup-capable plugin is active (%s), but backup configuration could not be verified. Confirm that backups are enabled and running, or configure a dedicated backup solution.',
					implode( ', ', array_column( $plugins, 'name' ) )
				),
				'active_known_plugins'   => $plugins,
			] );
		}

		return \Webmastery_MCP_Response::ok( [
			'backup_plugin_detected' => true,
			'plugin_name'            => $primary['name'],
			'last_backup'            => $primary['last_backup'],
			'schedule'               => $primary['schedule'],
			'warning'                => null,
			'active_known_plugins'   => $plugins,
		] );
	}

	private static function last_backup_for( string $basename ): ?string {
		return match ( $basename ) {
			'updraftplus/updraftplus.php' => self::get_updraftplus_last_backup(),
			'backwpup/backwpup.php'       => self::get_backwpup_last_backup(),
			'backupbuddy/backupbuddy.php' => self::get_solid_backups_last_backup(),
			default                       => null,
		};
	}

	private static function get_solid_backups_last_backup(): ?string {
		$options = get_option( 'pb_backupbuddy', null );
		if ( ! is_array( $options ) || ! array_key_exists( 'last_backup_finish', $options ) ) {
			return null;
		}
		$finish = $options['last_backup_finish'];
		if ( is_float( $finish ) ) {
			$finish = is_finite( $finish ) && $finish >= 0 && $finish < 1e12 ? (int) floor( $finish ) : null;
		} elseif ( is_string( $finish ) ) {
			$finish = 1 === preg_match( '/^\d{1,12}(?:\.\d{1,6})?$/D', $finish ) ? (int) $finish : null;
		}
		$timestamp = is_int( $finish ) ? self::normalize_timestamp( $finish ) : null;
		return null === $timestamp ? null : gmdate( 'Y-m-d\TH:i:s\Z', $timestamp );
	}

	private static function get_backwpup_last_backup(): ?string {
		$jobs = get_option( 'backwpup_jobs', [] );
		if ( ! is_array( $jobs ) ) {
			return null;
		}
		$latest = null;
		foreach ( $jobs as $job ) {
			$lastrun = is_array( $job ) ? ( $job['lastrun'] ?? null ) : null;
			if ( ! is_int( $lastrun ) && ! ( is_string( $lastrun ) && 1 === preg_match( '/^\d{1,12}$/D', $lastrun ) ) ) {
				continue;
			}
			$timestamp = self::normalize_timestamp( $lastrun );
			if ( null !== $timestamp && ( null === $latest || $timestamp > $latest ) ) {
				$latest = $timestamp;
			}
		}
		return null === $latest ? null : gmdate( 'Y-m-d\TH:i:s\Z', $latest );
	}

	private static function get_updraftplus_last_backup(): ?string {
		$last_backup = get_option( 'updraft_last_backup', null );
		if ( is_array( $last_backup ) ) {
			$last_backup = array_key_exists( 'backup_time', $last_backup ) ? $last_backup['backup_time'] : null;
		}
		$timestamps = self::extract_timestamps( $last_backup );
		return [] === $timestamps ? null : gmdate( 'Y-m-d\TH:i:s\Z', max( $timestamps ) );
	}

	private static function schedule_for( string $basename ): ?string {
		if ( 'updraftplus/updraftplus.php' === $basename ) {
			$norm     = static fn( $v ): ?string => is_string( $v ) ? ( '' === trim( $v ) ? null : trim( $v ) ) : ( is_numeric( $v ) ? (string) $v : null );
			$files    = $norm( get_option( 'updraft_interval', null ) );
			$database = $norm( get_option( 'updraft_interval_database', null ) );
			if ( null === $files && null === $database ) {
				return null;
			}
			return $files === $database
				? $files
				: sprintf( 'files: %1$s, database: %2$s', $files ?? 'not configured', $database ?? 'not configured' );
		}
		if ( 'wpvivid-backuprestore/wpvivid-backuprestore.php' === $basename ) {
			$setting = get_option( 'wpvivid_schedule_setting', null );
			if ( ! is_array( $setting ) || ! array_key_exists( 'enable', $setting ) ) {
				return null;
			}
			if ( in_array( $setting['enable'], [ false, 0, '0', '' ], true ) ) {
				return 'manual';
			}
			return in_array( $setting['enable'], [ true, 1, '1' ], true ) && is_string( $setting['type'] ?? null )
				? ( self::WPVIVID_SCHEDULES[ $setting['type'] ] ?? null )
				: null;
		}
		return null;
	}

	/**
	 * Collect every plausible Unix timestamp from a possibly nested value.
	 *
	 * @param mixed $value Stored option value.
	 * @return list<int>
	 */
	private static function extract_timestamps( $value ): array {
		if ( is_numeric( $value ) || is_string( $value ) ) {
			$timestamp = self::normalize_timestamp( $value );
			return null === $timestamp ? [] : [ $timestamp ];
		}
		$timestamps = [];
		if ( is_array( $value ) ) {
			foreach ( $value as $item ) {
				$timestamps = array_merge( $timestamps, self::extract_timestamps( $item ) );
			}
		}
		return $timestamps;
	}

	/**
	 * Unix timestamp from a stored value, or null when not a plausible time.
	 *
	 * @param mixed $value Stored option value.
	 * @return int|null
	 */
	private static function normalize_timestamp( $value ): ?int {
		if ( is_numeric( $value ) ) {
			$timestamp = (int) $value;
			return $timestamp >= 946684800 ? $timestamp : null;
		}
		$timestamp = strtotime( (string) $value );
		return false === $timestamp ? null : $timestamp;
	}

	/**
	 * Basenames of active plugins.
	 *
	 * @return list<string>
	 */
	private static function get_active_plugin_basenames(): array {
		return Webmastery_MCP_Plugins::active_basenames();
	}
}
