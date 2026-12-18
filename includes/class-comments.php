<?php

defined( 'ABSPATH' ) || exit;

class Webmastery_MCP_Comments {

	private const UPDATE_STATUSES = [ 'approve', 'hold', 'spam', 'trash' ];

	public static function register(): void {
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/list-comments', \Webmastery_MCP_Tool::def(
			'List Comments',
			'List WordPress comments with optional filters.',
			static function ( $input ) {
				[ 'per_page' => $per_page, 'page' => $page ] = Webmastery_MCP_Input::pagination( $input, 20, 100, null );
				$args                                        = [
					'number' => $per_page,
					'offset' => ( $page - 1 ) * $per_page,
					'status' => $input['status'] ?? 'all',
				];
				if ( ! empty( $input['post_id'] ) ) {
					$args['post_id'] = absint( $input['post_id'] );
				}
				if ( ! empty( $input['search'] ) ) {
					$args['search'] = sanitize_text_field( $input['search'] );
				}
				$comments = get_comments( $args );
				$total    = (int) get_comments( [ 'count' => true, 'number' => 0, 'offset' => 0 ] + $args );
				return Webmastery_MCP_Response::ok( [
					'items'       => array_map( [ self::class, 'normalize' ], $comments ),
					'total'       => $total,
					'total_pages' => $args['number'] > 0 ? (int) ceil( $total / $args['number'] ) : 1,
				] );
			},
			Webmastery_MCP_Permissions::cap( 'moderate_comments' ),
			\Webmastery_MCP_Tool::READ,
			\Webmastery_MCP_Tool::optional_input( [
				'post_id' => [ 'type' => 'integer', 'description' => 'Filter by post ID' ],
				'status'  => [ 'type' => 'string', 'enum' => [ 'approve', 'hold', 'spam', 'trash', 'all' ], 'default' => 'all' ],
			] + \Webmastery_MCP_Tool::pagination() + [
				'search'  => [ 'type' => 'string' ],
			] )
		) );

		self::register_reply();

		wp_register_ability( 'webmastery-site-toolkit-for-mcp/update-comment', \Webmastery_MCP_Tool::def(
			'Update Comment',
			'Update WordPress comment content and optionally apply a moderated status.',
			static function ( $input ) {
				$comment = self::moderate_comment_or_error( $input );
				if ( is_wp_error( $comment ) ) {
					return Webmastery_MCP_Response::from_wp_error( $comment );
				}
				if ( ! isset( $input['content'] ) || ! is_string( $input['content'] ) ) {
					return Webmastery_MCP_Response::legacy_error( 'invalid_content', 'Comment content must be a string.' );
				}
				$content = wp_kses_post( $input['content'] );
				if ( '' === trim( wp_strip_all_tags( $content ) ) ) {
					return Webmastery_MCP_Response::legacy_error( 'invalid_content', 'Comment content is required.' );
				}

				$status = null;
				if ( array_key_exists( 'status', $input ) && null !== $input['status'] && '' !== $input['status'] ) {
					if ( ! is_string( $input['status'] ) ) {
						return Webmastery_MCP_Response::legacy_error( 'invalid_status', 'Comment status must be a string.' );
					}
					$status = sanitize_key( $input['status'] );
					if ( ! in_array( $status, self::UPDATE_STATUSES, true ) ) {
						return Webmastery_MCP_Response::legacy_error( 'invalid_status', 'Comment status must be one of approve, hold, spam, or trash.', [ 'allowed_statuses' => self::UPDATE_STATUSES ] );
					}
				}

				$result = wp_update_comment( wp_slash( [ 'comment_ID' => (int) $comment->comment_ID, 'comment_content' => $content ] ), true );
				if ( is_wp_error( $result ) ) {
					return Webmastery_MCP_Response::from_wp_error( $result );
				}
				if ( false === $result ) {
					return Webmastery_MCP_Response::legacy_error( 'update_failed', 'Failed to update comment.' );
				}
				if ( null !== $status && ! wp_set_comment_status( (int) $comment->comment_ID, $status ) ) {
					return Webmastery_MCP_Response::legacy_error( 'status_update_failed', 'Failed to update comment status.' );
				}
				$updated = get_comment( (int) $comment->comment_ID );
				return $updated
					? Webmastery_MCP_Response::ok( self::normalize( $updated ) )
					: Webmastery_MCP_Response::legacy_error( 'not_found', 'Comment not found after update.' );
			},
			self::moderate_permission(),
			\Webmastery_MCP_Tool::DESTRUCTIVE,
			\Webmastery_MCP_Tool::input( [
				'comment_id' => [ 'type' => 'integer', 'description' => 'Comment ID' ],
				'content'    => [ 'type' => 'string', 'description' => 'Updated comment content' ],
				'status'     => [ 'type' => 'string', 'description' => 'Optional moderation status to apply: approve, hold, spam, or trash' ],
			], [ 'comment_id', 'content' ] )
		) );

		foreach ( [
			[ 'approve', 'Approve Comment', '1', \Webmastery_MCP_Tool::WRITE ],
			[ 'trash', 'Trash Comment', 'trash', \Webmastery_MCP_Tool::DESTRUCTIVE ],
			[ 'spam', 'Spam Comment', 'spam', \Webmastery_MCP_Tool::DESTRUCTIVE ],
		] as [ $action, $label, $wp_status, $meta ] ) {
			wp_register_ability( "webmastery-site-toolkit-for-mcp/{$action}-comment", \Webmastery_MCP_Tool::def(
				$label,
				"{$label} by ID.",
				static function ( $input ) use ( $wp_status, $label ) {
					$comment = self::moderate_comment_or_error( $input );
					if ( is_wp_error( $comment ) ) {
						return Webmastery_MCP_Response::from_wp_error( $comment );
					}
					$id = (int) $comment->comment_ID;
					return wp_set_comment_status( $id, $wp_status )
						? Webmastery_MCP_Response::ok( [ 'id' => $id, 'status' => wp_get_comment_status( $id ) ] )
						: Webmastery_MCP_Response::legacy_error( 'status_update_failed', "Failed to {$label}." );
				},
				self::moderate_permission(),
				$meta,
				\Webmastery_MCP_Tool::id_input( 'comment_id', 'Comment ID' )
			) );
		}
	}

	private static function register_reply(): void {
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/reply-comment', \Webmastery_MCP_Tool::def(
			'Reply Comment',
			'Create a threaded reply under an existing WordPress comment as the authenticated user.',
			static function ( $input ) {
				$parent = get_comment( absint( $input['comment_id'] ?? 0 ) );
				if ( ! $parent ) {
					return Webmastery_MCP_Response::legacy_error( 'not_found', 'Comment not found.' );
				}
				$post = get_post( (int) $parent->comment_post_ID );
				if ( ! $post ) {
					return Webmastery_MCP_Response::legacy_error( 'not_found', 'Comment post not found.' );
				}
				if ( ! current_user_can( 'edit_post', (int) $post->ID ) ) {
					return Webmastery_MCP_Response::legacy_error( 'forbidden', 'Requires edit_post capability for the related post.' );
				}
				$content = wp_kses_post( (string) ( $input['content'] ?? '' ) );
				if ( '' === trim( wp_strip_all_tags( $content ) ) ) {
					return Webmastery_MCP_Response::legacy_error( 'invalid_content', 'Comment content is required.' );
				}
				$user = wp_get_current_user();
				if ( ! $user || ! $user->exists() ) {
					return Webmastery_MCP_Response::legacy_error( 'forbidden', 'Authenticated user is required to reply to a comment.' );
				}
				$result = wp_new_comment( wp_slash( [
					'comment_post_ID'      => (int) $post->ID,
					'comment_parent'       => (int) $parent->comment_ID,
					'comment_content'      => $content,
					'user_id'              => (int) $user->ID,
					'comment_author'       => $user->display_name,
					'comment_author_email' => $user->user_email,
					'comment_author_url'   => $user->user_url,
				] ), true );
				if ( is_wp_error( $result ) ) {
					return Webmastery_MCP_Response::from_wp_error( $result );
				}
				$comment = get_comment( (int) $result );
				return $comment
					? Webmastery_MCP_Response::ok( self::normalize( $comment ) )
					: Webmastery_MCP_Response::legacy_error( 'create_failed', 'Failed to create comment reply.' );
			},
			self::reply_permission(),
			\Webmastery_MCP_Tool::WRITE,
			\Webmastery_MCP_Tool::input( [
				'comment_id' => [ 'type' => 'integer', 'description' => 'Parent comment ID' ],
				'content'    => [ 'type' => 'string', 'description' => 'Reply comment content' ],
			], [ 'comment_id', 'content' ] )
		) );
	}

	/**
	 * Public record for a comment.
	 *
	 * @param WP_Comment $comment Comment object.
	 * @return array<string, mixed>
	 */
	private static function normalize( $comment ): array {
		return Webmastery_MCP_Untrusted::mark( [
			'id'           => (int) $comment->comment_ID,
			'post_id'      => (int) $comment->comment_post_ID,
			'author'       => $comment->comment_author,
			'author_email' => $comment->comment_author_email,
			'author_url'   => $comment->comment_author_url,
			'content'      => $comment->comment_content,
			'status'       => wp_get_comment_status( (int) $comment->comment_ID ),
			'date'         => $comment->comment_date,
			'parent'       => (int) $comment->comment_parent,
		], [ 'author', 'author_email', 'author_url', 'content' ] );
	}

	private static function reply_permission(): \Closure {
		return Webmastery_MCP_Permissions::cap( 'edit_posts' );
	}

	private static function moderate_permission(): \Closure {
		return static function ( $input = [] ) {
			$comment = self::moderate_comment_or_error( $input, true );
			// Keep input/not-found errors in execution, not the ability permission wrapper.
			if ( is_wp_error( $comment ) && in_array( $comment->get_error_code(), [ 'invalid_input', 'not_found' ], true ) ) {
				return true;
			}
			return is_wp_error( $comment ) ? $comment : true;
		};
	}

	/**
	 * Load a comment the current user may moderate.
	 *
	 * @param mixed $input            Ability input.
	 * @param bool  $permission_check Whether this is the permission check, requiring moderate_comments first.
	 * @return WP_Comment|WP_Error
	 */
	private static function moderate_comment_or_error( $input = [], bool $permission_check = false ) {
		$can_moderate = current_user_can( 'moderate_comments' );
		if ( $permission_check && ! $can_moderate ) {
			return Webmastery_MCP_Response::local_error( 'forbidden', 'Requires moderate_comments capability.' );
		}
		if ( ! is_array( $input ) ) {
			return Webmastery_MCP_Response::local_error( 'invalid_input', 'Comment input must be an object.' );
		}
		$id = $input['comment_id'] ?? null;
		if ( ! ( is_int( $id ) || is_float( $id ) || is_string( $id ) )
			|| false === filter_var( $id, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] ) ) {
			// Never pass zero to get_comment(): it can resolve the global comment.
			return Webmastery_MCP_Response::local_error( 'not_found', 'Comment not found.' );
		}
		$comment = get_comment( absint( $id ) );
		if ( ! $comment ) {
			return Webmastery_MCP_Response::local_error( 'not_found', 'Comment not found.' );
		}
		if ( ! $can_moderate ) {
			return Webmastery_MCP_Response::local_error( 'forbidden', 'Requires moderate_comments capability.' );
		}
		return current_user_can( 'edit_comment', (int) $comment->comment_ID )
			? $comment
			: Webmastery_MCP_Response::local_error( 'forbidden', 'Requires edit_comment capability for this comment.' );
	}
}
