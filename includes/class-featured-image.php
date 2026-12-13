<?php

defined( 'ABSPATH' ) || exit;

final class Webmastery_MCP_Featured_Image {

	public static function register(): void {
		self::register_set_featured_image();
		self::register_remove_featured_image();
	}

	private static function register_set_featured_image(): void {
		wp_register_ability(
			'webmastery-site-toolkit-for-mcp/set-featured-image',
			\Webmastery_MCP_Tool::def(
				'Set Featured Image',
				'Set the featured image for a WordPress post or page by attachment ID.',
				static fn( $input ) => self::apply( $input, true ),
				Webmastery_MCP_Post_Access::featured_image_permission(),
				\Webmastery_MCP_Tool::IDEMPOTENT_WRITE,
				\Webmastery_MCP_Tool::input(
					[
						'post_id'         => [ 'type' => 'integer', 'description' => 'Post or page ID' ],
						'attachment_id'   => [ 'type' => 'integer', 'description' => 'Image attachment ID to use as the featured image' ],
						'response_format' => self::response_format_schema(),
					],
					[ 'post_id', 'attachment_id' ]
				)
			)
		);
	}

	private static function register_remove_featured_image(): void {
		wp_register_ability(
			'webmastery-site-toolkit-for-mcp/remove-featured-image',
			\Webmastery_MCP_Tool::def(
				'Remove Featured Image',
				'Remove the featured image from a WordPress post or page.',
				static fn( $input ) => self::apply( $input, false ),
				Webmastery_MCP_Post_Access::featured_image_permission(),
				\Webmastery_MCP_Tool::IDEMPOTENT_DESTRUCTIVE,
				\Webmastery_MCP_Tool::input(
					[
						'post_id'         => [ 'type' => 'integer', 'description' => 'Post or page ID' ],
						'response_format' => self::response_format_schema(),
					],
					[ 'post_id' ]
				)
			)
		);
	}

	/**
	 * Set or remove a post's featured image and format the response.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @param bool                 $set   True to set, false to remove.
	 * @return array<string, mixed>
	 */
	private static function apply( array $input, bool $set ): array {
		$post = Webmastery_MCP_Post_Access::get_featured_image_target( $input );
		if ( is_wp_error( $post ) ) {
			return Webmastery_MCP_Response::from_wp_error( $post );
		}

		$format = $input['response_format'] ?? 'full';

		if ( $set ) {
			$attachment_id = absint( $input['attachment_id'] );
			$attachment    = get_post( $attachment_id );
			if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
				return Webmastery_MCP_Response::legacy_error( 'not_found', 'Attachment not found.' );
			}
			if ( ! wp_attachment_is_image( $attachment_id ) ) {
				return Webmastery_MCP_Response::legacy_error( 'unsupported_mime_type', 'Attachment must be an image.' );
			}
			$previous_id = 'compact' === $format ? (int) get_post_thumbnail_id( $post->ID ) : 0;
			if ( ! set_post_thumbnail( $post->ID, $attachment_id ) ) {
				return Webmastery_MCP_Response::legacy_error( 'featured_image_failed', 'Failed to set featured image.' );
			}
		} else {
			$previous_id = 'compact' === $format ? (int) get_post_thumbnail_id( $post->ID ) : 0;
			delete_post_thumbnail( $post->ID );
		}

		if ( 'compact' !== $format ) {
			return [ 'success' => true, 'data' => Webmastery_MCP_Posts::normalize( (int) $post->ID ) ];
		}

		$current_id = (int) get_post_thumbnail_id( $post->ID );
		// Match the media response's object gate without changing assignment eligibility.
		$url = $current_id && current_user_can( 'edit_post', $current_id ) ? wp_get_attachment_url( $current_id ) : false;
		return Webmastery_MCP_Response::ok(
			Webmastery_MCP_Untrusted::mark(
				[
					'post_id'                    => (int) $post->ID,
					'featured_image_id'          => $current_id,
					'featured_image_url'         => false === $url ? null : $url,
					'previous_featured_image_id' => $previous_id,
				],
				[ 'featured_image_url' ]
			)
		);
	}

	/**
	 * Schema for the response_format input.
	 *
	 * @return array<string, mixed>
	 */
	private static function response_format_schema(): array {
		return [
			'type'        => 'string',
			'enum'        => [ 'full', 'compact' ],
			'default'     => 'full',
			'description' => 'Full returns the existing normalized post; compact returns only featured-image confirmation fields.',
		];
	}
}
