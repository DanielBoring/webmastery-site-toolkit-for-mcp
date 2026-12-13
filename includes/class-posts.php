<?php

defined( 'ABSPATH' ) || exit;

class Webmastery_MCP_Posts {

	private const STATUSES = [ 'draft', 'publish', 'pending', 'private', 'future' ];

	public static function register(): void {
		self::register_post_type( 'post' );
		self::register_post_type( 'page' );
		Webmastery_MCP_Content_Patch::register();
		Webmastery_MCP_Featured_Image::register();
		Webmastery_MCP_Post_Revisions::register();
		Webmastery_MCP_Post_Meta::register();
		Webmastery_MCP_Bulk_Posts::register();
	}

	/**
	 * Reject metadata fields in a create or update input.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array{success: false, error: array{code: string, reason: string, message: string, details: stdClass}}|null
	 */
	public static function reject_combined_metadata( array $input ): ?array {
		return Webmastery_MCP_Post_Meta::reject_combined_metadata( $input );
	}

	public static function can_read_post_meta_key( int $post_id, string $key ): bool {
		return Webmastery_MCP_Post_Meta::can_read_post_meta_key( $post_id, $key );
	}

	/**
	 * Check a bulk post operation's input before any read or write.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array{success: false, error: array{code: string, reason: string, message: string, details: stdClass}}|null
	 */
	public static function bulk_input_error( $input ): ?array {
		return Webmastery_MCP_Bulk_Posts::bulk_input_error( $input );
	}

	/**
	 * Normalize a post or page for responses, adding category and tag IDs to posts.
	 *
	 * @param int|WP_Post|null $post   Post ID or object.
	 * @param string           $fields Field projection: summary or full.
	 * @return array<string, mixed>|null
	 */
	public static function normalize( $post, string $fields = 'full' ): ?array {
		$post = get_post( $post );
		if ( ! $post ) {
			return null;
		}
		$data = Webmastery_MCP_Post_Content::normalize( $post, $fields );
		if ( 'post' === $post->post_type ) {
			$data['categories'] = wp_get_post_categories( $post->ID, [ 'fields' => 'ids' ] );
			$data['tags']       = wp_get_post_tags( $post->ID, [ 'fields' => 'ids' ] );
		}
		return $data;
	}

	/**
	 * Check whether the current user may read a post in full.
	 *
	 * @param int|WP_Post $post Post ID or object.
	 * @return bool
	 */
	private static function can_read_full_post( $post ): bool {
		return Webmastery_MCP_Post_Access::can_read( $post );
	}

	/**
	 * Read one window of posts and keep the readable ones.
	 *
	 * @param array<string, mixed> $args     WP_Query arguments.
	 * @param int                  $page     Requested page.
	 * @param int                  $per_page Requested page size.
	 * @param string               $fields   Field projection: summary or full.
	 * @return array{items: list<array<string, mixed>>, page: int, per_page: int, next_page: int|null}|WP_Error
	 */
	private static function query_readable_posts( array $args, int $page, int $per_page, string $fields = 'summary' ): array|\WP_Error {
		return Webmastery_MCP_Post_Access::query_readable( $args, $page, $per_page, static fn( $id ) => self::can_read_full_post( $id ), static fn( $post ) => self::normalize( $post, $fields ) );
	}

	private static function register_post_type( string $type ): void {
		$slug       = 'post' === $type ? 'posts' : 'pages';
		$label      = 'post' === $type ? 'Post' : 'Page';
		$list_input = Webmastery_MCP_List_Query::posts_schema();
		if ( 'post' === $type ) {
			$list_input['properties']['category_id'] = [ 'type' => 'integer' ];
		}

		$target_post = static function ( int $id, string $cap, string $verb ) use ( $type ) {
			$post = get_post( $id );
			if ( ! $post || $post->post_type !== $type ) {
				return Webmastery_MCP_Response::local_error( 'not_found', ucfirst( $type ) . ' not found.' );
			}
			return current_user_can( $cap, $id )
				? $post
				: Webmastery_MCP_Response::local_error( 'forbidden', "You do not have permission to {$verb} this {$type}." );
		};

		$write_props = static function ( bool $is_create ) use ( $type, $label ): array {
			$props  = $is_create ? [] : [ "{$type}_id" => [ 'type' => 'integer', 'description' => ucfirst( $type ) . ' ID to update' ] ];
			$props += [
				'title'          => $is_create ? [ 'type' => 'string', 'description' => "{$label} title" ] : [ 'type' => 'string' ],
				'content'        => $is_create ? [ 'type' => 'string', 'description' => "{$label} content (HTML)" ] : [ 'type' => 'string' ],
				'status'         => [ 'type' => 'string', 'enum' => self::STATUSES ] + ( $is_create ? [ 'default' => 'draft' ] : [] ),
				'scheduled_date' => [
					'type'        => 'string',
					'description' => $is_create
						? 'Date to set post_date. New future schedules require a valid date at least 60 seconds ahead at validation. Prefer ISO 8601 with Z or an explicit offset; legacy relative and offset-less parsing is retained (normally UTC).'
						: 'Date to set post_date. New future schedules require a valid date at least 60 seconds ahead at validation; omit to retain a valid existing future schedule. Prefer ISO 8601 with an explicit offset; legacy parsing is retained.',
				],
				'excerpt'        => [ 'type' => 'string' ],
				'slug'           => [ 'type' => 'string' ],
			];
			if ( 'post' === $type ) {
				$props['category_ids'] = [ 'type' => 'array', 'items' => [ 'type' => 'integer' ] ];
				$props['tag_ids']      = [ 'type' => 'array', 'items' => [ 'type' => 'integer' ] ];
			} else {
				$props['parent'] = [ 'type' => 'integer', 'description' => 'Parent page ID (0 for top-level)' ];
			}
			return $props;
		};

		$save_post = static function ( array $input, bool $is_update ) use ( $type, $slug, $target_post ): array {
			$metadata_error = Webmastery_MCP_Post_Meta::reject_combined_metadata( $input );
			if ( null !== $metadata_error ) {
				return $metadata_error;
			}
			$existing = null;
			if ( $is_update ) {
				$id       = absint( $input[ "{$type}_id" ] );
				$existing = $target_post( $id, 'edit_post', 'update' );
				if ( is_wp_error( $existing ) ) {
					return Webmastery_MCP_Response::from_wp_error( $existing );
				}
				if ( isset( $input['status'] ) && in_array( $input['status'], [ 'publish', 'private', 'future' ], true ) && ! current_user_can( 'publish_' . $slug ) ) {
					return Webmastery_MCP_Response::legacy_error( 'forbidden', 'You do not have permission to publish this ' . $type . '.' );
				}
				$args = [ 'ID' => $id ];
			} else {
				$allowed = ( Webmastery_MCP_Post_Access::create_permission( $type ) )( $input );
				if ( is_wp_error( $allowed ) ) {
					return Webmastery_MCP_Response::from_wp_error( $allowed );
				}
				$args = [ 'post_type' => $type, 'post_status' => 'draft' ];
			}

			if ( isset( $input['title'] ) ) {
				$args['post_title'] = sanitize_text_field( $input['title'] );
			}
			if ( isset( $input['content'] ) ) {
				$args['post_content'] = wp_kses_post( $input['content'] );
			}
			if ( $is_update ? isset( $input['excerpt'] ) : ! empty( $input['excerpt'] ) ) {
				$args['post_excerpt'] = sanitize_text_field( $input['excerpt'] );
			}
			if ( $is_update ? isset( $input['slug'] ) : ! empty( $input['slug'] ) ) {
				$args['post_name'] = sanitize_title( $input['slug'] );
			}
			if ( isset( $input['status'] ) && in_array( $input['status'], self::STATUSES, true ) ) {
				$args['post_status'] = $input['status'];
			}
			if ( 'page' === $type && isset( $input['parent'] ) ) {
				$args['post_parent'] = absint( $input['parent'] );
			}

			$schedule = Webmastery_MCP_Post_Scheduling::prepare( $input, $existing );
			if ( is_wp_error( $schedule ) ) {
				return Webmastery_MCP_Response::from_wp_error( $schedule );
			}
			$args = array_merge( $args, $schedule );

			if ( isset( $args['post_parent'] ) ) {
				$parent_valid = Webmastery_MCP_Post_Parent::validate( $type, $args['post_parent'], $is_update ? (int) $existing->ID : 0 );
				if ( is_wp_error( $parent_valid ) ) {
					return Webmastery_MCP_Response::from_wp_error( $parent_valid );
				}
			}

			$result = $is_update ? Webmastery_MCP_Post_Writes::update( $args ) : Webmastery_MCP_Post_Writes::insert( $args );
			if ( is_wp_error( $result ) ) {
				return Webmastery_MCP_Response::from_wp_error( $result );
			}
			$id = $is_update ? (int) $existing->ID : (int) $result;

			if ( 'post' === $type ) {
				if ( $is_update ? isset( $input['category_ids'] ) : ! empty( $input['category_ids'] ) ) {
					wp_set_post_categories( $id, array_map( 'absint', (array) $input['category_ids'] ) );
				}
				if ( $is_update ? isset( $input['tag_ids'] ) : ! empty( $input['tag_ids'] ) ) {
					wp_set_post_tags( $id, array_map( 'absint', (array) $input['tag_ids'] ) );
				}
			}

			return Webmastery_MCP_Response::ok( self::normalize( $id ) );
		};

		wp_register_ability( "webmastery-site-toolkit-for-mcp/list-{$slug}", \Webmastery_MCP_Tool::def(
			"List {$label}s",
			"List WordPress {$slug} in bounded candidate windows. Follow next_page even for empty items; no exact totals. Summary omits content; fields full includes it.",
			static function ( $input ) use ( $type, $slug ) {
				$args = Webmastery_MCP_Post_Access::list_args( $input, $type, 'edit_others_' . $slug );
				if ( 'post' === $type && ! empty( $input['category_id'] ) ) {
					$args['cat'] = absint( $input['category_id'] );
				}
				[ 'per_page' => $per_page, 'page' => $page ] = Webmastery_MCP_Input::pagination( $input );
				$data                                        = self::query_readable_posts( $args, $page, $per_page, $input['fields'] ?? 'summary' );
				return is_wp_error( $data ) ? Webmastery_MCP_Response::from_wp_error( $data ) : Webmastery_MCP_Response::ok( $data );
			},
			Webmastery_MCP_Post_Access::permission( 'post' === $type ? 'edit_posts' : 'edit_pages' ),
			\Webmastery_MCP_Tool::READ,
			$list_input
		) );

		wp_register_ability( "webmastery-site-toolkit-for-mcp/get-{$type}", \Webmastery_MCP_Tool::def(
			"Get {$label}",
			"Get a single WordPress {$type} by ID.",
			static function ( $input ) use ( $type, $target_post ) {
				$post = $target_post( absint( $input[ "{$type}_id" ] ), 'edit_post', 'view' );
				return is_wp_error( $post ) ? Webmastery_MCP_Response::from_wp_error( $post ) : Webmastery_MCP_Response::ok( self::normalize( $post ) );
			},
			Webmastery_MCP_Post_Access::object_permission( $type, "{$type}_id", 'edit_post' ),
			\Webmastery_MCP_Tool::READ,
			\Webmastery_MCP_Tool::id_input( "{$type}_id", ucfirst( $type ) . ' ID' )
		) );

		wp_register_ability( "webmastery-site-toolkit-for-mcp/create-{$type}", \Webmastery_MCP_Tool::def(
			"Create {$label}",
			"Create a new WordPress {$type} without metadata or SEO aliases. Create a draft, write metadata with update-post-meta, then publish; the steps are not atomic.",
			static fn( $input ) => $save_post( $input, false ),
			Webmastery_MCP_Post_Access::create_permission( $type ),
			\Webmastery_MCP_Tool::WRITE,
			\Webmastery_MCP_Tool::input( $write_props( true ), [ 'title', 'content' ] )
		) );

		wp_register_ability( "webmastery-site-toolkit-for-mcp/update-{$type}", \Webmastery_MCP_Tool::def(
			"Update {$label}",
			"Update an existing WordPress {$type} without metadata or SEO aliases. Use update-post-meta separately for each metadata key.",
			static fn( $input ) => $save_post( $input, true ),
			Webmastery_MCP_Post_Access::object_permission( $type, "{$type}_id", 'edit_post' ),
			\Webmastery_MCP_Tool::WRITE,
			\Webmastery_MCP_Tool::input( $write_props( false ), [ "{$type}_id" ] )
		) );

		wp_register_ability( "webmastery-site-toolkit-for-mcp/delete-{$type}", \Webmastery_MCP_Tool::def(
			"Delete {$label}",
			"Move a WordPress {$type} to trash. Refuses to delete when site trash is disabled.",
			static function ( $input ) use ( $type, $target_post ) {
				$id   = absint( $input[ "{$type}_id" ] );
				$post = $target_post( $id, 'delete_post', 'delete' );
				if ( is_wp_error( $post ) ) {
					return Webmastery_MCP_Response::from_wp_error( $post );
				}
				if ( defined( 'EMPTY_TRASH_DAYS' ) && ! EMPTY_TRASH_DAYS ) {
					return Webmastery_MCP_Response::legacy_error( 'trash_disabled', 'Trash is disabled on this site; the ' . $type . ' was not deleted.' );
				}
				return wp_trash_post( $id )
					? Webmastery_MCP_Response::ok( [ 'id' => $id, 'status' => 'trash' ] )
					: Webmastery_MCP_Response::legacy_error( 'trash_failed', 'Failed to trash ' . $type . '.' );
			},
			Webmastery_MCP_Post_Access::object_permission( $type, "{$type}_id", 'delete_post' ),
			\Webmastery_MCP_Tool::DESTRUCTIVE,
			\Webmastery_MCP_Tool::id_input( "{$type}_id", ucfirst( $type ) . ' ID to trash' )
		) );

		wp_register_ability( "webmastery-site-toolkit-for-mcp/restore-{$type}", \Webmastery_MCP_Tool::def(
			"Restore {$label}",
			"Restore a WordPress {$type} from trash.",
			static function ( $input ) use ( $type, $target_post ) {
				$id   = absint( $input[ "{$type}_id" ] );
				$post = $target_post( $id, 'delete_post', 'restore' );
				if ( is_wp_error( $post ) ) {
					return Webmastery_MCP_Response::from_wp_error( $post );
				}
				return wp_untrash_post( $id )
					? Webmastery_MCP_Response::ok( self::normalize( $id ) )
					: Webmastery_MCP_Response::legacy_error( 'restore_failed', 'Failed to restore ' . $type . ' from trash.' );
			},
			Webmastery_MCP_Post_Access::restore_permission( $type, "{$type}_id" ),
			\Webmastery_MCP_Tool::WRITE,
			\Webmastery_MCP_Tool::id_input( "{$type}_id", ucfirst( $type ) . ' ID to restore from trash' )
		) );
	}
}
