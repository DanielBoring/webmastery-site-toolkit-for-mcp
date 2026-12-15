<?php

defined( 'ABSPATH' ) || exit;

/**
 * SEO analysis and SEO plugin metadata abilities.
 *
 * @phpstan-type ErrorDetail array{code: string, reason: string, message: string, details: object}
 * @phpstan-type MetadataRead array{values: array<string, mixed>, unavailable_fields: array<string, ErrorDetail>}
 */
class Webmastery_MCP_SEO {

	private const AIOSEO_TEXT_FIELDS = [
		'title'                      => 'title',
		'meta_description'           => 'description',
		'canonical_url'              => 'canonical_url',
		'opengraph_title'            => 'og_title',
		'opengraph_description'      => 'og_description',
		'opengraph_image_custom_url' => 'og_image_custom_url',
		'twitter_title'              => 'twitter_title',
		'twitter_description'        => 'twitter_description',
		'twitter_image_custom_url'   => 'twitter_image_custom_url',
	];

	private const AIOSEO_ROBOTS = [ 'robots_default', 'robots_noindex', 'robots_nofollow', 'robots_noarchive', 'robots_noimageindex', 'robots_nosnippet' ];

	private const PROVIDER_CHECKS = [
		'yoast'    => [ [ 'WPSEO_VERSION', 'WPSEO_FILE' ], [ 'WPSEO_Options' ], [ 'wpseo_init' ], [] ],
		'seopress' => [ [ 'SEOPRESS_VERSION', 'SEOPRESS_PRO_VERSION' ], [ 'SEOPress' ], [ 'seopress_activation' ], [ 'wp-seopress/seopress.php' ] ],
		'rankmath' => [ [ 'RANK_MATH_VERSION' ], [ 'RankMath' ], [ 'rank_math' ], [ 'seo-by-rank-math/rank-math.php' ] ],
		'aioseo'   => [ [ 'AIOSEO_VERSION' ], [], [ 'aioseo' ], [ 'all-in-one-seo-pack/all_in_one_seo_pack.php', 'all-in-one-seo-pack-pro/all_in_one_seo_pack.php' ] ],
	];

	public static function register(): void {
		$post_id_input = \Webmastery_MCP_Tool::id_input( 'post_id', 'Post or page ID to inspect.' );

		wp_register_ability( 'webmastery-site-toolkit-for-mcp/seo-analyze-post', \Webmastery_MCP_Tool::def(
			'SEO: Analyze Post',
			'Analyze a post or page for SEO best practices and return findings.',
			[ self::class, 'execute_analyze_post' ],
			[ self::class, 'permission_analyze_post' ],
			\Webmastery_MCP_Tool::READ,
			\Webmastery_MCP_Tool::id_input( 'post_id', 'Post or page ID to analyze' )
		) );

		wp_register_ability( 'webmastery-site-toolkit-for-mcp/seo-site-overview', \Webmastery_MCP_Tool::def(
			'SEO: Site Overview',
			'Inspect sitemap and robots.txt, plus authorized metadata observations from at most 100 published posts/pages in ID order. Missing-field counts describe only that sample, not the whole site.',
			[ self::class, 'execute_site_overview' ],
			[ self::class, 'permission_site_overview' ],
			\Webmastery_MCP_Tool::VOLATILE_READ
		) );

		wp_register_ability( 'webmastery-site-toolkit-for-mcp/get-yoast-metadata', \Webmastery_MCP_Tool::def(
			'SEO: Yoast Metadata',
			'Inspect Yoast SEO metadata for a post or page, omitting fields without effective key permission. Opaque generated head output and URL-only inspection are unsupported.',
			[ self::class, 'execute_yoast_metadata' ],
			[ self::class, 'permission_yoast_metadata' ],
			\Webmastery_MCP_Tool::READ,
			[
				'type'       => 'object',
				'properties' => [
					'post_id' => [ 'type' => 'integer', 'description' => 'Optional post or page ID to inspect.' ],
					'url'     => [ 'type' => 'string', 'description' => 'Legacy URL target; URL-only requests return unsupported. Use post_id for authorized metadata inspection.' ],
				],
			]
		) );

		foreach ( [
			[ 'get-seopress-metadata', 'SEOPress', 'Inspect SEOPress metadata for a post or page, omitting fields without effective key permission and reporting unavailable_fields.', 'seopress' ],
			[ 'get-rankmath-metadata', 'Rank Math', 'Inspect Rank Math metadata for a post or page, omitting fields without effective key permission and reporting unavailable_fields.', 'rankmath' ],
			[ 'get-aioseo-metadata', 'All in One SEO', 'Inspect All in One SEO metadata for a post or page from its own per-post record. Requires edit_post on the post; allowlisted fields only.', 'aioseo' ],
		] as [ $slug, $label, $desc, $provider ] ) {
			wp_register_ability( "webmastery-site-toolkit-for-mcp/{$slug}", \Webmastery_MCP_Tool::def(
				"SEO: {$label} Metadata",
				$desc,
				[ self::class, "execute_{$provider}_metadata" ],
				[ self::class, "permission_{$provider}_metadata" ],
				\Webmastery_MCP_Tool::READ,
				$post_id_input
			) );
		}

		$score_schema = \Webmastery_MCP_Tool::optional_input( \Webmastery_MCP_Tool::pagination( 10 ) + [
			'post_type'      => [ 'type' => 'string', 'enum' => [ 'post', 'page' ], 'description' => 'Optional post type filter.' ],
			'status'         => [ 'type' => 'string', 'enum' => [ 'publish', 'draft', 'pending', 'private', 'future', 'any' ], 'default' => 'publish', 'description' => 'Post status filter; defaults to published content. Use any for all otherwise eligible statuses.' ],
			'modified_after' => [ 'type' => 'string', 'description' => 'Optional GMT modified-after filter, parseable by strtotime().' ],
		] );
		foreach ( [
			[ 'get-seo-scores', 'SEO Scores', '_yoast_wpseo_linkdex', 'Yoast SEO analysis scores.' ],
			[ 'get-readability-scores', 'Readability Scores', '_yoast_wpseo_content_score', 'Yoast readability analysis scores.' ],
		] as [ $slug, $label, $meta_key, $desc ] ) {
			wp_register_ability( "webmastery-site-toolkit-for-mcp/{$slug}", \Webmastery_MCP_Tool::def(
				"SEO: {$label}",
				$desc . ' For site-wide published-content audits, follow these paged results. Defaults to status publish; explicitly use any to include unpublished content. Only authorized score keys in this bounded candidate window are returned. Follow next_page even for empty items; no exact totals.',
				static fn( $input ) => self::execute_score_list( $input, $meta_key ),
				[ self::class, 'permission_score_list' ],
				\Webmastery_MCP_Tool::READ,
				$score_schema
			) );
		}
	}

	/**
	 * Permission callback for seo-analyze-post.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return true|\WP_Error
	 */
	public static function permission_analyze_post( $input = [] ) {
		return self::post_permission( absint( $input['post_id'] ?? 0 ), 'Post not found.', 'Requires edit_post capability for this post.' );
	}

	/**
	 * Run on-page SEO checks for a post or page.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function execute_analyze_post( $input = [] ) {
		$permission = self::permission_analyze_post( $input );
		if ( is_wp_error( $permission ) ) {
			return Webmastery_MCP_Response::from_wp_error( $permission );
		}
		$id   = absint( $input['post_id'] );
		$post = get_post( $id );
		if ( ! $post ) {
			return Webmastery_MCP_Response::legacy_error( 'not_found', 'Post not found.' );
		}

		$issues = [];
		$good   = [];
		$issue  = static function ( string $check, string $message, string $severity = 'warn' ) use ( &$issues ): void {
			$issues[] = [ 'check' => $check, 'severity' => $severity, 'message' => $message ];
		};
		$pass   = static function ( string $check, string $message ) use ( &$good ): void {
			$good[] = [ 'check' => $check, 'message' => $message ];
		};

		$title      = $post->post_title;
		$content    = $post->post_content;
		$word_count = str_word_count( wp_strip_all_tags( $content ) );
		$title_len  = mb_strlen( $title );
		$data       = [ 'title' => $title, 'url' => get_permalink( $id ), 'word_count' => $word_count, 'title_length' => $title_len ];

		if ( $title_len < 30 ) {
			$issue( 'title_length', "Title is too short ({$title_len} chars). Aim for 50–60 characters." );
		} elseif ( $title_len > 60 ) {
			$issue( 'title_length', "Title is too long ({$title_len} chars). Search engines truncate after ~60 characters." );
		} else {
			$pass( 'title_length', "Title length is good ({$title_len} chars)." );
		}

		$word_count < 300
			? $issue( 'word_count', "Content is thin ({$word_count} words). Aim for 300+ words." )
			: $pass( 'word_count', "Content length is good ({$word_count} words)." );

		$unavailable_fields = [];
		$unavailable_checks = [];

		[ $meta_desc, $desc_known ] = self::read_provider_pair( $id, [ 'yoast_meta_description' => '_yoast_wpseo_metadesc', 'seopress_meta_description' => '_seopress_titles_desc' ], 'seo_provider_meta_source', 'meta_description', $data, $unavailable_fields, $unavailable_checks );
		$data['seo_plugins']        = [ 'yoast_active' => self::is_provider_active( 'yoast' ), 'seopress_active' => self::is_provider_active( 'seopress' ) ];
		if ( $desc_known ) {
			if ( empty( $meta_desc ) ) {
				$issue( 'meta_description', 'No Yoast SEO or SEOPress meta description set.' );
			} else {
				$desc_len = mb_strlen( $meta_desc );
				( $desc_len < 120 || $desc_len > 160 )
					? $issue( 'meta_description', "Meta description is {$desc_len} chars. Ideal range is 120–160.", 'info' )
					: $pass( 'meta_description', "Meta description length is good ({$desc_len} chars)." );
			}
		}

		[ $focus_kw, $kw_known ] = self::read_provider_pair( $id, [ 'yoast_focus_keyword' => '_yoast_wpseo_focuskw', 'seopress_focus_keywords' => '_seopress_analysis_target_kw' ], 'seo_provider_focus_source', 'focus_keyword', $data, $unavailable_fields, $unavailable_checks );
		if ( $kw_known ) {
			if ( empty( $focus_kw ) ) {
				$issue( 'focus_keyword', 'No Yoast SEO focus keyphrase or SEOPress target keyword set.' );
			} elseif ( false !== stripos( $title, $focus_kw ) ) {
				$pass( 'keyword_in_title', 'Focus keyword found in title.' );
			} else {
				$issue( 'keyword_in_title', 'Focus keyword not found in title.' );
			}
		}

		$images_without_alt         = self::count_images_without_alt( $content );
		$data['images_without_alt'] = $images_without_alt;
		if ( $images_without_alt > 0 ) {
			$issue( 'image_alt', "{$images_without_alt} image(s) missing alt text." );
		} elseif ( preg_match_all( '/<img\s/i', $content ) ) {
			$pass( 'image_alt', 'All images have alt text.' );
		}

		[ $internal_links, $external_links ] = self::count_links( $content, home_url() );
		$data['internal_links']              = $internal_links;
		$data['external_links']              = $external_links;
		0 === $internal_links
			? $issue( 'internal_links', 'No internal links found. Internal links help with crawlability.', 'info' )
			: $pass( 'internal_links', "{$internal_links} internal link(s) found." );

		$slug         = $post->post_name;
		$slug_len     = mb_strlen( $slug );
		$data['slug'] = $slug;
		$slug_len > 75
			? $issue( 'slug_length', "Slug is long ({$slug_len} chars). Shorter slugs are generally better.", 'info' )
			: $pass( 'slug_length', "Slug length is fine ({$slug_len} chars)." );

		$analysis = [
			'post_id' => $id,
			'metrics' => Webmastery_MCP_Untrusted::mark( $data, [ 'title', 'url', 'slug', 'yoast_meta_description', 'seopress_meta_description', 'yoast_focus_keyword', 'seopress_focus_keywords' ] ),
			'issues'  => $issues,
			'good'    => $good,
			'score'   => count( $good ) . '/' . ( count( $good ) + count( $issues ) ) . ' checks passed',
		];
		if ( [] !== $unavailable_fields ) {
			$analysis['unavailable_fields'] = $unavailable_fields;
			$analysis['unevaluable_checks'] = $unavailable_checks;
		}
		return Webmastery_MCP_Response::ok( $analysis );
	}

	/**
	 * Read a Yoast/SEOPress pair of meta fields, merge values, and record availability.
	 *
	 * @param int                        $post_id            Post ID.
	 * @param array<string, string>      $keys               Two-entry map: Yoast field => key, SEOPress field => key.
	 * @param string                     $source_key         Metric key for the winning provider name.
	 * @param string                     $check_name         Check name added to unavailable_checks when unknown.
	 * @param array<string, mixed>       $data               Metrics accumulator.
	 * @param array<string, ErrorDetail> $unavailable_fields Unavailable fields accumulator.
	 * @param array<int, string>         $unavailable_checks Unevaluable checks accumulator.
	 * @return array{0: string, 1: bool}
	 */
	private static function read_provider_pair( int $post_id, array $keys, string $source_key, string $check_name, array &$data, array &$unavailable_fields, array &$unavailable_checks ): array {
		$read                             = self::read_metadata_fields( $post_id, $keys );
		$data                             = array_merge( $data, $read['values'] );
		$unavailable_fields               = array_merge( $unavailable_fields, $read['unavailable_fields'] );
		[ $yoast_field, $seopress_field ] = array_keys( $keys );
		$yoast                            = (string) ( $read['values'][ $yoast_field ] ?? '' );
		$seopress                         = (string) ( $read['values'][ $seopress_field ] ?? '' );
		$value                            = '' !== $yoast ? $yoast : $seopress;
		$known                            = '' !== $value || [] === $read['unavailable_fields'];
		if ( $known ) {
			$data[ $source_key ] = '' !== $yoast ? 'yoast' : ( '' !== $seopress ? 'seopress' : null );
		} else {
			$unavailable_checks[] = $check_name;
		}
		return [ $value, $known ];
	}

	/**
	 * Read post meta fields the current user may read, listing the rest as unavailable.
	 *
	 * @param int                   $post_id Post ID.
	 * @param array<string, string> $keys    Meta keys by response field name.
	 * @return MetadataRead
	 */
	private static function read_metadata_fields( int $post_id, array $keys ): array {
		$result = [ 'values' => [], 'unavailable_fields' => [] ];
		foreach ( $keys as $field => $key ) {
			if ( ! Webmastery_MCP_Posts::can_read_post_meta_key( $post_id, $key ) ) {
				$result['unavailable_fields'][ $field ] = Webmastery_MCP_Response::error( 'forbidden', 'This metadata field is unavailable under the effective key-level permission.', [], 'metadata_not_readable' )['error'];
				continue;
			}
			$result['values'][ $field ] = get_post_meta( $post_id, $key, true );
		}
		return $result;
	}

	private static function count_images_without_alt( string $content ): int {
		preg_match_all( '/<img\s[^>]*>/i', $content, $matches );
		$count = 0;
		foreach ( $matches[0] as $img ) {
			if ( ! preg_match( '/\balt\s*=\s*"[^"]+"/i', $img ) && ! preg_match( "/\\balt\\s*=\\s*'[^']+'/i", $img ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Count internal and external links in one pass.
	 *
	 * @param string $content Post content.
	 * @param string $home    Site home URL.
	 * @return array{int, int}
	 */
	private static function count_links( string $content, string $home ): array {
		$home_host = Webmastery_MCP_Links::normalize_host( (string) wp_parse_url( $home, PHP_URL_HOST ) );
		$internal  = 0;
		$external  = 0;
		foreach ( Webmastery_MCP_Links::anchors( $content ) as $anchor ) {
			$link = Webmastery_MCP_Links::classify( $anchor['href'], $home_host );
			if ( null !== $link ) {
				$link['internal'] ? ++$internal : ++$external;
			}
		}
		return [ $internal, $external ];
	}

	/**
	 * Permission callback for get-yoast-metadata.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return true|\WP_Error
	 */
	public static function permission_yoast_metadata( $input = [] ) {
		$id = absint( $input['post_id'] ?? 0 );
		if ( $id ) {
			return self::metadata_permission( $id );
		}
		if ( ! empty( $input['url'] ) ) {
			return current_user_can( 'manage_options' )
				? true
				: Webmastery_MCP_Response::local_error( 'forbidden', 'URL-level Yoast metadata inspection requires manage_options capability.' );
		}
		return Webmastery_MCP_Response::local_error( 'missing_target', 'Provide post_id or url.' );
	}

	/**
	 * Yoast post meta keys by response field name.
	 *
	 * @return array<string, string>
	 */
	private static function yoast_post_meta_keys(): array {
		return Webmastery_MCP_Post_Meta::yoast_keys();
	}

	/**
	 * SEOPress post meta keys by response field name.
	 *
	 * @return array<string, string>
	 */
	private static function seopress_post_meta_keys(): array {
		return Webmastery_MCP_Post_Meta::seopress_keys();
	}

	/**
	 * Permission callback for get-seopress-metadata.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return true|\WP_Error
	 */
	public static function permission_seopress_metadata( $input = [] ) {
		return self::metadata_permission( absint( $input['post_id'] ?? 0 ) );
	}

	/**
	 * Permission callback for get-rankmath-metadata.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return true|\WP_Error
	 */
	public static function permission_rankmath_metadata( $input = [] ) {
		return self::metadata_permission( absint( $input['post_id'] ?? 0 ) );
	}

	/**
	 * Permission callback for get-aioseo-metadata.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return true|\WP_Error
	 */
	public static function permission_aioseo_metadata( $input = [] ) {
		return self::metadata_permission( absint( $input['post_id'] ?? 0 ) );
	}

	private static function metadata_permission( int $id ): bool|\WP_Error {
		return self::post_permission( $id, 'Post or page not found.', 'Requires edit_post capability for this post or page.' );
	}

	private static function post_permission( int $id, string $not_found, string $forbidden ): bool|\WP_Error {
		$post = get_post( $id );
		if ( ! $post || ! in_array( $post->post_type, [ 'post', 'page' ], true ) ) {
			return Webmastery_MCP_Response::local_error( 'not_found', $not_found );
		}
		return current_user_can( 'edit_post', $id )
			? true
			: Webmastery_MCP_Response::local_error( 'forbidden', $forbidden );
	}

	/**
	 * Inspect Yoast SEO metadata for a post or page.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function execute_yoast_metadata( $input = [] ) {
		$permission = self::permission_yoast_metadata( $input );
		if ( is_wp_error( $permission ) ) {
			return Webmastery_MCP_Response::from_wp_error( $permission );
		}
		$id = absint( $input['post_id'] ?? 0 );
		if ( ! $id ) {
			return Webmastery_MCP_Response::error( 'unsupported', 'URL-only generated head inspection cannot enforce per-key authorization. Use post_id to inspect authorized metadata fields.', [], 'generated_head_key_authorization_unavailable' );
		}
		return self::execute_provider_metadata( $id, 'yoast', 'Yoast SEO is not active, so Yoast metadata and head output are not available.', static fn() => self::raw_metadata_fields( $id, 'yoast', self::yoast_post_meta_keys() ) + [
			'generated_head' => [
				'available' => false,
				'error'     => Webmastery_MCP_Response::error( 'unsupported', 'Opaque generated head output cannot enforce per-key authorization.', [], 'key_authorization_unavailable' )['error'],
			],
		], [ 'title', 'url', 'metadata', 'raw_meta' ] );
	}

	/**
	 * Inspect SEOPress metadata for a post or page.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function execute_seopress_metadata( $input = [] ) {
		return self::authorized_provider_metadata(
			$input,
			'seopress',
			'SEOPress is not active, so SEOPress metadata is not available.',
			static fn( int $id ) => self::raw_metadata_fields( $id, 'seopress', self::seopress_post_meta_keys() ),
			[ 'title', 'url', 'metadata', 'raw_meta' ]
		);
	}

	/**
	 * Inspect Rank Math metadata for a post or page.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function execute_rankmath_metadata( $input = [] ) {
		return self::authorized_provider_metadata( $input, 'rankmath', 'Rank Math is not active, so Rank Math metadata is not available.', static function ( int $id ) {
			$keys = Webmastery_MCP_Post_Meta::rankmath_keys();
			$read = self::read_metadata_fields( $id, $keys );
			$meta = [];
			foreach ( array_keys( $keys ) as $field ) {
				if ( array_key_exists( $field, $read['values'] ) ) {
					$meta[ $field ] = self::normalize_rankmath_meta_value( $field, $read['values'][ $field ] );
				}
			}
			// Robots flags are derived from the one robots key, so they share its availability.
			if ( array_key_exists( 'robots', $meta ) ) {
				foreach ( [ 'noindex', 'nofollow', 'noarchive', 'noimageindex', 'nosnippet' ] as $directive ) {
					$meta[ 'robots_' . $directive ] = null === $meta['robots'] ? null : in_array( $directive, $meta['robots'], true );
				}
			}
			return [ 'metadata' => $meta, 'unavailable_fields' => $read['unavailable_fields'] ];
		} );
	}

	/**
	 * Inspect All in One SEO metadata for a post or page.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function execute_aioseo_metadata( $input = [] ) {
		return self::authorized_provider_metadata( $input, 'aioseo', 'All in One SEO is not active, so All in One SEO metadata is not available.', static function ( int $id ) {
			$row = self::read_aioseo_row( $id );
			if ( null === $row ) {
				return Webmastery_MCP_Response::legacy_error( 'upstream_failed', 'All in One SEO post data could not be read.' );
			}
			$unavailable = [];
			if ( [] !== $row ) {
				foreach ( self::aioseo_field_columns() as $field => $columns ) {
					if ( [] === array_intersect_key( $row, array_flip( $columns ) ) ) {
						$unavailable[ $field ] = Webmastery_MCP_Response::error( 'unsupported', 'The installed All in One SEO version does not store this field.' )['error'];
					}
				}
			}
			return [ 'record_found' => [] !== $row, 'metadata' => self::normalize_aioseo_row( $row ), 'unavailable_fields' => $unavailable ];
		} );
	}

	/**
	 * Authorize post_id metadata inspection and dispatch to execute_provider_metadata().
	 *
	 * @param array<string, mixed> $input         Ability input.
	 * @param string               $provider      Provider slug.
	 * @param string               $inactive_note Note when inactive.
	 * @param callable             $build         Builder accepting int $id.
	 * @param array<int, string>   $untrusted     Untrusted field names.
	 * @return array<string, mixed>
	 */
	private static function authorized_provider_metadata( array $input, string $provider, string $inactive_note, callable $build, array $untrusted = [ 'title', 'url', 'metadata' ] ): array {
		$id         = absint( $input['post_id'] ?? 0 );
		$permission = self::metadata_permission( $id );
		if ( is_wp_error( $permission ) ) {
			return Webmastery_MCP_Response::from_wp_error( $permission );
		}
		return self::execute_provider_metadata( $id, $provider, $inactive_note, static fn() => $build( $id ), $untrusted );
	}

	/**
	 * Build a provider metadata response after permission checks have succeeded.
	 *
	 * @param int                $id            Post ID.
	 * @param string             $provider      Provider slug.
	 * @param string             $inactive_note Note returned when the provider is inactive.
	 * @param callable           $build         Returns provider-specific fields or a failure envelope.
	 * @param array<int, string> $untrusted     Untrusted field names.
	 * @return array<string, mixed>
	 */
	private static function execute_provider_metadata( int $id, string $provider, string $inactive_note, callable $build, array $untrusted = [ 'title', 'url', 'metadata' ] ): array {
		if ( ! self::is_provider_active( $provider ) ) {
			return Webmastery_MCP_Response::ok( [ $provider . '_active' => false, 'note' => $inactive_note ] );
		}
		$post = get_post( $id );
		if ( ! $post || ! in_array( $post->post_type, [ 'post', 'page' ], true ) ) {
			return Webmastery_MCP_Response::legacy_error( 'not_found', 'Post or page not found.' );
		}
		$extra = $build();
		if ( Webmastery_MCP_Response::is_error( $extra ) ) {
			return $extra;
		}
		return Webmastery_MCP_Response::ok( Webmastery_MCP_Untrusted::mark( [
			$provider . '_active' => true,
			'post_id'             => $id,
			'post_type'           => $post->post_type,
			'title'               => $post->post_title,
			'url'                 => get_permalink( $id ),
		] + $extra, $untrusted ) );
	}

	/**
	 * Yoast and SEOPress expose raw values alongside normalized, authorized fields.
	 *
	 * @param int                   $id       Post ID.
	 * @param string                $provider Provider slug.
	 * @param array<string, string> $keys     Meta keys by field.
	 * @return array<string, mixed>
	 */
	private static function raw_metadata_fields( int $id, string $provider, array $keys ): array {
		$read     = self::read_metadata_fields( $id, $keys );
		$meta     = [];
		$raw_meta = [];
		$ints     = 'yoast' === $provider ? [ 'seo_score', 'readability_score', 'inclusive_language_score', 'primary_category' ] : [ 'primary_category' ];
		$bools    = 'yoast' === $provider ? [ 'cornerstone', 'robots_noindex', 'robots_nofollow' ] : [ 'robots_noindex', 'robots_nofollow', 'robots_noimageindex', 'robots_noarchive', 'robots_nosnippet', 'news_sitemap_disabled', 'video_sitemap_disabled' ];
		foreach ( $read['values'] as $field => $value ) {
			$meta[ $field ]     = '' === $value ? null : ( in_array( $field, $ints, true ) ? (int) $value : ( in_array( $field, $bools, true ) ? rest_sanitize_boolean( $value ) : $value ) );
			$raw_meta[ $field ] = [ 'key' => $keys[ $field ], 'value' => $value ];
		}
		return [ 'metadata' => $meta, 'raw_meta' => $raw_meta, 'unavailable_fields' => $read['unavailable_fields'] ];
	}

	/**
	 * Cast a raw Rank Math meta value to its response type.
	 *
	 * @param string $field Response field name.
	 * @param mixed  $value Raw post meta value.
	 * @return list<string>|int|bool|string|null
	 */
	private static function normalize_rankmath_meta_value( string $field, $value ) {
		if ( 'robots' === $field ) {
			return is_array( $value ) && [] !== $value
				? array_values( array_intersect( [ 'index', 'noindex', 'nofollow', 'noarchive', 'noimageindex', 'nosnippet' ], array_filter( $value, 'is_string' ) ) )
				: null;
		}
		if ( ! is_scalar( $value ) || '' === $value ) {
			return null;
		}
		if ( in_array( $field, [ 'seo_score', 'primary_category' ], true ) ) {
			return is_numeric( $value ) ? (int) $value : null;
		}
		return 'pillar_content' === $field ? 'on' === $value : mb_substr( (string) $value, 0, 1000 );
	}

	/**
	 * Map AIOSEO response fields to the database columns they derive from.
	 *
	 * @return array<string, array<int, string>>
	 */
	private static function aioseo_field_columns(): array {
		$map = array_map( static fn( $column ) => [ $column ], self::AIOSEO_TEXT_FIELDS ) + [
			'focus_keyword'    => [ 'focus_keyword', 'keyphrases' ],
			'seo_score'        => [ 'seo_score' ],
			'pillar_content'   => [ 'pillar_content' ],
			'primary_category' => [ 'primary_term' ],
		];
		foreach ( self::AIOSEO_ROBOTS as $column ) {
			$map[ $column ] = [ $column ];
		}
		return $map;
	}

	/**
	 * Read one AIOSEO row and keep only allowlisted columns (never writes).
	 *
	 * @param int $post_id Post or page ID.
	 * @return array<string, mixed>|null
	 */
	private static function read_aioseo_row( int $post_id ): ?array {
		global $wpdb;

		$table      = $wpdb->prefix . 'aioseo_posts';
		$last_error = $wpdb->last_error;
		$suppress   = $wpdb->suppress_errors( true );
		try {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Single-row read of All in One SEO's own per-post table, filtered to an explicit column allowlist below; the table name is the site prefix plus a fixed suffix.
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE post_id = %d LIMIT 1", $post_id ), 'ARRAY_A' );
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$failed = '' !== $wpdb->last_error;
		} finally {
			$wpdb->suppress_errors( $suppress );
			$wpdb->last_error = $last_error;
		}
		if ( $failed ) {
			return null;
		}
		return is_array( $row )
			? array_intersect_key( $row, array_fill_keys( array_merge( ...array_values( self::aioseo_field_columns() ) ), true ) )
			: [];
	}

	/**
	 * Map an allowlisted AIOSEO row to response fields.
	 *
	 * @param array<string, mixed> $row Allowlisted columns from read_aioseo_row().
	 * @return array<string, string|int|bool|null>
	 */
	private static function normalize_aioseo_row( array $row ): array {
		$meta = [];
		foreach ( self::AIOSEO_TEXT_FIELDS as $field => $column ) {
			$value          = $row[ $column ] ?? null;
			$meta[ $field ] = is_scalar( $value ) && '' !== $value ? mb_substr( (string) $value, 0, 1000 ) : null;
		}

		$focus = $row['focus_keyword'] ?? null;
		if ( ! is_scalar( $focus ) || '' === trim( (string) $focus ) ) {
			$legacy = is_string( $row['keyphrases'] ?? null ) ? json_decode( $row['keyphrases'], true ) : null;
			$focus  = is_array( $legacy ) && is_array( $legacy['focus'] ?? null ) ? ( $legacy['focus']['keyphrase'] ?? null ) : null;
		}
		$meta['focus_keyword']  = is_scalar( $focus ) && '' !== trim( (string) $focus ) ? mb_substr( (string) $focus, 0, 1000 ) : null;
		$meta['seo_score']      = isset( $row['seo_score'] ) && is_numeric( $row['seo_score'] ) ? (int) $row['seo_score'] : null;
		$meta['pillar_content'] = isset( $row['pillar_content'] ) && is_numeric( $row['pillar_content'] ) ? (bool) (int) $row['pillar_content'] : null;

		$primary                  = isset( $row['primary_term'] ) && is_string( $row['primary_term'] ) ? json_decode( $row['primary_term'], true ) : null;
		$meta['primary_category'] = is_array( $primary ) && isset( $primary['category'] ) && is_numeric( $primary['category'] ) ? (int) $primary['category'] : null;

		foreach ( self::AIOSEO_ROBOTS as $column ) {
			$meta[ $column ] = isset( $row[ $column ] ) && is_numeric( $row[ $column ] ) ? (bool) (int) $row[ $column ] : null;
		}
		return $meta;
	}

	private static function is_provider_active( string $provider ): bool {
		[ $constants, $classes, $functions, $plugins ] = self::PROVIDER_CHECKS[ $provider ];
		return [] !== array_filter( $constants, static fn( string $c ) => defined( $c ) )
			|| [] !== array_filter( $classes, static fn( string $c ) => self::class_loaded( $c, 'rankmath' !== $provider ) )
			|| [] !== array_filter( $functions, static fn( string $f ) => function_exists( $f ) )
			|| ( [] !== $plugins && [] !== array_intersect( $plugins, (array) get_option( 'active_plugins', [] ) ) );
	}

	private static function class_loaded( string $name, bool $autoload ): bool {
		return class_exists( $name, $autoload );
	}

	/**
	 * Permission callback for score listing abilities.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return true|\WP_Error
	 */
	public static function permission_score_list( $input = [] ) {
		return 'page' === ( $input['post_type'] ?? null ) && ! current_user_can( 'edit_pages' )
			? Webmastery_MCP_Response::local_error( 'forbidden', 'Requires edit_pages capability.' )
			: Webmastery_MCP_Permissions::check( 'edit_posts' );
	}

	/**
	 * List post scores stored under a Yoast meta key, one page at a time.
	 *
	 * @param array<string, mixed> $input    Ability input.
	 * @param string               $meta_key Post meta key holding the score.
	 * @return array<string, mixed>
	 */
	public static function execute_score_list( $input, string $meta_key ) {
		$permission = self::permission_score_list( $input );
		if ( is_wp_error( $permission ) ) {
			return Webmastery_MCP_Response::from_wp_error( $permission );
		}
		[ 'per_page' => $per_page, 'page' => $page ] = Webmastery_MCP_Input::pagination( $input, 10 );
		if ( ! self::is_provider_active( 'yoast' ) ) {
			return Webmastery_MCP_Response::ok( [
				'items'        => [],
				'page'         => $page,
				'per_page'     => $per_page,
				'next_page'    => null,
				'yoast_active' => false,
				'note'         => 'Yoast SEO is not active, so no Yoast scores are available.',
			] );
		}

		$post_type = $input['post_type'] ?? [ 'post', 'page' ];
		if ( is_string( $post_type ) && ! in_array( $post_type, [ 'post', 'page' ], true ) ) {
			return Webmastery_MCP_Response::legacy_error( 'invalid_content_type', 'post_type must be post or page.' );
		}
		$status = $input['status'] ?? 'publish';
		if ( ! in_array( $status, [ 'publish', 'draft', 'pending', 'private', 'future', 'any' ], true ) ) {
			return Webmastery_MCP_Response::legacy_error( 'invalid_status', 'status is invalid.' );
		}

		$args = Webmastery_MCP_Post_Access::restrict_author( [
			'post_type'   => is_array( $post_type ) && ! current_user_can( 'edit_pages' ) ? 'post' : $post_type,
			'post_status' => $status,
			'orderby'     => 'modified',
			'order'       => 'DESC',
		], 'page' === $post_type ? 'edit_others_pages' : 'edit_others_posts' );

		if ( ! empty( $input['modified_after'] ) ) {
			$modified_after = strtotime( sanitize_text_field( $input['modified_after'] ) );
			if ( false === $modified_after ) {
				return Webmastery_MCP_Response::legacy_error( 'invalid_input', 'modified_after must be a parseable date/time.' );
			}
			$args['date_query'] = [ [ 'column' => 'post_modified_gmt', 'after' => gmdate( 'Y-m-d H:i:s', $modified_after ), 'inclusive' => false ] ];
		}

		$data = Webmastery_MCP_Post_Access::query_readable( $args, $page, $per_page, static fn( $id ) => Webmastery_MCP_Post_Meta::can_read_post_meta_key( $id, $meta_key ), static function ( $post ) use ( $meta_key ) {
			if ( ! $post ) {
				return null;
			}
			$raw_score = get_post_meta( $post->ID, $meta_key, true );
			return Webmastery_MCP_Untrusted::mark( [
				'post_id'      => (int) $post->ID,
				'title'        => $post->post_title,
				'url'          => get_permalink( $post->ID ),
				'post_type'    => $post->post_type,
				'modified_gmt' => $post->post_modified_gmt,
				'score'        => '' === $raw_score ? null : (int) $raw_score,
			], [ 'title', 'url', 'score' ] );
		} );
		if ( is_wp_error( $data ) ) {
			return Webmastery_MCP_Response::from_wp_error( $data );
		}
		return Webmastery_MCP_Response::ok( $data + [ 'yoast_active' => true, 'seopress_active' => self::is_provider_active( 'seopress' ) ] );
	}

	public static function permission_site_overview(): bool|\WP_Error {
		return Webmastery_MCP_Permissions::check( 'manage_options' );
	}

	/**
	 * Inspect the sitemap, robots.txt and a sample of post metadata.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function execute_site_overview( $input = [] ) {
		$permission = self::permission_site_overview();
		if ( is_wp_error( $permission ) ) {
			return Webmastery_MCP_Response::from_wp_error( $permission );
		}
		$head_ok     = static function ( string $url ): bool {
			$response = wp_remote_head( $url, [ 'timeout' => 5 ] );
			return ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response );
		};
		$sitemap_url = home_url( '/sitemap_index.xml' );
		$sitemap     = [ 'url' => $sitemap_url, 'accessible' => $head_ok( $sitemap_url ) ];
		if ( $sitemap['accessible'] ) {
			preg_match_all( '/<loc>(.*?)<\/loc>/i', wp_remote_retrieve_body( wp_remote_get( $sitemap_url, [ 'timeout' => 5 ] ) ), $sitemap_matches );
			$sitemap['entries']     = array_values( array_map( 'esc_url_raw', $sitemap_matches[1] ?? [] ) );
			$sitemap['entry_count'] = count( $sitemap['entries'] );
		}
		$robots_url = home_url( '/robots.txt' );
		$data       = [
			'sitemap'           => Webmastery_MCP_Untrusted::mark( $sitemap, [ 'url', 'entries' ] ),
			'robots_txt'        => Webmastery_MCP_Untrusted::mark( [ 'url' => $robots_url, 'accessible' => $head_ok( $robots_url ) ], [ 'url' ] ),
			'providers'         => [ 'yoast_active' => self::is_provider_active( 'yoast' ), 'seopress_active' => self::is_provider_active( 'seopress' ) ],
			'observation_scope' => [ 'mode' => 'sample', 'post_limit' => 100, 'ordering' => 'ID ASC', 'counts_are_sitewide' => false ],
		];

		$candidates   = new WP_Query( [ 'post_type' => [ 'post', 'page' ], 'post_status' => 'publish', 'posts_per_page' => 100, 'orderby' => 'ID', 'order' => 'ASC', 'fields' => 'ids', 'no_found_rows' => true ] );
		$observations = [ 'posts_missing_focus_keyword' => '_yoast_wpseo_focuskw', 'posts_missing_meta_description' => '_yoast_wpseo_metadesc' ];
		if ( $data['providers']['seopress_active'] ) {
			$observations['seopress_posts_missing_focus_keywords']   = '_seopress_analysis_target_kw';
			$observations['seopress_posts_missing_meta_description'] = '_seopress_titles_desc';
		}
		foreach ( $observations as $field => $key ) {
			$observation = [ 'count' => 0, 'ids' => [], 'observed_count' => 0 ];
			foreach ( $candidates->posts as $post_id ) {
				if ( ! Webmastery_MCP_Posts::can_read_post_meta_key( (int) $post_id, $key ) ) {
					continue;
				}
				++$observation['observed_count'];
				if ( '' === get_post_meta( (int) $post_id, $key, true ) ) {
					++$observation['count'];
					if ( count( $observation['ids'] ) < 20 ) {
						$observation['ids'][] = (int) $post_id;
					}
				}
			}
			$data[ $field ] = $observation;
		}
		$data['total_published'] = [ 'posts' => (int) wp_count_posts( 'post' )->publish, 'pages' => (int) wp_count_posts( 'page' )->publish ];
		return [ 'success' => true, 'data' => $data ];
	}
}
