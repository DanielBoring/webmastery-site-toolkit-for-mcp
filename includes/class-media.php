<?php

defined( 'ABSPATH' ) || exit;

class Webmastery_MCP_Media {

	public static function register(): void {
		$edit_media = self::attachment_permission( 'media_id', 'edit_post' );

		wp_register_ability( 'webmastery-site-toolkit-for-mcp/list-media', \Webmastery_MCP_Tool::def(
			'List Media',
			'List WordPress media in bounded candidate windows. Follow next_page even for empty items; no exact totals.',
			static function ( $input ) {
				$args = [
					'post_type'      => 'attachment',
					'post_status'    => 'inherit',
					'posts_per_page' => Webmastery_MCP_Input::per_page( $input, 20, 100, null ),
					'paged'          => Webmastery_MCP_Input::page( $input ),
					'orderby'        => 'date',
					'order'          => 'DESC',
				];
				if ( ! empty( $input['mime_type'] ) ) {
					$args['post_mime_type'] = sanitize_text_field( $input['mime_type'] );
				}
				if ( ! empty( $input['search'] ) ) {
					$args['s'] = sanitize_text_field( $input['search'] );
				}
				$args                                        = Webmastery_MCP_Post_Access::restrict_author( $args, 'edit_others_posts' );
				[ 'per_page' => $per_page, 'page' => $page ] = Webmastery_MCP_Input::pagination( $input );
				$data                                        = self::query_readable_attachments( $args, $page, $per_page );
				return is_wp_error( $data ) ? Webmastery_MCP_Response::from_wp_error( $data ) : Webmastery_MCP_Response::ok( $data );
			},
			self::permission( 'upload_files' ),
			\Webmastery_MCP_Tool::READ,
			\Webmastery_MCP_Tool::optional_input( [
				'mime_type' => [ 'type' => 'string', 'description' => 'Filter by MIME type, such as image/jpeg or application/pdf' ],
				'search'    => [ 'type' => 'string' ],
			] + \Webmastery_MCP_Tool::pagination() )
		) );

		wp_register_ability( 'webmastery-site-toolkit-for-mcp/get-media', \Webmastery_MCP_Tool::def(
			'Get Media',
			'Get a single WordPress media item by ID.',
			static function ( $input ) {
				$attachment = self::target_attachment( absint( $input['media_id'] ), 'edit_post', 'view' );
				return is_wp_error( $attachment )
					? Webmastery_MCP_Response::from_wp_error( $attachment )
					: Webmastery_MCP_Response::ok( self::normalize( $attachment ) );
			},
			$edit_media,
			\Webmastery_MCP_Tool::READ,
			\Webmastery_MCP_Tool::id_input( 'media_id', 'Media attachment ID' )
		) );

		wp_register_ability( 'webmastery-site-toolkit-for-mcp/upload-image', \Webmastery_MCP_Tool::def(
			'Upload Image from URL',
			'Download a public image URL into the WordPress media library and optionally set it as a featured image.',
			[ self::class, 'execute_upload_image' ],
			[ self::class, 'upload_image_permission' ],
			\Webmastery_MCP_Tool::WRITE,
			\Webmastery_MCP_Tool::input( [
				'image_url'    => [ 'type' => 'string', 'description' => 'Public http or https image URL to sideload' ],
				'post_id'      => [ 'type' => 'integer', 'description' => 'Optional post or page ID to attach the image to' ],
				'set_featured' => [ 'type' => 'boolean', 'default' => false, 'description' => 'Set the uploaded image as the featured image for post_id' ],
				'title'        => [ 'type' => 'string' ],
				'alt_text'     => [ 'type' => 'string' ],
				'caption'      => [ 'type' => 'string' ],
			], [ 'image_url' ] )
		) );

		wp_register_ability( 'webmastery-site-toolkit-for-mcp/update-media', \Webmastery_MCP_Tool::def(
			'Update Media',
			'Update media alt text, title, and caption.',
			static function ( $input ) {
				$id         = absint( $input['media_id'] );
				$attachment = self::target_attachment( $id, 'edit_post', 'update' );
				if ( is_wp_error( $attachment ) ) {
					return Webmastery_MCP_Response::from_wp_error( $attachment );
				}
				$error = self::apply_attachment_metadata( $id, $input );
				return null !== $error ? $error : Webmastery_MCP_Response::ok( self::normalize( $id ) );
			},
			$edit_media,
			\Webmastery_MCP_Tool::WRITE,
			\Webmastery_MCP_Tool::input( [
				'media_id' => [ 'type' => 'integer', 'description' => 'Media attachment ID to update' ],
				'alt_text' => [ 'type' => 'string' ],
				'title'    => [ 'type' => 'string' ],
				'caption'  => [ 'type' => 'string' ],
			], [ 'media_id' ] )
		) );

		self::register_delete();
	}

	/**
	 * Public record for a media attachment.
	 *
	 * @param WP_Post|int|null $attachment Attachment post or ID.
	 * @return array<string, mixed>|null
	 */
	private static function normalize( $attachment ): ?array {
		$attachment = get_post( $attachment );
		if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
			return null;
		}
		$metadata = wp_get_attachment_metadata( $attachment->ID );
		$file     = get_attached_file( $attachment->ID );
		$data     = [
			'id'            => (int) $attachment->ID,
			'title'         => $attachment->post_title,
			'caption'       => $attachment->post_excerpt,
			'alt_text'      => get_post_meta( $attachment->ID, '_wp_attachment_image_alt', true ),
			'mime_type'     => $attachment->post_mime_type,
			'url'           => wp_get_attachment_url( $attachment->ID ),
			'filename'      => $file ? basename( $file ) : '',
			'author'        => (int) $attachment->post_author,
			'parent_id'     => (int) $attachment->post_parent,
			'date_created'  => $attachment->post_date,
			'date_modified' => $attachment->post_modified,
		];
		if ( is_array( $metadata ) ) {
			if ( isset( $metadata['width'] ) ) {
				$data['width'] = (int) $metadata['width'];
			}
			if ( isset( $metadata['height'] ) ) {
				$data['height'] = (int) $metadata['height'];
			}
		}
		return Webmastery_MCP_Untrusted::mark( $data, [ 'title', 'caption', 'alt_text', 'url', 'filename' ] );
	}

	/**
	 * Whether the current user may read an attachment.
	 *
	 * @param WP_Post|int|null $attachment Attachment post or ID.
	 * @return bool
	 */
	private static function can_read_attachment( $attachment ): bool {
		$attachment = get_post( $attachment );
		return $attachment && 'attachment' === $attachment->post_type && current_user_can( 'edit_post', $attachment->ID );
	}

	/**
	 * List the readable attachments in a bounded candidate window.
	 *
	 * @param array<string, mixed> $args     WP_Query arguments.
	 * @param int                  $page     Page number.
	 * @param int                  $per_page Page size.
	 * @return array{items: list<array<string, mixed>>, page: int, per_page: int, next_page: int|null}|WP_Error
	 */
	private static function query_readable_attachments( array $args, int $page, int $per_page ): array|\WP_Error {
		return Webmastery_MCP_Post_Access::query_readable( $args, $page, $per_page, static fn( $id ) => self::can_read_attachment( $id ), static fn( $post ) => self::normalize( $post ) );
	}

	private static function permission( string $cap ): \Closure {
		return Webmastery_MCP_Permissions::cap( $cap );
	}

	private static function attachment_permission( string $input_key, string $cap ): \Closure {
		return Webmastery_MCP_Permissions::object( 'attachment', $input_key, $cap, 'Media item not found.', "Requires {$cap} capability for this media item." );
	}

	/**
	 * Fetch an attachment and verify the caller holds the required capability.
	 *
	 * @param int    $id   Attachment ID.
	 * @param string $cap  Capability name.
	 * @param string $verb Action verb for error message.
	 * @return object|\WP_Error
	 */
	private static function target_attachment( int $id, string $cap, string $verb ) {
		$attachment = get_post( $id );
		if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
			return Webmastery_MCP_Response::local_error( 'not_found', 'Media item not found.' );
		}
		return current_user_can( $cap, $id )
			? $attachment
			: Webmastery_MCP_Response::local_error( 'forbidden', "You do not have permission to {$verb} this media item." );
	}

	/**
	 * Apply optional title, caption, and alt_text fields to an attachment.
	 *
	 * @param int                  $id               Attachment ID.
	 * @param array<string, mixed> $input            Ability input.
	 * @param string|null          $update_error_msg Custom failure message, or null to forward WP_Error.
	 * @return array<string, mixed>|null Failure envelope, or null on success.
	 */
	private static function apply_attachment_metadata( int $id, array $input, ?string $update_error_msg = null ): ?array {
		$args = [ 'ID' => $id ];
		if ( isset( $input['title'] ) ) {
			$args['post_title'] = sanitize_text_field( $input['title'] );
		}
		if ( isset( $input['caption'] ) ) {
			$args['post_excerpt'] = wp_kses_post( $input['caption'] );
		}
		if ( count( $args ) > 1 ) {
			$result = Webmastery_MCP_Post_Writes::update( $args );
			if ( is_wp_error( $result ) ) {
				return null !== $update_error_msg
					? Webmastery_MCP_Response::legacy_error( 'metadata_update_failed', $update_error_msg )
					: Webmastery_MCP_Response::from_wp_error( $result );
			}
		}
		if ( isset( $input['alt_text'] ) ) {
			Webmastery_MCP_Post_Writes::meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $input['alt_text'] ) );
		}
		return null;
	}

	protected static function is_private_ip( string $ip ): bool {
		return Webmastery_MCP_Safe_Http::is_private_ip( $ip );
	}

	/**
	 * Resolve a hostname to IPv4 addresses.
	 *
	 * @param string $host Hostname.
	 * @return array<int, string>|false
	 */
	protected static function resolve_image_ipv4( string $host ) {
		return Webmastery_MCP_Safe_Http::resolve_ipv4( $host );
	}

	/**
	 * Resolve AAAA and CNAME records; false on resolver failure.
	 *
	 * @param string $host Hostname.
	 * @return array<int, array<string, mixed>>|false
	 */
	protected static function resolve_image_dns( string $host ) {
		return Webmastery_MCP_Safe_Http::resolve_dns( $host );
	}

	/**
	 * Validate an image URL and the addresses its host resolves to.
	 *
	 * @param string                  $url           Untrusted image URL.
	 * @param array<int, string>|null $validated_ips Set on success: validated IPv4 addresses, empty for IP literal.
	 * @return string|WP_Error
	 */
	protected static function validate_public_image_url( $url, &$validated_ips = null ) {
		return Webmastery_MCP_Safe_Http::validate_public_url(
			$url,
			$validated_ips,
			'Image',
			static fn( $host ) => static::resolve_image_ipv4( $host ),
			static fn( $host ) => static::resolve_image_dns( $host )
		);
	}

	/**
	 * CURLOPT_RESOLVE entries that pin a validated URL's host to its validated IPv4 addresses.
	 *
	 * @param string                  $url Validated URL.
	 * @param array<int, string>|null $ips Addresses from validate_public_image_url().
	 * @return array<string, string>
	 */
	private static function image_pin_entries( $url, $ips ): array {
		return Webmastery_MCP_Safe_Http::pin_entries( $url, $ips );
	}

	/**
	 * Download an image into a temporary file, aborting once it exceeds the size limit.
	 *
	 * @param string                  $url           Validated image URL.
	 * @param int                     $max_size      Maximum size in bytes.
	 * @param array<int, string>|null $validated_ips Addresses accepted by validate_public_image_url().
	 * @return string|WP_Error
	 */
	private static function download_bounded_image( string $url, int $max_size, ?array $validated_ips = null ): string|\WP_Error {
		/**
		 * Request-scoped download path captured by http_request_args.
		 *
		 * @var string|null $filename
		 */
		$filename  = null;
		$target    = Webmastery_MCP_Safe_Http::target( $url );
		$pins      = null === $validated_ips ? [] : [ $target => self::image_pin_entries( $url, $validated_ips ) ];
		$too_large = false;
		/**
		 * Set by curl.before_send when Requests selects cURL.
		 *
		 * @var bool $uses_curl
		 */
		$uses_curl        = false;
		$hooks            = null;
		$curl_handles     = [];
		$progress_option  = defined( 'CURLOPT_XFERINFOFUNCTION' ) ? CURLOPT_XFERINFOFUNCTION : ( defined( 'CURLOPT_PROGRESSFUNCTION' ) ? CURLOPT_PROGRESSFUNCTION : null );
		$existing_streams = get_resources( 'stream' );
		$owned_stream     = null;
		$identify_stream  = static function ( $path ) use ( &$existing_streams, &$owned_stream ): void {
			if ( null === $path || null !== $owned_stream ) {
				return;
			}
			foreach ( get_resources( 'stream' ) as $stream ) {
				$meta = stream_get_meta_data( $stream );
				if ( ! in_array( $stream, $existing_streams, true ) && ( $meta['uri'] ?? null ) === $path && 'wb' === $meta['mode'] ) {
					$owned_stream = $stream;
					return;
				}
			}
		};
		$progress         = static function ( $bytes, $received ) use ( $max_size, &$too_large, &$uses_curl, &$filename, $identify_stream ): void {
			$identify_stream( $filename );
			if ( strlen( $bytes ) > $max_size - $received ) {
				$too_large = true;
				if ( ! $uses_curl ) {
					throw new \WpOrg\Requests\Exception( 'Downloaded image exceeds the maximum allowed upload size.', 'webmastery_image_size' );
				}
			}
		};
		$curl_progress    = static function ( $handle ) use ( &$too_large, &$uses_curl, &$curl_handles, $progress_option, &$pins, &$target ): void {
			$curl_handles[] = $handle;
			$uses_curl      = true;
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Configure cancellation on core's existing transport, not a separate request.
			$enabled = curl_setopt( $handle, CURLOPT_NOPROGRESS, false );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Requests' own write callback and byte clamp are retained.
			$configured = curl_setopt(
				$handle,
				$progress_option,
				static function () use ( &$too_large ) {
					return $too_large ? 1 : 0;
				}
			);
			if ( ! $enabled || ! $configured ) {
				throw new \WpOrg\Requests\Exception( 'Could not configure bounded image transfer.', 'webmastery_image_transport' );
			}
			$pin = $pins[ $target ] ?? [];
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Pin core's existing transport, not a separate request.
			if ( [] !== $pin && ! curl_setopt( $handle, CURLOPT_RESOLVE, array_values( $pin ) ) ) {
				throw new \WpOrg\Requests\Exception( 'Could not pin the validated image address.', 'webmastery_image_transport' );
			}
		};
		$install_progress = static function ( &$request_url, &$headers, &$data, &$type, &$options ) use ( &$filename, &$hooks, &$uses_curl, &$existing_streams, &$owned_stream, &$pins, &$target, $progress, $curl_progress ): void {
			if ( null === $filename || ( $options['filename'] ?? null ) !== $filename ) {
				return;
			}
			$uses_curl        = false;
			$existing_streams = get_resources( 'stream' );
			$owned_stream     = null;
			$target           = Webmastery_MCP_Safe_Http::target( $request_url );
			if ( ! array_key_exists( $target, $pins ) ) {
				$checked = self::validate_public_image_url( $request_url, $ips );
				if ( is_wp_error( $checked ) ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- HTTP errors are returned to the caller, not rendered as HTML.
					throw new \WpOrg\Requests\Exception( $checked->get_error_message(), 'webmastery_image_url' );
				}
				$pins[ $target ] = self::image_pin_entries( $request_url, $ips );
			}
			$selected = $options['transport'] ?? null;
			if ( empty( $selected ) || Webmastery_MCP_Safe_Http::CURL_TRANSPORT === $selected ) {
				if ( empty( $options['proxy'] ) && Webmastery_MCP_Safe_Http::can_force_curl( $request_url ) ) {
					Webmastery_MCP_Safe_Http::use_curl_transport( $options );
				} elseif ( Webmastery_MCP_Safe_Http::CURL_TRANSPORT === $selected ) {
					$options['transport'] = null;
				}
			}
			if ( $hooks !== $options['hooks'] ) {
				$hooks = $options['hooks'];
				$hooks->register( 'request.progress', $progress );
				$hooks->register( 'curl.before_send', $curl_progress );
				$hooks->register( 'requests.before_redirect', static function ( $location ) use ( &$pins ): void {
					$result = self::validate_public_image_url( $location, $ips );
					if ( is_wp_error( $result ) ) {
						// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- HTTP errors are returned to the caller, not rendered as HTML.
						throw new \WpOrg\Requests\Exception( $result->get_error_message(), 'webmastery_image_url' );
					}
					$pins[ Webmastery_MCP_Safe_Http::target( $location ) ] = self::image_pin_entries( $location, $ips );
				} );
			}
		};
		$close_file       = static function () use ( &$owned_stream, &$filename, $identify_stream ): void {
			$identify_stream( $filename );
			if ( is_resource( $owned_stream ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the new HTTP output resource, not pre-existing or read-only handles.
				fclose( $owned_stream );
			}
		};
		$close_stream     = static function ( $response, $context, $transport, $args, $request_url ) use ( $url, &$filename, $close_file ): void {
			if ( $url === $request_url && null !== $filename && ( $args['filename'] ?? null ) === $filename ) {
				$close_file();
			}
		};
		$identify_request = static function ( $args, $request_url ) use ( $url, &$filename ) {
			if ( $url === $request_url && ! empty( $args['stream'] ) && ! empty( $args['filename'] ) && null === $filename ) {
				$filename = $args['filename'];
			}
			return $args;
		};
		$bound            = static function ( $args, $request_url ) use ( $url, $max_size, &$filename ) {
			if ( $url === $request_url && null !== $filename && ( $args['filename'] ?? null ) === $filename ) {
				$args['limit_response_size'] = $max_size + 1;
			}
			return $args;
		};
		$complete         = static function ( $response, $args, $request_url ) use ( $url, $max_size, &$filename ) {
			if ( $url !== $request_url || null === $filename || ( $args['filename'] ?? null ) !== $filename ) {
				return $response;
			}
			clearstatcache( true, $filename );
			$size = filesize( $filename );
			if ( false !== $size && $size > $max_size ) {
				return Webmastery_MCP_Response::local_error( 'file_too_large', 'Downloaded image exceeds the maximum allowed upload size.' );
			}
			$encoding = wp_remote_retrieve_header( $response, 'content-encoding' );
			$length   = wp_remote_retrieve_header( $response, 'content-length' );
			if ( 200 === wp_remote_retrieve_response_code( $response ) && '' !== $length
				&& ( '' === $encoding || 'identity' === strtolower( $encoding ) )
				&& '' === wp_remote_retrieve_header( $response, 'transfer-encoding' )
				&& ( ! ctype_digit( (string) $length ) || ltrim( (string) $length, '0' ) !== (string) $size )
				&& ! ( 0 === $size && '0' === (string) $length ) ) {
				return Webmastery_MCP_Response::local_error( 'download_failed', 'Downloaded image length does not match the HTTP response.' );
			}
			return $response;
		};

		add_filter( 'http_request_args', $identify_request, PHP_INT_MIN, 2 );
		add_filter( 'http_request_args', $bound, PHP_INT_MAX, 2 );
		add_filter( 'http_response', $complete, PHP_INT_MAX, 3 );
		add_action( 'requests-requests.before_request', $install_progress, PHP_INT_MAX, 5 );
		add_action( 'http_api_debug', $close_stream, PHP_INT_MAX, 5 );
		$result = null;
		try {
			$result = download_url( $url );
			if ( $too_large && is_string( $result ) ) {
				wp_delete_file( $result );
			}
			return $too_large ? Webmastery_MCP_Response::local_error( 'file_too_large', 'Downloaded image exceeds the maximum allowed upload size.' ) : $result;
		} finally {
			$close_file();
			if ( ( null === $result || is_wp_error( $result ) ) && null !== $filename && file_exists( $filename ) ) {
				wp_delete_file( $filename );
			}
			$unpin = [];
			foreach ( $pins as $entries ) {
				foreach ( array_keys( $entries ) as $key ) {
					$unpin[] = '-' . $key;
				}
			}
			foreach ( $curl_handles as $handle ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Do not leave cancellation state on a reused core handle.
				curl_setopt( $handle, CURLOPT_NOPROGRESS, true );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Release the request-local callback after success or failure.
				curl_setopt( $handle, $progress_option, null );
				if ( [] !== $unpin ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Do not leave pinned addresses on a reused core handle.
					curl_setopt( $handle, CURLOPT_RESOLVE, $unpin );
				}
			}
			remove_filter( 'http_request_args', $identify_request, PHP_INT_MIN );
			remove_filter( 'http_request_args', $bound, PHP_INT_MAX );
			remove_filter( 'http_response', $complete, PHP_INT_MAX );
			remove_action( 'requests-requests.before_request', $install_progress, PHP_INT_MAX );
			remove_action( 'http_api_debug', $close_stream, PHP_INT_MAX );
		}
	}

	/**
	 * Permission callback for uploading an image, optionally attached to a post or page.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return true|WP_Error
	 */
	public static function upload_image_permission( $input = [] ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return Webmastery_MCP_Response::local_error( 'forbidden', 'Requires upload_files capability.' );
		}
		$post_id = absint( $input['post_id'] ?? 0 );
		if ( ! $post_id ) {
			return true;
		}
		$post = get_post( $post_id );
		if ( ! $post || ! in_array( $post->post_type, [ 'post', 'page' ], true ) ) {
			return Webmastery_MCP_Response::local_error( 'not_found', 'Post or page not found.' );
		}
		return current_user_can( 'edit_post', $post_id )
			? true
			: Webmastery_MCP_Response::local_error( 'forbidden', 'Requires edit_post capability for this post or page.' );
	}

	/**
	 * Download and sideload an image from a public URL.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>
	 */
	public static function execute_upload_image( $input = [] ): array {
		$permission = self::upload_image_permission( $input );
		if ( is_wp_error( $permission ) ) {
			return Webmastery_MCP_Response::from_wp_error( $permission );
		}
		$post_id      = absint( $input['post_id'] ?? 0 );
		$set_featured = ! empty( $input['set_featured'] );
		if ( $set_featured && ! $post_id ) {
			return Webmastery_MCP_Response::legacy_error( 'missing_post_id', 'post_id is required when set_featured is true.' );
		}

		$image_url = self::validate_public_image_url( $input['image_url'] ?? '', $validated_ips );
		if ( is_wp_error( $image_url ) ) {
			return Webmastery_MCP_Response::from_wp_error( $image_url );
		}
		$configured_size = wp_max_upload_size();
		$max_size        = is_int( $configured_size ) || is_string( $configured_size )
			? filter_var( $configured_size, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1, 'max_range' => PHP_INT_MAX - 1 ] ] )
			: false;
		if ( false === $max_size ) {
			return Webmastery_MCP_Response::legacy_error( 'invalid_upload_limit', 'The maximum upload size must be a positive integer below PHP_INT_MAX.' );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';

		$tmp = self::download_bounded_image( $image_url, $max_size, $validated_ips );
		if ( is_wp_error( $tmp ) ) {
			return 'file_too_large' === $tmp->get_error_code()
				? Webmastery_MCP_Response::legacy_error( 'file_too_large', 'Image exceeds maximum upload size.', [ 'max_bytes' => $max_size ] )
				: Webmastery_MCP_Response::legacy_error( 'download_failed', 'Failed to download image.' );
		}

		$fail = static function ( string $code, string $message, array $details = [] ) use ( $tmp ): array {
			wp_delete_file( $tmp );
			return Webmastery_MCP_Response::legacy_error( $code, $message, $details );
		};

		clearstatcache( true, $tmp );
		$file_size = filesize( $tmp );
		if ( false === $file_size || $file_size <= 0 ) {
			return $fail( 'invalid_file', 'Downloaded image file is empty.' );
		}
		if ( $file_size > $max_size ) {
			return $fail( 'file_too_large', 'Downloaded image exceeds the maximum allowed upload size.', [ 'max_bytes' => (int) $max_size ] );
		}

		$path     = wp_parse_url( $image_url, PHP_URL_PATH );
		$filename = sanitize_file_name( wp_basename( is_string( $path ) ? $path : '' ) );
		$filename = '' !== $filename ? $filename : 'uploaded-image';
		$filetype = wp_check_filetype_and_ext( $tmp, $filename, get_allowed_mime_types() );
		$mime     = (string) ( $filetype['type'] ?? '' );
		if ( '' === $mime || ! str_starts_with( $mime, 'image/' ) ) {
			return $fail( 'unsupported_mime_type', 'Downloaded file must be an allowed image MIME type.' );
		}
		if ( in_array( $mime, [ 'image/png', 'image/jpeg', 'image/gif' ], true ) && false === wp_getimagesize( $tmp ) ) {
			return $fail( 'invalid_file', 'Downloaded image dimensions could not be read.' );
		}
		if ( ! empty( $filetype['proper_filename'] ) ) {
			$filename = sanitize_file_name( $filetype['proper_filename'] );
		}

		$file_array    = [ 'name' => $filename, 'tmp_name' => $tmp, 'type' => $mime, 'size' => $file_size ]
			+ ( isset( $input['title'] ) ? [ 'post_data' => [ 'post_title' => sanitize_text_field( $input['title'] ) ] ] : [] );
		$attachment_id = media_handle_sideload( $file_array, $post_id );
		if ( is_wp_error( $attachment_id ) ) {
			return $fail( 'upload_failed', 'Failed to create image attachment.' );
		}

		$meta_error = self::apply_attachment_metadata( $attachment_id, $input, 'Failed to update image attachment metadata.' );
		if ( null !== $meta_error ) {
			return $meta_error;
		}
		if ( $set_featured && ! set_post_thumbnail( $post_id, $attachment_id ) ) {
			return Webmastery_MCP_Response::legacy_error( 'featured_image_failed', 'Failed to set uploaded image as the featured image.' );
		}
		return Webmastery_MCP_Response::ok( self::normalize( $attachment_id ) );
	}

	/**
	 * Validate the confirmation and force flags of a delete request.
	 *
	 * @param array<string, mixed> $input Ability input.
	 * @return array<string, mixed>|null
	 */
	public static function delete_input_error( array $input ): ?array {
		if ( true !== ( $input['confirm'] ?? null ) ) {
			return Webmastery_MCP_Response::legacy_error( 'missing_confirmation', 'Set confirm to true to acknowledge permanent deletion.' );
		}
		if ( array_key_exists( 'force', $input ) && ! is_bool( $input['force'] ) ) {
			return Webmastery_MCP_Response::legacy_error( 'invalid_input', 'force must be a boolean.' );
		}
		return null;
	}

	private static function register_delete(): void {
		wp_register_ability( 'webmastery-site-toolkit-for-mcp/delete-media', \Webmastery_MCP_Tool::def(
			'Delete Media',
			'Permanently delete a WordPress media item with confirm:true. Known featured-image or literal content URL/GUID references block deletion unless force:true. A successful scan is required even with force.',
			static function ( $input ) {
				$error = self::delete_input_error( $input );
				if ( null !== $error ) {
					return $error;
				}
				$id         = absint( $input['media_id'] );
				$attachment = self::target_attachment( $id, 'delete_post', 'delete' );
				if ( is_wp_error( $attachment ) ) {
					return Webmastery_MCP_Response::from_wp_error( $attachment );
				}
				$in_use = Webmastery_MCP_Content_Hygiene::is_attachment_referenced( $id );
				if ( is_wp_error( $in_use ) ) {
					return Webmastery_MCP_Response::from_wp_error( $in_use );
				}
				if ( $in_use && true !== ( $input['force'] ?? false ) ) {
					return Webmastery_MCP_Response::legacy_error( 'media_in_use', 'Media has known references. Set force to true only if deleting referenced media is intended.' );
				}
				if ( ! wp_delete_attachment( $id, true ) ) {
					return Webmastery_MCP_Response::legacy_error( 'delete_failed', 'Failed to delete media item.' );
				}
				return Webmastery_MCP_Response::ok( [ 'id' => $id, 'deleted' => true, 'in_use' => $in_use ] );
			},
			self::attachment_permission( 'media_id', 'delete_post' ),
			\Webmastery_MCP_Tool::DESTRUCTIVE,
			\Webmastery_MCP_Tool::input( [
				'media_id' => [ 'type' => 'integer', 'description' => 'Media attachment ID to permanently delete' ],
				'confirm'  => \Webmastery_MCP_Tool::confirm(),
				'force'    => [ 'type' => 'boolean', 'default' => false, 'description' => 'Override a known positive reference, never permissions or a failed reference scan.' ],
			], [ 'media_id', 'confirm' ] )
		) );
	}
}
