<?php

defined( 'ABSPATH' ) || exit;

final class Webmastery_MCP_Post_Meta {
	// A null write type is inspectable only, never a compatibility write grant.
	private const YOAST = [
		'title'                    => [ '_yoast_wpseo_title', 'string' ],
		'meta_description'         => [ '_yoast_wpseo_metadesc', 'string' ],
		'focus_keyphrase'          => [ '_yoast_wpseo_focuskw', 'string' ],
		'canonical_url'            => [ '_yoast_wpseo_canonical', 'url' ],
		'breadcrumb_title'         => [ '_yoast_wpseo_bctitle', 'string' ],
		'schema_page_type'         => [ '_yoast_wpseo_schema_page_type', 'string' ],
		'schema_article_type'      => [ '_yoast_wpseo_schema_article_type', 'string' ],
		'opengraph_title'          => [ '_yoast_wpseo_opengraph-title', 'string' ],
		'opengraph_description'    => [ '_yoast_wpseo_opengraph-description', 'string' ],
		'opengraph_image'          => [ '_yoast_wpseo_opengraph-image', 'url' ],
		'twitter_title'            => [ '_yoast_wpseo_twitter-title', 'string' ],
		'twitter_description'      => [ '_yoast_wpseo_twitter-description', 'string' ],
		'twitter_image'            => [ '_yoast_wpseo_twitter-image', 'url' ],
		'seo_score'                => [ '_yoast_wpseo_linkdex', null ],
		'readability_score'        => [ '_yoast_wpseo_content_score', null ],
		'inclusive_language_score' => [ '_yoast_wpseo_inclusive_language_score', 'integer_string' ],
		'primary_category'         => [ '_yoast_wpseo_primary_category', 'integer_string' ],
		'cornerstone'              => [ '_yoast_wpseo_is_cornerstone', 'boolean_string' ],
		'robots_noindex'           => [ '_yoast_wpseo_meta-robots-noindex', 'boolean_string' ],
		'robots_nofollow'          => [ '_yoast_wpseo_meta-robots-nofollow', 'boolean_string' ],
		'robots_advanced'          => [ '_yoast_wpseo_meta-robots-adv', 'string' ],
	];

	private const SEOPRESS = [
		'title'                  => [ '_seopress_titles_title', 'string' ],
		'meta_description'       => [ '_seopress_titles_desc', 'string' ],
		'focus_keywords'         => [ '_seopress_analysis_target_kw', 'string' ],
		'canonical_url'          => [ '_seopress_robots_canonical', 'url' ],
		'opengraph_title'        => [ '_seopress_social_fb_title', 'string' ],
		'opengraph_description'  => [ '_seopress_social_fb_desc', 'string' ],
		'opengraph_image'        => [ '_seopress_social_fb_img', 'url' ],
		'twitter_title'          => [ '_seopress_social_twitter_title', 'string' ],
		'twitter_description'    => [ '_seopress_social_twitter_desc', 'string' ],
		'twitter_image'          => [ '_seopress_social_twitter_img', 'url' ],
		'primary_category'       => [ '_seopress_robots_primary_cat', 'integer_string' ],
		'robots_noindex'         => [ '_seopress_robots_index', 'seopress_boolean_string' ],
		'robots_nofollow'        => [ '_seopress_robots_follow', 'seopress_boolean_string' ],
		'robots_noimageindex'    => [ '_seopress_robots_imageindex', 'seopress_boolean_string' ],
		'robots_noarchive'       => [ '_seopress_robots_archive', 'seopress_boolean_string' ],
		'robots_nosnippet'       => [ '_seopress_robots_snippet', 'seopress_boolean_string' ],
		'breadcrumb_title'       => [ '_seopress_robots_breadcrumbs', 'string' ],
		'news_sitemap_disabled'  => [ '_seopress_news_disabled', null ],
		'video_sitemap_disabled' => [ '_seopress_video_disabled', null ],
	];

	// Inspect-only: never writable and never a generic get-post-meta grant.
	private const RANKMATH = [
		'title'                 => 'rank_math_title',
		'meta_description'      => 'rank_math_description',
		'focus_keywords'        => 'rank_math_focus_keyword',
		'canonical_url'         => 'rank_math_canonical_url',
		'robots'                => 'rank_math_robots',
		'seo_score'             => 'rank_math_seo_score',
		'pillar_content'        => 'rank_math_pillar_content',
		'primary_category'      => 'rank_math_primary_category',
		'breadcrumb_title'      => 'rank_math_breadcrumb_title',
		'opengraph_title'       => 'rank_math_facebook_title',
		'opengraph_description' => 'rank_math_facebook_description',
		'opengraph_image'       => 'rank_math_facebook_image',
		'twitter_title'         => 'rank_math_twitter_title',
		'twitter_description'   => 'rank_math_twitter_description',
		'twitter_image'         => 'rank_math_twitter_image',
	];

	private const POST_META_KEY_MAX_LENGTH  = 255;
	private const POST_META_VALUE_MAX_BYTES = 100000;
	private const POST_META_VALUE_MAX_DEPTH = 10;

	/**
	 * Rank Math post meta keys by field name (inspect-only).
	 *
	 * @return array<string, string>
	 */
	public static function rankmath_keys(): array {
		return self::RANKMATH;
	}

	/**
	 * Yoast SEO post meta keys by field name.
	 *
	 * @return array<string, string>
	 */
	public static function yoast_keys(): array {
		return array_map( static fn( $definition ) => $definition[0], self::YOAST );
	}

	/**
	 * SEOPress post meta keys by field name.
	 *
	 * @return array<string, string>
	 */
	public static function seopress_keys(): array {
		return array_map( static fn( $definition ) => $definition[0], self::SEOPRESS );
	}

	/**
	 * Protected SEO meta keys that may be written, mapped to their value type.
	 *
	 * @return array<string, string>
	 */
	public static function writable_keys(): array {
		// Only the immutable provider definitions are shared. Always recheck user and key permissions.
		static $keys = null;
		if ( null === $keys ) {
			$keys = [];
			foreach ( [ self::YOAST, self::SEOPRESS ] as $definitions ) {
				foreach ( $definitions as [ $key, $type ] ) {
					if ( null !== $type ) {
						$keys[ $key ] = $type;
					}
				}
			}
		}
		return $keys;
	}

	public static function register(): void {
		self::register_get_post_meta();
		self::register_update_post_meta();
		self::register_delete_post_meta();
	}

	private static function register_get_post_meta(): void {
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Ability schema and response field names, not query arguments.
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/get-post-meta', \Webmastery_MCP_Tool::def(
			'Get Post Meta',
			'Get custom field values the caller can edit for this post. Listings omit unauthorized keys; explicit requests fail. Protected keys also require the plugin allowlist.',
			static function ( $input ) {
				$post_id = absint( $input['post_id'] ?? 0 );
				$error   = self::authorize_post( $post_id, 'read' );
				if ( null !== $error ) {
					return $error;
				}
				$meta = [];
				if ( isset( $input['meta_key'] ) && '' !== (string) $input['meta_key'] ) {
					$key = self::authorize_key( $post_id, $input['meta_key'], 'edit_post_meta', 'read' );
					if ( is_array( $key ) ) {
						return $key;
					}
					$meta[ $key ] = get_post_meta( $post_id, $key, false );
				} else {
					foreach ( get_post_meta( $post_id ) as $key => $values ) {
						$key = (string) $key;
						if ( self::can_access_post_meta_key( $key ) && self::can_edit_post_meta_key( $post_id, $key ) ) {
							$meta[ $key ] = (array) $values;
						}
					}
				}
				return Webmastery_MCP_Response::ok( Webmastery_MCP_Untrusted::mark( [ 'post_id' => $post_id, 'meta' => $meta ], [ 'meta' ] ) );
			},
			Webmastery_MCP_Post_Access::post_meta_permission(),
			\Webmastery_MCP_Tool::READ,
			\Webmastery_MCP_Tool::input( [
				'post_id'  => [ 'type' => 'integer', 'description' => 'Post ID whose meta should be read.' ],
				'meta_key' => [ 'type' => 'string', 'description' => 'Optional specific meta key to read.' ],
			], [ 'post_id' ] )
		) );
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
	}

	private static function register_update_post_meta(): void {
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Ability schema and response field names, not query arguments.
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/update-post-meta', \Webmastery_MCP_Tool::def(
			'Update Post Meta',
			'Update one allowed post meta key with a scalar or structured JSON-compatible value.',
			static function ( $input ) {
				$post_id = absint( $input['post_id'] ?? 0 );
				$error   = self::authorize_post( $post_id, 'update' );
				if ( null !== $error ) {
					return $error;
				}
				$key = self::authorize_key( $post_id, $input['meta_key'] ?? '', 'edit_post_meta', 'update' );
				if ( is_array( $key ) ) {
					return $key;
				}
				$value = self::prepare_post_meta_update_value( $key, $input['meta_value'] ?? null );
				if ( is_wp_error( $value ) ) {
					return Webmastery_MCP_Response::from_wp_error( $value );
				}
				$previous_value = get_post_meta( $post_id, $key, true );
				$updated        = Webmastery_MCP_Post_Writes::meta( $post_id, $key, $value );
				$current_value  = get_post_meta( $post_id, $key, true );
				return Webmastery_MCP_Response::ok( Webmastery_MCP_Untrusted::mark( [
					'post_id'        => $post_id,
					'meta_key'       => $key,
					'updated'        => (bool) $updated,
					'previous_value' => $previous_value,
					'current_value'  => $current_value,
				], [ 'meta_key', 'previous_value', 'current_value' ] ) );
			},
			Webmastery_MCP_Post_Access::post_meta_permission(),
			\Webmastery_MCP_Tool::IDEMPOTENT_WRITE,
			\Webmastery_MCP_Tool::input( [
				'post_id'    => [ 'type' => 'integer', 'description' => 'Post ID whose meta should be updated.' ],
				'meta_key'   => [ 'type' => 'string', 'description' => 'Meta key to update.' ],
				'meta_value' => [ 'type' => [ 'string', 'number', 'integer', 'boolean', 'object', 'array' ], 'description' => 'Scalar value or JSON object/array to store.' ],
			], [ 'post_id', 'meta_key', 'meta_value' ] )
		) );
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
	}

	private static function register_delete_post_meta(): void {
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Ability schema and response field names, not query arguments.
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/delete-post-meta', \Webmastery_MCP_Tool::def(
			'Delete Post Meta',
			'Delete one allowed post meta key from a post.',
			static function ( $input ) {
				$post_id = absint( $input['post_id'] ?? 0 );
				$error   = self::authorize_post( $post_id, 'delete' );
				if ( null !== $error ) {
					return $error;
				}
				$key = self::authorize_key( $post_id, $input['meta_key'] ?? '', 'delete_post_meta', 'delete' );
				if ( is_array( $key ) ) {
					return $key;
				}
				$before_count = count( get_post_meta( $post_id, $key, false ) );
				$deleted      = delete_post_meta( $post_id, $key );
				return Webmastery_MCP_Response::ok( Webmastery_MCP_Untrusted::mark( [
					'post_id'       => $post_id,
					'meta_key'      => $key,
					'deleted_count' => $deleted ? $before_count : 0,
				], [ 'meta_key' ] ) );
			},
			Webmastery_MCP_Post_Access::post_meta_permission(),
			\Webmastery_MCP_Tool::IDEMPOTENT_DESTRUCTIVE,
			\Webmastery_MCP_Tool::input( [
				'post_id'  => [ 'type' => 'integer', 'description' => 'Post ID whose meta should be deleted.' ],
				'meta_key' => [ 'type' => 'string', 'description' => 'Meta key to delete.' ],
			], [ 'post_id', 'meta_key' ] )
		) );
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	}

	/**
	 * Verify the post exists and the caller holds edit_post on it.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $verb    Action verb for error message.
	 * @return array<string, mixed>|null Failure envelope, or null when authorized.
	 */
	private static function authorize_post( int $post_id, string $verb ): ?array {
		if ( ! get_post( $post_id ) ) {
			return Webmastery_MCP_Response::legacy_error( 'not_found', 'Post not found.' );
		}
		return current_user_can( 'edit_post', $post_id )
			? null
			: Webmastery_MCP_Response::legacy_error( 'forbidden', "You do not have permission to {$verb} meta for this post." );
	}

	/**
	 * Validate a meta key, check protected-key allowlist, and check key-level capability.
	 *
	 * @param int    $post_id Post ID.
	 * @param mixed  $raw_key Requested meta key.
	 * @param string $cap     Meta capability to check.
	 * @param string $verb    Action verb for error message.
	 * @return string|array<string, mixed> Validated key, or failure envelope.
	 */
	private static function authorize_key( int $post_id, $raw_key, string $cap, string $verb ): string|array {
		$key = self::validate_post_meta_key( $raw_key );
		if ( is_wp_error( $key ) ) {
			return Webmastery_MCP_Response::from_wp_error( $key );
		}
		if ( ! self::can_access_post_meta_key( $key ) ) {
			return Webmastery_MCP_Response::legacy_error( 'protected_meta_key', 'Protected meta keys are denied unless explicitly allowlisted.' );
		}
		if ( ! self::can_edit_post_meta_key( $post_id, $key, $cap ) ) {
			return Webmastery_MCP_Response::legacy_error( 'forbidden', "You do not have permission to {$verb} this meta key." );
		}
		return $key;
	}

	/**
	 * Validate a requested post meta key.
	 *
	 * @param mixed $key Requested meta key.
	 * @return string|WP_Error
	 */
	private static function validate_post_meta_key( $key ): string|\WP_Error {
		$key = (string) $key;
		if ( '' === $key ) {
			return Webmastery_MCP_Response::local_error( 'invalid_meta_key', 'meta_key is required.' );
		}
		if ( strlen( $key ) > self::POST_META_KEY_MAX_LENGTH ) {
			return Webmastery_MCP_Response::local_error( 'invalid_meta_key', 'meta_key must be 255 bytes or fewer.' );
		}
		if ( ! preg_match( '/^[A-Za-z0-9_\-:.]+$/', $key ) ) {
			return Webmastery_MCP_Response::local_error( 'invalid_meta_key', 'meta_key may only contain letters, numbers, underscores, hyphens, colons, and periods.' );
		}
		return $key;
	}

	private static function can_access_post_meta_key( string $key ): bool {
		return ! is_protected_meta( $key, 'post' ) || isset( self::writable_keys()[ $key ] );
	}

	/**
	 * Reject post writes that mix metadata with other fields.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array{success: false, error: array{code: string, reason: string, message: string, details: stdClass}}|null
	 */
	public static function reject_combined_metadata( array $input ): ?array {
		$fields = array_values( array_filter(
			array_keys( $input ),
			static fn( $field ) => in_array( $field, [ 'meta', 'meta_input' ], true )
				|| 1 === preg_match( '/^(?:yoast_|seopress_|_yoast_wpseo_|_seopress_)/', (string) $field )
		) );
		if ( [] === $fields ) {
			return null;
		}
		return Webmastery_MCP_Response::error(
			'invalid_input',
			'Metadata requires separate calls. Create a draft without metadata, use update-post-meta for each key, verify the results, then publish. These steps are not atomic.',
			[ 'fields' => $fields ],
			'metadata_requires_separate_call'
		);
	}

	public static function can_read_post_meta_key( int $post_id, string $key ): bool {
		return self::can_edit_post_meta_key( $post_id, $key, 'edit_post_meta', in_array( $key, self::RANKMATH, true ) );
	}

	private static function can_edit_post_meta_key( int $post_id, string $key, string $cap = 'edit_post_meta', bool $inspect_only = false ): bool {
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return false;
		}
		$type         = get_post_type( $post_id );
		$compat_grant = ( $inspect_only || isset( self::writable_keys()[ $key ] ) )
			&& ! isset( get_registered_meta_keys( 'post' )[ $key ] )
			&& ! isset( get_registered_meta_keys( 'post', $type )[ $key ] )
			&& ! has_filter( "auth_post_meta_{$key}" )
			&& ! has_filter( "auth_post_meta_{$key}_for_{$type}" )
			&& ! has_filter( "auth_post_{$type}_meta_{$key}" );
		if ( ! $compat_grant ) {
			return current_user_can( $cap, $post_id, $key );
		}

		// Supply only the unregistered SEO default; core's effective capability filters still decide.
		$hook    = "auth_post_meta_{$key}_for_{$type}";
		$user_id = get_current_user_id();
		$allow   = static fn( $allowed, $meta_key, $object_id, $checked_user_id, $checked_cap ) => $key === $meta_key && $post_id === $object_id && $user_id === $checked_user_id && $cap === $checked_cap ? true : $allowed;
		add_filter( $hook, $allow, 10, 5 );
		try {
			return current_user_can( $cap, $post_id, $key );
		} finally {
			remove_filter( $hook, $allow, 10 );
		}
	}

	/**
	 * Sanitize a post meta value, recursing into arrays and objects.
	 *
	 * @param array<mixed>|bool|float|int|object|string|null $value Raw meta value.
	 * @param int                                            $depth Current nesting depth.
	 * @return array<int|string, mixed>|bool|float|int|string|WP_Error
	 */
	private static function normalize_post_meta_value( $value, int $depth = 0 ) {
		if ( $depth > self::POST_META_VALUE_MAX_DEPTH ) {
			return Webmastery_MCP_Response::local_error( 'invalid_meta_value', 'meta_value nesting is too deep.' );
		}
		if ( is_string( $value ) ) {
			return sanitize_textarea_field( $value );
		}
		if ( is_int( $value ) || is_float( $value ) || is_bool( $value ) ) {
			return $value;
		}
		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}
		if ( is_array( $value ) ) {
			$normalized = [];
			foreach ( $value as $item_key => $item_value ) {
				$normalized_item = null === $item_value ? null : self::normalize_post_meta_value( $item_value, $depth + 1 );
				if ( is_wp_error( $normalized_item ) ) {
					return $normalized_item;
				}
				$normalized[ is_int( $item_key ) ? $item_key : sanitize_key( (string) $item_key ) ] = $normalized_item;
			}
			return $normalized;
		}
		return Webmastery_MCP_Response::local_error( 'invalid_meta_value', 'meta_value must be a scalar, object, or array.' );
	}

	/**
	 * Normalize a post meta value and enforce the encoded size limit.
	 *
	 * @param array<mixed>|bool|float|int|object|string|null $value Raw meta value.
	 * @return array<int|string, mixed>|bool|float|int|string|WP_Error
	 */
	private static function validate_post_meta_value( $value ) {
		$normalized = self::normalize_post_meta_value( $value );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		$encoded = wp_json_encode( $normalized );
		if ( false === $encoded ) {
			return Webmastery_MCP_Response::local_error( 'invalid_meta_value', 'meta_value could not be encoded safely.' );
		}
		return strlen( $encoded ) > self::POST_META_VALUE_MAX_BYTES
			? Webmastery_MCP_Response::local_error( 'invalid_meta_value', 'meta_value must encode to 100000 bytes or fewer.' )
			: $normalized;
	}

	/**
	 * Prepare the value to store for a meta key.
	 *
	 * @param string                                         $key   Validated meta key.
	 * @param array<mixed>|bool|float|int|object|string|null $value Raw meta value.
	 * @return array<int|string, mixed>|bool|float|int|string|WP_Error
	 */
	private static function prepare_post_meta_update_value( string $key, $value ) {
		$protected_keys = self::writable_keys();
		if ( isset( $protected_keys[ $key ] ) ) {
			$normalized = self::normalize_meta_value( $value, $protected_keys[ $key ] );
			return null === $normalized
				? Webmastery_MCP_Response::local_error( 'invalid_meta_value', 'meta_value is not valid for this protected meta key.' )
				: $normalized;
		}
		return self::validate_post_meta_value( $value );
	}

	/**
	 * Normalize a value for a protected SEO meta key of a given type.
	 *
	 * @param array<mixed>|bool|float|int|object|string|null $value Raw meta value.
	 * @param string                                         $type  Value type.
	 * @return string|null
	 */
	private static function normalize_meta_value( $value, string $type = 'string' ): ?string {
		if ( null === $value ) {
			return '';
		}
		if ( is_bool( $value ) ) {
			$value = $value ? '1' : '0';
		}
		if ( is_array( $value ) || is_object( $value ) ) {
			return null;
		}
		return match ( $type ) {
			'boolean_string'          => rest_sanitize_boolean( $value ) ? '1' : '0',
			'seopress_boolean_string' => rest_sanitize_boolean( $value ) ? 'yes' : '',
			'integer_string'          => (string) absint( $value ),
			'url'                     => ( '' === (string) $value || '' !== esc_url_raw( (string) $value ) ) ? esc_url_raw( (string) $value ) : null,
			default                   => sanitize_text_field( (string) $value ),
		};
	}
}
