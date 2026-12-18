<?php

defined( 'ABSPATH' ) || exit;

final class Webmastery_MCP_Content_Patch {

	public static function register(): void {
		self::register_list_content_blocks();
		self::register_patch_content_block();
		self::register_patch_post_content();
	}

	private static function register_list_content_blocks(): void {
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/list-content-blocks', \Webmastery_MCP_Tool::def(
			'List Content Blocks',
			'List Gutenberg block paths and hashes for a post or page.',
			static function ( $input ) {
				$post = Webmastery_MCP_Post_Access::get_content_target( $input['content_id'], $input['content_type'] );
				if ( is_wp_error( $post ) ) {
					return Webmastery_MCP_Response::from_wp_error( $post );
				}
				$is_classic = ! has_blocks( $post->post_content );
				$data       = [
					'id'           => $post->ID,
					'type'         => $post->post_type,
					'content_hash' => hash( 'sha256', (string) $post->post_content ),
					'blocks'       => self::flatten_blocks( self::filter_empty_freeform_blocks( parse_blocks( $post->post_content ) ) ),
					'is_classic'   => $is_classic,
				] + ( $is_classic ? [ 'hint' => 'This post has no block markup. Use patch-post-content with target_type exact to change part of it.' ] : [] );
				return Webmastery_MCP_Response::ok( $data );
			},
			Webmastery_MCP_Post_Access::content_permission(),
			\Webmastery_MCP_Tool::READ,
			\Webmastery_MCP_Tool::input( [
				'content_id'   => [ 'type' => 'integer', 'description' => 'Post or page ID to inspect' ],
				'content_type' => [ 'type' => 'string', 'enum' => [ 'post', 'page' ], 'description' => 'Content type to inspect.' ],
			], [ 'content_id', 'content_type' ] )
		) );
	}

	private static function register_patch_content_block(): void {
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/patch-content-block', \Webmastery_MCP_Tool::def(
			'Patch Content Block',
			'Replace one exact Gutenberg block in a post or page by path or unique hash.',
			static fn( $input ) => self::execute_patch_content_block( $input ),
			Webmastery_MCP_Post_Access::content_permission(),
			\Webmastery_MCP_Tool::WRITE,
			\Webmastery_MCP_Tool::input( [
				'content_id'            => [ 'type' => 'integer', 'description' => 'Post or page ID to patch' ],
				'content_type'          => [ 'type' => 'string', 'enum' => [ 'post', 'page' ], 'description' => 'Content type to patch.' ],
				'target_type'           => [ 'type' => 'string', 'enum' => [ 'block_path', 'block_hash' ], 'description' => 'Use block_path from list-content-blocks, or a unique block_hash.' ],
				'block_path'            => [ 'type' => 'string', 'description' => 'Dotted block path, such as 0 or 2.1.' ],
				'block_hash'            => [ 'type' => 'string', 'description' => 'Current block hash from list-content-blocks.' ],
				'replacement_content'   => [ 'type' => 'string', 'description' => 'Replacement content that parses to exactly one block.' ],
				'expected_block_hash'   => [ 'type' => 'string', 'description' => 'Optional expected hash for the block at the target path.' ],
				'expected_content_hash' => [ 'type' => 'string', 'description' => 'Optional sha256 hash of the current post_content.' ],
			], [ 'content_id', 'content_type', 'target_type', 'replacement_content' ] )
		) );
	}

	private static function register_patch_post_content(): void {
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/patch-post-content', \Webmastery_MCP_Tool::def(
			'Patch Post Content',
			'Safely update one targeted part of a post, page, or eligible custom post type body without replacing the full content.',
			static fn( $input ) => self::execute_patch_post_content( $input ),
			Webmastery_MCP_Post_Access::patch_post_content_permission(),
			\Webmastery_MCP_Tool::WRITE,
			\Webmastery_MCP_Tool::input( [
				'post_id'               => [ 'type' => 'integer', 'description' => 'Post, page, or custom post type ID to patch.' ],
				'content_type'          => [ 'type' => 'string', 'description' => 'Optional expected content type slug, such as post, page, or an eligible custom post type.' ],
				'target_type'           => [ 'type' => 'string', 'enum' => [ 'heading', 'exact' ], 'description' => 'Use heading for block-aware section replacement, or exact for strict raw-content replacement.' ],
				'heading_text'          => [ 'type' => 'string', 'description' => 'Exact heading text to target when target_type is heading.' ],
				'old_content'           => [ 'type' => 'string', 'description' => 'Exact current content to replace when target_type is exact.' ],
				'replacement_content'   => [ 'type' => 'string', 'description' => 'Replacement HTML or block markup for the targeted content.' ],
				'expected_content_hash' => [ 'type' => 'string', 'description' => 'Optional sha256 hash of the current post_content; fails if the content changed before patching.' ],
			], [ 'post_id', 'target_type', 'replacement_content' ] )
		) );
	}

	/**
	 * Replace one exact Gutenberg block in a post or page.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function execute_patch_content_block( array $input ): array {
		$post = Webmastery_MCP_Post_Access::get_content_target( $input['content_id'], $input['content_type'] );
		if ( is_wp_error( $post ) ) {
			return Webmastery_MCP_Response::from_wp_error( $post );
		}
		$before_hash = self::check_content_hash( $post->post_content, $input, 'Content hash did not match; reload before patching.' );
		if ( is_array( $before_hash ) ) {
			return $before_hash;
		}

		$blocks      = self::filter_empty_freeform_blocks( parse_blocks( $post->post_content ) );
		$target_type = sanitize_key( $input['target_type'] );
		if ( 'block_path' === $target_type ) {
			$segments = self::parse_block_path( $input['block_path'] ?? '' );
		} elseif ( 'block_hash' === $target_type ) {
			$hash = sanitize_text_field( $input['block_hash'] ?? '' );
			if ( '' === $hash ) {
				return Webmastery_MCP_Response::legacy_error( 'missing_target', 'block_hash is required when target_type is block_hash.' );
			}
			$matches = array_values( array_column( array_filter( self::flatten_blocks( $blocks ), static fn( $b ) => $b['hash'] === $hash ), 'path' ) );
			if ( 1 !== count( $matches ) ) {
				return Webmastery_MCP_Response::legacy_error( [] === $matches ? 'target_not_found' : 'ambiguous_target', [] === $matches ? 'Block hash target not found.' : 'Block hash target matched more than once.' );
			}
			$segments = self::parse_block_path( $matches[0] );
		} else {
			return Webmastery_MCP_Response::legacy_error( 'invalid_target_type', 'target_type must be block_path or block_hash.' );
		}
		if ( is_wp_error( $segments ) ) {
			return Webmastery_MCP_Response::from_wp_error( $segments );
		}

		$target_block = self::get_block_by_segments( $blocks, $segments );
		if ( is_wp_error( $target_block ) ) {
			return Webmastery_MCP_Response::from_wp_error( $target_block );
		}
		$before_block_hash = self::block_hash( $target_block );
		$expected_block    = sanitize_text_field( $input['expected_block_hash'] ?? '' );
		if ( '' !== $expected_block && ! hash_equals( $before_block_hash, $expected_block ) ) {
			return Webmastery_MCP_Response::legacy_error( 'block_hash_mismatch', 'Block hash did not match; reload before patching.' );
		}

		$replacement_blocks = self::filter_empty_freeform_blocks( parse_blocks( wp_kses_post( $input['replacement_content'] ) ) );
		if ( 1 !== count( $replacement_blocks ) ) {
			return Webmastery_MCP_Response::legacy_error( 'invalid_replacement', 'replacement_content must parse to exactly one block.' );
		}
		$replaced = self::replace_block_by_segments( $blocks, $segments, $replacement_blocks[0] );
		if ( is_wp_error( $replaced ) ) {
			return Webmastery_MCP_Response::from_wp_error( $replaced );
		}

		$updated = self::save_patched_content( (int) $post->ID, serialize_blocks( $blocks ) );
		if ( is_array( $updated ) ) {
			return $updated;
		}
		return Webmastery_MCP_Response::ok( Webmastery_MCP_Untrusted::mark( [
			'id'                  => $post->ID,
			'type'                => $post->post_type,
			'target'              => [ 'type' => $target_type, 'block_path' => implode( '.', $segments ) ],
			'block_hash_before'   => $before_block_hash,
			'block_hash_after'    => self::block_hash( $replacement_blocks[0] ),
			'content_hash_before' => $before_hash,
			'content_hash_after'  => hash( 'sha256', (string) $updated->post_content ),
			'content'             => $updated->post_content,
		], [ 'content' ] ) );
	}

	/**
	 * Patch a heading section or exact substring of post content.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function execute_patch_post_content( array $input ): array {
		$post = Webmastery_MCP_Post_Access::get_patch_content_target( $input['post_id'], $input['content_type'] ?? '' );
		if ( is_wp_error( $post ) ) {
			return Webmastery_MCP_Response::from_wp_error( $post );
		}
		$before_hash = self::check_content_hash( $post->post_content, $input, 'Post content hash did not match; reload the post before patching.' );
		if ( is_array( $before_hash ) ) {
			return $before_hash;
		}

		$target_type         = sanitize_key( $input['target_type'] );
		$replacement_content = wp_kses_post( $input['replacement_content'] );
		if ( 'heading' === $target_type ) {
			if ( empty( $input['heading_text'] ) ) {
				return Webmastery_MCP_Response::legacy_error( 'missing_target', 'heading_text is required when target_type is heading.' );
			}
			$patch = self::patch_content_by_heading( $post->post_content, sanitize_text_field( $input['heading_text'] ), $replacement_content );
		} elseif ( 'exact' === $target_type ) {
			if ( ! isset( $input['old_content'] ) || '' === $input['old_content'] ) {
				return Webmastery_MCP_Response::legacy_error( 'missing_target', 'old_content is required when target_type is exact.' );
			}
			$patch = self::patch_content_by_exact_match( $post->post_content, $input['old_content'], $replacement_content );
		} else {
			return Webmastery_MCP_Response::legacy_error( 'invalid_target_type', 'target_type must be heading or exact.' );
		}
		if ( is_wp_error( $patch ) ) {
			return Webmastery_MCP_Response::from_wp_error( $patch );
		}

		$updated = self::save_patched_content( (int) $post->ID, $patch['content'] );
		if ( is_array( $updated ) ) {
			return $updated;
		}
		return Webmastery_MCP_Response::ok( [
			'id'                  => $post->ID,
			'type'                => $post->post_type,
			'target'              => Webmastery_MCP_Untrusted::mark( $patch['target'], [ 'heading_text' ] ),
			'replaced_blocks'     => $patch['replaced_blocks'],
			'content_hash_before' => $before_hash,
			'content_hash_after'  => hash( 'sha256', (string) $updated->post_content ),
			'post'                => Webmastery_MCP_Posts::normalize( $post->ID ),
		] );
	}

	/**
	 * Verify optional expected_content_hash and return current content hash or error envelope.
	 *
	 * @param string               $content Current post content.
	 * @param array<string, mixed> $input   Ability input.
	 * @param string               $message Mismatch error message.
	 * @return string|array<string, mixed>
	 */
	private static function check_content_hash( string $content, array $input, string $message ): string|array {
		$hash     = hash( 'sha256', $content );
		$expected = sanitize_text_field( $input['expected_content_hash'] ?? '' );
		return '' !== $expected && ! hash_equals( $hash, $expected )
			? Webmastery_MCP_Response::legacy_error( 'content_hash_mismatch', $message )
			: $hash;
	}

	/**
	 * Persist patched post content and reload the post, or return an error envelope.
	 *
	 * @param int    $id      Post ID.
	 * @param string $content New post content.
	 * @return object|array<string, mixed>
	 */
	private static function save_patched_content( int $id, string $content ) {
		return is_wp_error( Webmastery_MCP_Post_Writes::update( [ 'ID' => $id, 'post_content' => $content ] ) )
			? Webmastery_MCP_Response::legacy_error( 'update_failed', 'Failed to update content.' )
			: get_post( $id );
	}

	/**
	 * Hash the serialized form of one parsed block.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 */
	private static function block_hash( array $block ): string {
		return hash( 'sha256', (string) serialize_block( $block ) );
	}

	/**
	 * Drop empty freeform blocks recursively.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @return list<array<string, mixed>>
	 */
	private static function filter_empty_freeform_blocks( array $blocks ): array {
		$filtered = [];
		foreach ( $blocks as $block ) {
			if ( null === ( $block['blockName'] ?? null ) && '' === trim( $block['innerHTML'] ?? '' ) && empty( $block['innerBlocks'] ) ) {
				continue;
			}
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$block['innerBlocks'] = self::filter_empty_freeform_blocks( $block['innerBlocks'] );
			}
			$filtered[] = $block;
		}
		return $filtered;
	}

	/**
	 * Plain text of a parsed block with tags stripped and entities decoded.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 */
	private static function block_text( array $block ): string {
		$html = $block['innerHTML'] ?? '';
		if ( '' === $html && ! empty( $block['innerContent'] ) && is_array( $block['innerContent'] ) ) {
			$html = implode( '', array_filter( $block['innerContent'], 'is_string' ) );
		}
		return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) ) );
	}

	/**
	 * Heading level (1-6) of a parsed block, defaulting to 2.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 */
	private static function heading_level( array $block ): int {
		if ( isset( $block['attrs']['level'] ) ) {
			return max( 1, min( 6, absint( $block['attrs']['level'] ) ) );
		}
		return ! empty( $block['innerHTML'] ) && preg_match( '/<h([1-6])\b/i', $block['innerHTML'], $matches ) ? absint( $matches[1] ) : 2;
	}

	/**
	 * Build the response record for one parsed block.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 * @param string               $path  Dotted block path.
	 * @return array<string, mixed>
	 */
	private static function normalize_block( array $block, string $path ): array {
		return Webmastery_MCP_Untrusted::mark( [
			'path'              => $path,
			'block_name'        => $block['blockName'] ?? null,
			'text'              => self::block_text( $block ),
			'html'              => $block['innerHTML'] ?? '',
			'attrs'             => $block['attrs'] ?? [],
			'inner_block_count' => count( $block['innerBlocks'] ?? [] ),
			'hash'              => self::block_hash( $block ),
		], [ 'block_name', 'text', 'html', 'attrs' ] );
	}

	/**
	 * Flatten a block tree into normalized response records, depth first.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @param string                           $prefix Dotted path of parent block.
	 * @return list<array<string, mixed>>
	 */
	private static function flatten_blocks( array $blocks, string $prefix = '' ): array {
		$flat = [];
		foreach ( $blocks as $index => $block ) {
			$path   = '' === $prefix ? (string) $index : "{$prefix}.{$index}";
			$flat[] = self::normalize_block( $block, $path );
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$flat = array_merge( $flat, self::flatten_blocks( $block['innerBlocks'], $path ) );
			}
		}
		return $flat;
	}

	/**
	 * Parse a dotted numeric block path into index segments.
	 *
	 * @param mixed $path Dotted block path.
	 * @return list<int>|\WP_Error
	 */
	private static function parse_block_path( $path ): array|\WP_Error {
		$path = trim( (string) $path );
		return '' !== $path && 1 === preg_match( '/^\d+(?:\.\d+)*$/', $path )
			? array_map( 'absint', explode( '.', $path ) )
			: Webmastery_MCP_Response::local_error( 'invalid_block_path', 'block_path must be a dotted numeric path like 0 or 2.1.' );
	}

	/**
	 * Find a block by its path segments.
	 *
	 * @param array<int, array<string, mixed>> $blocks   Parsed blocks.
	 * @param array<int, int>                  $segments Path segments.
	 * @return array<string, mixed>|\WP_Error|null
	 */
	private static function get_block_by_segments( array $blocks, array $segments ): array|\WP_Error|null {
		$current_blocks = $blocks;
		$current_block  = null;
		foreach ( $segments as $segment ) {
			if ( ! is_array( $current_blocks ) || ! array_key_exists( $segment, $current_blocks ) ) {
				return Webmastery_MCP_Response::local_error( 'target_not_found', 'Block path not found.' );
			}
			$current_block  = $current_blocks[ $segment ];
			$current_blocks = $current_block['innerBlocks'] ?? [];
		}
		return $current_block;
	}

	/**
	 * Replace a block, found by its path segments, in place.
	 *
	 * @param array<int, array<string, mixed>> $blocks            Parsed blocks, modified in place.
	 * @param array<int, int>                  $segments          Path segments.
	 * @param array<string, mixed>             $replacement_block Replacement block.
	 * @return true|\WP_Error
	 */
	private static function replace_block_by_segments( array &$blocks, array $segments, array $replacement_block ): bool|\WP_Error {
		$segment = array_shift( $segments );
		if ( ! array_key_exists( $segment, $blocks ) ) {
			return Webmastery_MCP_Response::local_error( 'target_not_found', 'Block path not found.' );
		}
		if ( [] === $segments ) {
			$blocks[ $segment ] = $replacement_block;
			return true;
		}
		return ! empty( $blocks[ $segment ]['innerBlocks'] ) && is_array( $blocks[ $segment ]['innerBlocks'] )
			? self::replace_block_by_segments( $blocks[ $segment ]['innerBlocks'], $segments, $replacement_block )
			: Webmastery_MCP_Response::local_error( 'target_not_found', 'Block path not found.' );
	}

	/**
	 * Replace the section under a heading with new content.
	 *
	 * @param string $content             Raw post content.
	 * @param string $heading_text        Exact heading text to target.
	 * @param string $replacement_content Replacement block markup.
	 * @return array{content: string, replaced_blocks: int, target: array{type: string, heading_text: string, heading_level: int}}|\WP_Error
	 */
	private static function patch_content_by_heading( string $content, string $heading_text, string $replacement_content ): array|\WP_Error {
		$blocks  = self::filter_empty_freeform_blocks( parse_blocks( $content ) );
		$count   = count( $blocks );
		$matches = array_keys( array_filter( $blocks, static fn( $b ) => 'core/heading' === ( $b['blockName'] ?? null ) && self::block_text( $b ) === $heading_text ) );
		if ( 1 !== count( $matches ) ) {
			return Webmastery_MCP_Response::local_error( [] === $matches ? 'target_not_found' : 'ambiguous_target', [] === $matches ? 'Heading target not found.' : 'Heading target matched more than once.' );
		}
		$heading_level = self::heading_level( $blocks[ $matches[0] ] );
		$section_start = $matches[0] + 1;
		$section_end   = $count;
		for ( $i = $section_start; $i < $count; ++$i ) {
			if ( 'core/heading' === ( $blocks[ $i ]['blockName'] ?? null ) && self::heading_level( $blocks[ $i ] ) <= $heading_level ) {
				$section_end = $i;
				break;
			}
		}
		array_splice( $blocks, $section_start, $section_end - $section_start, self::filter_empty_freeform_blocks( parse_blocks( $replacement_content ) ) );
		return [
			'content'         => serialize_blocks( $blocks ),
			'replaced_blocks' => $section_end - $section_start,
			'target'          => [ 'type' => 'heading', 'heading_text' => $heading_text, 'heading_level' => $heading_level ],
		];
	}

	/**
	 * Replace one exact occurrence of a string in the content.
	 *
	 * @param string $content             Raw post content.
	 * @param string $old_content         Exact content to replace.
	 * @param string $replacement_content Replacement content.
	 * @return array{content: string, replaced_blocks: null, target: array{type: string}}|\WP_Error
	 */
	private static function patch_content_by_exact_match( string $content, string $old_content, string $replacement_content ): array|\WP_Error {
		$count = substr_count( $content, $old_content );
		if ( 1 !== $count ) {
			return Webmastery_MCP_Response::local_error( 0 === $count ? 'target_not_found' : 'ambiguous_target', 0 === $count ? 'Exact content target not found.' : 'Exact content target matched more than once.' );
		}
		return [ 'content' => str_replace( $old_content, $replacement_content, $content ), 'replaced_blocks' => null, 'target' => [ 'type' => 'exact' ] ];
	}
}
