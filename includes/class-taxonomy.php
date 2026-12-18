<?php

defined( 'ABSPATH' ) || exit;

class Webmastery_MCP_Taxonomy {

	public static function register(): void {
		foreach ( [ [ 'category', 'Categories', 'Category', 'categories', 'category' ], [ 'post_tag', 'Tags', 'Tag', 'tags', 'tag' ] ] as [ $taxonomy, $plural_label, $label, $plural_slug, $slug ] ) {
			self::register_taxonomy( $taxonomy, $plural_label, $label, $plural_slug, $slug );
		}
	}

	/**
	 * Normalize a term for responses.
	 *
	 * @param WP_Term $term Term.
	 * @return array{id: int, name: string, slug: string, description: string, count: int, parent: int}
	 */
	private static function normalize_term( $term ): array {
		return [
			'id'          => $term->term_id,
			'name'        => $term->name,
			'slug'        => $term->slug,
			'description' => $term->description,
			'count'       => $term->count,
			'parent'      => $term->parent,
		];
	}

	private static function check_write_permission( string $taxonomy, string $action, ?int $term_id = null ): bool|\WP_Error {
		$tax = get_taxonomy( $taxonomy );
		if ( ! $tax ) {
			return Webmastery_MCP_Response::local_error( 'invalid_taxonomy', 'Taxonomy is not registered.' );
		}
		$capability = 'delete' === $action ? $tax->cap->delete_terms : $tax->cap->edit_terms;
		if ( ! current_user_can( $capability ) ) {
			return Webmastery_MCP_Response::local_error( 'forbidden', "Requires {$capability} capability." );
		}
		if ( null !== $term_id ) {
			$term = get_term( $term_id, $taxonomy );
			// Leave missing/wrong-taxonomy errors to the existing execute response.
			if ( $term && ! is_wp_error( $term ) && ! current_user_can( "{$action}_term", $term_id ) ) {
				return Webmastery_MCP_Response::local_error( 'forbidden', "Cannot {$action} this term." );
			}
		}
		return true;
	}

	/**
	 * Require confirm:true before a permanent term deletion.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array{success: false, error: array{code: string, reason: string, message: string, details: stdClass}}|null
	 */
	public static function delete_input_error( array $input ): ?array {
		return true !== ( $input['confirm'] ?? null )
			? Webmastery_MCP_Response::legacy_error( 'missing_confirmation', 'Set confirm to true to acknowledge permanent deletion.' )
			: null;
	}

	private static function register_taxonomy( string $taxonomy, string $plural_label, string $label, string $plural_slug, string $slug ): void {
		$is_category = 'category' === $taxonomy;
		$read_perm   = Webmastery_MCP_Permissions::cap( 'read' );
		$term_props  = [
			'name'        => [ 'type' => 'string', 'description' => "{$label} name" ],
			'slug'        => [ 'type' => 'string' ],
			'description' => [ 'type' => 'string' ],
		] + ( $is_category ? [ 'parent' => [ 'type' => 'integer', 'description' => 'Parent category ID (0 for top-level)' ] ] : [] );

		wp_register_ability( "webmastery-site-toolkit-for-mcp/list-{$plural_slug}", \Webmastery_MCP_Tool::def(
			"List {$plural_label}",
			"List WordPress {$plural_label}, one page of up to per_page items at a time. To list all {$plural_label}, request the next page until a page returns fewer than per_page items.",
			static function ( $input ) use ( $taxonomy ) {
				$number = Webmastery_MCP_Input::per_page( $input, 100, 200, null );
				$skip   = Webmastery_MCP_Input::page( $input ) - 1;
				if ( $number > 0 && $skip > intdiv( PHP_INT_MAX, $number ) ) {
					return Webmastery_MCP_Response::ok( [] );
				}
				$args = [
					'taxonomy'   => $taxonomy,
					'number'     => $number,
					'offset'     => max( 0, $skip * $number ),
					'hide_empty' => ! empty( $input['hide_empty'] ),
				];
				if ( ! empty( $input['search'] ) ) {
					$args['search'] = sanitize_text_field( $input['search'] );
				}
				$terms = get_terms( $args );
				return is_wp_error( $terms )
					? Webmastery_MCP_Response::from_wp_error( $terms )
					: Webmastery_MCP_Response::ok( array_values( array_map( [ self::class, 'normalize_term' ], $terms ) ) );
			},
			$read_perm,
			\Webmastery_MCP_Tool::READ,
			\Webmastery_MCP_Tool::optional_input( [ 'search' => [ 'type' => 'string' ] ] + \Webmastery_MCP_Tool::pagination( 100, 200 ) + [ 'hide_empty' => [ 'type' => 'boolean', 'default' => false ] ] )
		) );

		wp_register_ability( "webmastery-site-toolkit-for-mcp/get-{$slug}", \Webmastery_MCP_Tool::def(
			"Get {$label}",
			"Get a single WordPress {$label} by ID.",
			static function ( $input ) use ( $taxonomy, $label, $slug ) {
				$term = get_term( absint( $input[ "{$slug}_id" ] ), $taxonomy );
				return ! $term || is_wp_error( $term )
					? Webmastery_MCP_Response::legacy_error( 'not_found', "{$label} not found." )
					: Webmastery_MCP_Response::ok( self::normalize_term( $term ) );
			},
			$read_perm,
			\Webmastery_MCP_Tool::READ,
			\Webmastery_MCP_Tool::id_input( "{$slug}_id", "{$label} term ID" )
		) );

		wp_register_ability( "webmastery-site-toolkit-for-mcp/create-{$slug}", \Webmastery_MCP_Tool::def(
			"Create {$label}",
			"Create a new WordPress {$label}.",
			static function ( $input ) use ( $taxonomy ) {
				$permission = self::check_write_permission( $taxonomy, 'edit' );
				if ( is_wp_error( $permission ) ) {
					return Webmastery_MCP_Response::from_wp_error( $permission );
				}
				$args = [];
				if ( ! empty( $input['slug'] ) ) {
					$args['slug'] = sanitize_title( $input['slug'] );
				}
				if ( ! empty( $input['description'] ) ) {
					$args['description'] = sanitize_text_field( $input['description'] );
				}
				if ( isset( $input['parent'] ) ) {
					$args['parent'] = absint( $input['parent'] );
				}
				$result = wp_insert_term( sanitize_text_field( $input['name'] ), $taxonomy, $args );
				return is_wp_error( $result )
					? Webmastery_MCP_Response::from_wp_error( $result )
					: Webmastery_MCP_Response::ok( self::normalize_term( get_term( $result['term_id'], $taxonomy ) ) );
			},
			static fn() => self::check_write_permission( $taxonomy, 'edit' ),
			\Webmastery_MCP_Tool::WRITE,
			\Webmastery_MCP_Tool::input( $term_props, [ 'name' ] )
		) );

		wp_register_ability( "webmastery-site-toolkit-for-mcp/update-{$slug}", \Webmastery_MCP_Tool::def(
			"Update {$label}",
			"Update an existing WordPress {$label}.",
			static function ( $input ) use ( $taxonomy, $label, $slug, $is_category ) {
				$id   = absint( $input[ "{$slug}_id" ] );
				$term = get_term( $id, $taxonomy );
				if ( ! $term || is_wp_error( $term ) ) {
					return Webmastery_MCP_Response::legacy_error( 'not_found', "{$label} not found." );
				}
				$permission = self::check_write_permission( $taxonomy, 'edit', $id );
				if ( is_wp_error( $permission ) ) {
					return Webmastery_MCP_Response::from_wp_error( $permission );
				}
				$args = [];
				if ( isset( $input['name'] ) ) {
					$args['name'] = sanitize_text_field( $input['name'] );
				}
				if ( isset( $input['slug'] ) ) {
					$args['slug'] = sanitize_title( $input['slug'] );
				}
				if ( isset( $input['description'] ) ) {
					$args['description'] = sanitize_text_field( $input['description'] );
				}
				if ( $is_category && isset( $input['parent'] ) ) {
					$args['parent'] = absint( $input['parent'] );
				}
				$result = wp_update_term( $id, $taxonomy, $args );
				if ( is_wp_error( $result ) ) {
					return Webmastery_MCP_Response::from_wp_error( $result );
				}
				$updated = get_term( $result['term_id'], $taxonomy );
				return ! $updated || is_wp_error( $updated )
					? Webmastery_MCP_Response::legacy_error( 'not_found', "{$label} not found." )
					: Webmastery_MCP_Response::ok( self::normalize_term( $updated ) );
			},
			static fn( $input ) => self::check_write_permission( $taxonomy, 'edit', absint( $input[ "{$slug}_id" ] ?? 0 ) ),
			\Webmastery_MCP_Tool::WRITE,
			\Webmastery_MCP_Tool::input( [ "{$slug}_id" => [ 'type' => 'integer', 'description' => "{$label} term ID to update" ] ] + $term_props, [ "{$slug}_id" ] )
		) );

		self::register_delete( $taxonomy );
	}

	private static function register_delete( string $taxonomy ): void {
		$is_category = 'category' === $taxonomy;
		$label       = $is_category ? 'Category' : 'Tag';
		$ability     = $is_category ? 'category' : 'tag';

		wp_register_ability( "webmastery-site-toolkit-for-mcp/delete-{$ability}", \Webmastery_MCP_Tool::def(
			"Delete {$label}",
			"Permanently delete a WordPress {$label} by ID with confirm:true.",
			static function ( $input ) use ( $taxonomy, $label, $ability ) {
				$error = self::delete_input_error( $input );
				if ( null !== $error ) {
					return $error;
				}
				$id   = absint( $input[ "{$ability}_id" ] );
				$term = get_term( $id, $taxonomy );
				if ( ! $term || is_wp_error( $term ) ) {
					return Webmastery_MCP_Response::legacy_error( 'not_found', "{$label} not found." );
				}
				$permission = self::check_write_permission( $taxonomy, 'delete', $id );
				if ( is_wp_error( $permission ) ) {
					return Webmastery_MCP_Response::from_wp_error( $permission );
				}
				$result = wp_delete_term( $id, $taxonomy );
				if ( is_wp_error( $result ) ) {
					return Webmastery_MCP_Response::from_wp_error( $result );
				}
				return $result
					? Webmastery_MCP_Response::ok( [ 'id' => $id, 'deleted' => true ] )
					: Webmastery_MCP_Response::legacy_error( 'delete_failed', "{$label} was not deleted." );
			},
			static fn( $input ) => self::check_write_permission( $taxonomy, 'delete', absint( $input[ "{$ability}_id" ] ?? 0 ) ),
			\Webmastery_MCP_Tool::DESTRUCTIVE,
			\Webmastery_MCP_Tool::input( [
				"{$ability}_id" => [ 'type' => 'integer', 'description' => "{$label} term ID to delete" ],
				'confirm'       => \Webmastery_MCP_Tool::confirm(),
			], [ "{$ability}_id", 'confirm' ] )
		) );
	}
}
