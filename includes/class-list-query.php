<?php

defined( 'ABSPATH' ) || exit;

final class Webmastery_MCP_List_Query {

	/**
	 * Read one bounded window of post IDs, with a one-item lookahead for next_page.
	 *
	 * @param array<string, mixed> $args     WP_Query arguments.
	 * @param int                  $page     Requested page, clamped to at least 1.
	 * @param int                  $per_page Requested page size, clamped to 1-100.
	 * @return array{ids: list<int>, page: int, per_page: int, next_page: int|null}|WP_Error
	 */
	public static function window( array $args, int $page, int $per_page ): array|WP_Error {
		global $wpdb;

		$page     = max( 1, $page );
		$per_page = min( 100, max( 1, $per_page ) );
		if ( PHP_INT_MAX === $page || $page - 1 > intdiv( PHP_INT_MAX, $per_page ) ) {
			return Webmastery_MCP_Response::local_error( 'invalid_input', 'Pagination exceeds the supported integer range.' );
		}
		$order   = $args['order'] ?? 'DESC';
		$orderby = $args['orderby'] ?? 'date';
		$orderby = 'id' === $orderby ? 'ID' : $orderby;

		$args['orderby']             = is_array( $orderby ) ? $orderby : [ $orderby => $order ];
		$args['orderby']['ID']       = $order;
		$args['fields']              = 'ids';
		$args['posts_per_page']      = $per_page + 1;
		$args['offset']              = ( $page - 1 ) * $per_page;
		$args['paged']               = 1;
		$args['no_found_rows']       = true;
		$args['ignore_sticky_posts'] = true;

		$query = self::database_read( static fn() => new WP_Query( $args ) );
		if ( is_wp_error( $query ) ) {
			return $query;
		}
		$ids  = array_values( array_unique( array_map( 'intval', $query->posts ) ) );
		$more = count( $ids ) > $per_page;
		$ids  = array_slice( $ids, 0, $per_page );

		// Prime only this window, never the lookahead or the rest of the library.
		$error = self::database_read( static fn() => _prime_post_caches( $ids, true, false ) );
		if ( is_wp_error( $error ) ) {
			return $error;
		}

		return [
			'ids'       => $ids,
			'page'      => $page,
			'per_page'  => $per_page,
			'next_page' => $more ? $page + 1 : null,
		];
	}

	/**
	 * Run a database read and turn a failed query into an error.
	 *
	 * @param callable(): mixed $read Read to observe.
	 * @return mixed The read's result, or WP_Error when a query failed.
	 */
	private static function database_read( callable $read ) {
		global $wpdb;

		$query_count = $wpdb->num_queries;
		$failed      = false;
		$observe     = static function ( $sql ) use ( $wpdb, $query_count, &$failed ) {
			// The query filter runs before wpdb flushes the previous read's error.
			if ( $wpdb->num_queries > $query_count && '' !== $wpdb->last_error ) {
				$failed = true;
			}
			return $sql;
		};
		add_filter( 'query', $observe, PHP_INT_MIN );
		try {
			$result = $read();
			$observe( '' );
		} finally {
			remove_filter( 'query', $observe, PHP_INT_MIN );
		}
		// Cached reads can leave a stale error without executing any SQL.
		if ( $failed ) {
			// Core may already have cached a failed ID query as an empty result.
			wp_cache_set_posts_last_changed();
			return Webmastery_MCP_Response::local_error( 'upstream_failed', 'The list query could not be completed.' );
		}
		return $result;
	}

	/**
	 * Build a list response page from a window and its readable items.
	 *
	 * @param array{ids: list<int>, page: int, per_page: int, next_page: int|null} $window Window from window().
	 * @param array<int, array<string, mixed>>                                     $items Normalized items.
	 * @return array{items: list<array<string, mixed>>, page: int, per_page: int, next_page: int|null}
	 */
	public static function result( array $window, array $items ): array {
		return [
			'items'     => array_values( $items ),
			'page'      => $window['page'],
			'per_page'  => $window['per_page'],
			'next_page' => $window['next_page'],
		];
	}

	/**
	 * Shared filters and projection for posts, pages and custom post types.
	 *
	 * @return array<string, mixed>
	 */
	public static function posts_schema(): array {
		return [
			'type'       => 'object',
			'default'    => [],
			'properties' => [
				'status'   => [ 'type' => 'string', 'enum' => [ 'publish', 'draft', 'pending', 'private', 'trash', 'any' ], 'default' => 'any' ],
				'search'   => [ 'type' => 'string' ],
				'per_page' => [ 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20 ],
				'page'     => [ 'type' => 'integer', 'minimum' => 1, 'default' => 1 ],
				'author'   => [ 'type' => 'integer' ],
				'orderby'  => [ 'type' => 'string', 'enum' => [ 'date', 'title', 'modified', 'id' ], 'default' => 'date' ],
				'order'    => [ 'type' => 'string', 'enum' => [ 'ASC', 'DESC' ], 'default' => 'DESC' ],
				'fields'   => self::fields_schema(),
			],
		];
	}

	/**
	 * Schema for the summary/full field projection input.
	 *
	 * @return array{type: string, enum: list<string>, default: string, description: string}
	 */
	public static function fields_schema(): array {
		return [
			'type'        => 'string',
			'enum'        => [ 'summary', 'full' ],
			'default'     => 'summary',
			'description' => 'Summary omits content only; full returns unchanged stored content.',
		];
	}

	/**
	 * Apply the field projection and untrusted-field markers to one item.
	 *
	 * @param array<string, mixed> $item   Normalized item.
	 * @param string               $fields Field projection: summary or full.
	 * @return array<string, mixed>
	 */
	public static function project( array $item, string $fields ): array {
		if ( 'summary' === $fields ) {
			unset( $item['content'] );
		}
		if ( isset( $item['untrusted_fields'] ) ) {
			$item = Webmastery_MCP_Untrusted::mark( $item, $item['untrusted_fields'] );
		}
		return $item;
	}
}
