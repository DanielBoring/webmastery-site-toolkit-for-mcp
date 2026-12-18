<?php

defined( 'ABSPATH' ) || exit;

class Webmastery_MCP_Menus {

	private const MENU_LIMIT        = 100;
	private const ANCESTOR_LIMIT    = 100;
	private const MAX_CLASSES       = 20;
	private const TITLE_LIMIT       = 200;
	private const DESCRIPTION_LIMIT = 1000;
	private const URL_LIMIT         = 2048;
	private const CLASS_LIMIT       = 100;
	private const URL_PROTOCOLS     = [ 'http', 'https', 'mailto', 'tel' ];
	private const UPDATABLE         = [ 'title', 'url', 'target', 'attr_title', 'description', 'classes', 'position', 'parent_item_id' ];
	private const ITEM_TEXT         = [ 'title', 'url', 'attr_title', 'description', 'classes', 'xfn' ];

	public static function register(): void {
		$perm = Webmastery_MCP_Permissions::cap( 'edit_theme_options' );

		wp_register_ability( 'webmastery-site-toolkit-for-mcp/list-menus', \Webmastery_MCP_Tool::def(
			'List Navigation Menus',
			'Read-only list of classic navigation menus (Appearance > Menus) with ID, name, slug, item count and the theme locations each menu is assigned to, plus the theme\'s registered menu locations. Block-theme Navigation blocks (wp_navigation posts) are not included: on a block theme the list can be empty even though the site header has navigation (see block_theme and classic_menus_supported). At most 100 menus are returned (truncated reports a cut-off).',
			[ self::class, 'list_menus' ],
			$perm
		) );

		wp_register_ability( 'webmastery-site-toolkit-for-mcp/get-menu', \Webmastery_MCP_Tool::def(
			'Get Navigation Menu',
			'Read-only classic navigation menu with its items in menu order, one page at a time: item ID, title, URL, type (custom, post_type, taxonomy, post_type_archive), linked object and object ID, parent item ID, position, target, title attribute, CSS classes, description, XFN and status. Items that link to a post the caller cannot read are returned with title and url null and restricted true.',
			[ self::class, 'get_menu' ],
			$perm,
			\Webmastery_MCP_Tool::READ,
			\Webmastery_MCP_Tool::input(
				[ 'menu_id' => [ 'type' => 'integer', 'minimum' => 1, 'description' => 'Navigation menu (nav_menu term) ID from list-menus.' ] ]
					+ \Webmastery_MCP_Tool::pagination( 100, 200 ),
				[ 'menu_id' ]
			)
		) );

		wp_register_ability( 'webmastery-site-toolkit-for-mcp/update-menu-item', \Webmastery_MCP_Tool::def(
			'Update Navigation Menu Item',
			'Update one existing classic navigation menu item: title, url (custom links only; http, https, mailto, tel, or a root-relative, query or #anchor reference), target ("" or "_blank"), attr_title, description, classes, position, or parent_item_id (another item of the same menu, or 0; cycles are rejected). Fields you do not send are kept. Returns the updated item plus previous values of the fields you sent. Does not create, delete or move items between menus, change the linked object, or assign menus to locations.',
			[ self::class, 'update_menu_item' ],
			$perm,
			\Webmastery_MCP_Tool::IDEMPOTENT_WRITE,
			\Webmastery_MCP_Tool::input( [
				'menu_item_id'   => [ 'type' => 'integer', 'minimum' => 1, 'description' => 'Menu item ID from get-menu.' ],
				'title'          => [ 'type' => 'string', 'maxLength' => self::TITLE_LIMIT, 'description' => 'Plain-text navigation label. Empty resets a page/category item to its linked object\'s title.' ],
				'url'            => [ 'type' => 'string', 'maxLength' => self::URL_LIMIT, 'description' => 'Custom link items only.' ],
				'target'         => [ 'type' => 'string', 'enum' => [ '', '_blank' ] ],
				'attr_title'     => [ 'type' => 'string', 'maxLength' => self::TITLE_LIMIT ],
				'description'    => [ 'type' => 'string', 'maxLength' => self::DESCRIPTION_LIMIT ],
				'classes'        => [ 'type' => 'array', 'maxItems' => self::MAX_CLASSES, 'items' => [ 'type' => 'string', 'maxLength' => self::CLASS_LIMIT ] ],
				'position'       => [ 'type' => 'integer', 'minimum' => 1, 'description' => 'Stored menu order. Other items are not renumbered.' ],
				'parent_item_id' => [ 'type' => 'integer', 'minimum' => 0, 'description' => 'Parent item in the same menu, or 0 for top level.' ],
			], [ 'menu_item_id' ] )
		) );
	}

	/**
	 * List navigation menus and the registered theme locations.
	 *
	 * @return array<string, mixed>
	 */
	public static function list_menus(): array {
		$assigned   = self::assigned_locations();
		$registered = get_registered_nav_menus();
		$menus      = wp_get_nav_menus( [ 'number' => self::MENU_LIMIT + 1 ] );
		$menus      = is_array( $menus ) ? array_values( array_filter( $menus, static fn( $m ) => $m instanceof WP_Term ) ) : [];
		$locs       = [];
		foreach ( is_array( $registered ) ? $registered : [] as $location => $description ) {
			$locs[] = [ 'location' => (string) $location, 'description' => is_string( $description ) ? $description : '', 'menu_id' => $assigned[ (string) $location ] ?? null ];
		}
		return Webmastery_MCP_Response::ok( [
			'items'                   => array_map( static fn( $m ) => self::menu_record( $m, $assigned ), array_slice( $menus, 0, self::MENU_LIMIT ) ),
			'truncated'               => count( $menus ) > self::MENU_LIMIT,
			'registered_locations'    => $locs,
			'classic_menus_supported' => (bool) current_theme_supports( 'menus' ),
			'block_theme'             => (bool) wp_is_block_theme(),
		] );
	}

	/**
	 * Get one navigation menu with a page of its items.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function get_menu( $input = [] ): array {
		$input    = is_array( $input ) ? $input : [];
		$per_page = Webmastery_MCP_Input::per_page( $input, 100, 200 );
		$page     = Webmastery_MCP_Input::page( $input );
		$menu_id  = $input['menu_id'] ?? 0;
		$menu     = is_int( $menu_id ) && $menu_id >= 1 ? get_term( $menu_id, 'nav_menu' ) : null;
		if ( ! $menu instanceof WP_Term || 'nav_menu' !== $menu->taxonomy ) {
			return Webmastery_MCP_Response::legacy_error( 'not_found', 'Navigation menu not found.' );
		}
		$items = wp_get_nav_menu_items( $menu, [ 'update_menu_item_cache' => true ] );
		$items = is_array( $items ) ? array_values( array_filter( $items, 'is_object' ) ) : [];
		return Webmastery_MCP_Response::ok( self::menu_record( $menu, self::assigned_locations() ) + [
			'items'     => array_map( [ self::class, 'item_record' ], array_slice( $items, ( $page - 1 ) * $per_page, $per_page ) ),
			'page'      => $page,
			'per_page'  => $per_page,
			'next_page' => count( $items ) > $page * $per_page ? $page + 1 : null,
		] );
	}

	/**
	 * Update fields of one navigation menu item.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function update_menu_item( $input = [] ): array {
		$err     = static fn( string $code, string $msg ): array => Webmastery_MCP_Response::legacy_error( $code, $msg );
		$input   = is_array( $input ) ? $input : [];
		$item_id = (int) ( $input['menu_item_id'] ?? 0 );
		$changes = array_values( array_intersect( self::UPDATABLE, array_keys( $input ) ) );
		if ( [] === $changes ) {
			return $err( 'invalid_input', 'Provide at least one field to update: ' . implode( ', ', self::UPDATABLE ) . '.' );
		}
		$post = $item_id > 0 ? get_post( $item_id ) : null;
		if ( ! $post instanceof WP_Post || 'nav_menu_item' !== $post->post_type ) {
			return $err( 'not_found', 'Menu item not found.' );
		}
		$menu_id = self::item_menu_id( $item_id );
		if ( null === $menu_id ) {
			return $err( 'precondition_failed', 'Menu item does not belong to exactly one navigation menu.' );
		}
		if ( ! current_user_can( 'edit_post', $item_id ) ) {
			return $err( 'forbidden', 'You cannot edit this menu item.' );
		}
		if ( ! in_array( $post->post_status, [ 'publish', 'draft' ], true ) ) {
			return $err( 'precondition_failed', 'Only published or draft menu items can be updated.' );
		}
		if ( (int) $post->menu_order < 1 && ! in_array( 'position', $changes, true ) ) {
			return $err( 'precondition_failed', 'This menu item has no stored position; include position to update it.' );
		}

		$args      = self::stored_args( $post );
		$is_custom = 'custom' === $args['menu-item-type'];
		$text_map  = [ 'title' => [ 'menu-item-title', self::TITLE_LIMIT, false ], 'attr_title' => [ 'menu-item-attr-title', self::TITLE_LIMIT, false ], 'description' => [ 'menu-item-description', self::DESCRIPTION_LIMIT, true ] ];

		foreach ( $changes as $field ) {
			$value = $input[ $field ];
			if ( isset( $text_map[ $field ] ) ) {
				[ $arg_key, $limit, $multiline ] = $text_map[ $field ];
				$text                            = is_string( $value ) && mb_strlen( $value ) <= $limit ? ( $multiline ? trim( wp_strip_all_tags( $value ) ) : sanitize_text_field( $value ) ) : null;
				if ( null === $text ) {
					return $err( 'invalid_input', "{$field} must be plain text of at most {$limit} characters." );
				}
				if ( 'title' === $field && '' === $text && $is_custom ) {
					return $err( 'invalid_input', 'title must not be empty for a custom link item.' );
				}
				$args[ $arg_key ] = $text;
			} elseif ( 'url' === $field ) {
				if ( ! $is_custom ) {
					return $err( 'invalid_input', "url can only be changed on custom link items; this item links to a {$args['menu-item-type']} object. Change the linked page, post or term instead." );
				}
				$url = is_string( $value ) ? self::safe_url( $value ) : null;
				if ( null === $url ) {
					return $err( 'invalid_url', 'url must be an http, https, mailto or tel URL, or a relative reference starting with a single "/", "?" or "#", without whitespace, control characters or backslashes.' );
				}
				$args['menu-item-url'] = $url;
			} elseif ( 'target' === $field ) {
				if ( ! in_array( $value, [ '', '_blank' ], true ) ) {
					return $err( 'invalid_input', 'target must be "" or "_blank".' );
				}
				$args['menu-item-target'] = $value;
			} elseif ( 'classes' === $field ) {
				$classes = self::classes( $value );
				if ( null === $classes ) {
					return $err( 'invalid_input', 'classes must be an array of at most ' . self::MAX_CLASSES . ' strings of at most ' . self::CLASS_LIMIT . ' characters.' );
				}
				$args['menu-item-classes'] = implode( ' ', $classes );
			} elseif ( 'position' === $field ) {
				if ( ! is_int( $value ) || $value < 1 ) {
					return $err( 'invalid_input', 'position must be an integer of at least 1.' );
				}
				$args['menu-item-position'] = $value;
			} elseif ( 'parent_item_id' === $field ) {
				$parent_error = self::parent_error( $value, $item_id, $menu_id );
				if ( null !== $parent_error ) {
					return $err( 'invalid_parent', $parent_error );
				}
				$args['menu-item-parent-id'] = $value;
			}
		}

		$before = self::item_record( wp_setup_nav_menu_item( $post ) );
		$result = wp_update_nav_menu_item( $menu_id, $item_id, wp_slash( $args ) );
		if ( is_wp_error( $result ) ) {
			return Webmastery_MCP_Response::from_wp_error( $result );
		}
		if ( (int) $result !== $item_id ) {
			return $err( 'update_failed', 'Failed to update menu item.' );
		}
		$updated = get_post( $item_id );
		if ( ! $updated instanceof WP_Post ) {
			return $err( 'not_found', 'Menu item not found after update.' );
		}
		$previous = [];
		foreach ( $changes as $field ) {
			$previous[ $field ] = $before[ $field ];
		}
		return Webmastery_MCP_Response::ok( self::item_record( wp_setup_nav_menu_item( $updated ) ) + [ 'menu_id' => $menu_id, 'previous' => Webmastery_MCP_Untrusted::mark( $previous, self::ITEM_TEXT ) ] );
	}

	/**
	 * Registered theme locations mapped to an assigned menu ID.
	 *
	 * @return array<string, int>
	 */
	private static function assigned_locations(): array {
		$registered = get_registered_nav_menus();
		$locations  = get_nav_menu_locations();
		$assigned   = [];
		if ( is_array( $registered ) && is_array( $locations ) ) {
			foreach ( $locations as $location => $menu_id ) {
				if ( array_key_exists( $location, $registered ) && is_numeric( $menu_id ) && (int) $menu_id > 0 ) {
					$assigned[ (string) $location ] = (int) $menu_id;
				}
			}
		}
		return $assigned;
	}

	/**
	 * Public menu record with the registered locations it is assigned to.
	 *
	 * @param WP_Term            $menu     Menu term.
	 * @param array<string, int> $assigned Location to menu ID map.
	 * @return array<string, mixed>
	 */
	private static function menu_record( WP_Term $menu, array $assigned ): array {
		$locations = array_keys( array_filter( $assigned, static fn( $menu_id ) => (int) $menu->term_id === $menu_id ) );
		sort( $locations, SORT_STRING );
		return Webmastery_MCP_Untrusted::mark( [
			'id'         => (int) $menu->term_id,
			'name'       => (string) $menu->name,
			'slug'       => (string) $menu->slug,
			'item_count' => (int) $menu->count,
			'locations'  => array_map( 'strval', $locations ),
		], [ 'name', 'slug' ] );
	}

	/**
	 * Normalize a list of stored CSS classes into non-empty strings.
	 *
	 * @param mixed $raw Raw stored classes.
	 * @return list<string>
	 */
	private static function normalize_stored_classes( $raw ): array {
		$list = is_array( $raw ) ? $raw : ( is_string( $raw ) ? explode( ' ', $raw ) : [] );
		return array_values( array_filter( array_map( 'strval', array_filter( $list, 'is_scalar' ) ), static fn( $v ) => '' !== $v ) );
	}

	/**
	 * Public item record. Items linking to a post the caller cannot read never expose its title or URL.
	 *
	 * @param object $item Item decorated by wp_setup_nav_menu_item().
	 * @return array<string, mixed>
	 */
	private static function item_record( $item ): array {
		$id         = (int) ( $item->db_id ?? $item->ID ?? 0 );
		$type       = (string) ( $item->type ?? '' );
		$object_id  = (int) ( $item->object_id ?? 0 );
		$restricted = 'post_type' === $type && ! current_user_can( 'read_post', $object_id );
		$position   = get_post_field( 'menu_order', $id );
		return Webmastery_MCP_Untrusted::mark( [
			'id'             => $id,
			'title'          => $restricted ? null : (string) ( $item->title ?? '' ),
			'url'            => $restricted ? null : ( is_string( $item->url ?? null ) ? $item->url : '' ),
			'type'           => $type,
			'object'         => (string) ( $item->object ?? '' ),
			'object_id'      => $object_id,
			'parent_item_id' => (int) ( $item->menu_item_parent ?? 0 ),
			'position'       => is_numeric( $position ) ? (int) $position : 0,
			'target'         => (string) ( $item->target ?? '' ),
			'attr_title'     => (string) ( $item->attr_title ?? '' ),
			'classes'        => self::normalize_stored_classes( (array) ( $item->classes ?? [] ) ),
			'description'    => (string) ( $item->description ?? '' ),
			'xfn'            => (string) ( $item->xfn ?? '' ),
			'status'         => (string) ( $item->post_status ?? '' ),
			'restricted'     => $restricted,
		], self::ITEM_TEXT );
	}

	private static function item_menu_id( int $item_id ): ?int {
		$terms   = wp_get_object_terms( $item_id, 'nav_menu', [ 'fields' => 'ids' ] );
		$menu_id = is_array( $terms ) && 1 === count( $terms ) ? (int) reset( $terms ) : 0;
		return $menu_id > 0 ? $menu_id : null;
	}

	/**
	 * Every stored value of an item, in the shape wp_update_nav_menu_item() expects (unslashed).
	 *
	 * @param WP_Post $post Menu item post.
	 * @return array<string, mixed>
	 */
	private static function stored_args( WP_Post $post ): array {
		$id   = (int) $post->ID;
		$meta = static fn( string $key ) => get_post_meta( $id, '_menu_item_' . $key, true );
		return [
			'menu-item-db-id'         => $id,
			'menu-item-object-id'     => (int) $meta( 'object_id' ),
			'menu-item-object'        => (string) $meta( 'object' ),
			'menu-item-parent-id'     => (int) $meta( 'menu_item_parent' ),
			'menu-item-position'      => (int) $post->menu_order,
			'menu-item-type'          => (string) $meta( 'type' ),
			'menu-item-title'         => (string) $post->post_title,
			'menu-item-url'           => (string) $meta( 'url' ),
			'menu-item-description'   => (string) $post->post_content,
			'menu-item-attr-title'    => (string) $post->post_excerpt,
			'menu-item-target'        => (string) $meta( 'target' ),
			'menu-item-classes'       => implode( ' ', self::normalize_stored_classes( $meta( 'classes' ) ) ),
			'menu-item-xfn'           => (string) $meta( 'xfn' ),
			'menu-item-status'        => (string) $post->post_status,
			'menu-item-post-date'     => (string) $post->post_date,
			'menu-item-post-date-gmt' => (string) $post->post_date_gmt,
		];
	}

	/**
	 * Sanitized class tokens, or null when the value is not acceptable.
	 *
	 * @param mixed $value Raw value.
	 * @return array<int, string>|null
	 */
	private static function classes( $value ): ?array {
		if ( ! is_array( $value ) || count( $value ) > self::MAX_CLASSES || array_values( $value ) !== $value ) {
			return null;
		}
		$classes = [];
		foreach ( $value as $class ) {
			if ( ! is_string( $class ) || mb_strlen( $class ) > self::CLASS_LIMIT ) {
				return null;
			}
			$class = sanitize_html_class( $class );
			if ( '' !== $class ) {
				$classes[] = $class;
			}
		}
		return array_values( array_unique( $classes ) );
	}

	private static function safe_url( string $url ): ?string {
		if ( ! self::url_shape_ok( $url ) ) {
			return null;
		}
		$clean = esc_url_raw( $url, self::URL_PROTOCOLS );
		return is_string( $clean ) && self::url_shape_ok( $clean ) ? $clean : null;
	}

	private static function url_shape_ok( string $url ): bool {
		if ( '' === $url || strlen( $url ) > self::URL_LIMIT || 1 === preg_match( '/[\x00-\x20\x7F\\\\]/', $url ) ) {
			return false;
		}
		if ( 1 === preg_match( '/^([A-Za-z][A-Za-z0-9+.\-]*):(.*)$/s', $url, $matches ) ) {
			$scheme = strtolower( $matches[1] );
			if ( ! in_array( $scheme, self::URL_PROTOCOLS, true ) || '' === $matches[2] ) {
				return false;
			}
			if ( in_array( $scheme, [ 'http', 'https' ], true ) ) {
				if ( ! str_starts_with( $matches[2], '//' ) ) {
					return false;
				}
				$authority = (string) preg_replace( '/[\/?#].*$/s', '', substr( $matches[2], 2 ) );
				$host      = (string) preg_replace( '/:\d*$/', '', $authority );
				return '' !== $host && ! str_contains( $authority, '@' );
			}
			return true;
		}
		return in_array( $url[0], [ '/', '?', '#' ], true ) && ! str_starts_with( $url, '//' );
	}

	/**
	 * Why a new parent is not acceptable, or null.
	 *
	 * @param mixed $parent_id Requested parent item ID.
	 * @param int   $item_id   Item being updated.
	 * @param int   $menu_id   The item's menu.
	 */
	private static function parent_error( $parent_id, int $item_id, int $menu_id ): ?string {
		if ( ! is_int( $parent_id ) || $parent_id < 0 ) {
			return 'parent_item_id must be an integer of at least 0.';
		}
		if ( 0 === $parent_id ) {
			return null;
		}
		if ( $parent_id === $item_id ) {
			return 'A menu item cannot be its own parent.';
		}
		$parent = get_post( $parent_id );
		if ( ! $parent instanceof WP_Post || 'nav_menu_item' !== $parent->post_type || self::item_menu_id( $parent_id ) !== $menu_id ) {
			return 'parent_item_id must be another item of the same navigation menu.';
		}
		$current = $parent_id;
		for ( $step = 0; $step < self::ANCESTOR_LIMIT; ++$step ) {
			$current = (int) get_post_meta( $current, '_menu_item_menu_item_parent', true );
			if ( 0 === $current ) {
				return null;
			}
			if ( $current === $item_id ) {
				return 'parent_item_id would create a cycle: the requested parent is a descendant of this item.';
			}
		}
		return 'parent_item_id is nested too deeply (or its ancestors already form a cycle).';
	}
}
