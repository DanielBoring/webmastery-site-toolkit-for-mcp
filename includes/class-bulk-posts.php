<?php

defined( 'ABSPATH' ) || exit;

final class Webmastery_MCP_Bulk_Posts {

	public static function register(): void {
		self::register_bulk_trash_posts();
		self::register_bulk_publish_posts();
	}

	/**
	 * Build the shared input schema for the bulk post abilities.
	 *
	 * @param string $description Description of the ids property.
	 * @return array<string, mixed>
	 */
	private static function bulk_post_ids_schema( string $description ): array {
		return \Webmastery_MCP_Tool::input( [
			'ids'     => [ 'type' => 'array', 'description' => $description, 'items' => [ 'type' => 'integer' ], 'minItems' => 1, 'maxItems' => 100 ],
			'confirm' => \Webmastery_MCP_Tool::confirm( 'Must be exactly true, including for a dry run.' ),
			'dry_run' => [ 'type' => 'boolean', 'default' => false, 'description' => 'Check eligibility without writing; successes describe posts that would be changed.' ],
		], [ 'ids', 'confirm' ] );
	}

	/**
	 * Validate the raw bulk input before any write.
	 *
	 * @param array<string, mixed> $input Raw ability input.
	 * @return array{success: false, error: array{code: string, reason: string, message: string, details: stdClass}}|null
	 */
	public static function bulk_input_error( array $input ): ?array {
		if ( true !== ( $input['confirm'] ?? null ) ) {
			return Webmastery_MCP_Response::legacy_error( 'missing_confirmation', 'Set confirm to true to acknowledge this operation, including a dry run.' );
		}
		if ( array_key_exists( 'dry_run', $input ) && ! is_bool( $input['dry_run'] ) ) {
			return Webmastery_MCP_Response::legacy_error( 'invalid_input', 'dry_run must be a boolean.' );
		}
		if ( ! isset( $input['ids'] ) || ! is_array( $input['ids'] ) || ! $input['ids'] ) {
			return Webmastery_MCP_Response::legacy_error( 'invalid_input', 'ids must be a non-empty array of integers.' );
		}
		if ( count( $input['ids'] ) > 100 ) {
			return Webmastery_MCP_Response::legacy_error( 'too_many_ids', 'A bulk operation accepts at most 100 IDs.', [ 'limit' => 100 ] );
		}
		foreach ( $input['ids'] as $id ) {
			if ( ! is_int( $id ) ) {
				return Webmastery_MCP_Response::legacy_error( 'invalid_input', 'ids must contain only integers.' );
			}
		}
		return null;
	}

	/**
	 * Run a bulk post action over deduplicated IDs and build the summary envelope.
	 *
	 * @param array<string, mixed> $input  Ability input.
	 * @param string               $status Resulting status string on success.
	 * @param callable             $apply  Receives ($id, $post, $dry_run); returns null on success or [reason, message].
	 * @return array<string, mixed>
	 */
	private static function run_bulk( array $input, string $status, callable $apply ): array {
		$error = self::bulk_input_error( $input );
		if ( null !== $error ) {
			return $error;
		}
		$ids       = array_values( array_unique( array_map( 'absint', $input['ids'] ) ) );
		$dry_run   = $input['dry_run'] ?? false;
		$successes = [];
		$failures  = [];

		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $id || ! $post || 'post' !== $post->post_type ) {
				$failures[] = Webmastery_MCP_Response::item_error( $id, 'not_found', 'Post not found.' );
				continue;
			}
			$failure = $apply( $id, $post, $dry_run );
			if ( null !== $failure ) {
				$failures[] = Webmastery_MCP_Response::item_error( $id, $failure[0], $failure[1] );
				continue;
			}
			$successes[] = [ 'id' => $id, 'status' => $status ];
		}

		$data = [
			'requested'     => count( $ids ),
			'success_count' => count( $successes ),
			'failure_count' => count( $failures ),
			'successes'     => $successes,
			'failures'      => $failures,
		];
		if ( $dry_run ) {
			$data['dry_run'] = true;
		}
		return Webmastery_MCP_Response::ok( $data );
	}

	private static function register_bulk_trash_posts(): void {
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/bulk-trash-posts', \Webmastery_MCP_Tool::def(
			'Bulk Trash Posts',
			'Move up to 100 WordPress post IDs to trash with confirm:true. Use dry_run:true to check eligibility without writes. Duplicate IDs are processed once. Refuses to delete when site trash is disabled.',
			static fn( $input ) => self::run_bulk( $input, 'trash', static function ( int $id, object $post, bool $dry_run ): ?array {
				if ( ! current_user_can( 'delete_post', $id ) ) {
					return [ 'forbidden', 'You do not have permission to delete this post.' ];
				}
				if ( defined( 'EMPTY_TRASH_DAYS' ) && ! EMPTY_TRASH_DAYS ) {
					return [ 'trash_disabled', 'Trash is disabled on this site; the post was not deleted.' ];
				}
				if ( 'trash' === $post->post_status || ( ! $dry_run && ! wp_trash_post( $id ) ) ) {
					return [ 'trash_failed', 'Failed to trash post.' ];
				}
				return null;
			} ),
			Webmastery_MCP_Post_Access::permission( 'delete_posts' ),
			\Webmastery_MCP_Tool::DESTRUCTIVE,
			self::bulk_post_ids_schema( 'Post IDs to move to trash.' )
		) );
	}

	private static function register_bulk_publish_posts(): void {
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/bulk-publish-posts', \Webmastery_MCP_Tool::def(
			'Bulk Publish Posts',
			'Publish up to 100 draft WordPress post IDs with confirm:true. Use dry_run:true to check eligibility without writes. Duplicate IDs are processed once.',
			static fn( $input ) => self::run_bulk( $input, 'publish', static function ( int $id, object $post, bool $dry_run ): ?array {
				if ( ! current_user_can( 'edit_post', $id ) ) {
					return [ 'forbidden', 'You do not have permission to edit this post.' ];
				}
				if ( ! current_user_can( 'publish_posts' ) ) {
					return [ 'forbidden', 'You do not have permission to publish posts.' ];
				}
				if ( 'draft' !== $post->post_status ) {
					return [ 'invalid_status', 'Only draft posts can be bulk published.' ];
				}
				if ( ! $dry_run ) {
					$result = Webmastery_MCP_Post_Writes::update( [ 'ID' => $id, 'post_status' => 'publish' ] );
					if ( is_wp_error( $result ) || ! $result ) {
						return [ 'update_failed', 'Failed to publish post.' ];
					}
				}
				return null;
			} ),
			Webmastery_MCP_Post_Access::permission( 'publish_posts' ),
			\Webmastery_MCP_Tool::DESTRUCTIVE,
			self::bulk_post_ids_schema( 'Draft post IDs to publish.' )
		) );
	}
}
