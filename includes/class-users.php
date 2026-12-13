<?php

defined( 'ABSPATH' ) || exit;

class Webmastery_MCP_Users {

	private const ADMIN_WARNING_THRESHOLD = 3;

	public static function register(): void {
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/list-users', \Webmastery_MCP_Tool::def(
			'List Users',
			'List WordPress users with optional role, search, and pagination filters.',
			static function ( $input ) {
				[ 'per_page' => $per_page, 'page' => $page ] = Webmastery_MCP_Input::pagination( $input, 20, 100, null );
				$args                                        = [
					'number'      => $per_page,
					'offset'      => ( $page - 1 ) * $per_page,
					'count_total' => true,
					'orderby'     => $input['orderby'] ?? 'ID',
					'order'       => strtoupper( $input['order'] ?? 'DESC' ),
				];
				if ( ! empty( $input['role'] ) ) {
					$args['role'] = sanitize_key( $input['role'] );
				}
				if ( ! empty( $input['search'] ) ) {
					$search = trim( sanitize_text_field( $input['search'] ), '*' );
					if ( '' !== $search ) {
						$args['search'] = '*' . $search . '*';
					}
				}
				$query = new WP_User_Query( $args );
				$total = (int) $query->get_total();
				return Webmastery_MCP_Response::ok( [
					'items'       => array_values( array_filter( array_map( [ self::class, 'normalize' ], $query->get_results() ) ) ),
					'total'       => $total,
					'total_pages' => $per_page > 0 ? (int) ceil( $total / $per_page ) : 1,
				] );
			},
			[ self::class, 'permission' ],
			\Webmastery_MCP_Tool::READ,
			\Webmastery_MCP_Tool::optional_input( [
				'role'    => [ 'type' => 'string', 'description' => 'Filter by role slug (for example: administrator, editor, author)' ],
				'search'  => [ 'type' => 'string', 'description' => 'Searches login, email, URL, and display name' ],
			] + \Webmastery_MCP_Tool::pagination() + [
				'orderby' => [ 'type' => 'string', 'enum' => [ 'ID', 'login', 'nicename', 'email', 'url', 'registered', 'display_name' ], 'default' => 'ID' ],
				'order'   => [ 'type' => 'string', 'enum' => [ 'ASC', 'DESC' ], 'default' => 'DESC' ],
			] )
		) );

		wp_register_ability( 'webmastery-site-toolkit-for-mcp/get-user', \Webmastery_MCP_Tool::def(
			'Get User',
			'Get a single WordPress user by ID.',
			static function ( $input ) {
				$user = get_user_by( 'id', absint( $input['user_id'] ) );
				return $user
					? Webmastery_MCP_Response::ok( self::normalize( $user ) )
					: Webmastery_MCP_Response::legacy_error( 'not_found', 'User not found.' );
			},
			[ self::class, 'permission' ],
			\Webmastery_MCP_Tool::READ,
			\Webmastery_MCP_Tool::id_input( 'user_id', 'User ID' )
		) );

		wp_register_ability( 'webmastery-site-toolkit-for-mcp/user-access-audit', \Webmastery_MCP_Tool::def(
			'User Access Audit',
			'Audit administrator accounts, default admin username usage, and issued application passwords.',
			[ self::class, 'execute_user_access_audit' ],
			[ self::class, 'audit_permission' ]
		) );
	}

	public static function permission(): bool|\WP_Error {
		return Webmastery_MCP_Permissions::check( 'list_users' );
	}

	public static function audit_permission(): bool|\WP_Error {
		return Webmastery_MCP_Permissions::check( 'edit_users' );
	}

	/**
	 * Public user record; login and email only for callers who may edit the user.
	 *
	 * @param WP_User|int $user User object or ID.
	 * @return array<string, mixed>|null
	 */
	private static function normalize( $user ): ?array {
		$user = $user instanceof WP_User ? $user : get_userdata( $user );
		if ( ! $user ) {
			return null;
		}
		$data = [
			'id'           => (int) $user->ID,
			'display_name' => $user->display_name,
			'nicename'     => $user->user_nicename,
			'url'          => $user->user_url,
			'roles'        => array_values( array_map( 'strval', (array) $user->roles ) ),
			'registered'   => $user->user_registered,
		];
		if ( current_user_can( 'edit_user', (int) $user->ID ) || current_user_can( 'edit_users' ) ) {
			$data['login'] = $user->user_login;
			$data['email'] = $user->user_email;
		}
		return Webmastery_MCP_Untrusted::mark( $data, [ 'display_name', 'nicename', 'url', 'login', 'email' ] );
	}

	/**
	 * Administrator account record for the access audit.
	 *
	 * @param WP_User|int $user User object or ID.
	 * @return array<string, mixed>|null
	 */
	private static function normalize_admin_account( $user ): ?array {
		$user = $user instanceof WP_User ? $user : get_userdata( $user );
		if ( ! $user ) {
			return null;
		}
		$last_login = null;
		foreach ( [ 'last_login', 'last_login_at', 'last_login_time', 'wp-last-login', 'wfls-last-login' ] as $meta_key ) {
			$value = get_user_meta( (int) $user->ID, $meta_key, true );
			if ( '' !== $value ) {
				$last_login = is_numeric( $value ) ? gmdate( 'c', (int) $value ) : (string) $value;
				break;
			}
		}
		return Webmastery_MCP_Untrusted::mark( [
			'id'         => (int) $user->ID,
			'login'      => $user->user_login,
			'email'      => $user->user_email,
			'registered' => $user->user_registered,
			'last_login' => $last_login,
		], [ 'login', 'email', 'last_login' ] );
	}

	/**
	 * Application password record without any secret material.
	 *
	 * @param WP_User              $user     Owner of the password.
	 * @param array<string, mixed> $password Stored application password entry.
	 * @return array<string, mixed>
	 */
	private static function normalize_application_password( $user, array $password ): array {
		$last_used = $password['last_used'] ?? null;
		if ( is_numeric( $last_used ) ) {
			$last_used = gmdate( 'c', (int) $last_used );
		}
		return Webmastery_MCP_Untrusted::mark( [
			'user_id'    => (int) $user->ID,
			'user_login' => $user->user_login,
			'app_name'   => (string) ( $password['name'] ?? '' ),
			'last_used'  => $last_used ? (string) $last_used : null,
		], [ 'user_login', 'app_name' ] );
	}

	/**
	 * Audit administrator accounts and their application passwords.
	 *
	 * @param array<string, mixed> $input Ability input (unused).
	 * @return array<string, mixed>
	 */
	public static function execute_user_access_audit( $input = [] ): array {
		$admin_users  = ( new WP_User_Query( [ 'role' => 'administrator', 'orderby' => 'ID', 'order' => 'ASC' ] ) )->get_results();
		$admin_count  = count( $admin_users );
		$admin_exists = (bool) get_user_by( 'login', 'admin' );

		$super_logins = is_multisite() ? array_values( array_filter( array_map( 'strval', (array) get_super_admins() ), static fn( $login ) => '' !== $login ) ) : [];
		$super_admins = array_map( static fn( $login ) => Webmastery_MCP_Untrusted::mark( [ 'login' => $login ], [ 'login' ] ), $super_logins );
		$scan_users   = [];
		foreach ( $admin_users as $admin_user ) {
			$scan_users[ (int) $admin_user->ID ] = $admin_user;
		}
		foreach ( $super_logins as $login ) {
			$super_user = get_user_by( 'login', $login );
			if ( $super_user && ! isset( $scan_users[ (int) $super_user->ID ] ) ) {
				$scan_users[ (int) $super_user->ID ] = $super_user;
			}
		}

		$application_passwords = [];
		$passwords_skipped     = false;
		$passwords_skip_reason = null;
		$passwords_hidden      = 0;

		if ( ! class_exists( 'WP_Application_Passwords' ) ) {
			$passwords_skipped     = true;
			$passwords_skip_reason = 'WP_Application_Passwords is unavailable on this WordPress installation.';
		} elseif ( ! current_user_can( 'edit_users' ) ) {
			$passwords_skipped     = true;
			$passwords_skip_reason = 'Application passwords require edit_users capability.';
		} else {
			foreach ( $scan_users as $scan_user ) {
				// On multisite only super admins may list a super admin's passwords.
				if ( ! current_user_can( 'list_app_passwords', (int) $scan_user->ID ) ) {
					++$passwords_hidden;
					continue;
				}
				foreach ( WP_Application_Passwords::get_user_application_passwords( (int) $scan_user->ID ) as $password ) {
					$application_passwords[] = self::normalize_application_password( $scan_user, $password );
				}
			}
		}

		$warnings = [];
		if ( $admin_exists ) {
			$warnings[] = "Username 'admin' exists — common brute-force target";
		}
		if ( $admin_count > self::ADMIN_WARNING_THRESHOLD ) {
			$warnings[] = sprintf( '%d administrator accounts detected (more than %d) — review whether all require full admin access', $admin_count, self::ADMIN_WARNING_THRESHOLD );
		}
		if ( $application_passwords ) {
			$warnings[] = sprintf( '%d application password(s) issued to administrator account(s) — review and revoke unused credentials', count( $application_passwords ) );
		}
		if ( $passwords_hidden ) {
			$warnings[] = sprintf( 'Application passwords of %d account(s) were not listed — requires permission to edit those users', $passwords_hidden );
		}
		if ( $passwords_skipped ) {
			$warnings[] = $passwords_skip_reason;
		}

		return Webmastery_MCP_Response::ok( [
			'admin_accounts'                => array_values( array_filter( array_map( [ self::class, 'normalize_admin_account' ], $admin_users ) ) ),
			'admin_count'                   => $admin_count,
			'super_admins'                  => $super_admins,
			'super_admin_count'             => count( $super_admins ),
			'default_admin_username_exists' => $admin_exists,
			'application_passwords'         => $application_passwords,
			'warnings'                      => $warnings,
			'metadata'                      => [
				'application_passwords_skipped'     => $passwords_skipped,
				'application_passwords_skip_reason' => $passwords_skip_reason,
				'required_capability'               => 'edit_users',
			],
		] );
	}
}
