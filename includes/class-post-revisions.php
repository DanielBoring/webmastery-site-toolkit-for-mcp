<?php

defined( 'ABSPATH' ) || exit;

final class Webmastery_MCP_Post_Revisions {

	public static function register(): void {
		self::register_list_revisions();
		self::register_restore_revision();
	}

	/**
	 * Normalize a revision for responses.
	 *
	 * @param int|WP_Post $revision Revision ID or object.
	 * @return array<string, mixed>|null
	 */
	private static function normalize_revision( $revision ): ?array {
		$revision = get_post( $revision );
		if ( ! $revision || 'revision' !== $revision->post_type ) {
			return null;
		}
		return Webmastery_MCP_Untrusted::mark( [
			'id'            => (int) $revision->ID,
			'post_id'       => (int) $revision->post_parent,
			'author'        => (int) $revision->post_author,
			'author_name'   => get_the_author_meta( 'display_name', (int) $revision->post_author ),
			'title'         => $revision->post_title,
			'content'       => $revision->post_content,
			'excerpt'       => $revision->post_excerpt,
			'date_created'  => $revision->post_date,
			'date_modified' => $revision->post_modified,
		], [ 'author_name', 'title', 'content', 'excerpt' ] );
	}

	/**
	 * Verify the target post exists and the caller may manage its revisions.
	 *
	 * @param int    $post_id Post or page ID.
	 * @param string $verb    Action verb for error message.
	 * @return WP_Post|array<string, mixed> Post object, or failure envelope.
	 */
	private static function authorize_parent( int $post_id, string $verb ) {
		$post = get_post( $post_id );
		if ( ! $post || ! in_array( $post->post_type, [ 'post', 'page' ], true ) ) {
			return Webmastery_MCP_Response::legacy_error( 'not_found', 'Post or page not found.' );
		}
		if ( ! current_user_can( 'edit_posts' ) ) {
			return Webmastery_MCP_Response::legacy_error( 'forbidden', 'Requires edit_posts capability.' );
		}
		return current_user_can( 'edit_post', $post_id )
			? $post
			: Webmastery_MCP_Response::legacy_error( 'forbidden', "You do not have permission to {$verb} revisions for this post or page." );
	}

	private static function register_list_revisions(): void {
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/list-revisions', \Webmastery_MCP_Tool::def(
			'List Revisions',
			'List saved revisions for a WordPress post or page. Summary omits content; use fields full for stored revision content.',
			static function ( $input ) {
				$post_id = absint( $input['post_id'] ?? 0 );
				$post    = self::authorize_parent( $post_id, 'list' );
				if ( is_array( $post ) ) {
					return $post;
				}
				$revisions = wp_get_post_revisions( $post_id, [
					'posts_per_page' => min( max( 1, absint( $input['per_page'] ?? 20 ) ), 100 ),
					'orderby'        => [ 'date' => 'DESC', 'ID' => 'DESC' ],
					'order'          => 'DESC',
				] );
				return Webmastery_MCP_Response::ok( [
					'post_id'   => $post_id,
					'type'      => $post->post_type,
					'revisions' => array_values( array_map(
						static fn( $revision ) => Webmastery_MCP_List_Query::project( $revision, $input['fields'] ?? 'summary' ),
						array_filter( array_map( [ self::class, 'normalize_revision' ], $revisions ) )
					) ),
				] );
			},
			Webmastery_MCP_Post_Access::revision_target_permission( 'post_id' ),
			\Webmastery_MCP_Tool::READ,
			\Webmastery_MCP_Tool::input( [
				'post_id'  => [ 'type' => 'integer', 'description' => 'Post or page ID whose revisions should be listed.' ],
				'per_page' => [ 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20 ],
				'fields'   => Webmastery_MCP_List_Query::fields_schema(),
			], [ 'post_id' ] )
		) );
	}

	private static function register_restore_revision(): void {
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/restore-revision', \Webmastery_MCP_Tool::def(
			'Restore Revision',
			'Restore a WordPress post or page to a specific saved revision.',
			static function ( $input ) {
				$revision_id = absint( $input['revision_id'] ?? 0 );
				$revision    = get_post( $revision_id );
				if ( ! $revision || 'revision' !== $revision->post_type ) {
					return Webmastery_MCP_Response::legacy_error( 'not_found', 'Revision not found.' );
				}
				$post_id = (int) $revision->post_parent;
				$post    = self::authorize_parent( $post_id, 'restore' );
				if ( is_array( $post ) ) {
					return $post;
				}
				$result = wp_restore_post_revision( $revision_id );
				if ( ! $result || is_wp_error( $result ) ) {
					return Webmastery_MCP_Response::legacy_error( 'restore_revision_failed', 'Failed to restore revision.' );
				}
				return Webmastery_MCP_Response::ok( [
					'revision' => self::normalize_revision( $revision_id ),
					'post'     => Webmastery_MCP_Posts::normalize( $post_id ),
				] );
			},
			Webmastery_MCP_Post_Access::revision_target_permission( 'revision_id' ),
			\Webmastery_MCP_Tool::WRITE,
			\Webmastery_MCP_Tool::id_input( 'revision_id', 'Revision ID to restore.' )
		) );
	}
}
