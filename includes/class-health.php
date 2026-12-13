<?php

defined( 'ABSPATH' ) || exit;

class Webmastery_MCP_Health {

	private const MAX_TESTS       = 60;
	private const MAX_TEXT_LENGTH = 4000;
	private const LEGACY_KEYS     = [ 'plugin_theme_auto_updates' => 'plugin_theme_auto_update' ];

	public static function register(): void {
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/site-health-check', \Webmastery_MCP_Tool::def(
			'Site Health Check',
			'Run WordPress site health tests and return results grouped by severity.',
			[ self::class, 'execute' ],
			Webmastery_MCP_Permissions::admin(),
			\Webmastery_MCP_Tool::VOLATILE_READ
		) );
	}

	/**
	 * Run the direct Site Health tests and group results by severity.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function execute( $input = [] ): array {
		if ( ! class_exists( 'WP_Site_Health' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
		}

		$health     = WP_Site_Health::get_instance();
		$results    = [ 'critical' => [], 'recommended' => [], 'good' => [] ];
		$errors     = [];
		$registered = WP_Site_Health::get_tests();
		$direct     = is_array( $registered['direct'] ?? null ) ? $registered['direct'] : [];
		$skipped    = max( 0, count( $direct ) - self::MAX_TESTS );
		$text       = static function ( $value ): string {
			$clean = is_scalar( $value ) ? wp_strip_all_tags( (string) $value ) : '';
			return mb_strlen( $clean, 'UTF-8' ) > self::MAX_TEXT_LENGTH ? mb_substr( $clean, 0, self::MAX_TEXT_LENGTH, 'UTF-8' ) : $clean;
		};

		foreach ( array_slice( $direct, 0, self::MAX_TESTS, true ) as $name => $test ) {
			$key          = substr( sanitize_key( (string) $name ), 0, 100 );
			$key          = self::LEGACY_KEYS[ $key ] ?? ( '' === $key ? 'unnamed_test' : $key );
			$buffer_level = ob_get_level();
			ob_start();
			try {
				$raw      = is_array( $test ) ? ( $test['test'] ?? null ) : null;
				$method   = is_string( $raw ) ? 'get_test_' . $raw : '';
				$callable = '' !== $method && method_exists( $health, $method ) && is_callable( [ $health, $method ] )
					? [ $health, $method ]
					: ( is_callable( $raw ) ? $raw : null );
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's own result filter, applied as WP_Site_Health does.
				$result = null === $callable ? null : apply_filters( 'site_status_test_result', call_user_func( $callable ) );
			} catch ( Throwable ) {
				// Never return exception text: it can contain paths or SQL.
				$result = null;
			} finally {
				while ( ob_get_level() > $buffer_level ) {
					ob_end_clean();
				}
			}

			$status = is_array( $result ) && is_string( $result['status'] ?? null ) ? $result['status'] : '';
			if ( '' === $status ) {
				$errors[] = [ 'test' => $key ];
				continue;
			}
			$results[ isset( $results[ $status ] ) ? $status : 'recommended' ][] = Webmastery_MCP_Untrusted::mark( [
				'test'        => $key,
				'label'       => $text( $result['label'] ?? $key ),
				'description' => $text( $result['description'] ?? '' ),
				'actions'     => $text( $result['actions'] ?? '' ),
			], [ 'label', 'description', 'actions' ] );
		}

		return \Webmastery_MCP_Response::ok( [
			'summary' => array_map( 'count', $results ) + [ 'errors' => count( $errors ), 'skipped' => $skipped ],
			'results' => $results,
			'errors'  => $errors,
		] );
	}
}
