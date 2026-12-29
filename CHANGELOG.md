# Plugin Changelog

Plugin-facing changes to Webmastery Site Toolkit for MCP are tracked here. Release notes and version sections should include only changes that affect plugin users, MCP tool compatibility, WordPress behavior, or packaged plugin functionality.

Repository, CI, contributor, and GitHub platform changes are tracked separately in `.github/REPOSITORY_CHANGELOG.md`.

## Unreleased

### Fixed

- Image uploads now keep attachment metadata separate from the file fields
  sent to WordPress sideload filters. The existing size checks and the
  title, caption and alt text update still apply.

## 3.2.2

### Changed

- Count internal and external links in one pass during SEO analysis. Plugin
  listings now read update data once per list, and plugin audits calculate
  totals while building the results. Audits still fall back to other sources
  for compatibility details when an update record has an unexpected type.
- Share ability schemas, tool annotations and success responses across the
  plugin. Metadata checks reuse the fixed list of writable SEO fields while
  still checking the current user's permissions for each key.

### Fixed

- Preserve structured, redacted input errors on MCP Adapter 0.7.3 and 0.7.4
  and on WordPress 7.2 with Adapter 0.7.2. Native WordPress callers keep
  core sanitization and the original validation error.

## 3.2.1

### Fixed

- Restore structured, redacted MCP input errors for users on WordPress MCP Adapter 0.7.2. Native WordPress callers retain the original validation error.

## 3.2.0

### Added

- List Themes: a read-only ability for accounts that can switch themes
  (Administrator by default) that lists installed themes in stable, paged
  order with the active theme and its parent marked, child-theme parents,
  block-theme support, header version requirements and, only for accounts
  that can update themes, update availability from WordPress's cached update
  data (no remote request). On multisite only themes allowed for the current
  site are listed. Broken themes appear with their slug only. Theme names,
  versions and authors are marked as untrusted text; no paths, screenshots or
  descriptions are returned.
- Get Updates Overview: a read-only ability for accounts that can update
  WordPress core, plugins or themes (Administrator by default) that reports
  available core, plugin and theme updates from WordPress's cached update data
  in one call, with the time each cache was last refreshed. Sections the
  account lacks `update_core`, `update_plugins` or `update_themes` for are left
  out and named in `omitted_sections`. No update check or remote request is
  made, plugin and theme lists are capped at 100 items, plugin and theme names
  are marked as untrusted text, and no package URLs, download links or
  changelog text are returned.
- Get Cron Status: a read-only ability for Administrators (accounts with
  `manage_options`) that reports WP-Cron configuration (`DISABLE_WP_CRON`,
  `ALTERNATE_WP_CRON`, lock timeout), a summary of scheduled events (total,
  overdue, oldest overdue, seconds to the next event) and a paged list of
  scheduled events with hook, next run, schedule, interval and argument count,
  optionally only overdue events. An event counts as overdue when it is more
  than 60 seconds past due. It explains why scheduled posts, backups or update
  checks may be stuck. Nothing is run or rescheduled, event argument values are
  never returned (only how many), and hook and schedule names are marked as
  untrusted text.
- Navigation menus: three abilities for classic navigation menus (Appearance >
  Menus), all requiring `edit_theme_options` (Administrator by default). List
  menus returns each menu's name, item count and assigned theme locations, the
  theme's registered locations, and whether the theme supports classic menus
  or is a block theme. Get menu returns a menu's items in order (title, URL,
  type and linked object, parent, position, target, title attribute, classes,
  description). Items linking to a post the caller cannot read are listed with
  their title and URL withheld. Update menu item changes one existing item's
  label, custom-link URL, target, title attribute, description, classes,
  position or parent within the same menu, keeps every field you do not send,
  and returns the previous values so the change can be reverted. URLs are
  limited to http, https, mailto, tel and relative links (no `javascript:` or
  `data:`), parents are checked for cycles, and stored menu text is marked as
  untrusted. Block-theme Navigation blocks, creating or deleting menus and
  items, and assigning menus to locations are not covered.
- Rank Math and All in One SEO metadata: two read-only abilities that inspect
  a post's or page's SEO metadata from Rank Math or All in One SEO, next to the
  existing Yoast SEO and SEOPress inspections. They require permission to edit
  that post and return only normalized, allowlisted fields: SEO title,
  description, focus keyword(s), canonical URL, robots directives (as
  booleans), SEO score, pillar content, primary category and social titles,
  descriptions and image URLs. Rank Math fields also need key-level metadata
  permission; denied fields are left out and listed in `unavailable_fields`.
  All in One SEO data is read with one read-only query of that plugin's own
  per-post table, because its own loader can write; it works with 4.x and 5.x
  schemas and lists fields an older version does not store in
  `unavailable_fields`. Schema data, redirects, raw stored values and plugin
  settings are never returned, and stored text is marked as untrusted. When the
  plugin is not active the ability says so instead of reading anything.
- Broken link scan: checks the links in one post or page per call (requires
  permission to edit that post). Links to your own site are resolved without
  any HTTP request and reported as published, not published, trashed or
  deleted, or unresolved (archives and custom routes cannot be resolved
  offline); the title or ID of a linked post is never shown to a caller who
  cannot read it. Administrators can also check external links: the server
  sends a HEAD request (or a GET limited to 1 KB when HEAD is refused) with a
  plugin User-Agent and no cookies, credentials or referer, follows at most 3
  redirects, and reports ok, redirect, broken, client or server error,
  blocked or unreachable. External checks reuse the image upload's protection
  against requests to private, reserved or local addresses, including
  validated and pinned DNS answers for every redirect, and are bounded to 10
  requests, 2 per host and about 20 seconds per call, with an offset to
  continue. Nothing is cached and response bodies, redirect targets and IP
  addresses are never returned. Link URLs and anchor text are marked as
  untrusted. The readme gains an External services section describing these
  requests.

### Changed

- Security Audit adds baseline hardening checks, each reported once per audit
  from local data only: PHP branch security support (from a hardcoded table),
  `FORCE_SSL_ADMIN`, default `wp_` database prefix (never shows the prefix),
  inactive plugin and theme counts, theme updates from cached data, and a
  best-effort two-factor check. For the official Two-Factor plugin it counts
  administrators without a usable second factor using the plugin's own
  enrolled-and-available check and never names them; for other known
  two-factor plugins (including All-In-One Security) it reports that one is
  active without verifying enrollment. Existing checks are unchanged, but the
  additional findings change the fail, warn and pass counts in `summary`.
- Breaking: Backup Status no longer reports backups as configured when only
  Jetpack or ManageWP Worker is active. For those sites `backup_plugin_detected` is now
  `false` and the response warns that backup configuration could not be
  verified; each listed plugin includes a new `backup_verified` flag. Jetpack
  VaultPress Backup and Solid Backups (BackupBuddy) are now recognized.
- Backup Status reports more detail for two backup plugins: the last
  completed backup time for Solid Backups (BackupBuddy) and the saved backup
  schedule for WPvivid Backup & Migration. Each is read from one setting the
  plugin itself stores, checked for type and plausibility; nothing else from
  those settings is returned. Duplicator, All-in-One WP Migration, BlogVault,
  VaultPress and Jetpack VaultPress Backup keep `null` details because they do
  not store this information in a WordPress option, and Jetpack and ManageWP
  Worker stay unverified.
- List Categories and List Tags accept an optional `page` input so sites with
  more than 200 terms can be listed page by page. The response stays a plain
  list of terms; request the next page until fewer than `per_page` items return.

### Deprecated

- Plugin audit: `critical_updates` and `items[].critical_update` are
  deprecated and will be removed in 4.0.0. WordPress.org update data does not
  identify security releases, so these are empty or `false` unless a
  third-party update source sets a security flag; they do not mean that no
  security updates are pending. Use `updates_available_count` and
  `items[].update_available`. The response now lists both fields in a
  `deprecations` array.

### Fixed

- Site Health Check now runs every registered direct Site Health test,
  including newer core tests and tests added by plugins (up to 60 per call),
  and lists tests that failed to run in a new `errors` list instead of
  dropping them. The summary adds `errors` and `skipped` counts. Result text
  from plugins is marked untrusted and truncated to 4000 characters per field,
  and output printed by a test is discarded. Exception details are never returned.
- User Access Audit no longer warns about every administrator account; it
  warns only when a site has more than 3. On multisite it now reports network
  super admins (`super_admins`, `super_admin_count`) and includes their
  application passwords, listing passwords only for accounts whose
  application passwords the caller may list (core's `list_app_passwords`).
- Image uploads from a URL now connect only to the addresses that passed the
  private-address check, including after redirects, closing a DNS rebinding
  window between validation and download. The download uses WordPress's cURL
  transport whenever the cURL extension can carry it, so this also holds on
  hosts where WordPress would otherwise pick another transport, unless another
  component has explicitly selected a transport. Without a usable cURL, with
  another explicitly selected transport, or when WordPress sends the download
  through an HTTP proxy, uploads keep working as before but the connection is
  not pinned. The readme FAQ now states when the connection is pinned and when
  it is not, instead of saying the checks do not pin DNS.
- Calling a list or score ability without any input now runs it with its
  defaults instead of failing as invalid input before the permission check
  (List Posts, Pages, Media, Comments, Users, Categories, Tags, the custom
  post type lists, List Orphaned Media, List Posts Without Featured Image,
  List Stuck Scheduled Posts, SEO Scores and Readability Scores). Calls that send
  input behave as before.
- Fix the missing MCP Adapter admin notice, which never appeared on WordPress
  6.9+. It now detects the MCP Adapter itself (standalone or bundled by another
  plugin) instead of the Abilities API built into WordPress, and is shown only
  to users who can activate plugins.
- Security Audit always reports the WordPress core version check: up to date
  when cached update data shows no upgrade, and a warning that the status is
  unknown when cached update data is unavailable, instead of omitting the
  finding or claiming the site is up to date without evidence.
- Security Audit now checks all eight authentication keys and salts, and warns
  when any are missing or empty in `wp-config.php`. Key values are never shown.
- Plugin audit now reads "Tested up to" from WordPress's cached update data for
  up-to-date plugins and from each plugin's `readme.txt`, so potentially
  abandoned plugins are flagged even when no update is pending. Invalid version
  values are ignored.
- Backup status now reports the BackWPup last backup from each job's last run
  time only, instead of the largest date-like value anywhere in its settings.

## 3.1.0

### Added

- Add opt-in compact featured-image confirmations with previous/current IDs and
  a permission-guarded nullable URL. Full responses remain the default.
- Flag Classic content in List Content Blocks and guide partial edits to Patch
  Post Content without changing block values, hashes or permissions.

### Fixed

- Correct SEO Analyze Post link counts across bare/www hosts, HTTP/HTTPS,
  protocol-relative URLs and relative references. Compare complete hostnames
  and exclude non-web schemes from internal/external counts.

### Changed

- Add bounded schema field paths and failure reasons to invalid-input errors
  across native and MCP calls, without echoing input values or unknown keys.

- Default PageSpeed analysis to mobile when the strategy is omitted, including
  empty-input calls. Explicit desktop analysis and Site Kit permissions are unchanged.
- Explain Site Kit access denials with possible Dashboard sharing or Google
  sign-in/reauthentication causes, the dashboard sharing location, and authorized
  status/permission diagnostics. Preserve existing authorization and error
  privacy without extra diagnostic reads after denial.

- Breaking: default SEO and readability score audits to published posts/pages.
  Clients needing the previous scope must explicitly request `status:"any"`;
  specific status filters, permissions and bounded pagination are unchanged.
- Update the documentation links in `readme.txt` for the reorganized `docs/`
  folder (3.0 migration guide, MCP Adapter 0.7 assessment and agent threat
  model). The links on the 3.0.0 WordPress.org plugin page point to the old
  paths; this release updates the listing to the current paths.
- Point the `readme.txt` FAQ references for response format, untrusted result
  fields and Site Kit capability names to the new ability contracts reference
  and E2E guide, as direct links, instead of the repository README.

## 3.0.0

### Changed

- Retain candidate and cache-priming database failures when later native reads
  clear the last error. Return the safe upstream error and invalidate failed
  query generations without adding queries or rejecting stale warm-cache errors.
- Correct SEO and readability score records to mark the present score field as untrusted, including integer, zero and null values. Preserve score values, pagination, object/key permissions and denied-record omissions.
- Breaking: bound content, media, orphan-media, and score lists to candidate windows of at most 100 plus one lookahead ID. Replace exact filtered totals with explicit next-page continuation; empty authorized windows can still continue.
- Default post/page/custom-post-type and revision lists to summary projection, omitting content without changing excerpts or other stored values. Explicit full projection and existing get/write responses retain content.
- Identify untrusted stored fields on authorized content, revision, block, metadata, comment, media, user/audit, and SEO records without rewriting their values, types, markup or nested maps. Summary projections mark only retained fields; compact trash responses and canonical errors remain unmarked. Markers are defense-in-depth, not prompt-injection prevention or authorization.
- Batch candidate-specific featured-image and literal URL/GUID reference checks, preserving per-attachment known-use results and fail-closed media deletion even when forced.
- Reject overflowing pagination before querying and surface candidate/priming SQL failures instead of false empty results; invalidate the current site's post-query cache generation only on fresh SQL failures so retries do not reuse a cached failure.
- Preserve empty database health requests at Adapter permission preflight by applying the explicitly declared object-root default to omitted/null root input. Retain Administrator authorization, table-name redaction, strict raw callback checks and core normalization-filter ordering.
- Validate strict input types after core schema checks and before registered permission checks, so numeric-string IDs and boolean-like flags report input errors rather than permission denials. Preserve core lifecycle behavior, direct destructive preflight diagnostics, and real authorization failures.
- Breaking: close fixed-property ability input objects and reject unknown fields, invalid explicit nulls, coerced scalar types, and non-exact enum values before raw permission or execute callbacks. Preserve omitted defaults, intentional metadata/extension maps, and existing capability decisions.
- Reject any supplied parent field on built-in posts and nonhierarchical custom post types, including zero; retain hierarchical detach-to-zero, omission, and the existing parent authorization/type/cycle safeguards.
- Breaking: require explicit boolean confirmation for permanent media/category/tag deletion and both bulk post operations, including previews. Bound bulk inputs to 100 raw entries and process normalized duplicate IDs once.
- Add non-mutating bulk eligibility previews with would-act successes, unchanged authorization/status/trash safeguards, and an explicit preview marker; retain non-atomic per-item failure summaries.
- Refuse media deletion with known featured-image or literal content URL/GUID references unless explicitly forced. Reuse orphan-media reference checks, fail closed on scan errors even with force, and report known usage on successful deletion. Confirmation and force do not grant capabilities or prove human approval.
- Breaking: reject metadata containers and SEO aliases in post, page, and custom post type create/update requests before any mutation, including empty or null inputs. Migrate to draft creation, separate authorized metadata writes, then publication; these steps are not atomic.
- Enforce effective real-object metadata permissions in SEO inspection, analysis, and scores. Omit unavailable fields rather than exposing raw values or derived diagnostics; authorize score keys within bounded candidate windows without exact totals.
- Remove opaque generated Yoast head inspection and reject URL-only head requests. Limit site overview metadata observations to the first 100 published post/page IDs, reporting authorized sample counts rather than sitewide missing-metadata totals.
- Breaking: standardize ability failures on seven error categories with precise reasons, safe messages, and object-shaped details; error normalization itself keeps successful payloads and capability policies unchanged.
- Signal owned MCP gateway and individual-tool failures as tool errors with canonical JSON text, including early permission refusals. Preserve foreign tool behavior and document the Adapter's missing structured error support.
- Keep non-atomic bulk summaries while standardizing every per-item failure. Redact external diagnostics even when providers reuse familiar error codes.
- Breaking: database health reports use core logical table names and response-local opaque custom labels by default, with exact WordPress core-table classification. Explicit Administrator-only `include_table_names: true` opts into sending raw identifiers to the model provider; malformed flags are rejected before queries. Counts, byte sizes, ordering, and current-prefix query scope are unchanged.
- Normalize thrown execution and permission callback failures safely on WordPress 6.9 as well as newer core versions, without replaying callbacks or changing core lifecycle ordering.

## 2.6.0

### Added

- Added private vulnerability reporting guidance and the supported-release security policy to the plugin FAQ.
- Added read-only Google Site Kit compatibility abilities for setup and authentication status, module state, current-user permissions, and same-site PageSpeed summaries, with Site Kit-native permission enforcement and sensitive upstream fields removed.

### Changed

- Clarified agent handling of untrusted site content, comment reply/moderation access, dynamic ability counts, and the distinction between plugin results and MCP gateway responses.
- Expanded the plugin header description to include custom post types, blocks/revisions, webmaster verification, and optional Google Site Kit diagnostics.
- Kept the 2.6.0 upgrade notice within WordPress.org's 300-character limit, highlighting narrower permissions, unresolved metadata/SEO authorization gaps, and unchanged upload limits and PHP minimum.
- Updated WordPress tested compatibility to 7.1 after passing ability and MCP transport checks on PHP 8.2 and 8.4.
- Required object-specific comment edit permission as well as moderation permission for comment updates, approval, trash, and spam actions, preventing custom moderator roles from changing comments on posts they cannot edit. Existing missing-comment responses and the moderation capability floor remain unchanged; invalid/nonpositive IDs cannot target a global comment or another ID through coercion.

### Fixed

- SEO Analyze Post no longer quotes stored focus keywords in diagnostic messages. Exact stored keywords remain in the existing metric fields; provider selection, checks, severity, scores, and permissions are unchanged. This limited data/message separation is not prompt-injection prevention.

- Enforce effective WordPress key-level capabilities in the standalone post-meta read, upsert, and delete tools, including absent and unchanged values. Metadata listings omit denied keys; successful response shapes and protected-key eligibility remain unchanged. Metadata inside post/page create/update requests and separate SEO read paths are not covered by this partial fix and retain unresolved authorization risks.

- Security audit HTTPS findings now describe the configured public home URL rather than the MCP request or admin-only TLS policy. Missing/unsupported schemes or hosts, whitespace/control characters, malformed percent escapes, and invalid authority syntax are explicitly unknown; this is a local syntax guard, not full URL or DNS validation.
- Debug-log findings no longer disclose filesystem paths and warn when access is unverified instead of treating a neighboring `.htaccess` file or a location outside `wp-content` as proof of protection.
- Database health query errors retain their error code and context without raw database error details. Successful reports still return prefixed table identifiers, including matching plugin tables; identifier redaction is deferred.
- Preserved backslashes in post/page metadata and media upload/update titles, captions, and alt text without bypassing text, HTML, or metadata-provider sanitization.
- Page and custom post type create/update abilities reject invalid or unauthorized parent assignments before saving other requested changes. Valid hierarchical parents, detach-to-zero, and omitted parents remain supported; unsupported positive parents on nonhierarchical custom post types are now rejected.
- Image URL uploads now enforce the existing WordPress upload-size limit during streaming and cancel oversized responses, with cleanup on rejection. Safe HTTP redirects, TLS, Content-MD5, actual-size and MIME checks remain intact; invalid limits and incomplete basic raster headers fail explicitly.
- Image URL validation checks mixed IPv4/IPv6 DNS answers and bounded CNAME chains, including redirect targets. IPv6 documentation addresses are rejected consistently across PHP versions. DNS failures are explicit; these checks do not pin DNS or eliminate rebinding races.
- Reject malformed, missing, or too-soon scheduling dates before creating or updating posts, pages, and custom post types. Preserve valid existing schedules, legacy date parsing, and explicit-offset instants across repeated DST hours.
- Retain validated future dates when scheduling draft or pending content with a previously unset GMT date instead of letting WordPress reset the date and publish immediately.

- Category and tag writes now respect the registered taxonomy's editing/deletion capabilities and existing-term permissions, including direct execution. Default Editor/Administrator access, read behavior, and successful response shapes are unchanged; sites with custom restrictions now receive explicit denials before writes.
- Refused or failed term deletions no longer report success. WordPress's default-category protection is respected, and a zero/false deletion result remains a failure even if site permission filters allow the attempt.

- Targeted block and section patches no longer sanitize unrelated stored HTML in the rebuilt body. Exact patches now match the original raw search fragment. Replacement fragments remain sanitized, object permissions are unchanged, and WordPress's normal capability-dependent save filters still apply.
- Site Kit module, permission, and PageSpeed abilities now require WordPress `read` before any upstream work, in addition to Site Kit's route authorization. Direct execution also rejects missing or unusable upstream permission callbacks. Site Kit-authorized shared-dashboard users remain eligible; status keeps its existing administrator capability gate.
- Post, page, custom post type, and bulk post trash abilities now refuse with `trash_disabled` when WordPress trash is disabled, preventing permanent deletion behind a misleading trash-success response. Normal trash behavior, permissions, and per-ID bulk summaries are unchanged; no permanent-delete override is added.
- Webmaster verification now omits WordPress-only Site Kit installation/activation details for callers without plugin activation permission, skips private inspection, and summarizes only authorized checks. Public checks remain available with `read`; direct execution enforces the same gate before any work.
- Public webmaster verification results, including failures and unknowns, now share a site/home/schema-scoped 60-second cache to avoid repeated HTTP/DNS work on warm calls. Privileged plugin state remains fresh per request and is never stored in the shared public cache.
- Custom post type update abilities now validate requested taxonomy assignments (registration and assign-terms permission) before saving title, content, or status changes, matching the create ability's behavior. Invalid or unauthorized taxonomy requests are now rejected before any changes are persisted, instead of after the post was already updated.

## 2.5.0

### Added

- Added a readme.txt FAQ entry covering which AI clients and MCP hosts work with the plugin.

### Changed

- Updated the readme.txt short description and Description section to lead with the 70+ permission-aware ability count across 16 areas and to note supported MCP clients.
- Updated the WordPress.org plugin tags to `mcp, ai, automation, content-management, claude`.
- Expanded targeted content patching to pages and public editor-enabled custom post types while preserving object-level edit permissions and returning an explicit unsupported-type error.

## 2.4.1

### Changed

- Hardened post, page, custom post type, media, and SEO score list abilities so returned items and totals only include objects the caller can access for the requested status, including private and trashed content.
- Removed plugin auto-update status from plugin responses to avoid Plugin Check updater-detection warnings; plugin update availability remains read-only.
- Restricted runtime environment details, WordPress version, and theme version to Administrator-capable users while keeping low-privilege site basics available.
- Removed author login fields from content responses and gated user login/email fields behind user-edit permissions.
- Required publish capabilities for private, scheduled, and published status changes and for bulk publishing.
- Replaced plugin activation/deactivation public permission callbacks with their real plugin-management permission checks while retaining execute-time checks.

## 2.4.0

### Added

- Added expanded Yoast SEO free metadata coverage for canonical URLs, breadcrumb titles, Schema.org page/article types, Open Graph and Twitter metadata, primary category, robots directives, inclusive-language score inspection, generated Yoast head inspection, and deeper sitemap index diagnostics.
- Added first-class SEOPress free metadata coverage for titles, descriptions, target keywords, canonical URLs, Open Graph and Twitter/X metadata, primary category, robots directives, breadcrumb titles, read-only metadata inspection, and SEOPress-specific site overview diagnostics.

## 2.3.0

### Added

- Added a media sideload ability to upload public image URLs into the media library with URL safety checks, image MIME and upload-size enforcement, optional title/alt/caption metadata, and optional featured-image assignment.
- Added a read-only webmaster verification status ability for public Google/Bing proof, homepage verification meta tags, Bing XML verification, visible DNS TXT records, robots.txt sitemap declarations, and sitemap reachability without Google or Bing API credentials.
- Added an Administrator-only user access audit for administrator account inventory, default `admin` username detection, administrator application password reporting, warnings, and application-password collection metadata.
- Added an Administrator-only plugin audit for inactive plugins, cached updates, tested-up-to compatibility, potential abandonment, local file age, and cached security-update flags without network calls.
- Added Administrator-only performance status diagnostics for object-cache status, known page-cache plugin detection, memory limits, revision limits, autosave interval, and script concatenation.
- Added Administrator-only backup status diagnostics for known backup plugin detection, UpdraftPlus last-backup and schedule reporting, BackWPup last-backup reporting, and no-backup warnings.
- Added read-only content hygiene abilities to list orphaned media, published posts or pages missing featured images, and stuck scheduled posts with capability checks and empty results when no problems are found.
- Added bulk post trash and bulk draft-publish abilities with per-ID success/failure summaries and `delete_posts` / `edit_posts` capability checks.
- Added Administrator-only database health diagnostics for revision bloat, orphaned post meta, expired transients, autoloaded option size, and per-table sizes.
- Added discoverability and CRUD abilities for eligible public custom post types, with deterministic naming, CPT-specific capability checks, and taxonomy term assignment support.
- Added site introspection abilities for stable, non-sensitive site, current-user, and runtime environment context with `read` capability checks.
- Added post meta read, update, and delete abilities with object-level `edit_post` checks, protected-key safeguards, typed responses, scalar/JSON value support, and key/value limits.
- Added revision abilities to list saved revisions for posts and pages and restore content to a specific revision with `edit_posts` and object-level edit checks.
- Added `author_name` and `author_login` to post and page responses so listings expose human-readable author details alongside the numeric author ID.
- Added category and tag get-by-ID abilities requiring `read`, plus category and tag update abilities requiring `manage_categories`.
- Added comment reply and update abilities with threaded reply creation, comment content updates, optional moderation status changes, capability checks, and normalized comment responses.

## 2.2.0

### Added

- Added Yoast SEO score and readability score abilities with pagination, filters, deterministic newest-modified-first ordering, and explicit empty results when Yoast SEO is not active.

### Fixed

- Persist supported Yoast SEO protected meta keys from post and page create/update abilities, including focus keyphrase, meta description, and SEO title, and return structured `meta_write_failed` details for meta keys that are not writable.

## 2.1.0

### Added

- Added `list-content-blocks` and `patch-content-block` for precise Gutenberg block inspection and single-block replacement in posts and pages.
- Added `patch-post-content` for safer partial post body edits with block-aware heading targeting, exact-match fallback, ambiguous-target failures, and optional content-hash preconditions.

## 2.0.0

### Changed

- Renamed the plugin to "Webmastery Site Toolkit for MCP" for WordPress.org naming guideline compliance.
- Renamed the plugin slug, text domain, package folder, and MCP ability namespace to `webmastery-site-toolkit-for-mcp`.
- Renamed PHP class prefixes to `Webmastery_MCP_` for clearer plugin-specific namespacing.

### Fixed

- Kept package validation aligned to the canonical `webmastery-site-toolkit-for-mcp` slug, shortened the WordPress.org short description, and documented accepted read-only update-status and bounded Yoast meta-query warnings.

## 1.6.0

### Added

- Added featured image abilities for setting and removing featured images on posts and pages.
- Added restore abilities for restoring trashed posts and pages, with object-specific `delete_post` permission checks.
- Added plugin management abilities: `list-plugins`, `activate-plugin`, and `deactivate-plugin`.
- Added guarded plugin state controls with canonical `plugin_basename` identifiers, protected-plugin deactivation safeguards (`force` override), multisite-aware `network_wide` handling, and structured `WP_Error` responses for capability/context/identifier failures.

### Changed

- Renamed registered MCP ability names and categories to the `webmastery-site-toolkit-for-mcp` plugin slug namespace.
- Renamed the plugin to "Webmastery Site Toolkit for MCP" and updated plugin references for the `webmastery-site-toolkit-for-mcp` slug.
- Hardened permission callbacks for object-specific post/media operations and sensitive site-audit abilities.

### Fixed

- Preserved backslashes in `create-post` and `update-post` content by slashing post data before WordPress insert/update calls.

## 1.5.0

### Added

- Added user lookup abilities: `list-users` and `get-user`.
- Expanded to 30 abilities: posts (5), pages (5), taxonomy (6), comments (4), media (4), users (2), site health (1), security audit (1), SEO analysis (2).
- Added GitHub Actions workflow automation for E2E QA, issue closure, PR creation from issues, and release publishing.
- Added Docker-based E2E test support via `docker-compose.yml` and `scripts/e2e-test.sh`.
- Added automation setup and operation documentation under `.github/`.

## 1.4.0

- Added media management abilities: `list-media`, `get-media`, `update-media`, and `delete-media`.
- Expanded to 28 abilities: posts (5), pages (5), taxonomy (6), comments (4), media (4), site health (1), security audit (1), SEO analysis (2).

## 1.3.4

- Renamed plugin to "Webmastery Site Toolkit for MCP" to comply with WordPress.org naming guidelines.

## 1.3.3

- Updated "Tested up to" to WordPress 7.0.
- Suppressed false positive PHPCS warning on the core `xmlrpc_enabled` filter check.
- Suppressed false positive slow query warnings on Yoast `meta_query` checks.

## 1.3.2

- Bumped minimum PHP requirement to 8.0 because `str_starts_with` is unavailable on PHP 7.4.
- Added parent field support to `create-page` and `update-page` abilities.
- Replaced PHP `date()` with `wp_date()` per WordPress coding standards.

## 1.3.1

- Added `yoast_meta_description` and `yoast_focus_keyword` fields to `update-post` and `update-page`.

## 1.3.0

- Initial public release.
- Added 24 abilities: posts (5), pages (5), taxonomy (6), comments (4), site health (1), security audit (1), SEO analysis (2).
- Added scheduled (future) post status support.
- Added Yoast SEO integration for SEO analysis abilities.
- Added security audit with fail/warn/pass buckets and remediation guidance.
