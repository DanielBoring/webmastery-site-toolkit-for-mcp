<?php

defined( 'ABSPATH' ) || exit;

class Webmastery_MCP_Updates {

	private const ITEM_LIMIT = 100;

	public static function register(): void {
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/get-updates-overview', \Webmastery_MCP_Tool::def(
			'Get Updates Overview',
			'Report available WordPress core, plugin and theme updates from cached update data only (no update check is run), with the time each cache was last refreshed. Sections the caller lacks update_core, update_plugins or update_themes for are omitted and named in omitted_sections.',
			[ self::class, 'execute' ],
			[ self::class, 'permission' ]
		) );
	}

	public static function permission(): bool|\WP_Error {
		return current_user_can( 'update_core' ) || current_user_can( 'update_plugins' ) || current_user_can( 'update_themes' )
			? true
			: Webmastery_MCP_Response::local_error( 'forbidden', 'Requires update_core, update_plugins or update_themes capability.' );
	}

	/**
	 * Report cached core, plugin and theme update data.
	 *
	 * @param array<string, mixed> $input Ability input (unused).
	 * @return array<string, mixed>
	 */
	public static function execute( $input = [] ): array {
		$data    = [];
		$omitted = [];
		$total   = 0;

		if ( current_user_can( 'update_core' ) ) {
			$data['core'] = self::core_section();
			$total       += true === $data['core']['update_available'] ? 1 : 0;
		} else {
			$omitted[] = 'core';
		}
		foreach ( [ 'plugins' => 'update_plugins', 'themes' => 'update_themes' ] as $section => $cap ) {
			if ( current_user_can( $cap ) ) {
				$data[ $section ] = 'plugins' === $section ? self::plugins_section() : self::themes_section();
				$total           += $data[ $section ]['count'];
			} else {
				$omitted[] = $section;
			}
		}

		$data['total_updates']    = $total;
		$data['omitted_sections'] = $omitted;
		return Webmastery_MCP_Response::ok( $data );
	}

	/**
	 * Core update section from the cached update_core transient.
	 *
	 * @return array{current_version: string, update_available: bool|null, latest_version: string|null, data_cached: bool, last_checked: string|null}
	 */
	private static function core_section(): array {
		$transient = get_site_transient( 'update_core' );
		$entries   = self::field( $transient, 'updates' );
		$upgrade   = null;
		$known     = false;
		foreach ( is_array( $entries ) ? $entries : [] as $update ) {
			$response = self::field( $update, 'response' );
			if ( is_string( $response ) ) {
				$known = true;
				if ( 'upgrade' === $response ) {
					$upgrade = $update;
					break;
				}
			}
		}
		return [
			'current_version'  => (string) \Webmastery_MCP_Tool::version_token( get_bloginfo( 'version' ) ),
			'update_available' => $known ? null !== $upgrade : null,
			'latest_version'   => null !== $upgrade ? \Webmastery_MCP_Tool::version_token( self::field( $upgrade, 'version' ) ) : null,
			'data_cached'      => $known,
			'last_checked'     => self::iso_time( self::field( $transient, 'last_checked' ) ),
		];
	}

	/**
	 * Plugin update section from the cached update_plugins transient.
	 *
	 * @return array{data_cached: bool, last_checked: string|null, count: int, truncated: bool, items: list<array<string, mixed>>}
	 */
	private static function plugins_section(): array {
		if ( ! function_exists( 'get_plugins' ) && defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$transient = get_site_transient( 'update_plugins' );
		$response  = self::field( $transient, 'response' );
		$cached    = is_array( $response );
		$installed = (array) get_plugins();
		$records   = [];
		foreach ( $cached ? $response : [] as $basename => $update ) {
			$basename = (string) $basename;
			if ( ! is_array( $installed[ $basename ] ?? null ) || ( ! is_object( $update ) && ! is_array( $update ) ) ) {
				continue;
			}
			$records[ $basename ] = [
				'plugin'          => $basename,
				'name'            => self::plain_text( $installed[ $basename ]['Name'] ?? null, $basename ),
				'current_version' => \Webmastery_MCP_Tool::version_token( $installed[ $basename ]['Version'] ?? null ),
				'new_version'     => \Webmastery_MCP_Tool::version_token( self::field( $update, 'new_version' ) ),
			];
		}
		return self::section( $transient, $cached, $records );
	}

	/**
	 * Theme update section from the cached update_themes transient.
	 *
	 * @return array{data_cached: bool, last_checked: string|null, count: int, truncated: bool, items: list<array<string, mixed>>}
	 */
	private static function themes_section(): array {
		$transient = get_site_transient( 'update_themes' );
		$response  = self::field( $transient, 'response' );
		$cached    = is_array( $response );
		$records   = [];
		foreach ( $cached ? $response : [] as $stylesheet => $update ) {
			$stylesheet = (string) $stylesheet;
			if ( '' === $stylesheet || ( ! is_object( $update ) && ! is_array( $update ) ) ) {
				continue;
			}
			$theme = wp_get_theme( $stylesheet );
			if ( ! is_object( $theme ) || ! $theme->exists() ) {
				continue;
			}
			$records[ $stylesheet ] = [
				'stylesheet'      => $stylesheet,
				'name'            => self::plain_text( $theme->get( 'Name' ), $stylesheet ),
				'current_version' => \Webmastery_MCP_Tool::version_token( $theme->get( 'Version' ) ),
				'new_version'     => \Webmastery_MCP_Tool::version_token( self::field( $update, 'new_version' ) ),
			];
		}
		return self::section( $transient, $cached, $records );
	}

	/**
	 * Shared plugin/theme section shape: sorted by key, capped, items marked untrusted.
	 *
	 * @param mixed                               $transient Raw site transient value.
	 * @param bool                                $cached    Whether the transient had a usable response list.
	 * @param array<string, array<string, mixed>> $records   Validated items keyed by basename/stylesheet.
	 * @return array{data_cached: bool, last_checked: string|null, count: int, truncated: bool, items: list<array<string, mixed>>}
	 */
	private static function section( $transient, bool $cached, array $records ): array {
		ksort( $records, SORT_STRING );
		return [
			'data_cached'  => $cached,
			'last_checked' => self::iso_time( self::field( $transient, 'last_checked' ) ),
			'count'        => count( $records ),
			'truncated'    => count( $records ) > self::ITEM_LIMIT,
			'items'        => array_values( array_map(
				static fn( $record ) => Webmastery_MCP_Untrusted::mark( $record, [ 'name' ] ),
				array_slice( $records, 0, self::ITEM_LIMIT )
			) ),
		];
	}

	/**
	 * Read one property from an object or array, returning null otherwise.
	 *
	 * @param mixed  $source Source object or array.
	 * @param string $key    Property or array key.
	 * @return mixed
	 */
	private static function field( $source, string $key ) {
		return is_object( $source ) ? ( $source->{$key} ?? null ) : ( is_array( $source ) ? ( $source[ $key ] ?? null ) : null );
	}

	/**
	 * Unix timestamp to ISO 8601 UTC, or null when absent or non-positive.
	 *
	 * @param mixed $value Transient last_checked value.
	 * @return string|null
	 */
	private static function iso_time( $value ): ?string {
		return ( is_int( $value ) || is_string( $value ) ) && is_numeric( $value ) && (int) $value > 0
			? gmdate( 'Y-m-d\TH:i:s\Z', (int) $value )
			: null;
	}

	/**
	 * Trimmed, tag-stripped text capped at 200 characters, or the fallback.
	 *
	 * @param mixed  $value    Raw value.
	 * @param string $fallback Fallback text.
	 * @return string
	 */
	private static function plain_text( $value, string $fallback ): string {
		$text = is_string( $value ) ? trim( wp_strip_all_tags( $value ) ) : '';
		return '' === $text ? $fallback : mb_substr( $text, 0, 200 );
	}
}
