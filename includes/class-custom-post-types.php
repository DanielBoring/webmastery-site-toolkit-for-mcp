<?php

defined( 'ABSPATH' ) || exit;

class Webmastery_MCP_Custom_Post_Types {

	private const NAMESPACE = 'webmastery-site-toolkit-for-mcp';
	private const STATUSES  = [ 'draft', 'publish', 'pending', 'private', 'future' ];

	public static function register(): void {
		wp_register_ability( self::NAMESPACE . '/list-post-types', \Webmastery_MCP_Tool::def(
			'List Custom Post Types',
			'List eligible public custom post types and their generated ability names.',
			static function () {
				$items = [];
				$bases = self::ability_base_map();
				foreach ( self::eligible_post_types() as $post_type => $post_type_object ) {
					if ( isset( $bases[ $post_type ] ) ) {
						$items[] = self::normalize_post_type( $post_type_object, $bases[ $post_type ] );
					}
				}
				return Webmastery_MCP_Response::ok( [ 'items' => $items, 'total' => count( $items ) ] );
			},
			Webmastery_MCP_Permissions::cap( 'read' ),
			\Webmastery_MCP_Tool::READ,
			[ 'type' => 'object', 'properties' => [] ]
		) );
		self::register_dynamic_post_type_abilities();
	}

	public static function register_dynamic_post_type_abilities(): void {
		foreach ( self::ability_base_map() as $post_type => $ability_base ) {
			$post_type_object = get_post_type_object( $post_type );
			if ( $post_type_object ) {
				self::register_custom_post_type( $post_type_object, $ability_base );
			}
		}
	}

	/**
	 * Public, non-built-in post types shown in the admin UI, sorted by name.
	 *
	 * @return array<string, WP_Post_Type>
	 */
	private static function eligible_post_types(): array {
		$eligible = array_filter( get_post_types( [ 'public' => true, '_builtin' => false ], 'objects' ), static fn( $o ) => ! empty( $o->show_ui ) );
		ksort( $eligible );
		return $eligible;
	}

	/**
	 * Map each eligible post type to a unique ability name base.
	 *
	 * @return array<string, string>
	 */
	private static function ability_base_map(): array {
		$counts = [];
		$bases  = [];
		foreach ( array_keys( self::eligible_post_types() ) as $post_type ) {
			$base = sanitize_title( str_replace( '_', '-', $post_type ) );
			if ( '' !== $base ) {
				$bases[ $post_type ] = $base;
				$counts[ $base ]     = ( $counts[ $base ] ?? 0 ) + 1;
			}
		}
		foreach ( $bases as $post_type => $base ) {
			if ( $counts[ $base ] > 1 ) {
				$bases[ $post_type ] = $base . '-' . substr( md5( $post_type ), 0, 8 );
			}
		}
		return $bases;
	}

	private static function ability_name( string $action, string $ability_base ): string {
		return self::NAMESPACE . "/{$action}-cpt-{$ability_base}";
	}

	private static function cap( object $post_type_object, string $capability ): string {
		return $post_type_object->cap->{$capability} ?? $capability;
	}

	/**
	 * Normalize a post type and its generated ability names for responses.
	 *
	 * @param WP_Post_Type $post_type_object Post type.
	 * @param string       $ability_base     Ability name base.
	 * @return array<string, mixed>
	 */
	private static function normalize_post_type( $post_type_object, string $ability_base ): array {
		$actions = [ 'list', 'get', 'create', 'update', 'delete' ];
		return [
			'name'            => $post_type_object->name,
			'label'           => $post_type_object->label,
			'singular_label'  => $post_type_object->labels->singular_name ?? $post_type_object->label,
			'description'     => $post_type_object->description,
			'ability_base'    => $ability_base,
			'abilities'       => array_combine( $actions, array_map( static fn( $a ) => self::ability_name( $a, $ability_base ), $actions ) ),
			'public'          => (bool) $post_type_object->public,
			'show_ui'         => (bool) $post_type_object->show_ui,
			'show_in_rest'    => (bool) $post_type_object->show_in_rest,
			'rest_base'       => $post_type_object->rest_base,
			'hierarchical'    => (bool) $post_type_object->hierarchical,
			'supports'        => array_keys( get_all_post_type_supports( $post_type_object->name ) ),
			'taxonomies'      => array_values( array_map(
				static fn( $tax ) => [
					'name'         => $tax->name,
					'label'        => $tax->label,
					'hierarchical' => (bool) $tax->hierarchical,
					'rest_base'    => $tax->rest_base,
					'capabilities' => (array) $tax->cap,
				],
				get_object_taxonomies( $post_type_object->name, 'objects' )
			) ),
			'capability_type' => $post_type_object->capability_type,
			'capabilities'    => (array) $post_type_object->cap,
		];
	}

	/**
	 * Normalize a custom post type item for responses, adding its term IDs by taxonomy.
	 *
	 * @param int|WP_Post|null $post   Post ID or object.
	 * @param string           $fields Field projection: summary or full.
	 * @return array<string, mixed>|null
	 */
	private static function normalize_post( $post, string $fields = 'full' ): ?array {
		$post = get_post( $post );
		if ( ! $post ) {
			return null;
		}
		$taxonomy_terms = [];
		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$terms                       = wp_get_object_terms( $post->ID, $taxonomy, [ 'fields' => 'ids' ] );
			$taxonomy_terms[ $taxonomy ] = is_wp_error( $terms ) ? [] : $terms;
		}
		return Webmastery_MCP_Post_Content::normalize( $post, $fields ) + [ 'taxonomy_terms' => $taxonomy_terms ];
	}

	/**
	 * Check whether the current user may read an item in full.
	 *
	 * @param WP_Post_Type $post_type_object Post type.
	 * @param int|WP_Post  $post             Post ID or object.
	 */
	private static function can_read_full_post( $post_type_object, $post ): bool {
		return Webmastery_MCP_Post_Access::can_read( $post, self::cap( $post_type_object, 'read_post' ), self::cap( $post_type_object, 'edit_post' ), self::cap( $post_type_object, 'delete_post' ) );
	}

	/**
	 * Read one window of items and keep the readable ones.
	 *
	 * @param WP_Post_Type         $post_type_object Post type.
	 * @param array<string, mixed> $args             WP_Query arguments.
	 * @param int                  $page             Requested page.
	 * @param int                  $per_page         Requested page size.
	 * @param string               $fields           Field projection: summary or full.
	 * @return array{items: list<array<string, mixed>>, page: int, per_page: int, next_page: int|null}|\WP_Error
	 */
	private static function query_readable_posts( $post_type_object, array $args, int $page, int $per_page, string $fields = 'summary' ): array|\WP_Error {
		return Webmastery_MCP_Post_Access::query_readable( $args, $page, $per_page, static fn( $id ) => self::can_read_full_post( $post_type_object, $id ), static fn( $post ) => self::normalize_post( $post, $fields ) );
	}

	private static function permission( object $post_type_object, string $capability ): \Closure {
		return Webmastery_MCP_Permissions::cap( self::cap( $post_type_object, $capability ) );
	}

	private static function object_permission( object $post_type_object, string $capability ): \Closure {
		$cap = self::cap( $post_type_object, $capability );
		return Webmastery_MCP_Permissions::object( $post_type_object->name, 'id', $cap, 'Custom post type item not found.', "Requires {$cap} capability for this custom post type item." );
	}

	private static function create_permission( object $post_type_object ): \Closure {
		$create_cap  = self::cap( $post_type_object, 'create_posts' );
		$publish_cap = self::cap( $post_type_object, 'publish_posts' );
		$edit_cap    = self::cap( $post_type_object, 'edit_post' );
		$type        = $post_type_object->name;

		return static function ( $input = [] ) use ( $create_cap, $publish_cap, $edit_cap, $type ) {
			if ( ! current_user_can( $create_cap ) ) {
				return Webmastery_MCP_Response::local_error( 'forbidden', "Requires {$create_cap} capability." );
			}
			if ( in_array( $input['status'] ?? 'draft', [ 'publish', 'private', 'future' ], true ) && ! current_user_can( $publish_cap ) ) {
				return Webmastery_MCP_Response::local_error( 'forbidden', "Requires {$publish_cap} capability." );
			}
			if ( ! empty( $input['parent'] ) && ! current_user_can( $edit_cap, absint( $input['parent'] ) ) ) {
				return Webmastery_MCP_Response::local_error( 'forbidden', "Requires {$edit_cap} capability for the parent {$type} item." );
			}
			return true;
		};
	}

	/**
	 * Check that each taxonomy is registered for the post type and assignable by the current user.
	 *
	 * @param string $post_type      Post type name.
	 * @param mixed  $taxonomy_terms Term IDs keyed by taxonomy name.
	 * @return true|\WP_Error
	 */
	private static function validate_taxonomy_terms( string $post_type, $taxonomy_terms ): bool|\WP_Error {
		if ( empty( $taxonomy_terms ) ) {
			return true;
		}
		if ( ! is_array( $taxonomy_terms ) ) {
			return Webmastery_MCP_Response::local_error( 'invalid_taxonomy_terms', 'taxonomy_terms must be an object keyed by taxonomy name.' );
		}
		foreach ( array_keys( $taxonomy_terms ) as $taxonomy ) {
			$taxonomy        = sanitize_key( (string) $taxonomy );
			$taxonomy_object = get_taxonomy( $taxonomy );
			if ( ! $taxonomy_object || ! is_object_in_taxonomy( $post_type, $taxonomy ) ) {
				return Webmastery_MCP_Response::local_error( 'invalid_taxonomy', "Taxonomy {$taxonomy} is not registered for this custom post type." );
			}
			$assign_cap = $taxonomy_object->cap->assign_terms ?? 'assign_terms';
			if ( ! current_user_can( $assign_cap ) ) {
				return Webmastery_MCP_Response::local_error( 'forbidden', "Requires {$assign_cap} capability to assign {$taxonomy} terms." );
			}
		}
		return true;
	}

	/**
	 * Validate and replace an item's terms for each given taxonomy.
	 *
	 * @param int    $post_id        Item ID.
	 * @param string $post_type      Post type name.
	 * @param mixed  $taxonomy_terms Term IDs keyed by taxonomy name.
	 * @return array<string, array<int, int>>|\WP_Error
	 */
	private static function assign_taxonomy_terms( int $post_id, string $post_type, $taxonomy_terms ): array|\WP_Error {
		$validated = self::validate_taxonomy_terms( $post_type, $taxonomy_terms );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}
		$assigned = [];
		foreach ( is_array( $taxonomy_terms ) ? $taxonomy_terms : [] as $taxonomy => $terms ) {
			$taxonomy = sanitize_key( (string) $taxonomy );
			$result   = wp_set_object_terms( $post_id, array_map( 'absint', (array) $terms ), $taxonomy, false );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$assigned[ $taxonomy ] = array_map( 'absint', $result );
		}
		return $assigned;
	}

	/**
	 * Input schema properties shared by create and update abilities.
	 *
	 * @param WP_Post_Type $post_type_object Post type.
	 * @return array<string, array<string, mixed>>
	 */
	private static function post_input_properties( $post_type_object ): array {
		$properties = [
			'title'          => [ 'type' => 'string', 'description' => 'Custom post type item title.' ],
			'content'        => [ 'type' => 'string', 'description' => 'Custom post type item content (HTML).' ],
			'status'         => [ 'type' => 'string', 'enum' => self::STATUSES, 'default' => 'draft' ],
			'scheduled_date' => [ 'type' => 'string', 'description' => 'Date to set post_date. New future schedules require a valid date at least 60 seconds ahead at validation; omit to retain a valid existing future schedule. Prefer ISO 8601 with an explicit offset; legacy parsing is retained.' ],
			'excerpt'        => [ 'type' => 'string' ],
			'slug'           => [ 'type' => 'string' ],
			'taxonomy_terms' => [
				'type'                 => 'object',
				'description'          => 'Map taxonomy names to term ID arrays. Only taxonomies registered to this custom post type are accepted.',
				'additionalProperties' => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ] ],
			],
		];
		if ( $post_type_object->hierarchical ) {
			$properties['parent'] = [ 'type' => 'integer', 'description' => 'Parent item ID (0 for top-level).' ];
		}
		return $properties;
	}

	/**
	 * Fetch a post of the given type and verify the caller holds the required capability.
	 *
	 * @param object $post_type_object Post type.
	 * @param int    $id               Post ID.
	 * @param string $cap              Capability key on $post_type_object->cap.
	 * @param string $verb             Action verb for error message.
	 * @return object|\WP_Error
	 */
	private static function target_post( object $post_type_object, int $id, string $cap, string $verb ) {
		$post = get_post( $id );
		if ( ! $post || $post->post_type !== $post_type_object->name ) {
			return Webmastery_MCP_Response::local_error( 'not_found', 'Custom post type item not found.' );
		}
		return current_user_can( self::cap( $post_type_object, $cap ), $id )
			? $post
			: Webmastery_MCP_Response::local_error( 'forbidden', "You do not have permission to {$verb} this custom post type item." );
	}

	/**
	 * Create or update a custom post type item with scheduling, parent, and taxonomy validation.
	 *
	 * @param WP_Post_Type         $post_type_object Post type.
	 * @param array<string, mixed> $input            Ability input.
	 * @param bool                 $is_update        Whether this is an update rather than a create.
	 * @return array<string, mixed>
	 */
	private static function save_post( $post_type_object, array $input, bool $is_update ): array {
		$metadata_error = Webmastery_MCP_Posts::reject_combined_metadata( $input );
		if ( null !== $metadata_error ) {
			return $metadata_error;
		}
		$post_type_name = $post_type_object->name;
		$existing       = null;
		if ( $is_update ) {
			$existing = self::target_post( $post_type_object, absint( $input['id'] ?? 0 ), 'edit_post', 'update' );
			if ( is_wp_error( $existing ) ) {
				return Webmastery_MCP_Response::from_wp_error( $existing );
			}
			if ( isset( $input['status'] ) && in_array( $input['status'], [ 'publish', 'private', 'future' ], true ) && ! current_user_can( self::cap( $post_type_object, 'publish_posts' ) ) ) {
				return Webmastery_MCP_Response::legacy_error( 'forbidden', 'You do not have permission to publish this custom post type item.' );
			}
		} else {
			$allowed = ( self::create_permission( $post_type_object ) )( $input );
			if ( is_wp_error( $allowed ) ) {
				return Webmastery_MCP_Response::from_wp_error( $allowed );
			}
		}
		$validated_terms = self::validate_taxonomy_terms( $post_type_name, $input['taxonomy_terms'] ?? [] );
		if ( is_wp_error( $validated_terms ) ) {
			return Webmastery_MCP_Response::from_wp_error( $validated_terms );
		}

		$args = $is_update ? [ 'ID' => $existing->ID ] : [ 'post_type' => $post_type_name, 'post_status' => 'draft' ];
		foreach ( [
			'title'   => [ 'post_title', static fn( $v ) => sanitize_text_field( $v ) ],
			'excerpt' => [ 'post_excerpt', static fn( $v ) => sanitize_text_field( $v ) ],
			'content' => [ 'post_content', static fn( $v ) => wp_kses_post( $v ) ],
			'slug'    => [ 'post_name', static fn( $v ) => sanitize_title( $v ) ],
			'parent'  => [ 'post_parent', static fn( $v ) => absint( $v ) ],
		] as $in_key => [ $post_key, $fn ] ) {
			if ( isset( $input[ $in_key ] ) ) {
				$args[ $post_key ] = $fn( $input[ $in_key ] );
			}
		}
		if ( isset( $input['status'] ) && in_array( $input['status'], self::STATUSES, true ) ) {
			$args['post_status'] = $input['status'];
		}
		$schedule = Webmastery_MCP_Post_Scheduling::prepare( $input, $existing );
		if ( is_wp_error( $schedule ) ) {
			return Webmastery_MCP_Response::from_wp_error( $schedule );
		}
		$args = array_merge( $args, $schedule );

		if ( isset( $args['post_parent'] ) ) {
			$parent_valid = Webmastery_MCP_Post_Parent::validate( $post_type_name, $args['post_parent'], $is_update ? (int) $existing->ID : 0, self::cap( $post_type_object, 'edit_post' ) );
			if ( is_wp_error( $parent_valid ) ) {
				return Webmastery_MCP_Response::from_wp_error( $parent_valid );
			}
		}
		$result = $is_update ? Webmastery_MCP_Post_Writes::update( $args ) : Webmastery_MCP_Post_Writes::insert( $args );
		if ( is_wp_error( $result ) ) {
			return Webmastery_MCP_Response::legacy_error( $is_update ? 'update_failed' : 'create_failed', $is_update ? 'Failed to update custom post type item.' : 'Failed to create custom post type item.' );
		}
		$id             = $is_update ? (int) $existing->ID : (int) $result;
		$assigned_terms = self::assign_taxonomy_terms( $id, $post_type_name, $input['taxonomy_terms'] ?? [] );
		if ( is_wp_error( $assigned_terms ) ) {
			return Webmastery_MCP_Response::from_wp_error( $assigned_terms );
		}
		$data = self::normalize_post( $id );
		return Webmastery_MCP_Response::ok( ! empty( $assigned_terms ) ? $data + [ 'assigned_terms' => $assigned_terms ] : $data );
	}

	/**
	 * Register the list, get, create, update and delete abilities for one post type.
	 *
	 * @param WP_Post_Type $post_type_object Post type.
	 * @param string       $ability_base     Ability name base.
	 */
	private static function register_custom_post_type( $post_type_object, string $ability_base ): void {
		$label          = $post_type_object->labels->singular_name ?? $post_type_object->label;
		$post_type_name = $post_type_object->name;
		$list_name      = self::ability_name( 'list', $ability_base );
		if ( function_exists( 'wp_get_abilities' ) && array_key_exists( $list_name, wp_get_abilities() ) ) {
			return;
		}
		$props = self::post_input_properties( $post_type_object );

		wp_register_ability( $list_name, \Webmastery_MCP_Tool::def(
			"List {$post_type_object->label}",
			"List {$post_type_object->label} in bounded candidate windows. Follow next_page even for empty items; no exact totals. Summary omits content; fields full includes it.",
			static function ( $input ) use ( $post_type_object, $post_type_name ) {
				$args                                        = Webmastery_MCP_Post_Access::list_args( $input, $post_type_name, self::cap( $post_type_object, 'edit_others_posts' ) );
				[ 'per_page' => $per_page, 'page' => $page ] = Webmastery_MCP_Input::pagination( $input );
				$data                                        = self::query_readable_posts( $post_type_object, $args, $page, $per_page, $input['fields'] ?? 'summary' );
				return is_wp_error( $data ) ? Webmastery_MCP_Response::from_wp_error( $data ) : Webmastery_MCP_Response::ok( $data );
			},
			self::permission( $post_type_object, 'edit_posts' ),
			\Webmastery_MCP_Tool::READ,
			Webmastery_MCP_List_Query::posts_schema()
		) );

		wp_register_ability( self::ability_name( 'get', $ability_base ), \Webmastery_MCP_Tool::def(
			"Get {$label}",
			"Get one {$label} custom post type item by ID.",
			static function ( $input ) use ( $post_type_object ) {
				$post = self::target_post( $post_type_object, absint( $input['id'] ?? 0 ), 'read_post', 'view' );
				return is_wp_error( $post ) ? Webmastery_MCP_Response::from_wp_error( $post ) : Webmastery_MCP_Response::ok( self::normalize_post( $post ) );
			},
			self::object_permission( $post_type_object, 'read_post' ),
			\Webmastery_MCP_Tool::READ,
			\Webmastery_MCP_Tool::id_input( 'id', "{$label} item ID." )
		) );

		wp_register_ability( self::ability_name( 'create', $ability_base ), \Webmastery_MCP_Tool::def(
			"Create {$label}",
			"Create a {$label} custom post type item without metadata or SEO aliases. Create a draft, write metadata with update-post-meta, then publish; the steps are not atomic.",
			static fn( $input ) => self::save_post( $post_type_object, $input, false ),
			self::create_permission( $post_type_object ),
			\Webmastery_MCP_Tool::WRITE,
			\Webmastery_MCP_Tool::input( $props, [ 'title', 'content' ] )
		) );

		wp_register_ability( self::ability_name( 'update', $ability_base ), \Webmastery_MCP_Tool::def(
			"Update {$label}",
			"Update a {$label} custom post type item without metadata or SEO aliases. Use update-post-meta separately for each metadata key.",
			static fn( $input ) => self::save_post( $post_type_object, $input, true ),
			self::object_permission( $post_type_object, 'edit_post' ),
			\Webmastery_MCP_Tool::WRITE,
			\Webmastery_MCP_Tool::input( [ 'id' => [ 'type' => 'integer', 'description' => "{$label} item ID to update." ] ] + $props, [ 'id' ] )
		) );

		wp_register_ability( self::ability_name( 'delete', $ability_base ), \Webmastery_MCP_Tool::def(
			"Delete {$label}",
			"Move a {$label} custom post type item to trash. Refuses to delete when site trash is disabled.",
			static function ( $input ) use ( $post_type_object ) {
				$id   = absint( $input['id'] ?? 0 );
				$post = self::target_post( $post_type_object, $id, 'delete_post', 'delete' );
				if ( is_wp_error( $post ) ) {
					return Webmastery_MCP_Response::from_wp_error( $post );
				}
				if ( defined( 'EMPTY_TRASH_DAYS' ) && ! EMPTY_TRASH_DAYS ) {
					return Webmastery_MCP_Response::legacy_error( 'trash_disabled', 'Trash is disabled on this site; the custom post type item was not deleted.' );
				}
				return wp_trash_post( $id )
					? Webmastery_MCP_Response::ok( [ 'id' => $id, 'status' => 'trash' ] )
					: Webmastery_MCP_Response::legacy_error( 'delete_failed', 'Failed to trash custom post type item.' );
			},
			self::object_permission( $post_type_object, 'delete_post' ),
			\Webmastery_MCP_Tool::DESTRUCTIVE,
			\Webmastery_MCP_Tool::id_input( 'id', "{$label} item ID to trash." )
		) );
	}
}
