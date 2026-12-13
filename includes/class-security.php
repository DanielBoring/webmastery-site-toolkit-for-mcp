<?php

defined( 'ABSPATH' ) || exit;

class Webmastery_MCP_Security {

	// PHP branch => last day of security support (UTC). Update from https://www.php.net/supported-versions.php.
	private const PHP_SECURITY_SUPPORT_END = [
		'8.0' => '2023-11-26',
		'8.1' => '2025-12-31',
		'8.2' => '2026-12-31',
		'8.3' => '2027-12-31',
		'8.4' => '2028-12-31',
		'8.5' => '2029-12-31',
	];

	private const TWO_FACTOR_PLUGINS = [
		'two-factor/two-factor.php',
		'wp-2fa/wp-2fa.php',
		'wordfence/wordfence.php',
		'wordfence-login-security/wordfence-login-security.php',
		'better-wp-security/better-wp-security.php',
		'all-in-one-wp-security-and-firewall/wp-security.php',
		'google-authenticator/google-authenticator.php',
		'two-factor-authentication/two-factor-login.php',
		'miniorange-2-factor-authentication/miniorange_2_factor_settings.php',
	];

	public static function register(): void {
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/security-audit', \Webmastery_MCP_Tool::def(
			'Security Audit',
			'Run a security audit of the WordPress installation and return findings grouped by severity.',
			[ self::class, 'execute' ],
			Webmastery_MCP_Permissions::admin()
		) );
	}

	/**
	 * Run the read-only security audit.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function execute( $input = [] ): array {
		$buckets = [ 'fail' => [], 'warn' => [], 'pass' => [] ];
		$add     = static function ( string $bucket, string $check, string $label, ?string $detail = null ) use ( &$buckets ): void {
			$entry = [ 'check' => $check, 'label' => $label ];
			if ( null !== $detail ) {
				$entry['detail'] = $detail;
			}
			$buckets[ $bucket ][] = $entry;
		};

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$add( defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY ? 'fail' : 'warn', 'debug_mode', 'WP_DEBUG is enabled', 'Debug mode exposes errors to visitors. Disable on production.' );
		} else {
			$add( 'pass', 'debug_mode', 'WP_DEBUG is disabled' );
		}

		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			$log_path = is_string( WP_DEBUG_LOG ) ? WP_DEBUG_LOG : WP_CONTENT_DIR . '/debug.log';
			if ( str_starts_with( $log_path, WP_CONTENT_DIR ) && ! file_exists( dirname( $log_path ) . '/.htaccess' ) ) {
				$add( 'warn', 'debug_log', 'Debug log may be publicly accessible', 'The configured log location appears to be inside wp-content without a neighboring .htaccess file. Verify server access rules or move the log outside the web root. Public access has not been tested.' );
			} else {
				$add( 'warn', 'debug_log', 'Debug log access is unverified', 'A neighboring .htaccess file or a location outside wp-content does not prove that web access is denied. Verify server access rules and the log location relative to the web root.' );
			}
		} else {
			$add( 'pass', 'debug_log', 'Debug logging is disabled' );
		}

		if ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) {
			$add( 'pass', 'file_editor', 'Theme/plugin file editor is disabled (DISALLOW_FILE_EDIT)' );
		} else {
			$add( 'warn', 'file_editor', 'Theme/plugin file editor is enabled', 'Add define(\'DISALLOW_FILE_EDIT\', true) to wp-config.php to prevent file editing via admin.' );
		}

		// Read configuration directly: home_url() can change its scheme based on the current request.
		$home_scheme = self::configured_home_scheme( get_option( 'home' ) );
		if ( 'https' === $home_scheme ) {
			$add( 'pass', 'ssl', 'Public home URL is configured to use HTTPS' );
		} elseif ( 'http' === $home_scheme ) {
			$add( 'fail', 'ssl', 'Public home URL is configured to use HTTP', 'Review the public home URL configuration. This check does not test certificates, reachability, or HTTPS redirects.' );
		} else {
			$add( 'warn', 'ssl', 'Public home URL scheme is unknown', 'The home option is not a recognized absolute HTTP or HTTPS URL. Review its configuration; transport security has not been tested.' );
		}

		if ( get_user_by( 'login', 'admin' ) ) {
			$add( 'warn', 'admin_username', 'A user with the login "admin" exists', 'Predictable usernames make brute-force attacks easier. Consider renaming this account.' );
		} else {
			$add( 'pass', 'admin_username', 'No account with the login "admin" found' );
		}

		// WordPress version vs latest, from cached update data only (no remote request).
		$core_updates = get_site_transient( 'update_core' );
		$entries      = is_object( $core_updates ) && isset( $core_updates->updates ) && is_array( $core_updates->updates ) ? $core_updates->updates : [];
		$upgrade      = null;
		$known        = false;
		foreach ( $entries as $update ) {
			if ( is_object( $update ) && isset( $update->response ) && is_string( $update->response ) ) {
				$known = true;
				if ( 'upgrade' === $update->response ) {
					$upgrade = $update;
					break;
				}
			}
		}
		if ( null !== $upgrade ) {
			$latest = isset( $upgrade->version ) && is_scalar( $upgrade->version ) ? (string) $upgrade->version : 'unknown';
			$add( 'warn', 'wp_version', 'WordPress core update available', sprintf( 'Current: %s — Latest: %s', get_bloginfo( 'version' ), $latest ) );
		} elseif ( $known ) {
			$add( 'pass', 'wp_version', 'WordPress core is up to date', 'Version: ' . get_bloginfo( 'version' ) );
		} else {
			$add( 'warn', 'wp_version', 'WordPress core update status unknown', 'Cached update data is unavailable. Check for updates in Dashboard > Updates, then run the audit again. Version: ' . get_bloginfo( 'version' ) );
		}

		if ( current_user_can( 'update_plugins' ) ) {
			$plugin_updates = get_site_transient( 'update_plugins' );
			$outdated_count = $plugin_updates ? count( $plugin_updates->response ?? [] ) : 0;
			if ( $outdated_count > 0 ) {
				$add( 'warn', 'plugin_updates', "{$outdated_count} plugin(s) have available updates", 'Outdated plugins are a common attack vector.' );
			} else {
				$add( 'pass', 'plugin_updates', 'All plugins are up to date' );
			}
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reading a core WordPress filter, not registering a custom hook.
		if ( apply_filters( 'xmlrpc_enabled', true ) ) {
			$add( 'warn', 'xmlrpc', 'XML-RPC is enabled', 'XML-RPC can be exploited for brute-force and DDoS amplification. Disable it if not needed.' );
		} else {
			$add( 'pass', 'xmlrpc', 'XML-RPC is disabled' );
		}

		// Auth keys/salts — check all eight wp-config.php constants without exposing their values.
		$weak_salts  = [];
		$unset_salts = [];
		foreach ( [ 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ] as $const ) {
			$value = defined( $const ) ? constant( $const ) : null;
			if ( ! is_string( $value ) || '' === $value ) {
				$unset_salts[] = $const;
			} elseif ( str_contains( $value, 'put your unique phrase here' ) ) {
				$weak_salts[] = $const;
			}
		}
		if ( [] !== $weak_salts ) {
			$missing_note = [] === $unset_salts ? '' : 'Missing or empty in wp-config.php: ' . implode( ', ', $unset_salts ) . '. WordPress falls back to values stored in the database. ';
			$add( 'fail', 'auth_keys', 'Default auth keys/salts detected: ' . implode( ', ', $weak_salts ), $missing_note . 'Generate new keys at https://api.wordpress.org/secret-key/1.1/salt/' );
		} elseif ( [] !== $unset_salts ) {
			$add( 'warn', 'auth_keys', 'Auth keys/salts missing or empty in wp-config.php: ' . implode( ', ', $unset_salts ), 'WordPress falls back to values stored in the database. Define unique values in wp-config.php; generate them at https://api.wordpress.org/secret-key/1.1/salt/' );
		} else {
			$add( 'pass', 'auth_keys', 'Auth keys and salts are set' );
		}

		$php_branch = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
		$php_status = self::php_support_status( $php_branch, time() );
		if ( 'fail' === $php_status['state'] ) {
			$add( 'fail', 'php_version', "PHP {$php_branch} no longer receives security fixes", 'Upgrade to a PHP branch that still receives security fixes. Ask your host if you are unsure how.' );
		} elseif ( 'warn' === $php_status['state'] ) {
			$add( 'warn', 'php_version', "PHP {$php_branch} security support ends soon", "Security support for PHP {$php_branch} ends on {$php_status['end']}. Plan an upgrade to a newer PHP branch." );
		} elseif ( 'pass' === $php_status['state'] ) {
			$add( 'pass', 'php_version', "PHP {$php_branch} still receives security fixes", "Security support ends on {$php_status['end']}." );
		} else {
			$add( 'pass', 'php_version', "PHP {$php_branch} support window not known to this plugin version", 'This PHP branch is newer than the support table in this plugin version.' );
		}

		if ( force_ssl_admin() ) {
			$add( 'pass', 'force_ssl_admin', 'Admin and login screens are forced to use SSL (FORCE_SSL_ADMIN)' );
		} elseif ( 'https' === $home_scheme ) {
			$add( 'warn', 'force_ssl_admin', 'FORCE_SSL_ADMIN is not enabled', 'The public home URL uses HTTPS, but admin and login screens are not forced to use SSL. Add define(\'FORCE_SSL_ADMIN\', true) to wp-config.php.' );
		} else {
			$add( 'warn', 'force_ssl_admin', 'FORCE_SSL_ADMIN is not enabled', 'Admin and login screens are not forced to use SSL. Serve the site over HTTPS first, then add define(\'FORCE_SSL_ADMIN\', true) to wp-config.php.' );
		}

		// Default database table prefix. The prefix itself is never returned.
		global $wpdb;
		$db_prefix = is_object( $wpdb ) ? ( is_multisite() ? ( $wpdb->base_prefix ?? null ) : ( $wpdb->prefix ?? null ) ) : null;
		if ( ! is_string( $db_prefix ) || '' === $db_prefix ) {
			$add( 'warn', 'db_prefix', 'Database table prefix status unknown', 'The configured table prefix could not be read.' );
		} elseif ( 'wp_' === $db_prefix ) {
			$add( 'warn', 'db_prefix', 'The default database table prefix is in use', 'This is low-value hardening: a custom prefix only hinders generic automated SQL injection payloads that assume the default. It is not a vulnerability by itself, and changing it on an existing site is risky without a backup.' );
		} else {
			$add( 'pass', 'db_prefix', 'A custom database table prefix is in use' );
		}

		$active_plugins = Webmastery_MCP_Plugins::active_basenames();
		if ( current_user_can( 'activate_plugins' ) ) {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$inactive = count( array_diff( array_map( 'strval', array_keys( (array) get_plugins() ) ), $active_plugins ) );
			if ( $inactive > 0 ) {
				$add( 'warn', 'inactive_plugins', "{$inactive} inactive plugin(s) are installed", 'Inactive plugins can still contain exploitable code. Delete the ones you do not need.' );
			} else {
				$add( 'pass', 'inactive_plugins', 'No inactive plugins are installed' );
			}
		}

		if ( current_user_can( 'switch_themes' ) ) {
			$extra = count( array_diff( array_map( 'strval', array_keys( (array) wp_get_themes() ) ), [ (string) get_stylesheet(), (string) get_template() ] ) );
			if ( $extra > 1 ) {
				$add( 'warn', 'inactive_themes', "{$extra} inactive theme(s) are installed", 'Keeping one default theme as a fallback is recommended; delete other themes you do not need.' );
			} else {
				$add( 'pass', 'inactive_themes', 'No unnecessary inactive themes are installed' );
			}
		}

		if ( current_user_can( 'update_themes' ) ) {
			$theme_updates = get_site_transient( 'update_themes' );
			if ( ! is_object( $theme_updates ) || ! isset( $theme_updates->response ) || ! is_array( $theme_updates->response ) ) {
				$add( 'warn', 'theme_updates', 'Theme update status unknown', 'Cached update data is unavailable. Check for updates in Dashboard > Updates, then run the audit again.' );
			} elseif ( count( $theme_updates->response ) > 0 ) {
				$theme_count = count( $theme_updates->response );
				$add( 'warn', 'theme_updates', "{$theme_count} theme(s) have available updates", 'Outdated themes are a common attack vector.' );
			} else {
				$add( 'pass', 'theme_updates', 'All themes are up to date' );
			}
		}

		if ( in_array( 'two-factor/two-factor.php', $active_plugins, true ) ) {
			$enrollment = self::two_factor_enrollment();
			$noun       = $enrollment['verified'] ? 'has a usable second factor' : 'has a provider enabled';
			$missing    = $enrollment['verified']
				? 'have no usable two-factor method (no enabled provider that is currently available) or could not be verified.'
				: 'have no two-factor provider enabled.';
			$fallback   = $enrollment['verified']
				? ''
				: ' Provider usability was not verified because the Two-Factor plugin API was unavailable; an account whose only provider is exhausted recovery codes would still count as enrolled.';
			if ( $enrollment['missing'] > 0 ) {
				$detail = "{$enrollment['missing']} of {$enrollment['checked']} administrator account(s) checked {$missing}"
					. ( $enrollment['checked'] >= 100 ? ' Only the first 100 administrators are checked.' : '' )
					. $fallback;
				$add( 'warn', 'two_factor', 'Some administrators have not enabled two-factor authentication', $detail );
			} else {
				$add( 'pass', 'two_factor', "The Two-Factor plugin is active and every administrator checked {$noun}", '' !== $fallback ? trim( $fallback ) : null );
			}
		} elseif ( array_intersect( self::TWO_FACTOR_PLUGINS, $active_plugins ) ) {
			$add( 'pass', 'two_factor', 'A two-factor capable plugin is active', 'Per-administrator enrollment was not verified; confirm in the plugin that every administrator has a second factor.' );
		} else {
			$add( 'warn', 'two_factor', 'No known two-factor plugin detected', 'Detection is limited to a list of known plugins. Two-factor authentication may be provided another way, for example at the host or identity provider.' );
		}

		return \Webmastery_MCP_Response::ok( [
			'summary' => array_map( 'count', $buckets ),
		] + $buckets );
	}

	/**
	 * Classify a PHP branch against the support table.
	 *
	 * @param string $branch Major.minor, for example "8.2".
	 * @param int    $now    Current Unix timestamp.
	 * @return array{state: string, end: string}
	 */
	private static function php_support_status( string $branch, int $now ): array {
		if ( isset( self::PHP_SECURITY_SUPPORT_END[ $branch ] ) ) {
			$end    = self::PHP_SECURITY_SUPPORT_END[ $branch ];
			$end_ts = strtotime( $end . ' 23:59:59 UTC' );
			$state  = $now > $end_ts ? 'fail' : ( $end_ts - $now <= 90 * 86400 ? 'warn' : 'pass' );
			return [ 'state' => $state, 'end' => $end ];
		}
		return [ 'state' => version_compare( $branch . '.0', '8.0.0', '<' ) ? 'fail' : 'unknown', 'end' => '' ];
	}

	/**
	 * Count administrators (first 100) without a usable second factor.
	 *
	 * @return array{missing: int, checked: int, verified: bool}
	 */
	private static function two_factor_enrollment(): array {
		$ids     = get_users( [ 'role' => 'administrator', 'number' => 100, 'orderby' => 'ID', 'fields' => 'ID' ] );
		$ids     = is_array( $ids ) ? $ids : [];
		$core    = 'Two_Factor_Core';
		$api     = class_exists( $core ) && is_callable( [ $core, 'is_user_using_two_factor' ] );
		$missing = 0;
		foreach ( $ids as $id ) {
			if ( $api ) {
				try {
					$enrolled = (bool) $core::is_user_using_two_factor( (int) $id );
				} catch ( \Throwable ) {
					$enrolled = false;
				}
			} else {
				$enrolled = ! empty( get_user_meta( (int) $id, '_two_factor_enabled_providers', true ) );
			}
			if ( ! $enrolled ) {
				++$missing;
			}
		}
		return [ 'missing' => $missing, 'checked' => count( $ids ), 'verified' => $api ];
	}

	/**
	 * Scheme of a configured home URL, or an empty string when invalid.
	 *
	 * @param mixed $home_url Raw configured home URL.
	 * @return string
	 */
	private static function configured_home_scheme( $home_url ): string {
		if ( ! is_string( $home_url ) || preg_match( '/[\x00-\x20\x7f]|%(?![0-9a-f]{2})/i', $home_url ) ) {
			return '';
		}
		$parts      = wp_parse_url( $home_url );
		$name_chars = 'a-z0-9._~!$&\'()*+,;=%\x80-\xff\-';
		$authority  = '#\Ahttps?://(?:[' . $name_chars . ':]*@)?(\[[^\]]+\]|[' . $name_chars . ']+)(?::[0-9]*)?(?:[/?\#]|\z)#i';
		if ( ! is_array( $parts ) || ! preg_match( $authority, $home_url, $matches ) ) {
			return '';
		}
		$host = $matches[1];
		if ( '[' === $host[0] ) {
			$literal   = substr( $host, 1, -1 );
			$ipv6      = preg_replace( '/%25[a-z0-9._~%\-]+\z/i', '', $literal );
			$ipvfuture = preg_match( '#\Av[0-9a-f]+\.[a-z0-9._~!$&\'()*+,;=:\-]+\z#i', $literal );
			if ( ! filter_var( $ipv6, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) && ! $ipvfuture ) {
				return '';
			}
		}
		return strtolower( $parts['scheme'] );
	}
}
