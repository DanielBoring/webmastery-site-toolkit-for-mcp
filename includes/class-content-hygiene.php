<?php

defined( 'ABSPATH' ) || exit;

class Webmastery_MCP_Content_Hygiene {

	public static function register(): void {
		$paging = \Webmastery_MCP_Tool::pagination();

		wp_register_ability( 'webmastery-site-toolkit-for-mcp/list-orphaned-media', \Webmastery_MCP_Tool::def(
			'List Orphaned Media',
			'List unattached media without known featured-image or literal URL/GUID references in a bounded candidate window. Follow next_page even for empty items; no exact totals.',
			[ self::class, 'execute_list_orphaned_media' ],
			self::permission( 'upload_files' ),
			\Webmastery_MCP_Tool::READ,
			\Webmastery_MCP_Tool::optional_input( $paging )
		) );

		wp_register_ability( 'webmastery-site-toolkit-for-mcp/list-posts-no-featured-image', \Webmastery_MCP_Tool::def(
			'List Posts Without Featured Image',
			'List published posts or pages that do not have a featured image assigned.',
			[ self::class, 'execute_list_posts_no_featured_image' ],
			[ self::class, 'posts_no_featured_image_permission' ],
			\Webmastery_MCP_Tool::READ,
			\Webmastery_MCP_Tool::optional_input( $paging + [ 'post_type' => [ 'type' => 'string', 'enum' => [ 'post', 'page' ], 'default' => 'post' ] ] )
		) );

		wp_register_ability( 'webmastery-site-toolkit-for-mcp/list-stuck-scheduled', \Webmastery_MCP_Tool::def(
			'List Stuck Scheduled Posts',
			'List scheduled posts whose scheduled publish time is already in the past.',
			[ self::class, 'execute_list_stuck_scheduled' ],
			self::permission( 'edit_posts' ),
			\Webmastery_MCP_Tool::READ,
			\Webmastery_MCP_Tool::optional_input( $paging )
		) );
	}

	private static function permission( string $cap ): \Closure {
		return Webmastery_MCP_Permissions::cap( $cap );
	}

	/**
	 * Permission callback for the posts-without-featured-image listing.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return true|WP_Error
	 */
	public static function posts_no_featured_image_permission( $input = [] ) {
		if ( 'page' === sanitize_key( $input['post_type'] ?? 'post' ) && ! current_user_can( 'edit_pages' ) ) {
			return Webmastery_MCP_Response::local_error( 'forbidden', 'Requires edit_pages capability.' );
		}
		return Webmastery_MCP_Permissions::check( 'edit_posts' );
	}

	/**
	 * List unattached media that nothing is known to reference.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array{success: true, data: array<string, mixed>}|WP_Error
	 */
	public static function execute_list_orphaned_media( $input = [] ) {
		$args   = Webmastery_MCP_Post_Access::restrict_author( [
			'post_type'   => 'attachment',
			'post_status' => 'inherit',
			'post_parent' => 0,
			'orderby'     => [ 'date' => 'DESC', 'ID' => 'DESC' ],
			'order'       => 'DESC',
		], 'edit_others_posts' );
		$window = Webmastery_MCP_List_Query::window( $args, Webmastery_MCP_Input::page( $input ), Webmastery_MCP_Input::per_page( $input ) );
		if ( is_wp_error( $window ) ) {
			return $window;
		}
		$attachments = [];
		foreach ( $window['ids'] as $id ) {
			$attachment = get_post( $id );
			if ( $attachment && current_user_can( 'edit_post', $id ) ) {
				$attachments[] = $attachment;
			}
		}
		$referenced = self::attachments_referenced( $attachments );
		if ( is_wp_error( $referenced ) ) {
			return $referenced;
		}
		$items = [];
		foreach ( $attachments as $attachment ) {
			if ( ! $referenced[ $attachment->ID ] ) {
				$items[] = self::normalize_orphaned_media( $attachment );
			}
		}
		return Webmastery_MCP_Response::ok( Webmastery_MCP_List_Query::result( $window, $items ) );
	}

	/**
	 * Public record for an orphaned attachment.
	 *
	 * @param WP_Post|int $attachment Attachment post or ID.
	 * @return array<string, mixed>
	 */
	private static function normalize_orphaned_media( $attachment ): array {
		$attachment = get_post( $attachment );
		$file       = get_attached_file( $attachment->ID );
		return Webmastery_MCP_Untrusted::mark( [
			'id'        => (int) $attachment->ID,
			'title'     => $attachment->post_title,
			'url'       => wp_get_attachment_url( $attachment->ID ),
			'mime_type' => $attachment->post_mime_type,
			'file_size' => $file ? (int) wp_filesize( $file ) : 0,
		], [ 'title', 'url' ] );
	}

	/**
	 * Whether an attachment is a featured image or is referenced by post content.
	 *
	 * @param WP_Post|int $attachment Attachment post or ID.
	 * @return bool|WP_Error
	 */
	public static function is_attachment_referenced( $attachment ) {
		$attachment = get_post( $attachment );
		if ( ! $attachment ) {
			return false;
		}
		$result = self::attachments_referenced( [ $attachment ] );
		return is_wp_error( $result ) ? $result : $result[ $attachment->ID ];
	}

	/**
	 * Check a bounded set of attachments for featured-image and content references.
	 *
	 * @param array<int, WP_Post|int> $attachments Attachment posts or IDs (at most 100).
	 * @return array<int, bool>|WP_Error
	 */
	public static function attachments_referenced( array $attachments ): array|\WP_Error {
		global $wpdb;

		if ( [] === $attachments ) {
			return [];
		}
		if ( count( $attachments ) > 100 ) {
			return Webmastery_MCP_Response::local_error( 'invalid_input', 'At most 100 attachment candidates may be checked.' );
		}
		$by_id = [];
		foreach ( $attachments as $attachment ) {
			$attachment = get_post( $attachment );
			if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
				return Webmastery_MCP_Response::local_error( 'invalid_input', 'Reference checks require existing attachments.' );
			}
			$by_id[ (int) $attachment->ID ] = $attachment;
		}
		$hits         = array_fill_keys( array_keys( $by_id ), false );
		$placeholders = implode( ', ', array_fill( 0, count( $by_id ), '%s' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Bounded candidate IDs and literal patterns are prepared; no sitewide metadata materialization.
		$thumbnail_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value IN ($placeholders)",
				array_merge( [ '_thumbnail_id' ], array_map( 'strval', array_keys( $by_id ) ) )
			)
		);
		if ( null === $thumbnail_ids || '' !== $wpdb->last_error ) {
			return self::database_error( 'attachment thumbnail references' );
		}
		foreach ( $thumbnail_ids as $id ) {
			if ( array_key_exists( (int) $id, $hits ) ) {
				$hits[ (int) $id ] = true;
			}
		}

		$patterns = [];
		foreach ( $by_id as $id => $attachment ) {
			if ( $hits[ $id ] ) {
				continue;
			}
			foreach ( array_filter( array_unique( [ wp_get_attachment_url( $id ), $attachment->guid ] ) ) as $reference ) {
				$patterns[] = [ 'id' => $id, 'like' => '%' . $wpdb->esc_like( $reference ) . '%' ];
			}
		}
		foreach ( array_chunk( $patterns, 50 ) as $chunk ) {
			$columns = array_map( static fn( $i ) => "COALESCE(MAX(post_content LIKE %s), 0) AS ref_{$i}", array_keys( $chunk ) );
			$sql     = 'SELECT ' . implode( ', ', $columns ) . " FROM {$wpdb->posts}";
			$row     = $wpdb->get_row( $wpdb->prepare( $sql, array_column( $chunk, 'like' ) ), 'ARRAY_A' );
			if ( null === $row || '' !== $wpdb->last_error ) {
				return self::database_error( 'attachment content references' );
			}
			foreach ( $chunk as $index => $pattern ) {
				if ( ! isset( $row[ "ref_{$index}" ] ) ) {
					return self::database_error( 'attachment content references' );
				}
				if ( (int) $row[ "ref_{$index}" ] > 0 ) {
					$hits[ $pattern['id'] ] = true;
				}
			}
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		return $hits;
	}

	private static function database_error( string $context ): \WP_Error {
		return Webmastery_MCP_Response::local_error( 'content_hygiene_query_failed', sprintf( 'Content hygiene query failed while reading %s.', $context ) );
	}

	/**
	 * List published posts or pages without a featured image.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function execute_list_posts_no_featured_image( $input = [] ) {
		$post_type = sanitize_key( $input['post_type'] ?? 'post' );
		if ( ! in_array( $post_type, [ 'post', 'page' ], true ) ) {
			return Webmastery_MCP_Response::legacy_error( 'invalid_content_type', 'post_type must be post or page.' );
		}
		$permission = self::posts_no_featured_image_permission( [ 'post_type' => $post_type ] );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Explicit content hygiene audit for missing featured image meta.
		$args  = Webmastery_MCP_Post_Access::restrict_author( [
			'post_type'      => $post_type,
			'post_status'    => 'publish',
			'posts_per_page' => Webmastery_MCP_Input::per_page( $input ),
			'paged'          => Webmastery_MCP_Input::page( $input ),
			'orderby'        => [ 'date' => 'DESC', 'ID' => 'DESC' ],
			'order'          => 'DESC',
			'meta_query'     => [ [ 'key' => '_thumbnail_id', 'compare' => 'NOT EXISTS' ] ],
		], 'page' === $post_type ? 'edit_others_pages' : 'edit_others_posts' );
		$query = new WP_Query( $args );
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query

		return Webmastery_MCP_Response::ok( [
			'items'       => array_values( array_map( [ self::class, 'normalize_post_summary' ], $query->posts ) ),
			'total'       => (int) $query->found_posts,
			'total_pages' => (int) $query->max_num_pages,
		] );
	}

	/**
	 * Public summary for a post without a featured image.
	 *
	 * @param WP_Post|int $post Post or ID.
	 * @return array<string, mixed>
	 */
	private static function normalize_post_summary( $post ): array {
		$post = get_post( $post );
		return Webmastery_MCP_Untrusted::mark( [
			'id'             => (int) $post->ID,
			'title'          => $post->post_title,
			'url'            => get_permalink( $post->ID ),
			'post_type'      => $post->post_type,
			'published_date' => $post->post_date,
		], [ 'title', 'url' ] );
	}

	/**
	 * List scheduled posts whose publish time has passed.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array{success: true, data: array{items: list<array<string, mixed>>, total: int, total_pages: int}}
	 */
	public static function execute_list_stuck_scheduled( $input = [] ): array {
		$args  = Webmastery_MCP_Post_Access::restrict_author( [
			'post_type'      => 'post',
			'post_status'    => 'future',
			'posts_per_page' => Webmastery_MCP_Input::per_page( $input ),
			'paged'          => Webmastery_MCP_Input::page( $input ),
			'orderby'        => 'date',
			'order'          => 'ASC',
			'date_query'     => [ [ 'column' => 'post_date_gmt', 'before' => current_time( 'mysql', true ), 'inclusive' => false ] ],
		], 'edit_others_posts' );
		$query = new WP_Query( $args );
		return Webmastery_MCP_Response::ok( [
			'items'       => array_values( array_map( [ self::class, 'normalize_stuck_scheduled_post' ], $query->posts ) ),
			'total'       => (int) $query->found_posts,
			'total_pages' => (int) $query->max_num_pages,
		] );
	}

	/**
	 * Public record for a stuck scheduled post.
	 *
	 * @param WP_Post|int $post Post or ID.
	 * @return array<string, mixed>
	 */
	private static function normalize_stuck_scheduled_post( $post ): array {
		$post = get_post( $post );
		return Webmastery_MCP_Untrusted::mark( [
			'id'                 => (int) $post->ID,
			'title'              => $post->post_title,
			'url'                => get_permalink( $post->ID ),
			'scheduled_date'     => $post->post_date,
			'scheduled_date_gmt' => $post->post_date_gmt,
			'author'             => (int) $post->post_author,
			'author_name'        => get_the_author_meta( 'display_name', (int) $post->post_author ),
		], [ 'title', 'url', 'author_name' ] );
	}
}
