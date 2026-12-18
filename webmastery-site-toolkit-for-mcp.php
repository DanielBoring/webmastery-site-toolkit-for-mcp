<?php
/**
 * Plugin Name: Webmastery Site Toolkit for MCP
 * Plugin URI:  https://www.virtuallyboring.com/webmastery-site-toolkit-for-mcp/
 * Description: Adds site management abilities for MCP-powered WordPress workflows: posts, pages, custom post types, blocks and revisions, taxonomy, comments, media, content hygiene, plugins, themes, classic navigation menus, update overview, WP-Cron status, user lookup, site info, health, performance, backups, security, SEO analysis, broken link scan, webmaster verification, and optional Google Site Kit diagnostics.
 * Version:     3.2.2
 * Requires at least: 6.9
 * Requires PHP: 8.0
 * Author:      Daniel Boring
 * Author URI:  https://www.virtuallyboring.com
 * License:     GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: webmastery-site-toolkit-for-mcp
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/class-response.php';
require_once __DIR__ . '/includes/class-permissions.php';
require_once __DIR__ . '/includes/class-input.php';
require_once __DIR__ . '/includes/class-untrusted.php';
require_once __DIR__ . '/includes/class-list-query.php';
add_filter( 'wp_register_ability_args', [ Webmastery_MCP_Input::class, 'register_args' ], 20, 2 );
add_filter( 'wp_register_ability_args', [ Webmastery_MCP_Response::class, 'register_args' ], 10, 2 );
add_filter( 'mcp_adapter_tool_call_result', [ Webmastery_MCP_Response::class, 'mcp_result' ], 10, 4 );

// The Abilities API is in core since WordPress 6.9, so detect the MCP Adapter itself. Checking its
// main class (not a plugin basename) also recognizes an adapter bundled by another plugin.
add_action( 'admin_notices', function () {
	if ( ! class_exists( 'WP\MCP\Core\McpAdapter' ) && current_user_can( 'activate_plugins' ) ) {
		echo '<div class="notice notice-error"><p>' . wp_kses(
				sprintf(
					/* translators: %s: URL to MCP Adapter plugin page */
					__( '<strong>Webmastery Site Toolkit for MCP</strong> requires the <a href="%s">MCP Adapter</a> plugin to be installed and active.', 'webmastery-site-toolkit-for-mcp' ),
					'https://wordpress.org/plugins/mcp-adapter/'
				),
				[ 'strong' => [], 'a' => [ 'href' => [] ] ]
			) . '</p></div>';
	}
} );

// Register the webmastery-site-toolkit-for-mcp category before abilities are registered.
add_action( 'wp_abilities_api_categories_init', function () {
	wp_register_ability_category( 'webmastery-site-toolkit-for-mcp', [
		'label'       => 'Webmastery Site Toolkit for MCP',
		'description' => 'WordPress site management abilities registered by Webmastery Site Toolkit for MCP.',
	] );
} );

// Register abilities — wp_register_ability() only works inside wp_abilities_api_init.
add_action( 'wp_abilities_api_init', function () {
	require_once __DIR__ . '/includes/class-ability.php';
	require_once __DIR__ . '/includes/class-tool.php';
	require_once __DIR__ . '/includes/class-post-parent.php';
	require_once __DIR__ . '/includes/class-post-scheduling.php';
	require_once __DIR__ . '/includes/class-post-access.php';
	require_once __DIR__ . '/includes/class-post-content.php';
	require_once __DIR__ . '/includes/class-post-meta.php';
	require_once __DIR__ . '/includes/class-post-writes.php';
	require_once __DIR__ . '/includes/class-bulk-posts.php';
	require_once __DIR__ . '/includes/class-post-revisions.php';
	require_once __DIR__ . '/includes/class-featured-image.php';
	require_once __DIR__ . '/includes/class-content-patch.php';
	require_once __DIR__ . '/includes/class-links.php';
	require_once __DIR__ . '/includes/class-safe-http.php';
	require_once __DIR__ . '/includes/class-posts.php';
	require_once __DIR__ . '/includes/class-custom-post-types.php';
	require_once __DIR__ . '/includes/class-taxonomy.php';
	require_once __DIR__ . '/includes/class-comments.php';
	require_once __DIR__ . '/includes/class-media.php';
	require_once __DIR__ . '/includes/class-users.php';
	require_once __DIR__ . '/includes/class-site-info.php';
	require_once __DIR__ . '/includes/class-health.php';
	require_once __DIR__ . '/includes/class-database-health.php';
	require_once __DIR__ . '/includes/class-performance-status.php';
	require_once __DIR__ . '/includes/class-backup-status.php';
	require_once __DIR__ . '/includes/class-content-hygiene.php';
	require_once __DIR__ . '/includes/class-security.php';
	require_once __DIR__ . '/includes/class-seo.php';
	require_once __DIR__ . '/includes/class-site-kit.php';
	require_once __DIR__ . '/includes/class-webmaster-verification.php';
	require_once __DIR__ . '/includes/class-plugins.php';
	require_once __DIR__ . '/includes/class-themes.php';
	require_once __DIR__ . '/includes/class-updates.php';
	require_once __DIR__ . '/includes/class-cron.php';
	require_once __DIR__ . '/includes/class-menus.php';
	require_once __DIR__ . '/includes/class-link-scan.php';

	Webmastery_MCP_Posts::register();
	Webmastery_MCP_Custom_Post_Types::register();
	Webmastery_MCP_Taxonomy::register();
	Webmastery_MCP_Comments::register();
	Webmastery_MCP_Media::register();
	Webmastery_MCP_Users::register();
	Webmastery_MCP_Site_Info::register();
	Webmastery_MCP_Health::register();
	Webmastery_MCP_Database_Health::register();
	Webmastery_MCP_Performance_Status::register();
	Webmastery_MCP_Backup_Status::register();
	Webmastery_MCP_Content_Hygiene::register();
	Webmastery_MCP_Security::register();
	Webmastery_MCP_SEO::register();
	Webmastery_MCP_Site_Kit::register();
	Webmastery_MCP_Webmaster_Verification::register();
	Webmastery_MCP_Plugins::register();
	Webmastery_MCP_Themes::register();
	Webmastery_MCP_Updates::register();
	Webmastery_MCP_Cron::register();
	Webmastery_MCP_Menus::register();
	Webmastery_MCP_Link_Scan::register();
} );
