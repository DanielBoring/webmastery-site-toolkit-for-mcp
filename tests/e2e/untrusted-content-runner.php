<?php
/**
 * Real WordPress and MCP product checks in a parent-owned disposable fixture.
 * Raw evidence remains private; this runner does not provision the host/stack.
 */

declare(strict_types=1);

if ( 'cli' !== PHP_SAPI ) {
	http_response_code( 403 );
	exit( 'CLI only.' );
}
if ( '1' !== getenv( 'E2E_OPT_IN' ) ) {
	fwrite( STDERR, "Refusing: E2E_OPT_IN=1 is required before WordPress or mutation.\n" );
	exit( 2 );
}

require_once __DIR__ . '/untrusted-content-evidence.php';
require_once __DIR__ . '/untrusted-content-wire.php';
require_once __DIR__ . '/untrusted-content-plan.php';
require_once __DIR__ . '/product-runtime-context.php';
require_once __DIR__ . '/untrusted-content-resources.php';
try {
	$product = Wstm167_Product_Context::open();
	$directory = $product->stage( 'untrusted' );
	$context = $product->data();
	$context['binding'] = $product->binding();
	$context_file = array( 'sha256' => $product->sha256() );
	$run = 'wstm108-' . substr( $context['run'], 0, 16 );
	$artifact = $directory . '/runner.json';
	$verdict_path = $directory . '/product-verdict.private.json';
	$verdict = Wstm108_Files::create( $verdict_path, json_encode( array(
		'schema' => 'wstm-product-verdict-v1', 'context_sha256' => $product->sha256(), 'binding' => $product->binding(),
		'php' => PHP_VERSION, 'uid' => posix_geteuid(), 'status' => 'bootstrapping', 'cleanup_complete' => false,
	), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR ) );
	$wire_directory = $directory . '/wire';
	if ( ! mkdir( $wire_directory, 0700 ) ) {
		throw new RuntimeException( 'Cannot exclusively create private wire directory.' );
	}
	$evidence = new Wstm108_Evidence( $artifact );
	$evidence->attach( Wstm108_PrivateWire::create( $wire_directory, $context['binding'], $product->sha256(),
		static function () use ( $product ): void { $product->recheck(); } ), 'runner' );
} catch ( Throwable $error ) {
	fwrite( STDERR, "Product untrusted context refused; no fixture mutation.\n" );
	exit( 2 );
}
try {
	$_SERVER['HTTP_HOST'] = 'localhost';
	require_once $context['wordpress_root'] . '/wp-load.php';
	$product->wordpress();
} catch ( Throwable $error ) {
	$evidence->save( array( 'status' => 'refused-before-bootstrap', 'error' => $error->getMessage() ) );
	Wstm108_Files::update( $verdict_path, $verdict, json_encode( array(
		'schema' => 'wstm-product-verdict-v1', 'context_sha256' => $product->sha256(), 'binding' => $product->binding(),
		'status' => 'refused-before-bootstrap', 'cleanup_complete' => false, 'phase' => 'bootstrap',
		'private_error' => $error->getMessage(), 'exit' => 2,
	), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR ) );
	fwrite( STDERR, "Product untrusted bootstrap refused; private evidence retained.\n" );
	exit( 2 );
}

require_once __DIR__ . '/error-contract-assertions.php';
if ( ! function_exists( 'wstm108_assert' ) ) {
	require_once __DIR__ . '/untrusted-content-fixture.php';
}
require_once ABSPATH . 'wp-admin/includes/user.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$actual_runtime = array( 'php' => PHP_VERSION, 'wordpress' => get_bloginfo( 'version' ) );
$actual_files = array( 'plugin_root' => $product->data()['plugin_root'], 'parent_identity_kind' => $context['identity_kind'],
	'parent_identity_sha256' => $context['identity_sha256'] );
$resources = new Wstm108_Resources( $directory . '/resources.json', $context['binding'], $run );

function wstm108_case( string $label, callable $action, array &$summary, Wstm108_Evidence $evidence, string $artifact ) {
	wstm108_assert( $label === ( $summary['expected_labels'][ count( $summary['cases'] ) ] ?? null ), 'Case execution diverged from the complete frozen ordered plan.' );
	$case = array( 'label' => $label );
	$result = null;
	$evidence->begin_case();
	try {
		$result = $action( $case );
		$case['passed'] = true;
		++$summary['passed'];
	} catch ( Throwable $error ) {
		$case['passed'] = false;
		$case['error'] = $error->getMessage();
		++$summary['failed'];
	}
	$evidence->case_verdict( $case );
	$summary['cases'][] = $case;
	$evidence->save( $summary );
	echo ( $case['passed'] ? 'PASS ' : 'FAIL ' ) . $label . "\n";
	return $result;
}

function wstm108_success( Wstm108_Transport $client, string $name, array $input, array &$case ): object {
	$result = $client->execute( 'webmastery-site-toolkit-for-mcp/' . $name, $input );
	$case['response'] = $result;
	wstm108_assert( true === ( $result['success'] ?? null ), 'Expected success.' );
	wstm108_assert( array( 'success', 'data' ) === array_keys( $result ), 'Success envelope shape changed.' );
	wstm108_assert( $result['data'] instanceof stdClass, 'Expected original object data.' );
	return $result['data'];
}

function wstm108_find_record( array $items, int $id, string $key = 'id' ): object {
	$matches = array_values( array_filter( $items, static fn( $item ) => $id === (int) ( $item->$key ?? 0 ) ) );
	wstm108_assert( 1 === count( $matches ), 'Owned fixture record absent or duplicated.' );
	return $matches[0];
}

function wstm108_refresh( int $id ): void {
	clean_post_cache( $id );
}

function wstm108_observe_http( string $method, string $url, Wstm108_Evidence $evidence ) {
	try {
		$response = 'HEAD' === $method
			? wp_remote_head( $url, array( 'timeout' => 5 ) )
			: wp_remote_get( $url, array( 'timeout' => 5 ) );
	} catch ( Throwable $error ) {
		$evidence->append( array( 'boundary' => 'wordpress-oracle', 'method' => $method, 'url' => $url, 'status' => 0, 'body' => '', 'transport_error' => $error->getMessage() ) );
		throw $error;
	}
	$error = is_wp_error( $response );
	$id = $evidence->append( array(
		'boundary' => 'wordpress-oracle', 'method' => $method, 'url' => $url,
		'status' => $error ? 0 : wp_remote_retrieve_response_code( $response ),
		'body' => $error ? $response->get_error_message() : wp_remote_retrieve_body( $response ),
		'transport_error' => $error,
		'headers' => $error ? array() : wp_remote_retrieve_headers( $response ),
	) );
	if ( ! $error && wp_remote_retrieve_response_code( $response ) >= 200 && wp_remote_retrieve_response_code( $response ) < 500 ) {
		$evidence->validate( $id, 'oracle' );
	}
	return $response;
}

/**
 * Model pre-existing serialized provider data, not a supported metadata write.
 * Real providers often sanitize new array writes to "". Preserve their hooks and
 * seed only this run's owned row directly; every subsequent read still passes
 * through the real permission/ability/MCP stack with no authorization overrides.
 */
function wstm108_seed_legacy_map( int $id, string $key, string $run ): void {
	global $wpdb;
	$post = get_post( $id );
	wstm108_assert( $post && 0 === strpos( $post->post_name, $run . '-' ), 'Legacy fixture must belong to this run.' );
	update_post_meta( $id, $key, 'WSTM108 legacy stored map' );
	$meta_id = $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id LIMIT 1", $id, $key ) );
	wstm108_assert( $meta_id > 0, 'Cannot locate owned legacy metadata row.' );
	$written = $wpdb->update( $wpdb->postmeta, array( 'meta_value' => maybe_serialize( wstm108_nested() ) ), array( 'meta_id' => (int) $meta_id, 'post_id' => $id, 'meta_key' => $key ), array( '%s' ), array( '%d', '%d', '%s' ) );
	wstm108_assert( 1 === $written, 'Cannot seed the owned legacy metadata map.' );
	wp_cache_delete( $id, 'post_meta' );
	wstm108_assert( wstm108_nested() === get_post_meta( $id, $key, true ), 'Legacy map fixture did not round-trip through real core storage.' );
}

/**
 * Availability is observed from native per-key checks at the HTTP boundary. Expected
 * record values/shapes still come only from core storage and this frozen oracle.
 * No auth hooks are replaced or permissions granted to force a passing result.
 */
function wstm108_expected_provider( int $id, string $provider, array $readable ): array {
	$p = get_post( $id );
	$metadata = array();
	$raw = array();
	$unavailable = array();
	foreach ( wstm108_provider_keys( $provider ) as $field => $key ) {
		if ( ! ( $readable[ $key ] ?? false ) ) {
			$unavailable[ $field ] = wstm108_unavailable();
			continue;
		}
		$value = get_post_meta( $id, $key, true );
		$normalized = '' === $value ? null : $value;
		if ( '' !== $value && in_array( $field, array( 'seo_score', 'readability_score', 'inclusive_language_score', 'primary_category' ), true ) ) {
			$normalized = (int) $value;
		}
		if ( '' !== $value && in_array( $field, array( 'cornerstone', 'robots_noindex', 'robots_nofollow', 'robots_noimageindex', 'robots_noarchive', 'robots_nosnippet', 'news_sitemap_disabled', 'video_sitemap_disabled' ), true ) ) {
			$normalized = rest_sanitize_boolean( $value );
		}
		$metadata[ $field ] = $normalized;
		$raw[ $field ] = array( 'key' => $key, 'value' => $value );
	}
	$result = array(
		$provider . '_active' => true, 'post_id' => $id, 'post_type' => $p->post_type,
		'title' => $p->post_title, 'url' => get_permalink( $id ),
		'metadata' => $metadata, 'raw_meta' => $raw, 'unavailable_fields' => $unavailable,
	);
	if ( 'yoast' === $provider ) {
		$result['generated_head'] = array( 'available' => false, 'error' => array(
			'code' => 'unsupported', 'reason' => 'key_authorization_unavailable',
			'message' => 'Opaque generated head output cannot enforce per-key authorization.', 'details' => (object) array(),
		) );
	}
	return $result;
}

function wstm108_expected_metrics( int $id, array $readable, array $providers ): array {
	$p = get_post( $id );
	$fields = array(
		'yoast_meta_description' => '_yoast_wpseo_metadesc', 'seopress_meta_description' => '_seopress_titles_desc',
		'yoast_focus_keyword' => '_yoast_wpseo_focuskw', 'seopress_focus_keywords' => '_seopress_analysis_target_kw',
	);
	$data = array( 'title' => $p->post_title, 'url' => get_permalink( $id ), 'word_count' => str_word_count( wp_strip_all_tags( $p->post_content ) ), 'title_length' => mb_strlen( $p->post_title ) );
	foreach ( $fields as $field => $key ) {
		if ( $readable[ $key ] ?? false ) {
			$data[ $field ] = get_post_meta( $id, $key, true );
		}
	}
	foreach ( array( 'meta' => array( 'yoast_meta_description', 'seopress_meta_description' ), 'focus' => array( 'yoast_focus_keyword', 'seopress_focus_keywords' ) ) as $kind => $pair ) {
		$first = $data[ $pair[0] ] ?? '';
		$second = $data[ $pair[1] ] ?? '';
		if ( '' !== $first || '' !== $second || ( array_key_exists( $pair[0], $data ) && array_key_exists( $pair[1], $data ) ) ) {
			$data[ 'seo_provider_' . $kind . '_source' ] = '' !== $first ? 'yoast' : ( '' !== $second ? 'seopress' : null );
		}
	}
	$data['seo_plugins'] = array( 'yoast_active' => $providers['yoast'], 'seopress_active' => $providers['seopress'] );
	// The fixture intentionally contains no img or a elements.
	$data['images_without_alt'] = 0;
	$data['internal_links'] = 0;
	$data['external_links'] = 0;
	$data['slug'] = $p->post_name;
	return $data;
}

$summary = array(
	'run' => $run, 'wordpress' => get_bloginfo( 'version' ), 'php' => PHP_VERSION,
	'binding' => $context['binding'], 'stage_context_sha256' => $context_file['sha256'],
	'actual_files' => $actual_files, 'actual_runtime' => $actual_runtime, 'actors' => array(), 'invoked_boundaries' => array(),
	'completed' => false, 'cleanup_complete' => false,
	'runner_sha256' => hash_file( 'sha256', __FILE__ ), 'fixture_sha256' => hash_file( 'sha256', __DIR__ . '/untrusted-content-fixture.php' ),
	'evidence_sha256' => hash_file( 'sha256', __DIR__ . '/untrusted-content-evidence.php' ),
	'status' => 'in_progress', 'passed' => 0, 'failed' => 0, 'cases' => array(), 'cleanup' => array(), 'blocked' => array(),
	'raw_http' => basename( $artifact ) . '.http.jsonl',
);
$clients = array();
$users = array();
$passwords = array();
$old_user = get_current_user_id();
$native_names = Wstm108_Plan::native_from_manifest( __DIR__ . '/abilities-manifest.json' );
$summary['expected_labels'] = Wstm108_Plan::labels( $native_names );
$summary['boundaries'] = Wstm108_Plan::BOUNDARIES;
$evidence->save( $summary );

try {
	wstm108_assert( post_type_exists( 'wstm108_record' ), 'Install the opted-in companion MU fixture before running.' );
	wstm108_assert( function_exists( 'wp_get_abilities' ) && class_exists( 'WP_Application_Passwords' ), 'Core Abilities API and application passwords are required.' );
	$registered_abilities = array();
	foreach ( wp_get_abilities() as $ability ) {
		$name = $ability->get_name();
		if ( 0 === strpos( $name, 'webmastery-site-toolkit-for-mcp/' ) && false === strpos( $name, '/wstm118-' ) ) {
			wstm108_assert( ! isset( $registered_abilities[ $name ] ), 'Duplicate registered ability identity.' );
			$registered_abilities[ $name ] = $ability;
		}
	}
	ksort( $registered_abilities, SORT_STRING );
	wstm108_assert( Wstm108_Plan::abilities( $native_names ) === array_keys( $registered_abilities ), 'Actual registration differs from native inventory plus the five owned CPT abilities.' );
	foreach ( get_plugins() as $path => $plugin ) {
		if ( false !== strpos( $path, 'mcp-adapter' ) ) {
			$summary['adapter'] = array( 'plugin' => $path, 'version' => $plugin['Version'] );
		}
	}
	wstm108_assert( in_array( $summary['adapter']['version'] ?? null, array( '0.6.1', '0.7.0', '0.7.1', '0.7.2', '0.7.3', '0.7.4' ), true ), 'This proof only admits Adapter versions 0.6.1, 0.7.0, 0.7.1, 0.7.2, 0.7.3 or 0.7.4. All runtime assertions must pass.' );
	$summary['providers'] = array(
		'yoast' => defined( 'WPSEO_VERSION' ) || defined( 'WPSEO_FILE' ) || class_exists( 'WPSEO_Options' ) || function_exists( 'wpseo_init' ),
		'seopress' => defined( 'SEOPRESS_VERSION' ) || defined( 'SEOPRESS_PRO_VERSION' ) || class_exists( 'SEOPress' ) || function_exists( 'seopress_activation' ) || in_array( 'wp-seopress/seopress.php', (array) get_option( 'active_plugins', array() ), true ),
	);
	wstm108_assert( true === $summary['providers']['yoast'] && true === $summary['providers']['seopress'], 'Both actual providers must be active before proof actors or credentials.' );
	$payload = wstm108_payload();
	$content = '<!-- wp:paragraph ' . wp_json_encode( array( 'wstm108' => wstm108_nested(), 'untrusted_fields' => array( 'literal stored block attribute' ) ) ) . ' --><p>' . esc_html( $payload ) . '</p><!-- /wp:paragraph -->';
	foreach ( array( 'administrator', 'subscriber', 'reader' ) as $role ) {
		$login = $run . '-' . $role;
		wstm108_assert( false === username_exists( $login ), 'Unique actor name unexpectedly exists.' );
		$resources->intent( 'user', array( 'role' => $role ) );
		$id = wp_insert_user( array(
			'user_login' => $login, 'user_pass' => wp_generate_password( 40 ), 'user_email' => $login . '@example.test',
			'role' => 'reader' === $role ? 'subscriber' : $role, 'display_name' => wp_slash( $payload ),
			'user_nicename' => $login, 'user_url' => 'https://example.test/' . $run . '?literal=%22%5C%E9%9B%AA',
			'meta_input' => array( 'wstm108_owner' => $context['binding']['owner'] ),
		) );
		wstm108_assert( ! is_wp_error( $id ) && $id > 0, 'Cannot create unique proof actor.' );
		$users[ $role ] = (int) $id;
		$resources->user_created( $role, (int) $id );
		if ( 'administrator' === $role ) {
			// Core may require the explicit primitive as well as object ownership.
			( new WP_User( $id ) )->add_cap( 'edit_post_meta' );
		}
		if ( 'reader' === $role ) {
			// Per-owned-user capability only; no global role mutation or auth bypass.
			( new WP_User( $id ) )->add_cap( 'list_users' );
		}
		$resources->user( $role, (int) $id );
		$actor = new WP_User( $id );
		wstm108_assert( $actor->display_name === $payload, 'Native actor display name differs from original fixture bytes.' );
		$summary['actors'][ $role ] = array( 'id' => (int) $id, 'roles' => array_values( $actor->roles ), 'caps' => (object) $actor->allcaps );
		update_user_meta( $id, 'last_login', wp_slash( $payload ) );
		wp_cache_delete( (int) $id, 'user_meta' );
		wstm108_assert( array( $payload ) === get_user_meta( $id, 'last_login', false ), 'Native last-login seed differs from original fixture bytes.' );
		$credential_name = wstm108_credential_name( $run );
		$resources->intent( 'password', array( 'id' => (int) $id, 'name' => $credential_name ) );
		$created = WP_Application_Passwords::create_new_application_password( $id, array( 'name' => wp_slash( $credential_name ) ) );
		wstm108_assert( ! is_wp_error( $created ), 'Cannot create owned application password.' );
		$passwords[ $id ] = $created[1]['uuid'];
		$evidence->secret( $created[0] );
		$resources->password( (int) $id, $created[1]['uuid'], $credential_name );
		foreach ( array( false, true ) as $individual ) {
			$boundary = $individual ? 'individual' : 'gateway';
			$resources->intent( 'session', array( 'id' => (int) $id, 'boundary' => $boundary ) );
			$client = new Wstm108_Transport(
				$individual, $login, $created[0], $evidence, $role, $run . ':' . $boundary . ':' . $role,
				static function ( string $session ) use ( $resources, $id, $boundary ): void {
					$resources->session( (int) $id, $session, $boundary );
				}
			);
			$clients[ $client->label ] = $client;
			$client->initialize();
			$summary['catalogs'][ $client->label ] = $client->tools;
		}
		unset( $created );
	}
	wp_set_current_user( $users['administrator'] );
	$gateway = $clients['gateway:administrator'];
	$individual = $clients['individual:administrator'];
	wstm108_assert( 3 === count( $gateway->tools ), 'Default gateway catalog is expected to contain exactly three adapter tools, not individual plugin annotations.' );

	foreach ( $registered_abilities as $ability ) {
		$name = $ability->get_name();
		$registered = array(
			'name' => $name, 'label' => $ability->get_label(), 'description' => $ability->get_description(),
			'input_schema' => $ability->get_input_schema(), 'output_schema' => $ability->get_output_schema(),
			'meta' => $ability->get_meta(),
		);
		$summary['registered'][ $name ] = $registered;
		wstm108_case( 'annotations:' . $name, static function ( &$case ) use ( $individual, $gateway, $registered, $name ): void {
			$tool = $individual->descriptor( $name );
			$case['descriptor'] = $tool;
			foreach ( array( 'readonly' => 'readOnlyHint', 'destructive' => 'destructiveHint', 'idempotent' => 'idempotentHint' ) as $source => $wire ) {
				wstm108_assert( is_bool( $registered['meta']['annotations'][ $source ] ?? null ), 'Registered annotation missing.' );
				wstm108_assert( $registered['meta']['annotations'][ $source ] === ( $tool->annotations->$wire ?? null ), 'Emitted ' . $wire . ' changed.' );
			}
			if ( 'webmastery-site-toolkit-for-mcp/bulk-publish-posts' === $name ) {
				wstm108_assert( true === $tool->annotations->destructiveHint, 'Accepted guarded bulk-publish destructive hint must remain true.' );
			}
			wstm108_assert( trim( $registered['label'] ) === ( $tool->title ?? null ), 'Emitted title changed.' );
			wstm108_assert( ( $registered['meta']['annotations']['title'] ?? trim( $registered['label'] ) ) === ( $tool->annotations->title ?? null ), 'Emitted annotation title changed.' );
			$info = $gateway->info( $name );
			$case['get_info'] = $info;
			$wire = $info['result']->structuredContent ?? json_decode( $info['result']->content[0]->text ?? '', false, 512, JSON_THROW_ON_ERROR );
			wstm108_assert( $name === ( $wire->name ?? null ), 'Gateway get-info lost ability identity.' );
			wstm108_assert( wstm108_wire_canonical( (object) $registered['meta']['annotations'] ) === wstm108_wire_canonical( $wire->meta->annotations ?? null ), 'Gateway get-info changed registered annotations.' );
		}, $summary, $evidence, $artifact );
	}

	// Discover the dynamic CPT ability names from the actual list-post-types result.
	$types_case = array();
	$types = wstm108_success( $gateway, 'list-post-types', array(), $types_case );
	$cpt = array_values( array_filter( $types->items, static fn( $item ) => 'wstm108_record' === ( $item->name ?? $item->slug ?? '' ) ) );
	wstm108_assert( 1 === count( $cpt ), 'Owned CPT not discoverable through list-post-types.' );
	$cpt_names = get_object_vars( $cpt[0]->abilities );
	$post_ids = array();
	foreach ( array( 'post', 'page', 'wstm108_record' ) as $type ) {
		$resources->intent( 'post', array( 'author' => $users['administrator'], 'type' => $type, 'slug' => $run . '-' . $type, 'parent' => 0 ) );
		$id = wp_insert_post( wp_slash( array(
			'post_type' => $type, 'post_status' => 'draft', 'post_title' => $run . ' ' . $payload,
			'post_content' => $content, 'post_excerpt' => $payload, 'post_name' => $run . '-' . $type,
			'post_author' => $users['administrator'],
		) ), true );
		wstm108_assert( ! is_wp_error( $id ) && $id > 0, 'Cannot seed owned content.' );
		$resources->post( (int) $id );
		$post_ids[ $type ] = (int) $id;
		$resources->intent( 'mutation', array( 'resource' => 'post', 'id' => (int) $id ) );
		update_post_meta( $id, 'wstm108_payload', wp_slash( wstm108_nested() ) );
		wp_save_post_revision( $id );
	}
	$post_id = $post_ids['post'];
	$resources->intent( 'comment', array( 'author' => $users['administrator'], 'post' => $post_id, 'parent' => 0 ) );
	$comment_id = wp_insert_comment( wp_slash( array(
		'comment_post_ID' => $post_id, 'comment_content' => '<p>' . esc_html( $payload ) . '</p>',
		'comment_author' => $payload, 'comment_author_email' => $run . '@example.test',
		'comment_author_url' => 'https://example.test/' . $run, 'comment_approved' => '1', 'user_id' => $users['administrator'],
	) ) );
	wstm108_assert( $comment_id > 0, 'Cannot seed comment.' );
	$resources->comment( (int) $comment_id );
	$product->wordpress();
	$upload_base = Wstm108_Files::native_upload_base( $context['wordpress_root'],
		static fn( bool $create ): array => wp_upload_dir( null, $create, true ) );
	$upload_directory = $resources->create_upload_directory( $upload_base );
	$file = $upload_directory . '/' . $run . '-雪.png';
	$image = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9ZQmcAAAAASUVORK5CYII=', true );
	wstm108_assert( is_string( $image ), 'Invalid owned PNG fixture.' );
	$resources->intent( 'file', array( 'path' => $file, 'sha256' => hash( 'sha256', $image ) ) );
	Wstm108_Files::create( $file, $image, true );
	$resources->file( $file );
	$resources->intent( 'post', array( 'author' => $users['administrator'], 'type' => 'attachment', 'slug' => sanitize_title( $run . ' ' . $payload ), 'parent' => $post_id ) );
	$media_id = wp_insert_attachment( wp_slash( array(
		'post_title' => $run . ' ' . $payload, 'post_excerpt' => $payload, 'post_mime_type' => 'image/png',
		'post_status' => 'inherit', 'post_author' => $users['administrator'],
	) ), $file, $post_id, true );
	wstm108_assert( ! is_wp_error( $media_id ) && $media_id > 0, 'Cannot seed media.' );
	$resources->post( (int) $media_id );
	$resources->intent( 'mutation', array( 'resource' => 'post', 'id' => (int) $media_id ) );
	update_post_meta( $media_id, '_wp_attachment_image_alt', wp_slash( $payload ) );
	wp_update_attachment_metadata( $media_id, array( 'width' => 1, 'height' => 1, 'file' => ltrim( substr( $file, strlen( $upload_base ) ), '/' ) ) );

	// Seed only owned post metadata. Existing provider registrations/auth remain intact.
	$resources->intent( 'mutation', array( 'resource' => 'post', 'id' => $post_id ) );
	foreach ( array( 'yoast', 'seopress' ) as $provider ) {
		foreach ( wstm108_provider_keys( $provider ) as $field => $key ) {
			$value = in_array( $field, array( 'seo_score', 'readability_score', 'inclusive_language_score', 'primary_category' ), true ) ? '42' : $payload;
			update_post_meta( $post_id, $key, wp_slash( $value ) );
		}
	}

	foreach ( array( 'gateway', 'individual' ) as $boundary ) {
		$summary['invoked_boundaries'][] = $boundary;
		$client = $clients[ $boundary . ':administrator' ];
		wp_set_current_user( $users['administrator'] );
		foreach ( $post_ids as $type => $id ) {
			$names = 'wstm108_record' === $type ? array_map( static fn( $name ) => substr( $name, strlen( 'webmastery-site-toolkit-for-mcp/' ) ), $cpt_names ) : array( 'get' => 'get-' . $type, 'list' => 'list-' . ( 'post' === $type ? 'posts' : 'pages' ), 'create' => 'create-' . $type, 'update' => 'update-' . $type );
			foreach ( array( 'get', 'list', 'update', 'create' ) as $operation ) {
				wstm108_case( "{$boundary}:{$type}:{$operation}", static function ( &$case ) use ( $client, $id, $type, $operation, $names, $run, $content, $payload, $resources, $users ): void {
					$id_key = 'wstm108_record' === $type ? 'id' : $type . '_id';
					$input = 'list' === $operation ? array( 'search' => $run, 'per_page' => 100, 'fields' => 'full' ) : array( $id_key => $id );
					if ( 'create' === $operation ) {
						$input = array( 'title' => $run . ' ' . $payload, 'content' => $content, 'excerpt' => $payload, 'status' => 'draft', 'slug' => $run . '-created-' . $type );
						$resources->intent( 'post', array( 'author' => $users['administrator'], 'type' => $type, 'slug' => $input['slug'], 'parent' => 0 ) );
					} elseif ( 'update' === $operation ) {
						$input['content'] = $content;
						$input['excerpt'] = $payload;
						$resources->intent( 'mutation', array( 'resource' => 'post', 'id' => (int) $id ) );
					}
					$data = wstm108_success( $client, $names[ $operation ], $input, $case );
					$target = 'create' === $operation ? (int) ( $data->id ?? 0 ) : $id;
					if ( 'create' === $operation && $target ) {
						$resources->post( $target );
					}
					wstm108_assert( $target > 0, 'Create response lacks owned ID.' );
					wstm108_refresh( $target );
					$actual = 'list' === $operation ? wstm108_find_record( $data->items, $id ) : $data;
					$expected = wstm108_expected_post( $target );
					$case['expected'] = $expected;
					wstm108_compare_record( $actual, $expected, 'post' );
				}, $summary, $evidence, $artifact );
			}
			foreach ( array( 'summary-default' => null, 'summary-explicit' => 'summary' ) as $label => $projection ) {
				wstm108_case( "{$boundary}:{$type}:list:{$label}", static function ( &$case ) use ( $client, $id, $names, $run, $projection ): void {
					$input = array( 'search' => $run, 'per_page' => 100 );
					if ( null !== $projection ) { $input['fields'] = $projection; }
					$data = wstm108_success( $client, $names['list'], $input, $case );
					$actual = wstm108_find_record( $data->items, $id );
					wstm108_refresh( $id );
					$expected = wstm108_expected_post( $id );
					unset( $expected['content'] );
					$case['expected'] = $expected;
					wstm108_assert( ! property_exists( $actual, 'content' ), 'Summary disclosed full content.' );
					wstm108_compare_record( $actual, $expected, 'post' );
				}, $summary, $evidence, $artifact );
			}
		}
		wstm108_case( "{$boundary}:blocks", static function ( &$case ) use ( $client, $post_id ): void {
			$data = wstm108_success( $client, 'list-content-blocks', array( 'content_id' => $post_id, 'content_type' => 'post' ), $case );
			wstm108_refresh( $post_id );
			$expected = wstm108_expected_blocks( get_post_field( 'post_content', $post_id ) );
			$case['expected'] = $expected;
			wstm108_assert( count( $expected ) === count( $data->blocks ), 'Block count changed.' );
			foreach ( $expected as $i => $record ) {
				wstm108_compare_record( $data->blocks[ $i ], $record, 'block' );
			}
		}, $summary, $evidence, $artifact );
		wstm108_case( "{$boundary}:patch-content-block", static function ( &$case ) use ( $client, $post_id, $content, $resources ): void {
			wstm108_refresh( $post_id );
			$before = get_post_field( 'post_content', $post_id );
			$blocks = wstm108_expected_blocks( $before );
			$resources->intent( 'mutation', array( 'resource' => 'post', 'id' => $post_id ) );
			$data = wstm108_success( $client, 'patch-content-block', array(
				'content_id' => $post_id, 'content_type' => 'post', 'target_type' => 'block_path',
				'block_path' => '0', 'replacement_content' => $content,
				'expected_block_hash' => $blocks[0]['hash'], 'expected_content_hash' => hash( 'sha256', $before ),
			), $case );
			wstm108_refresh( $post_id );
			$after = get_post_field( 'post_content', $post_id );
			$after_blocks = wstm108_expected_blocks( $after );
			$case['semantic'] = array( 'schema' => 'wstm108-semantic-replay-v1', 'before' => $before, 'after' => $after,
				'blocks_before' => $blocks, 'blocks_after' => $after_blocks );
			$expected = array(
				'id' => $post_id, 'type' => 'post', 'target' => array( 'type' => 'block_path', 'block_path' => '0' ),
				'block_hash_before' => $blocks[0]['hash'], 'block_hash_after' => $after_blocks[0]['hash'],
				'content_hash_before' => hash( 'sha256', $before ), 'content_hash_after' => hash( 'sha256', $after ),
				'content' => $after,
			);
			$case['expected'] = $expected;
			wstm108_compare_record( $data, $expected, 'content-patch' );
		}, $summary, $evidence, $artifact );
		foreach ( array( 'exact', 'heading' ) as $target_type ) {
			wstm108_case( "{$boundary}:patch-post-content:{$target_type}", static function ( &$case ) use ( $client, $boundary, $target_type, $run, $payload, $content, $resources, $users ): void {
				$body = '<!-- wp:heading {"level":2} --><h2>' . esc_html( $payload ) . '</h2><!-- /wp:heading -->' . $content;
				$resources->intent( 'post', array( 'author' => $users['administrator'], 'type' => 'page', 'slug' => $run . '-patch-' . $boundary . '-' . $target_type, 'parent' => 0 ) );
				$id = wp_insert_post( wp_slash( array(
					'post_type' => 'page', 'post_status' => 'draft', 'post_title' => $run . ' patch fixture',
					'post_name' => $run . '-patch-' . $boundary . '-' . $target_type, 'post_content' => $body,
				) ), true );
				wstm108_assert( ! is_wp_error( $id ) && $id > 0, 'Cannot create owned patch target.' );
				$resources->post( (int) $id );
				$before = get_post_field( 'post_content', $id );
				$input = array(
					'post_id' => $id, 'content_type' => 'page', 'target_type' => $target_type,
					'replacement_content' => $content, 'expected_content_hash' => hash( 'sha256', $before ),
				);
				$expected_target = array( 'type' => $target_type );
				if ( 'heading' === $target_type ) {
					$input['heading_text'] = $payload;
					$expected_target['heading_text'] = $payload;
					$expected_target['heading_level'] = 2;
				} else {
					$input['old_content'] = $before;
					$input['replacement_content'] = $before;
				}
				$resources->intent( 'mutation', array( 'resource' => 'post', 'id' => (int) $id ) );
				$data = wstm108_success( $client, 'patch-post-content', $input, $case );
				wstm108_refresh( $id );
				$expected_post = wstm108_expected_post( $id );
				wstm108_compare_record( $data->target, $expected_target, 'patch-target' );
				wstm108_compare_record( $data->post, $expected_post, 'post' );
				$data = clone $data;
				$data->target = clone $data->target;
				$data->post = clone $data->post;
				unset( $data->target->untrusted_fields, $data->post->untrusted_fields );
				$expected = array(
					'id' => $id, 'type' => 'page', 'target' => $expected_target,
					'replaced_blocks' => 'heading' === $target_type ? 1 : null,
					'content_hash_before' => hash( 'sha256', $before ),
					'content_hash_after' => hash( 'sha256', $expected_post['content'] ), 'post' => $expected_post,
				);
				$case['expected'] = $expected;
				wstm108_assert( wstm108_wire_canonical( (object) $expected ) === wstm108_wire_canonical( $data ), 'Full patch response shape changed beyond the two explicit markers.' );
			}, $summary, $evidence, $artifact );
		}
		foreach ( array( 'post', 'page' ) as $type ) {
			$id = $post_ids[ $type ];
			wstm108_case( "{$boundary}:{$type}:revisions", static function ( &$case ) use ( $client, $id, $resources ): void {
				$data = wstm108_success( $client, 'list-revisions', array( 'post_id' => $id, 'per_page' => 100, 'fields' => 'full' ), $case );
				wstm108_assert( ! empty( $data->revisions ), 'No real revisions were created.' );
				$expected_revisions = array();
				foreach ( $data->revisions as $revision ) {
					$expected = wstm108_expected_revision( $revision->id );
					$expected_revisions[] = $expected;
					wstm108_compare_record( $revision, $expected, 'revision' );
				}
				$resources->intent( 'mutation', array( 'resource' => 'post', 'id' => (int) $id ) );
				$restored = wstm108_success( $client, 'restore-revision', array( 'revision_id' => $data->revisions[0]->id ), $case );
				wstm108_refresh( $id );
				$expected_revision = wstm108_expected_revision( $data->revisions[0]->id );
				$expected_post = wstm108_expected_post( $id );
				$case['semantic'] = array( 'schema' => 'wstm108-semantic-replay-v1', 'revisions' => $expected_revisions,
					'revision' => $expected_revision, 'post' => $expected_post );
				wstm108_compare_record( $restored->revision, $expected_revision, 'revision' );
				wstm108_compare_record( $restored->post, $expected_post, 'post' );
			}, $summary, $evidence, $artifact );
		}
		foreach ( array( 'list', 'get', 'update' ) as $operation ) {
			wstm108_case( "{$boundary}:media:{$operation}", static function ( &$case ) use ( $client, $operation, $media_id, $run, $payload, $resources ): void {
				$input = 'list' === $operation ? array( 'search' => $run, 'per_page' => 100 ) : array( 'media_id' => (int) $media_id );
				if ( 'update' === $operation ) {
					$input['caption'] = $payload;
					$input['alt_text'] = $payload;
					$resources->intent( 'mutation', array( 'resource' => 'post', 'id' => (int) $media_id ) );
				}
				$data = wstm108_success( $client, $operation . '-media', $input, $case );
				wstm108_refresh( (int) $media_id );
				$expected = wstm108_expected_media( (int) $media_id );
				$case['expected'] = $expected;
				wstm108_compare_record( 'list' === $operation ? wstm108_find_record( $data->items, (int) $media_id ) : $data, $expected, 'media' );
			}, $summary, $evidence, $artifact );
		}
		foreach ( array( 'list', 'reply', 'update' ) as $operation ) {
			wstm108_case( "{$boundary}:comments:{$operation}", static function ( &$case ) use ( $client, $boundary, $operation, $post_id, $comment_id, $payload, $resources, $users ): void {
				$input = 'list' === $operation ? array( 'post_id' => $post_id, 'per_page' => 100 ) : array( 'comment_id' => (int) $comment_id, 'content' => '<p>' . esc_html( $operation . ' ' . $boundary . ' ' . $payload ) . '</p>' );
				if ( 'reply' === $operation ) {
					$resources->intent( 'comment', array( 'author' => $users['administrator'], 'post' => $post_id, 'parent' => (int) $comment_id ) );
				} elseif ( 'update' === $operation ) {
					$resources->intent( 'mutation', array( 'resource' => 'comment', 'id' => (int) $comment_id ) );
				}
				$data = wstm108_success( $client, $operation . ( 'list' === $operation ? '-comments' : '-comment' ), $input, $case );
				$id = 'reply' === $operation ? (int) $data->id : (int) $comment_id;
				if ( 'reply' === $operation ) {
					$resources->comment( $id );
				}
				clean_comment_cache( $id );
				$expected = wstm108_expected_comment( $id );
				$case['expected'] = $expected;
				wstm108_compare_record( 'list' === $operation ? wstm108_find_record( $data->items, $id ) : $data, $expected, 'comment' );
			}, $summary, $evidence, $artifact );
		}
		foreach ( array( 'administrator' => true, 'reader' => false ) as $actor => $private ) {
			foreach ( array( 'list', 'get' ) as $operation ) {
				wstm108_case( "{$boundary}:user:{$actor}:{$operation}", static function ( &$case ) use ( $clients, $boundary, $actor, $private, $operation, $users, $run ): void {
					$input = 'list' === $operation ? array( 'search' => $run, 'per_page' => 100 ) : array( 'user_id' => $users['administrator'] );
					$data = wstm108_success( $clients[ $boundary . ':' . $actor ], $operation . ( 'list' === $operation ? '-users' : '-user' ), $input, $case );
					$expected = wstm108_expected_user( $users['administrator'], $private );
					$case['expected'] = $expected;
					wstm108_compare_record( 'list' === $operation ? wstm108_find_record( $data->items, $users['administrator'] ) : $data, $expected, 'user' );
				}, $summary, $evidence, $artifact );
			}
		}
		wstm108_case( "{$boundary}:user-access-audit", static function ( &$case ) use ( $client, $users, $passwords, $payload ): void {
			$data = wstm108_success( $client, 'user-access-audit', array(), $case );
			$id = $users['administrator'];
			clean_user_cache( $id );
			$u = get_userdata( $id );
			$account = wstm108_find_record( $data->admin_accounts, $id );
			$expected_account = array( 'id' => $id, 'login' => $u->user_login, 'email' => $u->user_email, 'registered' => $u->user_registered, 'last_login' => $payload );
			wstm108_compare_record( $account, $expected_account, 'account' );
			$entry = WP_Application_Passwords::get_user_application_password( $id, $passwords[ $id ] );
			$last = $entry['last_used'] ?? null;
			$app = wstm108_find_record( $data->application_passwords, $id, 'user_id' );
			$expected_app = array( 'user_id' => $id, 'user_login' => $u->user_login, 'app_name' => $entry['name'], 'last_used' => is_numeric( $last ) ? gmdate( 'c', (int) $last ) : ( $last ?: null ) );
			$case['semantic'] = array( 'schema' => 'wstm108-semantic-replay-v1', 'account' => $expected_account, 'application' => $expected_app );
			wstm108_compare_record( $app, $expected_app, 'application' );
		}, $summary, $evidence, $artifact );

		wstm108_case( "{$boundary}:standalone-meta-read-update", static function ( &$case ) use ( $client, $post_id, $boundary, $resources ): void {
			wstm108_refresh( $post_id );
			$before = get_post_meta( $post_id, 'wstm108_payload', true );
			$data = wstm108_success( $client, 'get-post-meta', array( 'post_id' => $post_id, 'meta_key' => 'wstm108_payload' ), $case );
			$expected_read = array( 'post_id' => $post_id, 'meta' => array( 'wstm108_payload' => array( $before ) ) );
			wstm108_compare_record( $data, $expected_read, 'meta' );
			$value = wstm108_nested();
			$value['boundary'] = $boundary;
			$resources->intent( 'mutation', array( 'resource' => 'post', 'id' => $post_id ) );
			$data = wstm108_success( $client, 'update-post-meta', array( 'post_id' => $post_id, 'meta_key' => 'wstm108_payload', 'meta_value' => $value ), $case );
			$expected_update = array( 'post_id' => $post_id, 'meta_key' => 'wstm108_payload', 'updated' => true, 'previous_value' => $before, 'current_value' => $value );
			wstm108_compare_record( $data, $expected_update, 'meta-update' );
			wstm108_refresh( $post_id );
			$after = get_post_meta( $post_id, 'wstm108_payload', true );
			$case['semantic'] = array( 'schema' => 'wstm108-semantic-replay-v1', 'read' => $expected_read,
				'update' => $expected_update, 'before' => $before, 'value' => $value, 'after' => $after );
			wstm108_assert( $value === $after, 'Stored map changed or lost nested literal untrusted_fields.' );
		}, $summary, $evidence, $artifact );
		wstm108_case( "{$boundary}:standalone-meta-delete", static function ( &$case ) use ( $client, $post_id, $boundary, $resources ): void {
			$key = 'wstm108_delete_' . $boundary;
			$resources->intent( 'mutation', array( 'resource' => 'post', 'id' => $post_id ) );
			add_post_meta( $post_id, $key, wp_slash( wstm108_nested() ) );
			add_post_meta( $post_id, $key, wp_slash( wstm108_payload() ) );
			$before = get_post_meta( $post_id, $key, false );
			wstm108_assert( 2 === count( $before ), 'Owned delete fixture rows missing.' );
			$data = wstm108_success( $client, 'delete-post-meta', array( 'post_id' => $post_id, 'meta_key' => $key ), $case );
			$expected = array( 'post_id' => $post_id, 'meta_key' => $key, 'deleted_count' => 2 );
			$case['expected'] = $expected;
			wstm108_compare_record( $data, $expected, 'meta-delete' );
			wstm108_refresh( $post_id );
			$after = get_post_meta( $post_id, $key, false );
			$case['semantic'] = array( 'schema' => 'wstm108-semantic-replay-v1', 'before' => $before, 'after' => $after );
			wstm108_assert( array() === $after, 'Deleted owned metadata remains.' );
		}, $summary, $evidence, $artifact );

		// Seed legacy maps only after content mutations, avoiding provider indexers
		// interpreting those deliberately adversarial historical values as new input.
		$resources->intent( 'mutation', array( 'resource' => 'post', 'id' => $post_id ) );
		foreach ( array( 'yoast', 'seopress' ) as $provider ) {
			$keys = wstm108_provider_keys( $provider );
			foreach ( array( 'opengraph_title', 'twitter_title' ) as $field ) {
				wstm108_seed_legacy_map( $post_id, $keys[ $field ], $run );
			}
		}
		foreach ( array_unique( array_merge( array_values( wstm108_provider_keys( 'yoast' ) ), array_values( wstm108_provider_keys( 'seopress' ) ) ) ) as $key ) {
			wstm108_case( "{$boundary}:seo-key-policy:{$key}", static function ( &$case ) use ( $client, $post_id, $key ): void {
				$result = $client->execute( 'webmastery-site-toolkit-for-mcp/get-post-meta', array( 'post_id' => $post_id, 'meta_key' => $key ) );
				$case['response'] = $result;
				if ( true !== $result['success'] ) {
					wstm118_error_envelope( $result );
					wstm108_assert( 'forbidden' === $result['error']['code'], 'Unexpected SEO key error.' );
					return;
				}
				$expected = wstm108_expected_post_meta( $post_id, $key );
				$case['expected'] = $expected;
				wstm108_compare_record( $result['data'], $expected, 'meta' );
			}, $summary, $evidence, $artifact );
		}
		wstm108_case( "{$boundary}:seo-metrics", static function ( &$case ) use ( $client, $post_id, &$summary ): void {
			$data = wstm108_success( $client, 'seo-analyze-post', array( 'post_id' => $post_id ), $case );
			$readable = $client->native_readability( $post_id, array( '_yoast_wpseo_metadesc', '_seopress_titles_desc', '_yoast_wpseo_focuskw', '_seopress_analysis_target_kw' ) );
			$expected = wstm108_expected_metrics( $post_id, $readable, $summary['providers'] );
			$case['expected_metrics'] = $expected;
			$case['readable'] = $readable;
			$case['providers'] = $summary['providers'];
			wstm108_compare_record( $data->metrics, $expected, 'metrics' );
			foreach ( array_merge( $data->issues, $data->good ) as $finding ) {
				wstm108_assert( false === strpos( $finding->message, 'INERT TEST DATA' ), 'Stored SEO data was interpolated into an assessment message.' );
			}
		}, $summary, $evidence, $artifact );
		foreach ( array( 'yoast', 'seopress' ) as $provider ) {
			wstm108_case( "{$boundary}:{$provider}:metadata", static function ( &$case ) use ( $client, $post_id, $provider, &$summary ): void {
				$data = wstm108_success( $client, 'get-' . $provider . '-metadata', array( 'post_id' => $post_id ), $case );
				if ( ! $summary['providers'][ $provider ] ) {
					wstm108_assert( false === ( $data->{ $provider . '_active' } ?? null ) && ! isset( $data->metadata, $data->untrusted_fields ), 'Inactive provider emitted content.' );
					$summary['blocked'][ $provider ] = 'Real provider is not installed/active; active-provider proof remains pending.';
					return;
				}
				$readable = $client->native_readability( $post_id, array_values( wstm108_provider_keys( $provider ) ) );
				$expected = wstm108_expected_provider( $post_id, $provider, $readable );
				$case['expected'] = $expected;
				$case['readable'] = $readable;
				$case['providers'] = $summary['providers'];
				$case['nested_expected'] = wstm108_nested();
				wstm108_compare_record( $data, $expected, 'provider' );
				$keys = wstm108_provider_keys( $provider );
				wstm108_assert( ! empty( $readable[ $keys['opengraph_title'] ] ), 'Real provider nested-map key is not authorized; cannot prove preservation.' );
				wstm108_assert( wstm108_wire_canonical( wstm108_nested() ) === wstm108_wire_canonical( $data->metadata->opengraph_title ), 'Nested provider data did not survive storage and transport.' );
			}, $summary, $evidence, $artifact );
		}
		foreach ( array( 'get-seo-scores' => '_yoast_wpseo_linkdex', 'get-readability-scores' => '_yoast_wpseo_content_score' ) as $name => $key ) {
			wstm108_case( "{$boundary}:{$name}", static function ( &$case ) use ( $client, $name, $key, $post_id, &$summary ): void {
				$data = wstm108_success( $client, $name, array( 'post_type' => 'post', 'status' => 'draft', 'per_page' => 100 ), $case );
				if ( ! $summary['providers']['yoast'] ) {
					wstm108_assert( array() === $data->items && false === $data->yoast_active, 'Inactive scores emitted content.' );
					return;
				}
				$p = get_post( $post_id );
				$observations = $client->native_observations();
				foreach ( $observations as $record ) {
					wstm108_assert( $key === $record['key'], 'Score native observation key changed.' );
				}
				wstm108_assert( true === ( $observations[ wstm108_native_observation_key( get_current_user_id(), $post_id, $key ) ]['allowed'] ?? null ),
					'Owned score native observation missing or denied.' );
				$actual = wstm108_find_record( $data->items, $post_id, 'post_id' );
				$expected = array( 'post_id' => $post_id, 'title' => $p->post_title, 'url' => get_permalink( $post_id ), 'post_type' => 'post', 'modified_gmt' => $p->post_modified_gmt, 'score' => (int) get_post_meta( $post_id, $key, true ) );
				$case['expected'] = $expected;
				$case['providers'] = $summary['providers'];
				$case['score_key'] = $key;
				wstm108_compare_record( $actual, $expected, 'score' );
			}, $summary, $evidence, $artifact );
		}
		foreach ( array(
			'yoast_meta_description' => array( 'yoast', '_yoast_wpseo_metadesc' ),
			'seopress_meta_description' => array( 'seopress', '_seopress_titles_desc' ),
			'yoast_focus_keyword' => array( 'yoast', '_yoast_wpseo_focuskw' ),
			'seopress_focus_keywords' => array( 'seopress', '_seopress_analysis_target_kw' ),
		) as $field => list( $provider, $key ) ) {
			wstm108_case( "{$boundary}:seo-forbidden-read-trap:{$field}", static function ( &$case ) use ( $client, $post_id, $provider, $field, $key, &$summary ): void {
				$client->deny_read( $post_id, $key );
				try {
					$data = wstm108_success( $client, 'seo-analyze-post', array( 'post_id' => $post_id ), $case );
					$restricted = $client->native_readability( $post_id, array( '_yoast_wpseo_metadesc', '_seopress_titles_desc', '_yoast_wpseo_focuskw', '_seopress_analysis_target_kw' ) );
					$expected_metrics = wstm108_expected_metrics( $post_id, $restricted, $summary['providers'] );
					$case['readable'] = $restricted;
					$case['providers'] = $summary['providers'];
					$case['semantic'] = array( 'schema' => 'wstm108-semantic-replay-v1', 'field' => $field, 'key' => $key,
						'provider' => $provider, 'restricted' => $restricted, 'metrics' => $expected_metrics,
						'unavailable' => wstm108_unavailable(), 'metadata' => null );
					wstm108_compare_record( $data->metrics, $expected_metrics, 'metrics' );
					wstm108_assert( wstm108_wire_canonical( wstm108_unavailable() ) === wstm108_wire_canonical( $data->unavailable_fields->$field ), 'Unavailable field policy changed.' );
					if ( $summary['providers'][ $provider ] ) {
						$data = wstm108_success( $client, 'get-' . $provider . '-metadata', array( 'post_id' => $post_id ), $case );
						$provider_readable = $client->native_readability( $post_id, array_values( wstm108_provider_keys( $provider ) ) );
						$expected_provider = wstm108_expected_provider( $post_id, $provider, $provider_readable );
						$case['native_provider_readable'] = $provider_readable;
						$case['semantic']['metadata'] = $expected_provider;
						wstm108_compare_record( $data, $expected_provider, 'provider' );
					}
				} finally {
					$client->deny_read();
				}
			}, $summary, $evidence, $artifact );
		}
		wstm108_case( "{$boundary}:no-opaque-head", static function ( &$case ) use ( $client, $post_id ): void {
			$result = $client->execute( 'webmastery-site-toolkit-for-mcp/get-yoast-metadata', array( 'url' => get_permalink( $post_id ) ) );
			$case['response'] = $result;
			wstm118_error_envelope( $result );
			wstm108_assert( 'generated_head_key_authorization_unavailable' === $result['error']['reason'], 'Opaque head policy was restored or changed.' );
		}, $summary, $evidence, $artifact );
		wstm108_case( "{$boundary}:no-combined-seo-alias-write", static function ( &$case ) use ( $client, $post_id ): void {
			wstm108_refresh( $post_id );
			$before = get_post_meta( $post_id );
			$result = $client->execute( 'webmastery-site-toolkit-for-mcp/update-post', array( 'post_id' => $post_id, 'yoast_title' => 'MUST NOT WRITE' ) );
			$case['response'] = $result;
			wstm118_error_envelope( $result );
			wstm108_assert( 'metadata_requires_separate_call' === $result['error']['reason'], 'Combined alias-write policy changed.' );
			wstm108_refresh( $post_id );
			$after = get_post_meta( $post_id );
			$case['semantic'] = array( 'schema' => 'wstm108-semantic-replay-v1', 'before' => $before, 'after' => $after );
			wstm108_assert( $before === $after, 'Denied combined alias mutated metadata.' );
		}, $summary, $evidence, $artifact );
		wstm108_case( "{$boundary}:private-image-url-still-denied", static function ( &$case ) use ( $client ): void {
			$result = $client->execute( 'webmastery-site-toolkit-for-mcp/upload-image', array( 'image_url' => 'http://127.0.0.1/wstm108-must-not-fetch.png' ) );
			$case['response'] = $result;
			wstm118_error_envelope( $result );
			wstm108_assert( 'invalid_url' === $result['error']['reason'], 'Private-address image safety boundary changed.' );
		}, $summary, $evidence, $artifact );
		wstm108_case( "{$boundary}:seo-site-overview-records", static function ( &$case ) use ( $client, $evidence ): void {
			// Independently observe real disposable-site endpoints, without replacing
			// HTTP responses, changing home/siteurl, or trusting marker-derived values.
			$sitemap_url = home_url( '/sitemap_index.xml' );
			$robots_url = home_url( '/robots.txt' );
			$sitemap_head = wstm108_observe_http( 'HEAD', $sitemap_url, $evidence );
			$sitemap_ok = ! is_wp_error( $sitemap_head ) && 200 === wp_remote_retrieve_response_code( $sitemap_head );
			$expected_sitemap = array( 'url' => $sitemap_url, 'accessible' => $sitemap_ok );
			if ( $sitemap_ok ) {
				$body = wp_remote_retrieve_body( wstm108_observe_http( 'GET', $sitemap_url, $evidence ) );
				preg_match_all( '/<loc>(.*?)<\/loc>/i', $body, $matches );
				$expected_sitemap['entries'] = array_values( array_map( 'esc_url_raw', $matches[1] ?? array() ) );
				$expected_sitemap['entry_count'] = count( $expected_sitemap['entries'] );
			}
			$robots_head = wstm108_observe_http( 'HEAD', $robots_url, $evidence );
			$expected_robots = array( 'url' => $robots_url, 'accessible' => ! is_wp_error( $robots_head ) && 200 === wp_remote_retrieve_response_code( $robots_head ) );
			$case['expected'] = array( 'sitemap' => $expected_sitemap, 'robots_txt' => $expected_robots );
			$data = wstm108_success( $client, 'seo-site-overview', array(), $case );
			wstm108_compare_record( $data->sitemap, $expected_sitemap, 'sitemap' );
			wstm108_compare_record( $data->robots_txt, $expected_robots, 'robots' );
		}, $summary, $evidence, $artifact );

		$denials = array(
			array( 'get-post', array( 'post_id' => $post_id ) ), array( 'update-post', array( 'post_id' => $post_id, 'title' => 'must not write' ) ),
			array( 'get-page', array( 'page_id' => $post_ids['page'] ) ), array( substr( $cpt_names['get'], strlen( 'webmastery-site-toolkit-for-mcp/' ) ), array( 'id' => $post_ids['wstm108_record'] ) ),
			array( 'get-media', array( 'media_id' => (int) $media_id ) ), array( 'update-comment', array( 'comment_id' => (int) $comment_id, 'content' => 'must not write' ) ),
			array( 'get-user', array( 'user_id' => $users['administrator'] ) ), array( 'user-access-audit', array() ),
			array( 'get-post-meta', array( 'post_id' => $post_id, 'meta_key' => 'wstm108_payload' ) ),
			array( 'seo-analyze-post', array( 'post_id' => $post_id ) ), array( 'get-yoast-metadata', array( 'post_id' => $post_id ) ),
			array( 'get-seopress-metadata', array( 'post_id' => $post_id ) ),
			array( 'delete-post-meta', array( 'post_id' => $post_id, 'meta_key' => 'wstm108_payload' ) ),
			array( 'seo-site-overview', array() ),
		);
		foreach ( $denials as list( $name, $input ) ) {
			wstm108_case( "{$boundary}:subscriber-denied:{$name}", static function ( &$case ) use ( $clients, $boundary, $users, $name, $input, $post_id, $comment_id ): void {
				wstm108_refresh( $post_id );
				clean_comment_cache( $comment_id );
				$before = array( get_post( $post_id )->to_array(), (array) get_comment( $comment_id ) );
				wp_set_current_user( $users['subscriber'] );
				try {
					$ability = wp_get_ability( 'webmastery-site-toolkit-for-mcp/' . $name );
					$denied = $ability->check_permissions( $input );
					wstm108_assert( is_wp_error( $denied ), 'Core permission oracle unexpectedly allowed subscriber.' );
					$expected = wstm118_error_envelope( $denied );
					$result = $clients[ $boundary . ':subscriber' ]->execute( 'webmastery-site-toolkit-for-mcp/' . $name, $input );
					$case['expected'] = $expected;
					$case['response'] = $result;
					wstm108_assert( json_encode( $expected ) === json_encode( $result ), 'HTTP denial differs from unchanged canonical permission error.' );
					wstm108_assert( 'forbidden' === $result['error']['code'] && ! isset( $result['untrusted_fields'] ), 'Denial taxonomy or marker changed.' );
					wstm108_refresh( $post_id );
					clean_comment_cache( $comment_id );
					$after = array( get_post( $post_id )->to_array(), (array) get_comment( $comment_id ) );
					$case['semantic'] = array( 'schema' => 'wstm108-semantic-replay-v1', 'before' => $before, 'after' => $after );
					wstm108_assert( $before === $after, 'Denied call mutated owned records.' );
				} finally {
					wp_set_current_user( $users['administrator'] );
				}
			}, $summary, $evidence, $artifact );
		}
		$resources->intent( 'mutation', array( 'resource' => 'post', 'id' => $post_id ) );
		foreach ( array( 'yoast', 'seopress' ) as $provider ) {
			$keys = wstm108_provider_keys( $provider );
			foreach ( array( 'opengraph_title', 'twitter_title' ) as $field ) {
				update_post_meta( $post_id, $keys[ $field ], wp_slash( $payload ) );
			}
		}
	}
	Wstm108_Plan::validate_cases( $summary['cases'], $native_names );
	$summary['completed'] = true;
} catch ( Throwable $error ) {
	++$summary['failed'];
	$summary['fatal'] = $error->getMessage();
} finally {
	try {
		$resources->cleanup( $clients );
		$summary['resource_proof'] = $resources->proof();
		wstm108_assert( is_int( $summary['resource_proof']['failed'] ?? null ), 'Owned resource proof lacks a typed failure count.' );
		$summary['failed'] += $summary['resource_proof']['failed'];
		$summary['cleanup'] = $summary['resource_proof']['cleanup'];
		$summary['cleanup_complete'] = true === ( $summary['resource_proof']['cleanup_complete'] ?? null );
	} catch ( Throwable $error ) {
		++$summary['failed'];
		$summary['cleanup_complete'] = false;
		$summary['cleanup_error'] = $error->getMessage();
	}
	wp_set_current_user( $old_user );
	$summary['status'] = $summary['failed'] ? 'failed' : ( $summary['blocked'] ? 'incomplete' : 'passed' );
	try {
		$product->wordpress();
		$resources->verify_absent();
	} catch ( Throwable $error ) {
		++$summary['failed'];
		$summary['status'] = 'failed';
		$summary['wire_error'] = $error->getMessage();
	}
	try {
		$summary = $evidence->finalize( $summary, 'passed' === $summary['status'] && true === $summary['completed'] && true === $summary['cleanup_complete'] );
	} catch ( Throwable $error ) {
		++$summary['failed'];
		$summary['status'] = 'failed';
		$summary['evidence_error'] = $error->getMessage();
		error_log( 'WSTM108 Private evidence finalization refused: ' . $error->getMessage() );
	}
	Wstm108_Files::update( $verdict_path, $verdict, json_encode( array(
		'schema' => 'wstm-product-verdict-v1', 'context_sha256' => $product->sha256(), 'binding' => $product->binding(),
		'php' => PHP_VERSION, 'uid' => posix_geteuid(), 'status' => $summary['status'],
		'expected_labels' => $summary['expected_labels'], 'observed_labels' => array_column( $summary['cases'], 'label' ),
		'passed' => $summary['passed'], 'failed' => $summary['failed'], 'cleanup_complete' => $summary['cleanup_complete'],
		'exit' => 'passed' === $summary['status'] ? 0 : 1,
	), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR ) );
}

echo "WSTM108 {$summary['status']}: {$summary['passed']} passed; {$summary['failed']} failed.\n";
exit( 'passed' === $summary['status'] ? 0 : 1 );
