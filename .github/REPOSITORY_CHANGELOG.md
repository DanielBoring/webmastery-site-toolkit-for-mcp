# Repository Changelog

Repository, CI, contributor, and GitHub platform changes are tracked here. These entries are for maintainers and should not be promoted into plugin version notes.

Plugin-facing release notes belong in `CHANGELOG.md`.

## Unreleased

- Update setup-php to 2.41.0, PHPStan to 2.4.1 and WordPress stubs to 7.2.0.
  Remove the media sideload baseline entry while keeping level 6 and the PHP 8.0 target.

- Update QA to WordPress 7.2, MCP Adapter 0.7.4, WP-CLI 3.0.1, Yoast 29.1
  and SEOPress 10.5.2. Keep the WordPress 6.9 provider pins unchanged.

- Cover malformed pending plugin updates and SEO diagnostics for the string
  `"0"` in the product unit suite.

- Exercise MCP Adapter 0.7.3 and 0.7.4 in compatibility QA and check early input
  rejection on both tool routes with and without WordPress 7.2 preparation.

- Keep QA plugin commands in CLI context under WP-CLI 3 so the SEOPress
  setup redirect cannot interrupt activation (#209). Verify the Toolkit's
  active status before testing and include the outcome in each compatibility
  report without publishing raw logs.

- Retry verified compatibility and workflow-linter downloads after HTTP 618 (#209). Retries of GitHub release assets request a fresh signed redirect before checksum verification.

- Verify that Adapter 0.7.2 rejects invalid input during preparation on both the gateway and individual-tool routes before any registered callback runs.

- Raise PHPStan from level 5 to level 6 (issue #236). PHPDoc types now cover
  every `includes/` class (#251, #261, #262, #263), with no native types and
  byte-identical comment-stripped source. Four reviewed baseline entries cover
  what PHPDoc cannot resolve without a cast: `Webmastery_MCP_Comments::normalize()`
  and two `rest_sanitize_boolean()` calls on raw post meta. The baseline guard
  now requires level 6, and `docs/01-static-qa.md` records the entries.

- Admit MCP Adapter 0.7.2 in the error-contract and untrusted-content E2E
  runner guards, which still reject unreviewed versions. The November 23
  Compatibility QA run (issue #209) stopped at these guards in every 0.7.2
  lane. The guard regression test now covers 0.7.2 and rejects 0.7.3. The
  triage note in `docs/07-compatibility-qa.md` records the upstream changes.
  No dependency baseline is promoted by this change.

- Patch the PHP runtimes used by minimum-runtime, compatibility and adapter QA
  for CVE-2026-109618 and CVE-2026-109619. The WordPress 6.9 jobs retain PHP
  8.0 and 8.1 coverage using backported packages. The adapter assessment uses
  the current WordPress QA baseline for its PHP 8.2 lane.

- Make `scripts/test-release-runtime.sh` read the pinned Plugin Check version from
  `.github/compatibility-versions.json` instead of hardcoding it, so baseline
  bumps no longer break the release-safeguards CI job.

- Add `OptionalInputDefaultTest` (product suite): it enumerates every ability
  the plugin registers (through the `InputBoundaryTest` registry fixture),
  applies the plugin's own `wp_register_ability_args` filters, and fails when
  an object input schema has neither a non-empty `required` list nor a root
  `default`, naming the ability and the `'default' => []` fix. This is the
  "omitted input rejected before the permission check" bug that unit tests
  calling callbacks directly could not see and only Docker E2E caught. It
  found 18 existing cases: 14 list/score abilities now declare the root
  default (bindings regenerated for `class-comments.php`, `class-posts.php`,
  `class-custom-post-types.php` and `class-taxonomy.php`;
  `PostsExtractionTest` records the new list-posts/list-pages root default);
  `list-post-types` (its null-input manifest case is pinned),
  `activate-plugin`, `deactivate-plugin` and `get-yoast-metadata` are
  explicit exemptions in the test.

- Add a step-by-step guide for adding an ability: an ordered checklist in
  `CONTRIBUTING.md` (merged with the existing registration steps) and a
  detailed reference, `docs/reference/adding-an-ability.md`, covering design
  rules, unit tests, E2E manifest cases and assertion types, the manifest case
  ledger, the pinned-count cascade, source bindings, untrusted-marker records,
  docs and changelog files and verification commands. Add
  `scripts/regen-product-bindings.php` to regenerate
  `tests/unit/fixtures/product-source-bindings.{json,php}` and sync the literals
  in `scheduling-calibration.php`; it is idempotent and is not packaged in the
  release ZIP.

- Add PHPDoc-only type information to 13 unbound `includes/` classes toward
  PHPStan level 6 (#236; `class-cron`, `-featured-image`, `-health`,
  `-link-scan`, `-performance-status`, `-post-content`, `-post-parent`,
  `-post-revisions`, `-post-writes`, `-safe-http`, `-security`, `-site-info`,
  `-themes`). Level 6 reports 748 diagnostics (350 missing return types, 314
  missing parameter types, 80 missing iterable value types, 4 template
  types), too many to fix or baseline safely in one change, so the configured
  level stays at 5; this change leaves 678. No native type declarations were
  added and the stripped PHP token streams are unchanged, so runtime behavior
  is identical.

- Add six `scan-broken-links` E2E manifest cases (#229; manifest now 94
  abilities, 649 cases, ledger step 229): internal-only scans as administrator
  and editor of a new runner fixture (a published target post and a post
  linking to it, to an unresolvable same-host path and to a `mailto:` address,
  placeholders `__link_scan_post_id__` / `__link_scan_target_id__`), an editor
  `check_external` denial, a subscriber denial, a missing post and a
  `max_links` bound. No case makes an external request. The ability joins the
  security-QA validator's required negative and exact permission-denial lists,
  `required_markers()` / `UntrustedManifestTest` cover its record markers (202
  marked cases / 215 marker assertions), and the count pins move to 94 native
  abilities, 99 annotation observations/individual tools, 307 untrusted labels
  and 22 registering classes; `LinkScanTest` joins the product suite (38
  files). The shared helper loader and unit bootstrap load the new
  `class-links.php` / `class-safe-http.php` helpers, the media pinning stub
  evaluates `class-safe-http.php` into its namespace, and the resolved
  `validate_image_dns` PHPStan baseline entry is removed.
- Add sixteen `list-menus` / `get-menu` / `update-menu-item` E2E manifest cases
  (#227; manifest now 93 abilities, 643 cases, ledger step 227). The ability
  runner gains a minimal fixture (one classic menu `MCP E2E Menu` with one
  custom link, recreated each run) exposed as the `__menu_id__` and
  `__menu_item_id__` placeholders. All three abilities join the security-QA
  validator's required negative and exact permission-denial lists, and
  `required_markers()` / `UntrustedManifestTest` cover their record markers
  (200 marked cases / 212 marker assertions). The new-ability count pins move by
  three to 93 native abilities, 98 annotation observations/individual tools,
  306 untrusted labels and 21 registering classes; `MenusTest` joins the product
  suite (37 files).
- Add four `get-rankmath-metadata` / `get-aioseo-metadata` E2E manifest
  cases (#224; manifest now 90 abilities, 627 cases, ledger step 224): an
  administrator case per ability asserting the provider-inactive success (no
  Rank Math or All in One SEO on the QA site) and a subscriber denial with
  exact permission proof. Both abilities join the security-QA validator's
  required negative and permission-denial lists. The new-ability count pins move
  by two to 90 native abilities, 95 annotation observations/individual tools and
  303 untrusted labels. The metadata boundary unit stubs gain a namespaced
  `has_filter()` and report the two providers active.
- Add six `get-cron-status` E2E manifest cases (#226; manifest now 88
  abilities, 623 cases, ledger step 226; admin and paging cases assert the
  `hook`/`schedule` record markers, the `overdue_only` case asserts presence
  only because overdue events on the QA site are not controlled, plus an
  invalid-input case and editor and subscriber denials). The new-ability count
  pins move to 88 native abilities, 93 annotation observations/individual tools
  and 301 untrusted labels; `InputBoundaryTest` counts 20 registering classes;
  `CronTest` joins the `product` suite (36 files); `UntrustedManifestTest` now
  expects 197 marked cases and 207 marker assertions.
- Add three `get-updates-overview` E2E manifest cases (#225; manifest now 87
  abilities, 617 cases, ledger step 225; admin presence/shape only because the
  QA site's update transients are not controlled, editor and subscriber
  denied). The new-ability count pins move to 87 native abilities, 92
  annotation observations/individual tools and 300 untrusted labels;
  `InputBoundaryTest` counts 19 registering classes; `UpdatesTest` joins the
  `product` suite (35 files).
- Add five `list-themes` E2E manifest cases (#228; manifest now 86 abilities,
  614 cases, ledger step 228) and a new manifest assertion `assert_list_item`
  (`{"path", "match", "equal_paths"}`, success cases only): exactly one record
  in a result list matches `match` strictly and its `equal_paths` fields equal
  other result paths. It proves the active theme is listed although its
  position varies with the WordPress image; it is implemented in
  `tests/e2e/ability-runner.php` and shape-checked by
  `scripts/validate-e2e-manifest.php`. The new-ability count pins move to 86
  native abilities, 91 annotation observations/individual tools and 299
  untrusted labels; `ThemesTest` joins the `product` suite (34 files).

- Add six E2E manifest cases and strengthen two (#238): term list paging for
  `list-categories` and `list-tags` (a second page and a page past the end),
  `backup_verified: true` for UpdraftPlus and BackWPup, a Jetpack-only
  `backup-status` case, and a single `auth_keys` finding in `security-audit`.
  The manifest has 607 cases. Historical tooling tests now reduce the live
  manifest to the sealed 601 cases through a new recorded ledger
  (`tests/unit/fixtures/manifest-case-ledger.json`, written by
  `php tests/unit/fixtures/manifest-case-ledger.php record`) instead of
  requiring an unchanged manifest; `ManifestCaseLedgerTest` refuses unrecorded
  manifest drift.

- Make `composer qa:unit` and `composer qa:tooling` disable Composer's 300
  second process timeout, like `qa:local` and `e2e`, so slow machines no longer
  kill the PHPUnit run part-way. `qa` and `test` inherit the change through
  `@qa:unit`.

- Remove the inert `testVersion` setting from `phpcs.xml.dist`: it only affects
  the PHPCompatibility standard, which is neither installed nor referenced.
  PHPCS does not enforce the PHP 8.0 floor; `06 - Minimum Runtime QA` does by
  running the plugin on genuine PHP 8.0.30 (see `docs/06-minimum-runtime-qa.md`).

- Declare the WordPress constants that `wordpress-stubs.php` omits (`ARRAY_A`,
  `MINUTE_IN_SECONDS`, `DAY_IN_SECONDS`, `WP_CONTENT_DIR`, `WP_PLUGIN_DIR`) in
  the analysis-only `tests/phpstan/constants.php` bootstrap, mark the two path
  constants dynamic, and remove the six matching `constant.notFound` baseline
  entries. No runtime code changed and the file is not shipped in the plugin ZIP.

- Update PHPStan from 2.2.16 to 2.3.1. Pass the current image-download
  filename explicitly into the stream-ownership callback so the analyzer does
  not freeze its initially null captured value and incorrectly flag the
  required stream exclusion list as unused. Retain request-time filename
  updates and shared stream ownership; remove four obsolete baseline findings.

- Keep explicit WordPress 6.9 SEO provider pins separate from global baseline
  promotion. Both the PHP 8.1 compatibility lane and genuine PHP 8.0 floor
  launcher use `wp69-seo`, preventing a newly discovered provider's newer
  WordPress requirement from invalidating the maintained floor. All eight
  compatibility lanes remain required, current providers remain covered, and
  lane evidence retains the selected policy and observed installed versions.
- Document host CAPTCHA blocks and MCP Adapter session recovery, including safe retry decisions.

- Preserve featured-image runtime response/state evidence when assertions fail, and compare PHPUnit inventory counts with independently discovered test files so new classified suites compose without fixed-count drift.

- Admit MCP Adapter 0.7.1 to the current source/package untrusted-content and
  error-contract proofs so compatibility lanes reach the runtime assertions.
  Keep unknown future versions rejected, preserve all validation and cleanup
  safeguards, and leave the tested dependency baseline unchanged. Document
  the scheduled failure evidence and local reproduction command.
- `03-04 - Docker QA` no longer runs its runtime suites for documentation-only
  changes anywhere in the repository: Markdown files in any folder (previously
  only top-level Markdown was skipped, so `tests/e2e/README.md` triggered the
  full suite) and `readme.txt`. No runtime suite reads these files.
  `readme.txt` still triggers the `02 - Unit Tests` tooling checks and
  `05 - Release Package QA`, and other `.txt` or unknown paths still run the
  full suite. Change detection now lists both sides of renames, so moving
  runtime code to an ignored name still runs the suites.
- Rework `README.md` into a short, search-friendly landing page (about 12 KB,
  down from 64 KB): H1 title, keyword-rich introduction, WordPress.org badge
  and links, ability summary, quickstart, requirements, install, connect,
  verify, safety summary and a documentation table. Move the detailed ability
  behavior to the new `docs/reference/ability-contracts.md`; move manual
  disposable-site checks to `tests/e2e/README.md`; move QA internals,
  image-download safeguards, strict-input implementation notes and the Site
  Kit route table to the E2E guide, security strategy, 3.0 migration guide
  and `docs/06-minimum-runtime-qa.md`. Repoint links to the old README
  sections.
- Make the `docs/00-sdlc-overview.md` document map the index of every
  document in the repository.
- Contributor rules, the PR template, the review checklist and agent
  instructions now send behavior documentation to the ability contracts
  reference and limit README changes to quickstart, requirements,
  install/connect and ability-area changes.

- Renumber every workflow with two digits so file names, workflow names and
  documentation match: `01-static-qa.yml` (01 - Static QA) through
  `10-adapter-assessment.yml` (10 - Adapter Assessment). Each workflow's
  summary job carries the workflow name; other jobs use `NN - Name / detail`.
  Required checks become `01 - Static QA`, `02 - Unit Tests` and
  `03-04 - Docker QA`; update the `main-ci-gates` ruleset to match. The release
  is now `08 - Release` (it previously shared 5 with package QA), minimum
  runtime is `06` and compatibility is `07`. The release gate, recovery tooling
  and guard tests use the new names and paths; recovery applies to releases
  validated under `08-release.yml`.
- Fold workflow lint into `01 - Static QA` as a job; a lint failure now fails
  the required static check.
- Remove the v3.0.0-only fresh-validation workflow and the one-off issue
  backlog importer, with their scripts and tests.
- Restructure the QA and process docs to match the workflow numbering.
  `docs/00-sdlc-overview.md` is the entry point, with a TL;DR, an SDLC
  lifecycle diagram, a QA flow diagram, the check map, change scopes,
  schedules, gates and budgets. Each workflow has a matching doc
  (`docs/01-static-qa.md` to `docs/10-adapter-assessment.md`) written from its
  YAML: what it proves, when it runs, what each job does, how to run it
  locally and how to read failures. `docs/90-security-strategy.md` and
  `docs/91-ci-cd-platform.md` cover security and GitHub settings;
  `docs/reference/` holds release history, the area-specific review checklist,
  shared helpers, the 3.0 migration guide and the Adapter 0.7 assessment.
  Diagram sources are `docs/images/*.drawio`.
- Remove `docs/qa-strategy.md`, `docs/qa-harness-reference.md`,
  `docs/ci-cd-strategy.md`, `docs/release-strategy.md`, `.github/AUTOMATION.md`,
  `.github/SETUP-COMPLETE.md`, `BACKLOG.md` and `ISSUES/`; their content moved
  to the numbered docs or `docs/reference/release-history.md` (the `ISSUES/`
  files are GitHub issues #105 to #128).
- Correct drift found while rewriting the docs: the release no longer re-runs
  static and unit QA, all eight compatibility lanes always run, the
  `CompatibilityBaselinesTest` filter belongs to `composer qa:tooling`, local
  Docker QA uses the `qa-local` wrappers rather than raw `docker compose`, and
  WordPress 6.9 on PHP 8.0 is now tested over HTTP by `06 - Minimum Runtime QA`.
- Add a rule to the PR template, `CONTRIBUTING.md` and the agent instructions:
  workflow, trigger or gate changes update the matching numbered doc and the
  diagrams.
- Keep rulesets as code (#192). `.github/rulesets/*.json` holds the desired
  state of each ruleset, and the new `11 - Ruleset Audit` workflow
  (`scripts/ruleset-drift.py`) compares them with the live rulesets weekly and
  on PRs that change them; its tests also require `main-ci-gates` to name the
  01, 02 and 03-04 summary jobs. Restore the required checks on
  `main-ci-gates`, rename `main-pr-no-required-approvals` to
  `main-pull-requests` and allow squash merges only, matching the repository
  setting. Document the release-tag bypass, the ruleset naming convention and
  the change procedure in `docs/91-ci-cd-platform.md`. Ruleset files and the
  drift script no longer trigger Docker QA. GitHub shows bypass actors only to
  admins, so CI skips them and names the rulesets it skipped; an admin run
  before each release checks them.
- Record the October 19, 2026 read-back of the `wordpress-org` environment
  (reviewer, self-review, admin bypass, `v*` tag policy, secrets) in
  `docs/08-release.md` and `docs/91-ci-cd-platform.md`, and note the unused
  `copilot` environment. Closes #192.
- Audit the `wordpress-org` release environment in `11 - Ruleset Audit`.
  `.github/environments/wordpress-org.json` holds its desired state (admin
  bypass, reviewers, self-review, wait timer, deployment policy, `v*` tags), and
  the workflow compares it with the live environment using `actions: read`. A
  missing environment is drift. Secret names stay a manual pre-release check.
- Delete the unused, empty `copilot` environment; `wordpress-org` is now the
  only environment.

- Add CI budgets and a pruning rule. `docs/qa-strategy.md` sets wall-clock
  budgets for PR checks and the release job, and `.github/copilot-instructions.md`
  asks agents to name the failure each new gate prevents, propose removing
  gates that have not failed in a quarter, and keep PR descriptions short.
- Condense `docs/qa-strategy.md` to a policy summary. Harness internals move
  verbatim to `docs/qa-harness-reference.md`, past measurements and rollout
  history stay in git history, and the broken `#environment-notes` link now
  resolves. The PR template and CONTRIBUTING share a short checklist; the
  previous detailed items are kept as an area-specific checklist in the
  harness reference.

- Make the tag release promote main's QA results instead of re-running them.
  `scripts/release-checks-gate.php` requires that the tagged commit already
  passed Static, Unit, Docker, Release Package QA and the WordPress 6.9 /
  PHP 8.0 runtime in their expected workflows on `main` (push, schedule or
  dispatch; pull-request runs do not count), then the job builds the ZIP and runs the pinned
  and current Plugin Check. The release job budget drops from 120 to 30 minutes.
  Recovery now expects the new step names. The byte-digest freeze of
  `release.yml` is replaced by a test of the release policy itself.

- Give `scripts/qa-changes.sh` named scopes and use it in Docker QA (`runtime`)
  and Release Package QA (`package`) instead of one broad path list. Docs,
  unit-test-only, other-workflow and release-only script changes no longer run
  the Docker runtime suites; package QA runs on PRs only for ZIP inputs. Package
  QA and the WordPress 6.9 / PHP 8.0 lane now run nightly on `main` and on
  dispatch; the floor lane runs on PRs only when its own files change. Unknown
  and Git-quoted paths still run everything.

- Split PHPUnit into `product` and `qa-tooling` suites, mirrored from
  `tests/qa-suites.json` and checked for drift by the suite inventory. Product
  units still run on PHP 8.0 and 8.4 on every PR; QA-tooling units and CI
  safeguards now run once, on PHP 8.4, in parallel, when QA-relevant files
  change and nightly. `composer qa` therefore runs product units only; use
  `composer qa:tooling` for tooling changes. Required check names are unchanged.

- Update WordPress analysis stubs to 7.1.2 while retaining tested PHPStan 2.2.16
  within the 2.2 series. PHPStan 2.3.1 incorrectly reports a referenced,
  by-reference download-stream capture as unused; do not remove the ownership
  guard or suppress diagnostics to accept the tooling upgrade.

- Promote the tested development baseline to WordPress 7.1.3, MCP Adapter 0.7.0,
  Yoast 28.6 and SEOPress 10.3, with the verified Adapter archive digest.
  Keep WordPress 6.9 / PHP 8.0 support floors and the published 3.0.0 artifact
  unchanged; baseline adoption requires current-head source/package acceptance.

- Update the pinned PHP setup and artifact upload/download actions consistently
  across normal and fresh-validation workflows. Permit only these exact reviewed
  pin replacements in the frozen release-policy regression; retain its original
  fingerprint and every validation, provenance and protected-publication check.

- Add input-free, explicitly locked fresh validation for the immutable 3.0.0
  source when its frozen workflow produced no validated artifact. Keep existing
  successful-artifact recovery unchanged, rerun every mandatory original-source
  gate with reviewed 120-minute control logic, seal new run/control provenance,
  and revalidate it before protected same-artifact publication.
- Document measured release budget headroom, final-package preflight and the
  distinction between local diagnostics, hosted acceptance and production
  approval; do not remove fault coverage or cache mutable fixture evidence.

- Inventory every PHPUnit/Python test file and existing safeguard/runtime
  command, distinguishing production units from QA tooling and real-runtime
  evidence. Add opt-in per-test and stage timing reports without changing
  discovery, selecting tests, accepting skipped/failed checks, or caching passes.
  Keep payloads and raw JUnit private; regression-test incomplete inventories,
  original command failures, exclusive evidence and malformed profiles.

- Increase the serial tag-validation job budget from 65 to 120 minutes after
  the first 3.0.0 tag run exhausted its budget during original-ZIP testing.
  Keep every validation, artifact-integrity and protected-publication gate;
  regression-check the exact frozen workflow apart from this one budget change.
  This does not modify or retry the immutable 3.0.0 tag.

- Route historical assessment freshness probes and Compose lifecycle through
  the same admitted QA engine as ownership checks, and regression-test that the
  default Docker context cannot receive those calls.
- Require error wire evidence to omit structured content entirely, rejecting
  explicit null in both historical and candidate probes.

- Keep verified public assessment downloads and extracted plugin files readable
  by nonroot Linux workers while retaining private parent-directory permissions.
  Add a genuine POSIX mode regression after the hosted historical assessment
  exposed unreadable copied WP-CLI bytes.
- Restart and health-check the owned historical assessment's WordPress workers
  after each Adapter replacement, avoiding mixed old/new Apache opcode caches;
  retain a serial lifecycle regression and the failed hosted evidence.
- Refresh the validated loopback binding after each assessment restart because
  an ephemeral Docker host port can change; test distinct ports across both
  Adapter iterations without relaxing the target guard.

- Send PHP engine-preflight failures explicitly to stderr regardless of the
  local CLI error-display configuration. Retain fail-closed engine selection
  and add an executed stdout-default regression; Podman remains unverified.

- Add a digest-pinned released-2.6.0 comparison against MCP Adapter 0.6.1 and
  0.7.0, with isolated original-ZIP HTTP probes, all native-install tool
  projections, protocol/permission/error regressions and focused PR/manual CI.
  Document the measured compatibility and release recommendation without
  changing production code, version numbers or development dependency pins.
- Add an exact-commit pending-3.0 production-package comparison using the current
  ability manifest, canonical errors, strict mutation/no-write probes, bounded
  reads and bulk safeguards, including genuine PHP 8.0 protocol coverage.
  Permit only assessed Adapter 0.6.1/0.7.0 versions in the two existing proof
  guards and send the negotiated protocol header from existing QA session
  clients. Encode empty discovery-tool argument maps as JSON objects and add
  regression coverage; retain all behavioral and ownership assertions.
- Execute native term-state and diagnostic bucket assertions independently of
  value assertions, once per applicable manifest case. Keep the contract stack
  alive until runtime-version and debug-log reporting, then use guarded cleanup.
- Add a shared local/cloud runtime launcher and explicit Docker or experimental
  Podman local-API selection, with connectivity/server checks and persistent
  project endpoint binding. Local wrappers never dispatch cloud QA.
- Separate original-ZIP product QA from WordPress.org publishing checks while
  retaining combined release verification. Add always-reporting change-aware
  package and minimum-runtime aggregates and manual publishing verification;
  live branch-rule activation remains a separate rollout step.
- Add a digest-pinned WordPress 6.9 / real PHP 8.0.30 fixture and contract/HTTP
  workflow, scoped Composer runtime timeout handling, engine/gate controls and
  stronger assertions for the eleven remaining smoke-only manifest successes.
- Preserve frozen historical manifest guards through an exact sealed
  assertion-only transition with mutation controls. Record successful genuine
  PHP 8.0 source/HTTP acceptance and deferred Adapter 0.7.0 harness support;
  retained cleanup evidence still blocks further runtime QA in this checkout.

- Define QA around plugin behavior, compatibility, data integrity and installed
  package correctness, separately from WordPress.org approval and publishing.
  Document local-container development QA for local coding sessions, cloud
  execution for cloud agents, and independent GitHub PR verification. Record
  the verification policy for engine support, separate package/publishing
  checks, genuine PHP 8.0 runtime coverage and stronger regression assertions.

- Export the existing native and HTTP database privacy JSON reports through
  the guarded artifact inventory so required source and package uploads receive
  actual reports. Require evidence for attempted boundaries and test missing
  captures, read failures and destination collisions without masking failures.

- Bind HTTP-quiet installation to the owned Compose image references and their
  resolved image IDs instead of cache-specific local IDs. Clone the admitted
  WordPress image and retain image-change, readiness and isolation refusals so
  tag-selected CI images follow the same admission contract as local QA.

- Normalize publication source to the existing LF policy so Git export preserves
  the exact validated bytes. Remove stale README and contribution references
  to deferred host-framework and reversible-transition prerequisites.

- Prepare the closed set of empty package test-support mountpoints before
  starting read-only runtime mounts. Validate pristine extraction and production
  hashes, reject collisions and partial states, and require orchestration mocks
  to observe preparation rather than create missing mountpoints.
  Check root, ancestry and captured path custody before and after every creation,
  refusing subsequent writes after observed changes without foreign cleanup.

- Allocate private evidence reads using the locked, identity-checked file size
  rather than the per-file ceiling. Preserve admission, custody, mutation and
  hash checks; add executed boundary and unchanged-128-MiB memory controls.
  Share the exact-size reader across file creation, observation and update
  readbacks, preserving exclusive update locks and rejecting conflicting locks.

- Bind cache-fault evidence to completed failing SQL at its execution boundary,
  preserving truthful final-error observations and strict producer/replay checks.
  Add native and executed regression coverage without changing production code.

- Add multiquery candidate/priming failure regressions, native failure-clearing
  reproduction, warm-cache and retry controls, and exact updated source bindings.
  Plugin-facing failure-retention behavior is recorded in `CHANGELOG.md`.

- Capture reference-parity SQL at the late pre-injection boundary, after native
  placeholder handling. Require exact original-query association and retain
  strict replacement, failure and reference checks without double-counting.

- Correct bounded SEO-score verification to require the existing score-field
  marker. Include each catalog's existing pre-acquisition record in the closed
  evidence export/import contract, preserving strict file and failure checks.

- Use the authenticated uploads base when writing attachment fixture metadata.
  Add executed source/package regressions for acquisition through metadata
  writing, including the stale-reference failure.

- Establish missing native uploads directories before acquiring upload fixtures,
  with exact owned-root, path and parent-custody checks. Preserve exclusive-child
  cleanup boundaries and refusal of native errors, symlinks and path drift.

- Account for the native calendar cache side effect of verified default-post
  deletion using pinned callbacks and exact query/result evidence. Derive cache
  fields and new allocator identity independently while retaining strict checks
  on unrelated options and failed preparation.

- Retain captured after snapshots before fresh-install preservation checks.
  Failed private receipts bind bounded first-difference diagnostics to original
  hashes without changing permitted data changes, rollback or failure status.

- Keep owned HTTP and health probes stopped during authenticated CLI installation
  and default preparation in source and package QA. Restore HTTP only after
  preparation evidence export and installer retirement, preventing frontend
  navigation fallback writes without admitting additional bootstrap defaults or
  dropping subsequent rewrite and HTTP checks.

- Preserve private native before/insert evidence before fresh-install default
  comparison. Failed preparation receipts retain bounded count diagnostics and
  associated query outcomes without treating insert attempts as successful
  writes or weakening default-deletion guards.

- Run product QA before legacy fixtures on an authenticated fresh installation.
  Remove only native-initializer-proven bootstrap defaults, retaining private
  preparation evidence and foreign-data refusals. Share config-owned cron checks
  between bounded runtime and live cleanup. Distinguish verified non-acquisition
  from acquired cleanup without changing failed producer outcomes or coverage.

- Compare private PHP case inventories and original case values with the existing
  bounded typed commitment, preserving native comment snapshots' protected
  property keys. Keep HTTP JSON validation, original frame hashes, scope seals
  and strict no-write comparisons unchanged.

- Scope fixture-only native read observations by actor, post and metadata key
  across collection, transport and replay. Cover multi-post score/readability
  calls without weakening owned-post, primary-proof or conflicting-tuple checks.
  Accept the owned cron configuration's unconditional definition after a
  completed top-level brace, retaining conditional and ambiguous-policy refusals.

- Resolve the PATH-selected Bash executable and send workflow-wrapper regression
  scripts through UTF-8 byte stdin so Windows executable lookup, command-line
  quoting and text-mode newline conversion do not alter the tested environment,
  arguments or command-scoped Composer timeout.

- Correct product-fixture metadata row and provider read-availability oracles
  without changing plugin behavior, typed comparisons or denied-key checks.
  Retain original response/case evidence once and a complete final summary,
  with journal and terminal failure space inside the unchanged wire limits.
  Reclaim modeled replay fixture cycles and allocator caches at test boundaries
  while keeping the full PHP 8.0 suite's 128 MiB limit and original assertions.
  Let the owned QA configuration define cron policy once, and validate its
  literal value, effective no-work policy and custody instead of emitting a
  duplicate-constant warning during live-absence checks.
  Commit the reconstructed final summary through ordered typed values rather
  than cross-frame PHP object aliases, retaining original per-case hashes and
  the mandatory semantic seal.

- Register the product individual MCP server through the normal Adapter hook,
  with native permissions and the exact planned ability inventory. Preserve
  adversarial display-name and last-login fixture values at native write
  boundaries. Validate typed setup responses before session enrollment and
  independently replay their request association; bind failed evidence to the
  complete final journal without claiming cleanup or acceptance.

- Refresh only the owned actor's metadata before native MCP session reads and
  revalidate actor ownership before enrollment. Retain exact session-token and
  client-name comparisons. Use instruction-looking test credential names with
  quotes and Unicode but without backslashes, preserving both live audit cases
  while keeping separate native backslash-boundary regressions.

- Re-scope product QA around untrusted content, shared helpers, bounded lists and
  Posts extraction while retaining applicable main regressions. Defer the
  additional signed host-PHP, kernel/loader provenance and controller framework;
  local bootstrap/mocks are not product or original-package acceptance.
- Separate genuine PHP 8.0/8.4 units and safeguards into independent bounded jobs.
  Preserve the stable aggregate, required checks, permissions and explicit
  failure/cancellation/unexpected-skip refusal.
- Use unique ownership-checked disposable Compose stacks, loopback HTTP, no
  database host port, read-only source/package support and UID/GID 33:33 candidate
  execution. Keep generated credentials outside the candidate bind; refuse
  unknown resources, root/privileged overrides and reused output.
- Keep WordPress initialization, WP-CLI and runtime fixtures on the fixed
  internal `http://localhost` origin. Random loopback host ports remain transport
  bindings, not site-option values; preserve sitemap and PageSpeed same-site
  assertions without weakening URL validation.
- Check that the combined untrusted-content and bounded product QA stage runs
  exactly once in each contract, E2E and combined bootstrap mode. Keep these
  ordering controls independent of Docker and actual product acceptance.
- Initialize lazy toolkit registration through a normal ability lookup in each
  product CLI process after WordPress and database ownership checks. Retain
  missing-ability, activation, loaded-root and protected-source refusals without
  executing the selected ability.
- Slash test credential names at the native creation boundary so metadata
  unslashing preserves their original values. Keep exact intent, actor, name
  and UUID checks; record the post-bootstrap plugin root from validated context
  rather than a variable that WordPress bootstrap can unset.
- Supply a finite source/package-associated actual-runtime context and protected
  HTTP observation, with exclusive product fixture setup/removal and private
  bounded JSON/binary capture. Preserve original exits, failed captures and
  restoration/cleanup retention rather than logging raw product data.
- Write inherited runtime reports to the private artifact volume instead of the
  read-only plugin mount. Export only named legacy summaries before teardown;
  retain the owned stack if capture fails. Do not expose context or private
  product records through a public plugin-directory mount; keep raw host product
  captures outside the mounted candidate as well.
- Reserve fresh original-package checker/runtime extractions without deleting
  prior build roots. Keep pristine Plugin Check separate from test-overlay
  placeholders, reserve a separate destination/report for each checker, preserve
  original command failures and recheck original ZIP and production hashes.
- Publish only a closed product summary after original-record replay, current
  live absence checks, owned fixture/marker retirement and native registration
  restoration. Keep partial records, context, wire data and errors private.
- Retain all 589 inherited manifest labels plus 12 additions, the 298 untrusted
  labels, 336 large measurements and small exact-order/failure controls. Retarget
  helper/owner assertions to current source and selected main semantics without
  rewriting historical oracles or adding plugin minimum/version changes.
- Keep contributor/PR, QA/CI/security and E2E guidance consistent with actual
  disposable runtime assumptions. Remove attributes for deleted framework files
  while preserving every retained exact-byte fixture/configuration rule.


- Admit database privacy parity probes only inside a bounded, read-only transient expiration horizon, with one shared 90-second admission budget and unchanged exact payload comparisons. Retain original responses and fail on read errors, exhausted admission, window overruns, or genuine metric drift; add boundary and failure regressions without changing production clocks, queries, privacy policy, or downstream artifact requirements.

- Promote the current compatibility QA baseline and default Docker image to
  WordPress 7.1.2, retaining MCP Adapter 0.6.1 and all dependency digests.
  Document the unchanged support floor and add a regression keeping baseline
  metadata, the default image, the current matrix lane and readme header aligned.

- Update PHPStan from 2.2.14 to 2.2.15 and remove only the now-unmatched sitemap offset baseline entry. Preserve the sitemap fallback, PHP 8.0 analysis target, PHPDoc certainty policy, and strict unmatched-ignore ratchet; all other dependency pins and baseline entries are unchanged.

- Shorten the Unreleased upgrade notice to Plugin Check's 300-character limit while retaining its migration guidance. Record exact-tree schema package results with cleanup, memory-measurement and pending integration/floor caveats; preserve prior failure records. Documentation only; no runtime or version change.

- Release obsolete schema-cleanup snapshots and table aliases before subsequent reads, including the runner's setup map on failure paths. Preserve ownership checks, deletion order, case evidence and retention semantics; add isolated 128 MiB regressions with independently allocated snapshots. Historical OOM causation and runtime recovery still require comparative evidence.

- Stream bounded, non-authoritative schema-runner setup/case/cleanup progress with stable case indices and current/peak memory, reusing the existing source sampler for actual runner/cleanup hashes before fixture setup. Preserve all 152 cases, memory limits, native failures, artifact and retention semantics; add isolated output/ordering/failure regressions. Missing markers narrow an unfinished interval but do not establish a memory-allocation root cause or runtime acceptance.

- Correct the schema harness's preexisting-state projection to exclude only relationships of live, identity-validated journal-owned posts and revisions. Independently check relationship absence after each post deletion and before later cleanup advances; retain foreign relationship, taxonomy, cron, runtime and retirement guards. Extend isolated fixtures and regressions for owned relationships, foreign insert/update/delete interference and dangling or reappearing rows. This test-harness change does not prove historical row identities or genuine runtime acceptance.

- Add bounded, failure-only schema cleanup/runtime diagnostics using closed logical dimensions and digest pairs from already-captured state. Preserve the original errors, strict proof shapes, immutable ownership, zero-cleanup-write refusals and retention gates; reject malformed diagnostic inputs without disclosing their contents. Add targeted regressions without changing state projections or claiming the cause of historical mismatches or genuine runtime acceptance.

- Seed schema-proof drafts with verified fixed local/GMT dates before recording immutable ownership, and read positive parent controls from fresh bounded SQL rather than a stale HTTP caller cache. Preserve all 152 cases, strict parent semantics, ownership fields and restoration/retention guards; add isolated cache, malformed-row, immutable-identity and retained-observation regressions. Source-level diagnosis does not establish historical database values or genuine runtime acceptance.

- Initialize the schema runner's lazy native abilities registry through the public API before verifying loaded production classes. Preserve source-identity checks, fixture and ownership guards, the 152-case requirement and cleanup policy; add isolated actual-preflight regressions for the old initialization order, unavailable API or class, and foreign class sources. These doubles do not establish genuine WordPress runtime acceptance.

- Check schema-stage probe collisions with the public ability-presence API available since WordPress 6.9, avoiding diagnostics from deliberate missing-ability lookups. Preserve all four collision checks and the strict quiet-bootstrap guard; add isolated CLI-entry regressions for absent probes, each registered collision and an unavailable presence API. Attribution of the retained CI bootstrap failure remains provisional until genuine runtime validation.

- Restore PHP 8.0 compatibility in the scheduling calibration fixture by explicitly enabling access to both private registration methods before reflective invocation. Preserve production visibility, historical ledgers, test assertions and case counts.

- Exercise all 16 historical destructive boolean inputs at the composed native and direct boundaries with the real plugin Ability/Input/Response classes, original callback bodies and a limited lifecycle double. Require pre-permission native schema rejection, unchanged direct interlock diagnostics, no reads/queries/writes, valid-preview and denied-capability controls; preserve the historical 563/547/16 ledger and current exact integration projection without regenerating or relaxing either oracle set.

- Preserve the scheduling runner's four original invalid-status direct payloads as strict schema-negative controls, followed immediately by four schema-valid direct counterparts removing only `status`. Retain the other 260 cases, no-write snapshots, 14 hook observers and metadata sentinels. Bind the original 264/current 268 typed inventories to frozen source and add exact-error, provenance and mutation regressions without changing production scheduling, authorization or privacy behavior.

- Keep the historical comments ledger sealed while verifying the exact reviewed permission-default source transition: pin current Ability bytes, reverse only the anchored four-line addition, and require the restored historical hash and unchanged ledger binding. Reject malformed transitions and forged bindings. Add the missing empty-schema getter to the callback-only legacy double and strengthen once-only exception, redaction and passthrough checks; no production fallback or oracle relaxation.

- Preserve eight original taxonomy-delete extra-property payloads as strict schema-negative controls, then add eight minimal authorized not-found counterparts. Keep the other 148 runner cases unchanged, pin the original 156-row typed inventory to its frozen source, and add production-wrapper and provenance/mutation regressions without changing production taxonomy policy or manifest/privacy/error expectations.

- Add permission-default regressions and actual-source mutation controls covering strict raw callbacks, real database permission/redaction behavior, defaults, malformed flags, metadata precedence, native lifecycle filters and reentrancy. Retain immutable WordPress 6.9/6.9.4/7.1.1 plus Adapter 0.6.1 isolated-library RED/GREEN evidence separately from the lifecycle double and from pending real HTTP/runtime acceptance.

- Add journal-only deterministic filesystem modeling and replacement-failure controls for schema-stage tests, retaining a separate default-native replacement control. Preserve one-shot native atomic replacement and failure evidence; this testability change neither explains nor waives the retained Windows acquire/finalize access-denied QA failures.

- Calibrate comment regression fixtures at the strict-input rejection boundary: preserve all typed inputs and historical baseline behavior, correct 16 observed HTTP and 32 source-derived direct error expectations, and retain 39 legacy extra-property payloads as schema-negative controls before 39 additive valid authorization counterparts. Pin typed source provenance and production-wrapper/mutation regressions; do not treat this test-only correction as completed runtime acceptance.

- Add an isolated schema QA stage for three contract and two HTTP boundaries, automatically included in source `all` and original-ZIP QA. Keep the accepted safety lifecycle and retention functions unchanged; verify owned MU/HTTP restoration without configuration writes, strict 152-case source-bound cleanup evidence, retained failures and separate package/harness hashes. Add fake filesystem/HTTP/orchestration failure controls and pinned always-upload evidence paths; actual integrated runtime acceptance remains separate.

- Integrated exact frozen safety parent `f93b7d1` into the schema candidate without changing shared startup/retention/orchestration. Added native validation lifecycle and mutation controls, explicit 16 safety/two privacy error-layer calibrations, and a typed ordered ledger that reconstructs the unchanged parent manifest/goldens from every reviewed schema delta. Schema proof now hashes the owned ability class and observes native numeric-string/boolean rejection before permission callbacks; actual integrated runtime acceptance remains pending.

- Retain destructive-QA recovery evidence across stage, managed-source, package and workflow cleanup boundaries using an exclusive host owner/project/source guard. Block teardown and re-entry until actual restoration and explicit source-bound runner cleanup are proven; preserve original failures and keep private configuration out of artifacts. Validate attachment references before cleanup and retain files plus ownership proof after refusal/veto, with full outer-orchestration and actual cleanup-flow regressions.

- Require an explicit disposable Compose project before runtime startup or cleanup, and wire unique job/run/attempt names into package CI and pre-publication QA. Add zero-Docker missing-name checks, unchanged offline-only validation and same-project startup/teardown regressions; leave publication policy and immutable artifacts unchanged.

- Bound destructive-test HTTP cache readiness to five journaled read-only requests and verify original HTTP configuration before retiring private restoration evidence. Seed media only in a new token-owned upload directory assigned to the attested HTTP UID, with scoped filters and nonrecursive guarded cleanup. Preserve production and runtime oracles; strengthen historical manifest fingerprints to retain object/array and integer/float distinctions.
- Preserve the original 563-case typed safety ledger across the accepted seven-case database privacy import: require all 570 rows, pin the imported rows and insertion order to their accepted source, and verify the original 547 unchanged cases plus 16 approved error corrections without regenerating baseline goldens.

### Added

- Integrated the frozen destructive-safety parent and its accepted metadata, error, inventory, coverage, and release safeguards into the schema candidate; retained exact schema/permission-layer oracles and original JSON container types. Documented the proposed five-boundary source/package proof without adding shared runtime wiring or claiming parent/runtime acceptance.
- Corrected six combined-metadata manifest cases at their actual rejection layer: four raw permission codes and three additional native schema errors, with three separate plain-input object-authorization controls. Preserved every original input and metadata sentinel; added zero-original-callback probes and strict permission-code validator mutations. The case-level ledger distinguishes these changes from the earlier 31 native migrations and 16 additions.
- Added all-registered-ability strict input probes, type/enum/unknown-key mutation controls, and opt-in direct/native/raw-permission/gateway/individual runtime proof with callback-scoped query/capability counters and persisted-state/mutation-hook evidence. Runtime execution and shared orchestration integration remain separately gated.
- Migrated native metadata manifest errors to the exact closed-schema reason and nonhierarchical parent cases to rejection, preserving original labels and remaining assertions. Corrected two incidental empty-object-to-array input drifts in checkpoint `1c460f1`, restored the original JSON objects, and added non-associative container-identity regression coverage and explicit before/source/corrected provenance. Retained the parent and metadata runtime matrices with exact boundary-specific oracles; aligned contributor/PR schema guidance without expanding PHPStan baseline debt.
- Added destructive-operation red/green unit coverage and strict manifest policy for confirmation, raw bulk bounds, previews, canonical per-item failures, unchanged state, and preserved permission denials. Migrated existing bulk/error/trash/taxonomy callers without dropping their assertions.
- Added opt-in disposable direct/registered/gateway/individual-tool proof runners with collision checks, persisted post/meta/term/file/cron snapshots, mutation observers, request-scoped database/capability faults, retained wire evidence, and owned-resource cleanup verification.
- Wire destructive safety through eight serial boundary/trash-mode combinations in full source and original-package QA. Audit native registration and bootstrap denials before temporary MU fixtures; attest actual matching CLI/HTTP configuration, reserve evidence before credentials, and restore exact owned configuration/fixtures on failure. Add filesystem/mocked orchestration and package regressions plus always-retained CI reports; source/unit evidence does not establish real runtime acceptance.
- Calibrate 16 destructive safety error expectations against real contract/package failures and unchanged official WordPress 6.9/6.9.4/7.1.1 schema/callback ordering, preserving all 563 typed inputs and no-write assertions. Retain original response bytes before associative decoding so bulk error details remain provably JSON objects; add negative array controls and bootstrap/filesystem diagnostics without bypassing failed attestation or file-deletion checks.
- Add database diagnostic privacy regressions for strict boolean opt-in, query-free direct denials, custom-prefix/multisite physical mappings and suffix collisions, and complete metric/order parity. Keep prior SQL-error and security-audit coverage; add synthetic manifest controls and owned real-table/HTTP evidence with checked table and credential cleanup.
- Wire database privacy proof through native and actual gateway/individual boundaries in contract, HTTP, and original-ZIP QA, with pre-bootstrap CLI/disposable guards, unique owned actors, separate retained artifacts, and package/bootstrap safeguard coverage.

- Added guarded recovery of an original successful release-QA artifact through a separately authorized, annotated recovery-control tag, while preserving the original release tag/source/ZIP and the existing protected publish job. Read-only run/attempt/artifact provenance and authorization checks fail closed before and after approval; the control-tag object and complete original artifact identity/digest must remain unchanged, and control-tag pushes never build or publish a plugin release. Added recovery entrypoint, postapproval identity drift, immutable-artifact and missing-prerequisite regression coverage and a normal/recovery runbook.
- Explicitly install and verify publish-host Subversion before release preflight and retain it for post-publication verification. Clarified the publish job and preapproval summaries as GitHub production approval, not WordPress.org staff review, without renaming or weakening the `wordpress-org` environment.

- Reconciled all ten ranked coverage groups for #120 against named tests, effective capability controls, persisted-state/write observers and source-bound runtime evidence, with metadata acceptance kept explicit. Added focused manifest unit guards and isolated mutations protecting existing destructive no-write denials and media-update denial/readback controls; corrected stale Contributor error-envelope guidance without changing production behavior or manifest inputs.
- Wire metadata batch and SEO authorization proofs through direct, registered, gateway, and individual-tool execution in source and original-package QA; retain per-call state, mutation hooks, advertised catalogs, raw wire results, and failed-run artifacts. Package and bootstrap safeguards require the disposable opt-in and non-CLI refusal.

- Added metadata presence and per-key SEO regression probes, full state snapshots and mutation-hook counters. Migrated combined-write manifest successes to explicit rejections plus separate authorized writes while retaining every original stored-value assertion, Contributor/parent/scheduling permission checks, and the dedicated future-post HTTP deletion scenario.
- Added isolated metadata HTTP transport checks for canonical errors, advertised-tool discovery, required mutation-observer evidence, and retryable session cleanup. Aligned contributor and PR metadata-boundary requirements and documented the four-boundary runtime suites separately from unit evidence.
- Added independent canonical-error assertions and strict manifest/validator mutation coverage; migrated existing error expectations without removing persistence, hook, scheduled CRUD, or success-payload checks. Documented the unreleased 3.0 migration and contributor response requirements.
- Added disposable-only actual MCP gateway/individual error probes, advertised-tool discovery, core hook/no-replay checks, provider redaction and foreign-result isolation controls, bulk-state evidence, credential cleanup readback, and retained failed-run artifacts.

- Added focused SEO keyword data/message regressions for both providers, found/missing diagnostics, Yoast precedence, SEOPress fallback, and no-keyword behavior. Shared inert fixtures exercise exact metrics, complete diagnostic arrays, and scores through units, the ability manifest, and the existing MCP HTTP client; all previous permission cases remain unchanged.

- Added partial #120 test-only coverage for permanent media-delete denials with persisted row/metadata/file evidence, real Contributor draft/publishing boundaries, private/trashed direct getters, and remaining media/SEO/list permission negatives. Added pure-helper characterization and validator mutation tests; retained existing runtime policies, positive cases, and separate unresolved batch metadata work.
- Add isolated actual-core standalone metadata authorization checks through direct callbacks, abilities, and authenticated MCP HTTP, including effective capability filters, persisted-state denial evidence, provider policies, and temporary-filter cleanup. Retain success/failure reports even when cleanup fails, upload them from contract/HTTP/package workflows, and verify the new runner in mocked package orchestration. Preserve the existing provider create-success contracts and keep the broader metadata release decision open.

- Added comment moderation regression fixtures, mapped-CPT controls, persisted content/status assertions, and mandatory denial/error-compatibility cases in the security QA policy. Dedicated direct/ability/HTTP comment evidence is retained for seven days, including raw transport envelopes and comment/metadata state hashes. Cleanup failures are recorded without blocking later cleanup or failed-run evidence, with injected failure regression coverage.
- Added a software development lifecycle overview that maps issue intake, design, implementation, QA, release, and maintenance to the repository's strategy documents and sources of truth.
- Documented the agent threat model, client-side approval and recovery guidance, annotation scope, and delegated Site Kit access expectations without changing runtime permissions or response contracts.
- Added focused diagnostic configuration/privacy regression coverage, scoped database-error fixtures, and permission cases while preserving the existing table-identifier contract.
- Added paired diagnostic authority-syntax cases covering malformed escapes and valid local, internationalized, escaped, and IP-literal configurations without modifying the original diagnostic proof runner.
- Added backslash persistence regressions for prepared metadata, media text, direct structured metadata, permission-denied no-write controls, and authenticated MCP post writes.
- Added parent-assignment regression coverage across direct callbacks, the WordPress ability wrapper, and real MCP HTTP, with fixture-only corrupt graphs, stored-state/write-hook evidence, an unchanged normal 85-ability audit, and dedicated detailed JSON artifacts retained for seven days.
- Added CLI-only image download fixtures covering real cURL/Fsockopen cancellation, byte counts, integrity and failure cleanup, handle isolation, and DNS policy tests. Contract CI retains synthetic client/server evidence for seven days; required media manifest roles and rejection scenarios are enforced.
- Added deterministic scheduling boundary tests, eight-ability scheduling/permission coverage, no-write and cron regression evidence, and actual HTTP scheduling error envelopes. Docker QA retains dedicated scheduling JSON for seven days and fails when that evidence cannot be written.

- Added taxonomy write regression QA for all six write abilities: default roles, remapped capabilities, WordPress alias/filter semantics, per-term denials, unchanged persisted data/hooks on denial, not-found precedence, and truthful default-category deletion. Contract CI always attempts to retain the dedicated synthetic-fixture JSON summary for seven days, including failed runs when available; unit tests separately force rare zero/false/storage-error return paths. Security manifest validation now requires negative coverage for all six writes.

- Added real-core targeted patch HTML regressions with persisted raw-content and untouched-block hash evidence, replacement sanitization, effective-capability save filtering, target/precondition failures, and object-denial checks. The contract lane runs these checks and retains `patch-html-summary.json`; the manifest and security validator also protect affected ability coverage.
- Added Site Kit local-capability and delegated-permission regression coverage, required manifest scenarios, real MCP fixture checks, a separate read-only upstream permission inspector, and matching contributor/PR guidance.
- Added fresh-process enabled/disabled WordPress trash regressions to Ability Contract QA, with persisted row/metadata/taxonomy/descendant/comment checks, deletion API/hook observation, permission/error precedence, mixed bulk outcomes, and comment-status characterization. Reject web access to the mutating runner before argument handling or WordPress bootstrap. Retain both runtime summaries as PR artifacts and add the missing affected post/page/comment trash manifest denials.
- Added focused webmaster verification privacy/cache regressions with deterministic HTTP/DNS/plugin inspection counters, real WordPress transient/HTTP-count contract assertions, and required Subscriber/Author omission assertions in the security validator.
- Added a private security policy and issue routing, with latest-stable security fixes and best-effort reporting expectations.
- Added stable fail-closed PR gates, PHP 8.4 coverage, retained Docker summaries, and dedicated workflow/shell security linting.
- Added verified test-dependency pins and compatibility promotion checks, including current-toolchain package coverage.
- Added release ancestry/static/unit gates, validated-artifact transfer, package metadata regression coverage, production serialization, and publication recovery checks.
- Added a dry-run-first, manually dispatched issue backlog importer that converts `ISSUES/` Markdown files into labeled GitHub Issues and skips source/title duplicates on reruns.
- Added WordPress.org plugin directory branding assets (icon and banner PNGs in `.wordpress-org/`) for the plugin-deploy action to sync to the SVN assets section.
- Added protected WordPress.org SVN deployment to the tag-based release workflow, including pinned action usage, GitHub Actions secret guidance, SemVer/SVN tag policy, and full release documentation coverage.
- Added CI/CD, security, and release strategy guides with official GitHub and WordPress references for maintainers operating the approved WordPress.org plugin.
- Added E2E manifest fixtures and missing-path assertions for permission hardening coverage, including filtered private/trash list results and sensitive identity-field absence checks.
- Added a layered QA strategy guide, PHPUnit/PHPStan QA commands, unit-test scaffolding, and separate GitHub Actions lanes for Static QA, Unit Tests, Ability Contract QA, Full MCP E2E QA, and Release Package QA.
- Added environment-specific QA notes for GitHub Actions, Windows PowerShell, and Windows Git Bash.
- Added secondary in-depth E2E CRUD QA that exercises real MCP Adapter HTTP JSON-RPC sessions against the default server.
- Added E2E manifest coverage for expanded Yoast SEO metadata writes and the read-only Yoast metadata inspection ability.
- Added E2E manifest coverage for SEOPress metadata writes and the read-only SEOPress metadata inspection ability.
- Added agent branch freshness preflight guidance to reduce avoidable PR merge conflicts.
- Added Yoast SEO and SEOPress installation to local and CI E2E bootstrap coverage, including coexistence guardrails for Yoast-backed updates.
- Added local QA preflight-only modes and clearer missing-tool guidance for PHP, Composer, Docker, and Bash prerequisites.
- Added manifest E2E setup support for temporarily overriding active plugins in scoped ability cases.
- Added cross-platform local QA helper scripts, a Composer QA command, and a lightweight E2E manifest validator for contributor preflight checks.
- Added security QA policy validation for risky ability permission callbacks and permission-hardening manifest coverage.
- Added scheduled/manual Compatibility QA for primary and floating-latest WordPress Docker stacks.
- Added a dedicated Coding Standards workflow that installs Composer dev dependencies and runs PHPCS on pushes, pull requests, and manual dispatches.
- Added an E2E mu-plugin fixture for custom post type ability coverage.

### Changed

- Extracted partial #119 row 2 simple capability checks into `Webmastery_MCP_Permissions` for Health, Security, Site Info, and Webmaster Verification only. Retained public facades, deferred current-user evaluation, trusted local denial diagnostics, direct verification authorization, and unchanged registration/execution contracts. Added pre/post-extraction callback characterization, helper mutation controls, bootstrap/package-map guards, and contributor guidance. Remaining permission closures and object helpers are still outstanding.
- Isolated capability characterization fixtures under `Wstm119Permissions` / `wstm119_permissions` so they can load alongside the independent #119 plugin-inventory fixtures without function redeclarations or shared test state.

- Partially addressed #119 by sharing the unchanged active-plugin-basename inventory between backup and performance diagnostics through `Webmastery_MCP_Plugins::active_basenames()`. Added isolated characterization of ordering, casts, malformed options, fresh reads, diagnostic responses, and permissions. SEO and Site Kit provider-readiness policies remain separate; other helper rows are not included.
- Updated the verified MCP Adapter baseline to 0.6.1 and its matching SHA-256; distinguished current configuration from the historical 0.5.0 rollout evidence without changing WordPress or PHP support.
- Raised PHPStan analysis from level 0 to level 5 with an explicitly PHP 8.0-targeted, generated/reviewed baseline of 35 existing diagnostics in 21 exact file/message/identifier/count entries. Enabled unmatched-ignore failures, documented incremental debt reduction, and added isolated regression guards for new errors, count growth, and stale-entry removal in static QA and both CI PHP safeguard lanes. Plugin behavior, schemas, dependencies, and runtime tests are unchanged.
- Mock the metadata authorization stage in the isolated compatibility bootstrap test, assert cron isolation and exactly one invocation in every QA mode, and preserve the real runner's non-CLI rejection checks.
- Run release/tag QA against an extraction of the original ZIP with explicit harness-only mounts instead of the checkout; retain source/archive hash checks, a pristine Plugin Check extraction, final runtime-tree validation, and an unchanged archive digest. Added real-orchestration stub/tamper regressions, cleanup failure propagation, and scoped Git Bash host-PHP path conversion without changing ordinary source E2E.
- Disabled request-triggered cron before disposable QA bootstrap to isolate whole-database no-write assertions from background enclosure cleanup; retained explicit scheduling checks and detailed regression reports in compatibility lane artifacts.
- Updated the development-only PHPStan engine to 2.2.14, retaining PHP 8.0 compatibility and the existing analysis level; stronger analysis and schema coverage remain separate work.
- Updated development-only WordPress stubs to 7.1.0 for static analysis; the plugin's WordPress 6.9 and PHP 8.0 minimum requirements are unchanged.
- Updated the verified `actions/cache` pin to v6.1.0 on GitHub-hosted QA runners, retaining Composer cache paths, keys, and restore-key behavior.
- Updated the verified `setup-php` action pin to 2.37.2, retaining the PHP 8.0/8.4 QA matrix and existing release inputs and permissions.
- Pinned checkout workflows directly to the verified `actions/checkout` v6.0.3 commit instead of its annotated tag object; checkout inputs and permissions are unchanged.
- Made the image-download fault-injection fixture use the available native cURL progress callback on PHP 8.1 as well as newer PHP versions, without changing production behavior or regression assertions.
- Shared the component-aware URL parsing stub in the unit-test bootstrap so Media and Site Kit tests can load together without duplicate function declarations; retained the guarded Media fallback and namespaced verification helper.
- Site Kit permission regression QA now fails explicitly if its required JSON evidence cannot be written, rather than reporting success without a persisted summary.
- Refreshed setup, CI, QA, automation, and release documentation for verified active main CI enforcement on September 17, 2026. Recorded the passing compatibility pipeline and all five approved bot PR workflows, retained routine approval requirements, and distinguished PR #140's unmerged MCP Adapter 0.6.1 candidate from main's 0.5.0 baseline. Preserved older verification dates for controls not rechecked.
- Fixed compatibility baseline CLI parsing of the workflow's `--mcp-adapter-sha256` and `--wp-cli-sha512` options. Added real-argv fixture regressions for both metadata-generation jobs, promotion/no-op behavior, and rejection before writes without relaxing the supported-option or validation rules.
- Limited compatibility promotion conflict detection to open pull requests so completed baseline updates do not block later auxiliary dependency updates for the same WordPress and MCP Adapter versions.
- Made the case-study listing fixture use explicit ID ordering so expected results do not depend on whether setup spans a timestamp boundary.
- Fixed floating Plugin Check and SEO installs to omit the version flag, and made package QA reject Plugin Check errors even when WP-CLI returns success.
- Advanced the verified WordPress baseline and `Tested up to` header to 7.1 while retaining MCP Adapter 0.5.0 and the other dependency pins.
- Patched vulnerable Composer development dependencies and added weekly Composer/GitHub Actions updates.
- Configured production review and deployment-tag restrictions, main history protection, release-tag controls, read-only default Actions tokens, private reporting, Dependabot security features, secret scanning, and push protection, verified September 16, 2026. Required CI rules were staged disabled then; their activation was verified September 17 after the real bot PR checks passed.
- Replaced the assumption that dispatched bot checks satisfy merge protection with an explicit approval-based PR workflow path.
- Updated CI, QA, release, and contributor guidance during the September 16 staging phase to distinguish enforced GitHub settings from then-pending check activation and to document the remaining PHP 8.0 integration-coverage gap.
- Expanded Compatibility QA to discover official WordPress and MCP Adapter releases, isolate baseline and candidate combinations, record resolved runtime versions, and open a maintainer-reviewed baseline-update PR only after all candidate tests pass.
- Updated README.md to lead with the 70+ ability count and supported MCP clients, and to make the WordPress.org search-and-install flow the primary installation path while moving the GitHub release ZIP and clone steps into a manual/development install note.
- Expanded repo governance documentation so the official WordPress.org Detailed Plugin Guidelines are explicitly mapped to QA release readiness, security/privacy review, release strategy, contributor guidance, and PR review.
- Numbered the GitHub Actions workflow and job display names with `# -` prefixes so required checks align with the QA strategy guide.
- Matured the QA strategy for the approved WordPress.org plugin by documenting security-sensitive ability coverage, compatibility triage, stricter debug-log expectations, and release transport coverage.
- Updated Release Package QA to run both Ability Contract QA and Full MCP E2E QA before package validation and Plugin Check.
- Expanded the QA strategy guide with a phased execution appendix for aligning existing commands, hardening fast checks, deepening Docker coverage, adding compatibility checks, scaling E2E maintainability, and introducing advanced quality signals.
- Updated E2E PR comments to replace static success bullets with runtime-derived run facts, case pass/fail counts, debug-log status, changed files, and separate PR-head/tested-merge commit SHAs.
- Updated E2E runner behavior so local runs can optionally manage Docker Compose startup and cleanup while preserving CI behavior.
- Updated E2E ability manifest coverage counts and cases for bulk post operation abilities.
- Updated release, E2E, PHPCS, Composer, and documentation automation references for the Webmastery Site Toolkit for MCP package rename.
- Fixed the README top-navigation Security link to point to the renamed `## Security Best Practices` heading anchor (`#security-best-practices`).
- Updated all 17 workflow checkout pins, including release recovery checkouts, to the verified `actions/checkout` v7.0.1 commit. Existing workflow events are compatible with its fork-PR checkout restriction; checkout inputs, disabled credential persistence, permissions, and release approval controls are unchanged.

## 1.6.0

### Added

- Added WordPress Coding Standards tooling via Composer and `phpcs.xml.dist`.
- Added contribution and PR checklist guidance for WordPress.org Detailed Plugin Guidelines review.
- Added manifest-driven E2E ability coverage via `tests/e2e/abilities-manifest.json` and `tests/e2e/ability-runner.php`.
- Added an E2E coverage gate that fails when any registered `webmastery-site-toolkit-for-mcp/*` ability is missing from the manifest.
- Added E2E execution coverage for the current 33 registered abilities with 45 manifest test cases, including positive and negative permission cases.
- Added E2E PR comments that report ability coverage counts, tested dependency versions, commit SHA, and workflow run URL.
- Added failure artifact collection for E2E failures, including Docker Compose logs, WordPress debug logs, and E2E summary JSON.
- Added E2E documentation in `tests/e2e/README.md` describing the rule that new or changed abilities must include manifest test coverage.
- Added a pull request checklist reminder to update `tests/e2e/abilities-manifest.json` when abilities are added or changed.

### Changed

- Updated README and WordPress.org readme documentation to include plugin management abilities and administrator role requirements.
- Updated repository/documentation references to align with the Webmastery Site Toolkit for MCP package rebrand.
- Replaced generic `WP_MCP_` PHP class prefixes with `Webmastery_MCP_`.
- Clarified E2E manifest coverage documentation for the current 37 registered abilities and 57 manifest test cases.
- Updated pull request and contribution guidance so external contributors can apply WordPress.org guideline checks when relevant and keep docs, changelogs, and E2E coverage in sync.
- Added repository agent instructions for repeatable ability, documentation, changelog, contribution, and validation workflows.
- Clarified that local agent validation is a preflight check and GitHub Actions remains the authoritative PR validation gate.
- Consolidated release automation to the tag-based `release.yml` workflow.
- Hardened release validation to check tag, plugin header, `readme.txt` stable tag, plugin release notes, artifact contents, and duplicate release state before publishing.
- Updated E2E Docker testing to run against WordPress 7.0 with PHP 8.2 and MySQL 8.0.36.
- Pinned GitHub Actions to immutable commit SHAs and updated `actions/checkout` to a Node.js 24-compatible release.
- Split E2E PR commenting into a separate no-checkout job with write permissions isolated from PR-controlled code execution.

### Fixed

- Avoided Docker Compose project-name collisions between local and GitHub Actions E2E runs.

### Removed

- Removed redundant `auto-close-issue.yml` automation in favor of GitHub's native `Closes #N` / `Fixes #N` / `Resolves #N` behavior.
- Removed `auto-pr-from-issue.yml` placeholder PR automation.
- Removed merge-based `auto-release.yml` automation to avoid overlapping release paths.
- Removed `.github/README.md` so GitHub shows the project root `README.md` on the repository homepage.
