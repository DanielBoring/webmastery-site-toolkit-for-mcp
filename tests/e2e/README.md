# Ability Contract and Full MCP E2E QA

For the full repository QA posture, including static checks, unit tests, release checks, and GitHub Actions trigger policy, see [`docs/00-sdlc-overview.md#qa-at-a-glance`](../../docs/00-sdlc-overview.md#qa-at-a-glance).

The Docker QA suite has two layers:

1. Ability Contract QA is ability-driven. Every registered `webmastery-site-toolkit-for-mcp/*` ability must be represented in `tests/e2e/abilities-manifest.json`.
2. Full MCP E2E QA uses real MCP Adapter HTTP JSON-RPC requests against `/wp-json/mcp/mcp-adapter-default-server` to prove a remote MCP client can create, read, update, and delete content through the adapter transport.

## Released 2.6.0 / Adapter 0.7.0 comparison

`bash scripts/adapter-release-assessment.sh` is a separate, focused historical
package test, not the current 3.0 manifest suite. Set a fresh
`COMPOSE_PROJECT_NAME`; it accepts no remote site URL. It downloads digest-pinned
production ZIPs, compares GitHub and WordPress.org file bytes, mounts the unchanged
GitHub package read-only, and tests Adapter 0.6.1 before 0.7.0 on the same owned
installation. Test support and a disposable individual-tool server are separate
from production files. No candidate code executes as root.

The comparison covers all 75 native-install ability discoveries, info responses,
individual projections and annotations; representative successful reads, draft
writes, allowed/denied capabilities, malformed-input no-write checks, plain-text
released errors, and protocol negotiation. New-protocol requests include exact
per-request metadata and HTTP method/name headers. Raw responses, private actor
credentials and logs stay in the existing private QA state directory; do not upload
that directory. The wrapper removes only its verified owned Compose resources.

Run the guard/parser tests with
`python -B -m unittest discover -s tests/unit -p test_adapter_release_assessment.py -v`.
The focused PR/manual workflow runs native WordPress 7.1.2/PHP 8.2 and
WordPress 6.9/PHP 8.1 lanes. See the
[assessment](../../docs/reference/mcp-adapter-0.7-assessment.md) for provenance, measured
results and what this does not establish.

### Exact pending-3.0 candidate mode

Pass a clean candidate checkout and its original production ZIP as two arguments
to `scripts/adapter-release-assessment.sh`. This mode pins main commit
`115b577bf59e4d3c33b0ccc78d9317e09efab3e1`, verifies the complete production
inventory against Git bytes, and uses that checkout's current 85-ability
manifest. It keeps the historical 2.6.0 parser/oracle separate from candidate
canonical JSON errors, strict inputs, bounded projections and bulk destructive
safeguards. Use a fresh owned project for every run; no remote endpoint is
accepted. See the assessment for exact artifact identity and runtime results.

For broader source/package acceptance, use the candidate's documented
`scripts/qa-run.sh all` and `scripts/qa-run.sh package` in **separate checkouts**.
Do not run them concurrently in one checkout: its retention guard deliberately
blocks lifecycle changes while another proof is active or cleanup is unresolved.
To assess Adapter 0.7.0, explicitly set `MCP_ADAPTER_ZIP` and the verified
`MCP_ADAPTER_SHA256` when overriding the pinned version; the default QA baseline
is now 0.7.0.
Current source/package proof guards also admit Adapter 0.7.1 for runtime
assessment; unknown future versions remain rejected. Admission is not a passing
compatibility result: the complete assertions and verified cleanup must pass.
The historical 2.6.0 comparison remains fixed to 0.6.1 and 0.7.0. See
[compatibility failure triage](../../docs/07-compatibility-qa.md#reading-failures)
for the 0.7.1 and 0.7.2 admissions and the distinction between a guard failure and a runtime
regression. The 2025-11-25
HTTP clients must send the matching `MCP-Protocol-Version` header on session
requests, including notifications and cleanup; Adapter 0.7.0 rejects its absence.
The shared tool-call helper encodes empty argument maps as `{}`, not `[]`;
the Adapter no longer repairs a JSON array where the wire schema requires an
object.
Retain failed owned stacks and private evidence when cleanup cannot be proven;
never bypass their guards or upload private captures.
## Current source, package and publishing QA

Use `bash scripts/qa-run.sh all` for a fresh owned source run and
`bash scripts/qa-run.sh package` for the installed original ZIP. Local sessions
use local Docker; cloud sessions use cloud containers. The launcher never
dispatches cloud work to replace local QA. `publishing` checks only the
pristine package with Plugin Check, while `release` retains both scopes.
`setup` is an internal publishing prerequisite and is never product acceptance.

QA runs WP-CLI commands with `--context=cli` to avoid first-run admin
redirects. Before product tests, a second PHP process must report the
Toolkit as `active`. Check `activation-status.txt` in the run's artifact
directory for `active:0`. See the [compatibility report guide](../../docs/07-compatibility-qa.md#reading-failures)
for failure codes. Run `bash tests/compatibility-dependency-policy-test.sh`
to exercise a silent exit, inactive status and failed commands offline.

`bash scripts/qa-floor.sh` builds a genuine PHP 8.0.30 / WordPress 6.9 image
using PHP packages with verified security backports. Both the CLI and Apache
packages must meet the patched package revision for their PHP branch. The
protected HTTP observations confirm which PHP branch actually serves requests.
The PHP 8.1 compatibility job builds its own image using the same fixture.
See the [minimum-runtime QA guide](../../docs/06-minimum-runtime-qa.md) for
the package checks. Docker is the default. The Podman local-API adapter has
modeled controls but no verified source/package runtime result yet.

Every success case has an explicit assertion. The formerly smoke-only taxonomy
cases check response fields and native create/delete state; comment actions
check exact IDs/statuses; SEO overview checks its bounded sample contract.
Health/security diagnostics require nonempty findings and integer summary
counts that match actual buckets. Permission and no-write cases remain intact.

## 3.0 canonical error coverage

All manifest failures require `expect_error_shape:"canonical"`, a seven-category
`expect_error_code`, and an exact `expect_error_reason`. The independent
`error-contract-assertions.php` rejects missing keys, scalar errors, non-object
details, unknown reason mappings, and false wire success. Existing state,
permission, hash, scheduled CRUD, and bulk-item assertions are retained.
Canonical core schema/permission messages are intentionally fixed and do not
echo input values. See the [3.0 migration guide](../../docs/reference/3.0-migration.md).

Historical baseline comparisons require the pre-migration runner from 2.6.0;
the current strict canonical parser intentionally rejects those old envelopes.
Do not weaken current assertions to make a historical baseline pass.

`error-contract-runner.php` requires `WSTM118_DISPOSABLE=1` before loading
WordPress or creating credentials/fixtures. The managed harness grants it only
inside the disposable stack. A test-only MU fixture, installed after the normal
94-ability audit, exposes individual tools at `/wp-json/wstm118/tools`.
The proof discovers tools by unique advertised descriptions, retains the full
catalog and schemas, and uses the returned names (including deliberately renamed
owned/foreign probes), not guessed namespace spelling.

`error-contract.json` retains native, registered, gateway, and individual
responses; all seven categories; schema/callback and early permission failures;
known-code provider redaction; exact core hook/callback counts; foreign and
nested-success controls; mixed/all-failed bulk outcomes and stored state.
Adapter version and installed handler hash/order accompany the evidence.
Adapter 0.6.1 uses internal null structured content but **omits** that key on
the actual error wire. The parser separately accepts omitted and explicit-null
forms and rejects nonnull structured payloads; evidence records actual key
presence. Cleanup verifies owned application-password absence after revocation
and removes only owned posts. Contract, HTTP, and package workflows retain the
report for seven days, including failed runs.

The floor and pinned-core runs record actual invalid-callback registration
behavior: WordPress 6.9 rejects it with a registry diagnostic, while 7.1 accepts
registration and rejects invocation. Two synthetic probes therefore inject
non-callable callbacks via test-only reflection after successful registration;
they exercise real core execution guards on both versions, not nonexistent
tool errors. Registry rejection remains a separate exact assertion and only
those controlled diagnostic messages are suppressed from the debug log.
Execution and permission exceptions are both covered, including native 403
authorization denials and default 502 callback failures, no execution after
permission failure, and unchanged action counts.

## Destructive-operation safety coverage (3.0)

The five guarded abilities retain their original success and permission oracles,
now with `confirm:true`. Added manifest cases reject missing/false/string/number/
null confirmation, non-boolean optional flags, and 101 raw IDs (including
duplicates); 100 duplicates, mixed/all-failed previews, and known featured-image
refusal include persisted-state assertions. Unit tests separately pin callback
reasons, exact schema bounds, canonical per-ID failures, query failure with force,
and unchanged capability/trash behavior. Existing error-contract, taxonomy, and
trash runners retain all earlier assertions.

**Historical parent contract, not the current strict native boundary:**
`destructive-safety-boolean-ledger.json` records the reviewed correction from
head `6a47b52` (tested synthetic merge `22e30ea`): 547 manifest cases remain
unchanged and 16 change only expected error code/reason, with all 563 typed
inputs, ordering and other assertions preserved. WordPress 6.9, 6.9.4 and
7.1.1 accept boolean-like values during schema validation; enum checks sanitize
only a local comparison value, not the input passed to the callback. Therefore
confirmation `"true"`/`1` fails the strict callback with
`precondition_failed/missing_confirmation`; optional `"true"`/`"false"`/`0`/`1`
fails there with `invalid_input/invalid_input`. Missing/false/null confirmation,
null/array optional flags and 101 IDs still fail registered schema validation.
Direct-callback expectations and independent permission-denial checks do not
change. The strict-input candidate supersedes these 16 native expectations
with the exact calibration below; it does not rewrite this historical ledger.
Do not broadly accept multiple reasons or coerce test inputs to make them pass.
Preservation fingerprints decode JSON as objects and encode with
`JSON_PRESERVE_ZERO_FRACTION`, retaining property order and sparse case indexes.
Their goldens come from exact `6a47b52`, not the corrected working manifest.
Mutation controls distinguish both `{}` from `[]` and integers from floats.
The accepted `db041ce` privacy integration adds exactly seven cases, for 570
total: 547 original unchanged cases, 16 approved error corrections, and seven
inherited privacy cases. Each imported row has an object/type-preserving hash
derived from exact `db041ce`; tests require its exact insertion position/order
before removing only those seven rows to verify the original 563-case goldens.
Unknown extra cases, altered privacy rows, and reordered baseline rows fail.

`run_destructive_safety_qa` in the shared harness runs serially in a subshell:
`contract` selects direct callbacks and registered abilities, `e2e` selects
gateway and individual HTTP, and `all` runs all four. Each selection repeats
with actual `EMPTY_TRASH_DAYS` values 30 and 0: eight invocations in full QA.
Use only an explicitly owned disposable `COMPOSE_PROJECT_NAME`, never a live
site or another worker's project. Unit and mocked stages do not constitute
real WordPress, HTTP, floor, or original-package evidence.
Both runtime entrypoints reject an absent or invalid project name before any
Compose startup or cleanup. Package CI and pre-publication QA provide distinct
job/run/attempt-scoped names. Local callers must explicitly export their own
unique disposable name; neither the runner nor `qa-compose.sh` invents a fallback.
The local-only `SKIP_PLUGIN_CHECK=1` offline package check still needs no project
name and performs no runtime work; CI cannot use that bypass.

Before test-only MU capabilities are installed, `destructive-safety-preflight.php`
audits actual `wp_get_abilities()` against all 94 manifest abilities and records
missing-opt-in CLI failure plus HTTP 403/`CLI only.` refusal. Whole core-table
snapshots (including users, credentials, options and cron) and upload hashes
must remain unchanged across those bootstrap denials.

`destructive-safety-lifecycle.php` acquires an exclusive token-owned lock outside
the document root, keeps a private exact config backup, refuses existing MU
destinations, and configures both actual CLI and HTTP boots. It supports absent
or conventional literal trash definitions and refuses ambiguous configuration.
The runner requires `WSTM116_DISPOSABLE=1`, the runtime opt-in constant, matching
stage token and expected trash days, and an authenticated-by-token read-only
HTTP boot attestation **before creating actors or credentials**. Every observed
HTTP mutation probe also attests the same configuration. An environment flag
alone is never evidence of the server's trash behavior.
After the native audit, an independently token-owned, GET-only read-only probe
captures the original runtime. Each owned config transition allows at most five
GETs, two seconds per request, four one-second intervals and a 14-second overall
budget. Every attempt is journaled. Only a recognized previous owned runtime
with the correct owner, roots and current disk digest may retry; malformed,
foreign, denied, wrong-digest or unexpected opt-in results fail immediately.
This cache-readiness barrier never retries abilities, actors or mutations and
never resets or disables global OPcache.

Each invocation exclusively creates one token-owned subdirectory beneath the
resolved existing upload root. Only that new directory may change ownership,
to the integer UID from the exact HTTP attestation; existing site/month/upload
directories keep their ownership and modes. The HTTP probe must confirm it is
writable before actors are created. The `upload_dir` filter exists only during
seeding and is removed in `finally` before ability calls. Attachment paths,
URLs/GUIDs, reference checks and post/file absence assertions remain real.
Cleanup checks ownership, deletes only tracked unchanged files, and uses
nonrecursive `rmdir`; foreign entries, symlinks or ownership changes fail closed.
Attachment references are validated before any attachment cleanup. A reference
refusal, deletion veto or retained post prevents independent upload-file deletion
and retirement of the upload directory/marker. Safe unrelated cleanup continues;
an actor still owning a retained post is not implicitly deleted.

An exclusive `destructive-<token>` artifact directory contains `stage.log`,
`preflight.json`, and uniquely named `<enabled|disabled>-<boundary>.json` reports
with append-only `.jsonl` journals. The runner exclusively reserves both files
before WordPress bootstrap, records each successful/failed case, and retains a
partial summary on fatal shutdown. Do not overwrite or relabel failed attempts.
Boot failures retain CLI identity, HTTP status, public REST error and response
digest before credentials; successful HTTP attestation additionally records
server SAPI/UID and config digest. Deletion
diagnostics retain actual HTTP unlink-path ownership/writability and fresh CLI
file existence/content evidence. No persisted-state or file-deletion assertion
is waived. On EXIT, the stage restores exact prior config bytes/mode/UID/GID and
removes the owned mutation loaders, then requires HTTP to converge to the
captured original runtime before removing the read-only probe and retiring the
private backup/lock. It preserves the parent's cleanup trap. Restoration failure
is independently nonzero and retains the private backup and necessary owned
read-only evidence; an earlier failure remains the exit status. The fixes target
the proven `4edeb17` stale-config and root-owned-upload failures; the historical
`6a47b52` first-enabled boot failure remains undiagnosed.

Before acquiring or mutating runtime configuration, the stage exclusively arms
`build/wstm116-retention-<compose-project>` on the host checkout. It contains only
the owner token, project name and source SHA, never configuration or credentials.
Retirement requires verified restoration plus an explicit, strictly boolean,
source/boundary/trash-bound `cleanup_complete` report from every invoked runner.
An ordinary case failure with proven successful cleanup still tears down normally;
missing/incomplete cleanup proof retains the runtime and its upload evidence.
Both outer wrappers and source/floor workflow cleanup honor this guard and skip
`down -v` while it exists. Any retained, foreign, invalid or symlink guard blocks
restart and artifact/package replacement, even under another project name.

A retention failure requires manual recovery of that exact owned runtime; do not
delete its guard or run Compose teardown merely to unblock another run. Preserve
private backup/probe and attachment ownership evidence, resolve the recorded
failure, and verify original configuration and owned cleanup before retirement.
Private configuration stays outside ordinary artifacts inside the retained
runtime. This protects against harness teardown, not disposal of an ephemeral
hosted runner; public reports must never be represented as a private-config backup.

The temporary individual fixture exposes the real `/wp-json/wstm118/tools`
catalog. The runner reuses `metadata-transport.php` for actual advertised names,
retains actor catalogs, and parses Adapter 0.6.1 errors as `isError:true` with
one canonical JSON text block and absent/null `structuredContent`, not a
structured error object.
For successful bulk summaries, the runner also retains the original HTTP body
and checks `details` object types before associative decoding can turn `{}` into
`[]`. Both structured and text payloads must agree when both are present; an
actual array remains a failure. State and hook evidence is captured before this
wire-shape assertion, so a parser failure cannot hide the operation's effects.

The same stage uses the mounted plugin root in source, floor, and original
development-ZIP QA. Tests are harness-only mounts for package QA; production
does not fall back to the checkout and ZIP bytes remain immutable. Contract,
HTTP and package workflows upload the complete stage directory even on failure;
compatibility lanes already retain the complete artifact tree. Archive reports
before starting a new suite. The wrapper refuses existing output; choose a fresh
project and artifact directory instead of deleting prior evidence.

The runner distinguishes callback permission outcomes from execution denial;
compares preview summaries to real writes; snapshots posts, postmeta, terms,
termmeta, taxonomy relationships, cron, and owned upload bytes; and records
mutation hooks. It probes featured-image, literal URL, GUID, unused media,
forced known-reference deletion, forced scan failures, and final object denials.
HTTP fault injection and observers are authenticated-actor/request scoped and
return a unique nonce attestation through the owned control option.
Cleanup verifies absence of owned posts/meta/scheduled events, terms/meta,
uploads, users/application passwords, and the control option, retaining failure
evidence even when cleanup fails. The stage, not a manual config edit, manages
the MU loaders and runtime opt-in. Actual eight-invocation/floor/package
acceptance must still be established on the exact source under review.

## Metadata batch and SEO authorization coverage (3.0)

`metadata-batch-fixture.php` independently lists 34 removed aliases and 147
presence variants (values, null, empty arrays/strings, containers, raw keys,
unknown reserved prefixes). `metadata-batch-runner.php` exercises all eight
built-in/fixture-CPT create/update entrypoints. It requires explicit
`WSTM110_BATCH_DISPOSABLE=1` in an owned disposable runtime and selects
`direct`, `ability`, `http` (gateway), or `individual` execution with
`WSTM110_BATCH_BOUNDARY`. Never enable it on a
shared or live site. Whole posts/postmeta/terms/taxonomy/relationship/cron
snapshots and pre-write/save/status/metadata/term hook counters detect even
insert-then-delete fake rollbacks. Artifacts retain every input and observation.
Each boundary expects 1,176 rejections plus four positive draft/plain-update/
individual-metadata/publish workflows. HTTP observation requires a request-scoped
token and an explicit response header from `metadata-batch-http-fixture.php`;
a missing header is a failure, not evidence of zero hooks.

`seo-metadata-runner.php` uses the same opt-in and boundaries with the temporary
`seo-metadata-fixture.php` forbidden-read observer and existing standalone
authorization fixture. With both real SEO providers active, it expects 252 cases:
40 keys on posts/pages under map denial, final-user-cap denial, and explicit
primitive-grant controls; eight analysis cases; two score-filter cases; bounded
overview observations; and URL-only head refusal. Individual HTTP requires the
temporary `wstm118-individual` server after the normal registration audit.
The two score cases also check the advertised `publish` default, omitted-status
inclusion/exclusion as an owned fixture moves through publish/draft/private/pending,
and explicit status/`any` inclusion before the existing denied-key/no-read check.
They retain each original call within the existing case inventory; no schema
ledger or manifest count changes are needed for this default change.
These runners retain raw responses and observer evidence, revoke their own
application passwords, and remove owned objects/options. Unit transport seams
prove strict error handling, discovery ambiguity, required observer evidence,
and session-cleanup failures; they do not establish actual HTTP/provider results.

The manifest replaces ten obsolete combined successes with original-payload
no-op rejections, plain creation/update, and 54 exact-key standalone writes.
Every original normalization/backslash and unrelated-key assertion is retained.
`capture_post_id` captures only a successful created object for subsequent
calls. `assert_metadata_boundary` adds full state and zero-hook proof to
combined-input denials. Contributor publication and parent-assignment checks
keep their original permission purpose using plain payloads; scheduling keeps
metadata sentinels instead of injecting aliases into every request.

SEO unit probes reject reads of each of 40 denied keys before they occur,
check authorized score pagination and total counts, prohibit opaque head
requests, and enforce the overview's single 100-ID query / at most 400 reads.
Unit observations are not substitutes for actual WordPress/provider/HTTP QA.
The [migration guide](../../docs/reference/3.0-migration.md#metadata-and-seo-authorization)
documents all changed user-facing contracts.

## Strict input-schema coverage and acceptance ledger (3.0)

### Native validation phase and frozen safety integration

The schema candidate normally integrates frozen safety source
`f93b7d11bec24620f5dd51202db3e6cb1df020d9` (tree
`c402e4a33a166c02d45f3ca831dfa11504ea55c2`). Its source acceptance is not
runtime acceptance of this integrated candidate. Shared startup, lifecycle,
retention, cleanup, and workflow orchestration are inherited unchanged.

The public owned `validate_input($input = null)` override delegates to core
once, returns core errors unchanged, preserves empty-schema behavior, and
then runs the existing strict helper before permissions. WordPress 6.9,
6.9.4 and 7.1.1 expose this public signature and ordering. Coordinator's
unchanged-core 18-row probes on each version established the earlier masking:
core accepts ten boolean-like invalid inputs, then the raw wrapper rejects
them, and core execution masks that rejection as a permission failure.
Those probes are the historical red evidence, not a new runtime pass.
Official core hashes remain in `destructive-safety-boolean-ledger.json`.

`NativeInputValidationTest` covers the new phase using an explicit lifecycle
double, not a substitute for core or HTTP acceptance. Parent error identity,
ordering, default normalization, validation filters, formats/combinators,
empty schemas, success/denial/output/exception behavior and a strict-check
mutation are separately tested. The source proof runner now hashes
`class-ability.php` as well as the input helper. Its numeric-string ID input
is identical, but native expected reason changes from
`ability_invalid_permissions` to `ability_invalid_input`, and observed
permission-wrapper calls change from one to zero. The added destructive
typed matrix rejects before resolving target IDs. Direct preflight and raw
metadata presence precedence are unchanged. Zero-work assertions concern
original callbacks/capability/query/mutation boundaries, **not all core
hooks**; normal core invocation, normalization, validation filters and
pre-execution short circuits retain their semantics.

### Standalone permission defaults

Adapter 0.6.1 converts an empty object to null for a declared empty root default,
then invokes target permission checks without native execution's normalization.
The owned permission boundary now materializes a declared default only when
input is null and the schema's type is exactly `object`, before calling the
parent once. It does not call `normalize_input()` or `validate_input()`, broaden
scalar/nullable/untyped schemas, or change raw callback validation.

The immutable `436191f` source reproduced eight default-preflight failures and
14 unchanged controls on each of official WordPress 6.9, 6.9.4 and 7.1.1 with
actual Adapter 0.6.1 normalizer/gateway/individual preflight methods. Distinct
candidate snapshots pass the same 22-case contract on all three versions.
These are PHP 8.4 isolated-library observations, not PHP-floor, bootstrapped
WordPress, database or HTTP acceptance: inert platform functions provide the
outer environment, real database registration/permission code runs, and a
counter replaces database execution. Exact upstream Git blobs, file hashes,
baseline/candidate hashes and raw RED/GREEN output are retained with that proof.

`PermissionDefaultTest` separately uses the explicitly labeled lifecycle double
and real plugin registration/wrappers/permission/database callbacks against a
controlled database. It covers unchanged redaction and raw-name opt-in, genuine
denials, malformed flags/defaults, required fields, raw null rejection, foreign
namespaces, metadata precedence, no normalization replay, native errors,
filter order, reentrancy and actual-source mutations. The double accepts the
schema `description` annotation but still throws for unmodeled constraints.
Neither evidence layer changes privacy-runner oracles or the 78 canonical-error
cases, and neither claims new real runtime acceptance.

### Preserved typed manifest

The independently derived `input-schema-integration-ledger.json` pins all
**589 ordered typed cases**, including full before/after content for exactly
52 changed parent cases and the 19 previously reviewed additions. Its source
is frozen `1bf2eb2` plus the exact seven privacy rows from `f93b7d1`, not a
regeneration of expectations from the working manifest. It reconstructs all
570 parent cases exactly before applying the unchanged historical
563-case/547-unchanged and seven-privacy-row goldens. Empty objects, integers
versus floats, case/property order, roles, unchanged-state evidence and
metadata sentinels are preserved. Unexpected extras, omissions, reordering,
type drift, altered reasons, changed no-write fields or modified additions
fail projection controls.

Current coverage is **589 cases / 85 abilities / 307 negatives**. The earlier
34 migrations include four already-approved nonhierarchical-parent zero
success-to-failure corrections and their replacement state oracles; they are
not represented as new reason-only edits. Only the 18 newly approved safety
and privacy cases are limited to the indicated native error fields.

| Calibration relative to frozen f93 | Cases | Direct result retained | Native/raw-permission/gateway/individual strict result |
| --- | ---: | --- | --- |
| Confirmation string `"true"` / integer `1` across five destructive abilities | 10 | `precondition_failed` / `missing_confirmation` | `invalid_input` / `ability_invalid_input` |
| Optional dry-run/force string `"true"` / integer `1` | 6 | `invalid_input` / `invalid_input` | `invalid_input` / `ability_invalid_input` |
| Database table-name flag string `"true"` / integer `1` | 2 | Direct method `invalid_input` / `invalid_input` | `invalid_input` / `ability_invalid_input` |

`DestructiveNativeBoundaryTest` executes the exact 16 malformed manifest inputs
through the real plugin Input/Response/Ability classes and production callback
bodies, using the explicitly limited `WP_Ability` lifecycle double and
namespace-local read/capability/query/write spies. It compares registered native,
raw permission, wrapped direct, and original direct paths without changing flag
types or stripping schema constraints. Native rejection must precede permission
and execution; direct paths retain their interlock diagnostics. Valid previews
and denied-capability controls distinguish working observers from inert stubs.
The double now supports the actual bulk schema's `minItems`/`maxItems`; it still
rejects unsupported keywords. This is not actual-core, Adapter, HTTP or package
acceptance. `DestructiveBooleanLedgerTest` reconstructs the historical parent
first: its 563/547/16 preservation result alone does not exercise the current
subclass or prove those old oracles remain valid for native execution.

The privacy null row is unchanged. The original privacy hash/index goldens
are unchanged; the ledger explicitly reverses only the two authorized reason
changes before checking those hashes. The prior 34 native migrations, four
overlapping raw-permission migrations, six combined-metadata corrections and
three plain authorization controls from `1bf2eb2` remain intact. No new
manifest cases are added beyond its 19 and the parent's seven privacy cases.
All 45 original safety inputs persist; only the exact 16 native error fields
above change relative to f93.

The safety runtime still has 124 invocations per boundary per trash boot.
Exactly **86 independent raw permission observations** now require native
`WP_Error`, code `invalid_input`, reason `ability_invalid_input`: 60 invalid
confirmations (50 actor checks plus ten previews), 18 optional flags, and
eight 101-ID calls. Previously these raw permissions returned true. Direct
operation diagnostics are unchanged; native/gateway/individual result reasons
change for 24 string/number confirmation calls and 12 string/number flag calls.
The remaining 50 strict-invalid result oracles are unchanged. Valid-input actor
denials remain distinct native `forbidden` permission errors. Snapshots,
mutation hooks, cron, references, files, deletion truthfulness and ownership
checks are not relaxed. Full old/new boundary mappings are in the JSON ledger.

No local Docker, WordPress boot, HTTP, floor or package execution is claimed
for this integration. All 78 canonical error cases, actual core lifecycle,
five schema boundaries, metadata/parent/safety suites and original-package
identity/cleanup still require the coordinator's later runtime acceptance.

`InputBoundaryTest` registers the production abilities in an isolated namespace,
compares all 85 registered names against the manifest, and tests raw permission
and execute callbacks with malformed types/enums/nulls/unknown properties.
Capability/query/write sentinels require rejection before operation work.
Controls preserve omitted defaults, valid/denied authorization, arbitrary
metadata maps, dynamic taxonomy maps, and hierarchical parent semantics.
`InputProofTest` disables the actual type, enum, and closed-key checks in three
source mutants and requires them to reach the sentinel callback. State,
mutation-hook, query/capability, and missing-evidence negative controls validate
the no-work oracle separately.

The corrected schema manifest retains all 563 preexisting labels and inputs.
Checkpoint `1c460f1` did not fully preserve input identity: associative JSON
decoding hid two unintended empty-object-to-array changes. The correction below
restores the original objects from approved parent `ad26b21`; it changes no
expected error, label, role, or other assertion.

| Original case label | Field | Parent `ad26b21` | Source `1c460f1` | Corrected |
| --- | --- | --- | --- | --- |
| `wstm110 update-post rejects empty metadata presence` | `input.meta` | `{}` | `[]` | `{}` |
| `wstm110 create-cpt-mcp-case-study rejects metadata input` | `input.meta_input` | `{}` | `[]` | `{}` |

Both cases retain `invalid_input` / `ability_invalid_input`. The focused
`MetadataMigrationTest` regression uses non-associative JSON decoding, asserts
empty `stdClass` values and the complete original inputs, and distinguishes
an empty-array mutation. It failed on both source inputs before correction.
The earlier unqualified input-preservation claim and associative-decoded
migration artifact did not detect these container changes; retain that failed
evidence rather than presenting the source checkpoint as already corrected.
The authorized schema expectation changes and additions remain:

| Acceptance change | Cases | Exact new expectation |
| --- | ---: | --- |
| Combined metadata cases | 23 | Native `invalid_input` / `ability_invalid_input`; all existing state/metadata assertions retained |
| Nonhierarchical CPT parent presence | 8 | Native `invalid_input` / `ability_invalid_input`, including zero and Administrator cases; no persisted change |
| New enum/type/unknown-key and denied-role controls | 16 | Exact canonical errors, never sanitizer-coerced success |
| Total at this checkpoint | 579 | 85 abilities; 300 negatives; every registered ability represented |

The frozen-parent integration subsequently audited all raw permission assertions
and all 26 combined-metadata inputs. Six cases had stale layer-specific
expectations. These corrections are additional to the historical ledger above;
they do not change any original input or remove its state/metadata assertions.
`assert_permission` compares `WP_Error::get_error_code()`, **not** the envelope
reason: the raw code is `invalid_input`, the raw envelope reason is
`metadata_requires_separate_call`, and native schema rejection is
`invalid_input` / `ability_invalid_input`.

| Original label | Raw permission correction | Additional native correction |
| --- | --- | --- |
| `wstm120 contributor cannot transition draft to publish rejects original combined payload` | `true` to `invalid_input` | None; original 31 already include this |
| `wstm120 contributor cannot transition draft to private rejects original combined payload` | `true` to `invalid_input` | None; original 31 already include this |
| `wstm120 contributor cannot transition draft to future rejects original combined payload` | `true` to `invalid_input` | None; original 31 already include this |
| `wstm120 contributor cannot update unrelated draft` | `forbidden` to `invalid_input` | `forbidden` / `ability_invalid_permissions` to `invalid_input` / `ability_invalid_input` |
| `wstm122 denied post write preserves metadata` | No existing raw assertion | Same native correction |
| `wstm122 denied page write preserves metadata` | No existing raw assertion | Same native correction |

The original three plain Contributor transition cases retain raw `true`,
the exact publication-denial message, `forbidden`, and unchanged-state checks.
Three additional plain-input authorization controls retain raw `forbidden`,
native `forbidden` / `ability_invalid_permissions`, unchanged-state evidence,
and actual `edit_post` denial facts: `wstm120 contributor cannot update
unrelated draft with plain input`, `wstm122 denied post write with plain input
preserves metadata`, and `wstm122 denied page write with plain input preserves
metadata`. The unrelated-draft pair also retains `edit_posts:true`; the two
subscriber pairs preserve their original exact backslash/JSON metadata
sentinels. Combined cases retain the original payload, including `Denied\meta`,
and add full metadata-boundary/no-write evidence rather than claiming to reach
object authorization.

At the historical `1bf2eb2` freeze, totals were **582 cases / 85 abilities / 303 negatives**: original
563 inputs preserved, original 31 native migrations plus three additional
native migrations, four overlapping raw-permission migrations, and original
16 additions plus three plain controls. Isolated production-wrapper probes
require zero original permission-callback invocations and zero capability,
read, query or write events for combined inputs, and exercise the original
object-permission callback after removing metadata. The validator admits only
`true`, `forbidden`, or canonical `invalid_input`; mutations reject a reason
used as a code, an unknown code, and an array value. These are local proofs,
not completed native WordPress/runtime acceptance.

Historical labels mentioning allowed zero-parent behavior intentionally remain
unchanged for provenance; their assertions now reject that closed property.
The existing 151-case parent matrix is retained. Metadata runtime coverage
retains 1,176 rejects and four positive workflows per boundary; native reason
is now exactly `ability_invalid_input`, while direct/gateway/individual
presence rejection stays exactly `metadata_requires_separate_call`.
The manifest validator and its mutation test enforce that distinction.

The opt-in schema stage runs after metadata QA and before the final debug-log
check in the owned Docker test environment. Its version 2 report records the
Adapter version, the core preparation capability, and observations from each
request. Use the matching checkout to verify a report from an earlier run.

Run `bash scripts/qa-run.sh all` on the WordPress 7.2 and Adapter 0.7.4
baseline. Repeat in a fresh checkout with an earlier WordPress image to
cover the Toolkit preparation path. For Adapter 0.7.2 or 0.7.3, set
`MCP_ADAPTER_ZIP` and `MCP_ADAPTER_SHA256` to the selected asset and digest.
In the gateway (`http`) and individual schema reports, each of the 149 invalid
inputs must have one `preparation_rejections` event, zero callbacks or
mutations, and identical before/after snapshots. The three valid-input
controls must have zero preparation rejections. To check the older
callback path, override the Adapter with 0.7.1 as described in
[compatibility QA](../../docs/07-compatibility-qa.md).

With Adapter 0.7.4, call `get-post` through the default gateway and the
individual tool as an administrator. Use a valid integer ID for an existing
post, then repeat with `{"post_id":"invalid"}`. The first call should succeed.
The second must set `isError` and return JSON in the text content with reason
`ability_invalid_input` and field `$.post_id`, without echoing the supplied value.

The synthetic missing-schema error fixture clears its schema after registration
and restores only that probe's original permission callback: clearing the
property alone leaves the raw wrapper's captured empty schema active.
An isolated reflection/registration regression verifies both changes, the
schema-only negative control, untouched execute wrapping, and continued
rejection by ordinary input-free abilities. The error runner's 78 oracles are
unchanged; their integrated real-runtime rerun remains pending.

The stage exclusively owns a temporary MU **loader requiring the original**
`input-schema-fixture.php` and individual-tool fixture; copying the schema
fixture into another directory would break its relative includes. The loader
defines the schema opt-in for CLI and HTTP. **No `wp-config.php` writes** are
needed or permitted. Configuration bytes, permissions and ownership must remain
original, and an authenticated GET-only probe attests original, active and
restored HTTP/CLI state. The normal harness supplies the CPT/Site Kit fixtures.

Runner identity is mandatory before bootstrap: exact `WSTM126_DISPOSABLE=1`,
the selected `WSTM126_BOUNDARY`, stage token, project, exact source SHA, and a
new boundary artifact path. The stage proves CLI opt-in refusal and HTTP 403
before installing its opt-in or creating actors/credentials. Do not manually
invoke the runner outside its stage and then claim cleanup/retention acceptance.
Contract QA selects `direct`, `permission`, `ability`; transport QA selects
`http`, `individual`; `all` runs all five serially with no additional trash
boots. Every invocation has exactly **152 ordered cases**, or **760** for `all`.

The runner streams non-authoritative `wstm126-progress` JSON lines into the
existing `stage.log`: fixed bootstrap, preflight, journal, setup, case, cleanup
and artifact begin/end markers, the selected boundary, a 1-based case index
only for the 152 ordered cases, and current/peak allocated PHP memory bytes.
Each line is bounded to 1,024 bytes by its closed fields; a complete invocation
emits 316 records without retaining a progress array. Preflight-end reuses the
existing source sampler's actual runner and cleanup SHA-256 hashes. It does not
extend or weaken the strict HTTP boot-probe response or independently prove
loaded opcode identity. No inputs, labels, state, SQL, credentials, owner tokens,
URLs, stack traces or exception messages enter progress records.

An end marker means control reached that checkpoint, not that a case passed or
cleanup succeeded. A missing end identifies an unfinished interval only: the
last begun case is not proof of the allocation root, and interrupted output can
also leave incomplete markers. The final case artifact and independent cleanup
proof remain authoritative. Progress neither catches fatal errors nor installs
an OOM handler, reserves emergency memory, raises limits, changes exit codes,
skips cases or authorizes retirement. The existing orchestration already captures
both streams; no new capture or workflow wiring is required.

Cleanup releases full snapshots and derived table/row aliases after their last
required check, before the next fresh read. The runner also releases its setup
post map on success and on date-validation or journaling failure. Compact
identities, case evidence, query/deletion order and retention guards remain intact.
Isolated subprocess regressions use exactly 128 MiB and fresh 32 MiB payloads per
snapshot, covering successful cleanup, deletion veto and private-wire retention.
These lifetime changes still require comparative old/new memory measurements and
real runtime evidence; they do not establish the historical OOM allocation root.

**Recorded package evidence (2026-09-26).** Subsequent evidence supplements the
historical pending statements and failed captures above. Release Package run
`36215557641`, attempt 1, tested head
`5fe92e62ca9571139ba910baff33806d71f05086` through producer
`960dcb9bcbe9259aab3e8850f7ce6abe748362fd` with the same Git tree, on WordPress
**7.1.1 / PHP 8.2.33**. All **760/760 case results** passed across direct, raw
permission, native ability, gateway HTTP and individual-tool boundaries. All
five invocations completed with all **40 cleanup proof flags** true; restoration,
finalization and retention retirement returned zero.

Recorded DIRECT cleanup peak was **86,511,616 bytes (82.5 MiB)**; the largest
recorded boundary peak was **88,608,768 bytes (84.5 MiB)**. Effective
`ini memory_limit` was not sampled: these peaks do not measure the configured
limit. This is exact-tree package recovery, not integrated 3.0, supported-floor
or benchmark acceptance. Original failed evidence remains unchanged, and no
historical allocation root is inferred.

The fixture counts only SQL and capability hooks inside registered callbacks,
not bootstrap/HTTP authentication work. Malformed cases also require unchanged
posts/meta/terms/relationships/cron snapshots, zero mutation hooks, and the
exact callback observation count for that boundary; missing evidence fails.
Valid denied-role and hierarchical detach/omission controls calibrate real
authorization and writes. The runner uses unique owned actors/posts, refuses
an existing observation option, retains raw inputs/results/wire/state/counters,
records cleanup failures, and journals only its own actors, credentials,
sessions, objects and observation option. Cleanup first validates ownership.
The stage supplies the exclusive private container journal directory
`/tmp/wstm126-stage/invocations` through `WSTM126_JOURNAL_DIR`, never a public
artifact directory. The stage refuses finalization while any journal remains.
Foreign replacements or deletion vetoes retain the affected objects and their
actor/credential evidence rather than allowing implicit `wp_delete_user()`
deletion. Independent absence and original scoped-state/cron checks, not
deletion return values, determine cleanup success. Keep failed artifacts and
private recovery journals as well as later passes.

The schema cleanup projection excludes term relationships only for live,
identity-validated journal-owned posts and revisions. Relationships belonging
to foreign objects remain in the preexisting-state comparison; terms, taxonomy
rows and cron remain protected without normalization. After each post deletion,
fresh reads must prove that relationships for every already-deleted owned object
are absent, before deleting another object or advancing to sessions, credentials,
actors and the observation marker. The complete content-absence check repeats
that relationship proof. Retained or reappearing rows keep recovery evidence
and block retirement. Isolated regressions do not establish genuine runtime
acceptance or identify the exact rows behind a historical digest mismatch.

Failed preexisting-state or fresh-CLI runtime comparisons emit one
**non-authoritative diagnostic** JSON line on stderr, bounded to 4,096 bytes.
Cleanup diagnostics allow only the 13 logical snapshot section names and
expected/observed SHA-256 digests. Runtime diagnostics allow only the five
flag dimensions, three namespace-list dimensions, three loader dimensions and
`observation_absent`, also represented by digests. They reuse the already-read
snapshots/samples: no extra database queries or raw rows, credentials, journals,
wire, paths or environment values are emitted. Unknown, missing, reordered or
malformed diagnostic inputs produce a content-free `rejected_invalid_input`
record. Namespace lists are bounded to 64 entries of at most 128 characters.
These records never authorize cleanup or prove restoration; the original
comparison error, strict proof shape, retention behavior and successful output
are unchanged, including when diagnostic emission fails. A historical generic
mismatch alone does not identify the affected section, runtime field or cause.

`input-schema-proof.php` validates complete owner/project/source/boundary-bound
evidence, all 152 labels/outcomes, exact callback/error/no-work controls and
cleanup attestations. Production/package hashes are distinct from the read-only
test harness overlay. A failed test with complete proven cleanup retains its
nonzero exit but may retire the retention marker; missing, partial, malformed
or foreign proof may not. The unchanged project retention functions block
outer source/package/workflow teardown until cleanup and original actual HTTP
restoration are proven. The read-only probe/private stage lock retire last.
HTTP convergence is bounded and retries only recognized owned stale state,
never mutations or global OPcache/configuration changes.

Source and original-ZIP workflows upload `e2e-artifacts/input-schema-*/`
including failed stage/boot/boundary evidence. Configuration backups,
credentials, Authorization headers and session secrets do not belong in public
artifacts. Package QA uses the existing verified original ZIP production mount
and read-only test overlay, without a checkout-production fallback.
Malformed or denied HTTP bytes are captured privately before decoding; public
diagnostics expose only safe evidence and byte-count/hash references. Retained
private failure evidence keeps an invocation ownership marker, so successful
database cleanup alone cannot authorize container teardown that would destroy
that evidence. Preserve it through coordinator-controlled recovery; never copy
private response archives into the public artifact upload directories.

Journal fault-injection tests use a coherent in-memory model of only
`state.json` and `next.json`; other paths retain their normal filesystem
behavior. Successful model replacement transfers the complete node and removes
the source, while false/throw controls preserve both nodes. Acquire and
finalize-proof-save failures must retain ownership and pending state; finalize
failures must also retain every private wire file and the probe. A separate
no-adapter control exercises native replacement. The default remains exactly
one native atomic `rename()`, with no retry, suppression, destination deletion,
copy fallback, runtime flag or platform skip.

This is deterministic testability coverage, not a native Windows repair.
Full Windows QA at `8061e62` and `3f6e8e0` reported access-denied journal
replacements in acquire and finalize, respectively. Their cause is unproven;
both failed logs remain evidence. A focused pass, a later full pass or the
in-memory model does not explain or waive those failures. The owner ran the
second QA without parallel safeguards, but parent comments-only tests overlapped
part of its interval; neither host-wide isolation nor interference is established.

Local unit/static results do not establish the source-derived HTTP expectations.
Actual direct/native/raw-permission/gateway/individual proof, runtime coverage
audit, and integration with concurrent changes remain pending. Optional output
schemas are explicitly deferred; the [migration guide](../../docs/reference/3.0-migration.md#strict-input-schemas-and-raw-permissions)
documents open maps, validation scope, and exact failure-layer differences.

### Historical frozen-parent integration and remaining runtime gates

The schema candidate integrates the existing destructive-safety parent
`1a8e76dae6183d99a48ff4c0a7ae34c1cdd17e18` (tree
`0b7806574d279e40351d7675386e70266ca0a2bf`), which includes accepted main
`90a2740` and the metadata, error, plugin-inventory, coverage, and release
safeguards. This is source integration, **not** acceptance of the parent's
destructive-operation runtime proof or permission to merge/publish. The
45 `wstm116` manifest cases, raw 100-ID bound, exact boolean confirmation,
force/preview semantics, and original metadata object corrections are retained.
No list-performance or other pending PR implementation is imported.

That source freeze deliberately had no shared schema wiring. The later
`5b39f6a` integration accepted exact safety parent `f93b7d1`, and the separately
authorized schema stage above adds only its isolated callsite, new helpers and
artifact uploads without redesigning the accepted safety lifecycle.
`InputSchemaProofTest`, lifecycle/cleanup/boot units and
`tests/input-schema-stage-test.sh` exercise local fake filesystem/HTTP/clock and
outer orchestration failures. They do not grant a runtime lease or replace
source/floor/original-package evidence. Retain failed artifacts rather than
replacing a failed run with a later pass.
The integrated 78 error oracles, metadata/SEO suites, parent matrix and
destructive proof must also be rerun on the supported WordPress floor and
pinned version. These are pending runtime/package gates, not claims made by
local Composer QA, safeguard mocks, or workflow linters.

## Comment moderation regression coverage

`comments-fixture.php` adds `wstm105_*` fixtures and comment-specific checks. Its `wstm105_moderator` actor has the actual `comment_moderator` role with only `read` and `moderate_comments`. Cases cover all four writes, optional update statuses, Author moderation-floor denials, mapped-CPT allowed/denied controls, own-draft moderation, Administrator access, orphan comments, and missing/nonpositive IDs. Existing Editor cases and every landed main manifest case remain unchanged; runtime registrations remain the coverage authority.

`assert_comment_state` requires `comment_id`, `content`, and `status`. It reloads the comment after execution and checks both persisted fields, even when the expected result is failure or the response assertion already failed. Security QA requires this evidence for the four moderator-only denials.

The contract runner also invokes both registered callbacks directly for authorization, malformed input, capability filters, and core orphan behavior. Missing objects retain their execute-callback errors rather than becoming permission failures. Expected core permission notices are not suppressed; only notification emails for deliberately orphaned fixtures are disabled.

The CLI-only `comments-runner.php` adds 308 cases across direct execution (104), the actual WordPress ability wrapper (104), and authenticated MCP HTTP (100). It retains raw HTTP tool results, exact error messages/codes, effective capabilities, per-comment content/status, and before/after hashes of all comment and commentmeta rows. Failed calls must leave both tables unchanged. Global-comment controls cover both direct execution and the ability wrapper; the contract fixture also calls the permission callback with a populated global comment and a zero ID. Negative-existing-ID controls cover all three boundaries. HTTP fixture application passwords are revoked. The runner refuses web access before WordPress bootstrap; artifact write failures are fatal.

Contract and HTTP lanes run their respective boundaries via `WSTM105_BOUNDARY` and retain `comments-direct.json`, `comments-ability.json`, and `comments-http.json` for seven days, including failed runs. For baseline comparison, use this identical runner with `WSTM105_MODE=baseline` against the old registered callbacks on a disposable site, and a separate `WSTM105_ARTIFACT` path. Baseline mode records the old authorization/global-comment bugs rather than asserting the fix; malformed direct calls without a stable historical contract are fixed-only. The calibrated fixed mode marks 136 cases as `compatibility` (24 direct, 64 ability, 48 HTTP); unchanged baseline mode retains 276 cases and its historical 152 compatibility flags. Compare only the shared compatibility-marked cases without normalizing away raw envelopes or error codes. Never install old callbacks on a shared/live site, and preserve baseline/failed calibration artifacts outside `e2e-artifacts` before a fresh suite clears it.

The strict-input integration calibrates exactly 16 HTTP Subscriber malformed-ID
cases and 32 direct Editor/Subscriber malformed-ID cases across update, approve,
trash and spam. They now require `invalid_input` / `ability_invalid_input`, the
exact schema message, and object details, before original callbacks or
capability/query work. The 16 HTTP failures were observed in genuine frozen
`5b39f6a` CI; the 32 direct changes are source-derived and verified against the
actual registered production wrappers in isolated tests. The corresponding 32
native-ability cases already expected schema rejection and are unchanged.
The later field-diagnostic addition changes only the current schema details to
exact public paths/reasons; baseline mode and sealed historical ledgers retain
their original empty details. Current comment, taxonomy and destructive
assertions retain every original case, error category/message, authorization
and no-work check while checking the additive details independently.
Changed cases are not legacy compatibility claims. All typed runner inputs,
ordering, capability facts and no-write snapshots remain intact; the integrated
real-runtime rerun is still pending.

Raw fixture coverage grows from 102 to 141 checks without dropping inputs:
all 44 malformed payloads remain (41 schema rejections and three
negative-integer-ID permission deferrals), and all 39 original approve/trash/spam
payloads containing irrelevant content/status remain explicit schema-negative
controls before 39 additive minimal-ID counterparts. The counterparts preserve
the original role, CPT, orphan, state and content assertions. Valid authorization,
missing-object, zero/global-comment, capability-filter and six update
content/status controls remain; no minimum-ID restriction or blanket schema
error mapping is added. Private unwrapped moderation-helper deferral remains
correct and unchanged. The typed
[calibration ledger](../unit/fixtures/comments-calibration-ledger.json) pins
`2feed8d` and `5b39f6a` before/after cases; mutation tests reject error-envelope,
input, original-payload, authorization and no-write regressions.

The sealed historical ledger is not regenerated for the later permission-default
fix. Its current-production check has one explicit test-local transition:
verify the LF-normalized current Ability SHA-256 and Git blob, reverse exactly
one anchored four-line permission-default addition, and require both the
historical source hash and unchanged ledger head pin. All other production
hash checks stay unchanged. Missing, reordered, modified or duplicated guards,
unrelated source drift and forged historical bindings must fail; this is not
an alternate-hash allowlist or a skipped provenance check.

The separate callback-only legacy double exposes its faithful empty schema.
`AbilityCallbackTest` still checks once-only `RuntimeException`/`Error`
handling, exact safe permission errors and unchanged native return values.
It is not a production fallback or a replacement for actual-core evidence.

HTTP session-close and application-password revocation failures are recorded individually under `cleanup_errors`, increment the failed count, and do not prevent subsequent cleanup or evidence writing. Existing case failures remain intact and the runner exits nonzero. Unit regressions inject both transport-close and credential-revocation failures to verify this behavior.

## Shared runtime and coverage

### SEO keyword data/message separation (partial #108)

On a disposable site, set the Yoast description and focus keyword to the string `"0"` on a draft whose title contains a zero. Run `seo-analyze-post` as an authorized editor. Verify that both raw metrics retain `"0"`, that `meta_description` and `focus_keyword` are warnings, and that `keyword_in_title` is absent from the passing checks.

`tests/fixtures/seo-analysis.php` supplies five inert-marker scenarios to the unit tests, ability manifest fixtures, and existing MCP HTTP CRUD runner: Yoast found/missing with a competing SEOPress value, SEOPress found/missing after empty-Yoast fallback, and no keyword. Contract cases compare the complete `good` and `issues` arrays (including check IDs, severity, and every diagnostic message), exact keyword/title metrics, provider source, and score through existing `assert_values` placeholders. All earlier cases, including permission negatives, remain intact.

The HTTP runner creates a separate owned SEO post, updates plain content and each authorized metadata key in separate calls, confirms stored metadata, executes SEO analysis through the actual MCP gateway, and retains each response in `mcp-crud-summary.json` under `seo_analysis`. It also rejects inert markers in every diagnostic message. The original CRUD post remains scheduled for its existing future-post deletion scenario; an extra read verifies its state before deletion. Dedicated SEO cleanup runs even after a case failure, records its response, and fails the summary for unsuccessful cleanup, wrong IDs/statuses, or exceptions. Unit tests additionally cover exact markup, quote, and backslash retention for both providers and both branches, plus unchanged response keys for fully authorized analysis. Run `composer qa:unit -- --filter SeoAnalysisTest`, then managed `scripts/e2e-test.sh all` for actual WordPress and transport evidence.

The same fixture file also provides `wstm201_seo_link_case($wordpress_url)`: nine same-site references (bare/www and mixed-case hosts, HTTP/HTTPS, protocol-relative, root/path/parent-relative, query-only and fragment-only), four external references (including a protocol-relative host, hostname-prefix lookalike and userinfo lookalike), plus ignored `mailto:` and `tel:` links. Product units, the registered ability setup check as an Editor, and the existing MCP HTTP runner check both exact counts and complete findings. The setup check creates and deletes a separate owned draft, restores its original actor, and retains its response and cleanup result under `seo_link_classification` in `e2e-summary.json`; failure affects the existing runner exit. The HTTP runner reuses its separately owned SEO post and retains the `link_classification` response in `seo_analysis`. The 601-case contract manifest and its existing positive, role-denied and metadata authorization assertions remain intact. Unit cases additionally cover both home host variants, home subdirectory paths, ports, distinct subdomains, HTML entities, whitespace, empty/malformed links, and ignored `javascript:`/`ftp:` schemes. These tests classify stored URLs without contacting linked hosts and add no runtime stage or gate.

For a manual check on a disposable site with home URL `https://www.example.test`, create an owned draft containing `<a href="http://example.test/one">one</a> <a href="../two">two</a> <a href="#part">part</a> <a href="//other.test/three">three</a> <a href="mailto:contact@example.test">email</a>`. As an Editor allowed to edit that draft, call `seo-analyze-post` with its integer `post_id`; expect `internal_links: 3`, `external_links: 1`, and `3 internal link(s) found.` in `good` instead of the no-internal-links issue. Repeat with a bare home host and a www link, then with `https://www.example.test.other.test/three` to confirm exact hostname boundaries. A Subscriber must still receive the existing permission denial. Remove only the owned draft afterward. Automated source and original-ZIP evidence comes from `scripts/qa-run.sh all` and `scripts/qa-run.sh package`, respectively.

This only covers separating focus-keyword data from diagnostics. It adds no field markers, does not verify all annotations or resolve #108, and is not a prompt-injection prevention test.

The harness disables request-triggered WordPress cron before installation and fixture setup in its disposable QA installation. Otherwise, HTTP health checks can start background tasks such as enclosure cleanup while a regression compares whole-database snapshots. Scheduled events and explicit calls to core's future-publication guard remain enabled and asserted; no production plugin setting or no-write predicate is changed. Use a fresh owned runtime, since setting `DISABLE_WP_CRON` does not stop a cron process that is already running.

Compatibility lane artifacts retain both runtime metadata and the detailed `e2e-artifacts/` reports for 30 days, including failed scheduling cases. A failed or unavailable lane still blocks promotion.

Release QA opts into extracted-package execution with `E2E_PACKAGE_ROOT` and `E2E_PACKAGE_ZIP`. Both must be supplied together, with managed Compose and a fresh standard or exact project-specific artifact directory. Before touching Docker, the harness requires the root to match the original ZIP exactly and the ZIP to match the source allowlist. `scripts/release-qa.sh` creates this fresh runtime extraction automatically, selects `docker-compose.release.yml` in addition to the base file, and keeps Plugin Check's extraction separate. The override exposes only the extracted production root, read-only `tests/`, compatibility helper files and baseline JSON. No `vendor/` or whole-checkout production bind is present. Use a unique disposable Compose project; do not point package mode at an existing development stack.

Both source and package Compose runs set `WSTM_E2E_ARTIFACTS_DIR=/qa-artifacts`
for inherited reports. Explicit per-runner artifact overrides retain priority;
standalone callers retain the existing output defaults. The private volume is
not mounted inside the public plugin directory. Before teardown, the harness
exports only named legacy summaries to the fresh host artifact directory, never
the product context or private product records. Capture failure arms the
existing retention guard and preserves the owned stack and original failing
exit. Product restoration failures still block all teardown before capture.
Raw product captures use `WSTM_QA_PRIVATE_OUTPUT` in the owned private state
directory outside the candidate, not a path below the read-only public plugin
bind. Only the verified six-key product summary moves into the host artifact
directory after runtime cleanup and retirement.

WordPress `home`/`siteurl`, WP-CLI and runtime fixtures all use the fixed internal
`http://localhost` origin. The randomly assigned host loopback port identifies
the disposable transport binding only. It does not replace the internal origin
or broaden sitemap/PageSpeed same-site validation.

Current coverage is 84 base registered abilities plus 5 generated abilities per eligible custom post type. The E2E runner registers two fixture custom post types, so the manifest covers 94 abilities (see the manifest validation script's runtime summary for the current test case count), including custom post type discovery and CRUD permission coverage for two capability maps, object/status-aware post, page, CPT, media, and SEO score list filtering, private-status and bulk-publish denial cases, sensitive identity-field absence checks, taxonomy get/update permission coverage, post and page listing response-shape assertions, expanded Yoast and SEOPress metadata write coverage, controlled Google Site Kit status/module/permission/PageSpeed route fixtures with shared-dashboard, denial, privacy, and same-site URL coverage, the bulk post abilities `webmastery-site-toolkit-for-mcp/bulk-trash-posts` and `webmastery-site-toolkit-for-mcp/bulk-publish-posts`, the revision abilities `webmastery-site-toolkit-for-mcp/list-revisions` and `webmastery-site-toolkit-for-mcp/restore-revision`, the post meta abilities `webmastery-site-toolkit-for-mcp/get-post-meta`, `webmastery-site-toolkit-for-mcp/update-post-meta`, and `webmastery-site-toolkit-for-mcp/delete-post-meta`, the block editing abilities `webmastery-site-toolkit-for-mcp/list-content-blocks`, `webmastery-site-toolkit-for-mcp/patch-content-block`, and `webmastery-site-toolkit-for-mcp/patch-post-content` with targeted post, page, CPT, permission-denial, and unsupported-type coverage, the comment interaction abilities `webmastery-site-toolkit-for-mcp/reply-comment` and `webmastery-site-toolkit-for-mcp/update-comment`, the media sideload ability `webmastery-site-toolkit-for-mcp/upload-image`, the content hygiene abilities `webmastery-site-toolkit-for-mcp/list-orphaned-media`, `webmastery-site-toolkit-for-mcp/list-posts-no-featured-image`, and `webmastery-site-toolkit-for-mcp/list-stuck-scheduled`, the site introspection abilities `webmastery-site-toolkit-for-mcp/get-site-info`, `webmastery-site-toolkit-for-mcp/get-user-info`, and `webmastery-site-toolkit-for-mcp/get-environment-info`, the user access audit ability `webmastery-site-toolkit-for-mcp/user-access-audit`, the Yoast score and metadata abilities `webmastery-site-toolkit-for-mcp/get-seo-scores`, `webmastery-site-toolkit-for-mcp/get-readability-scores`, and `webmastery-site-toolkit-for-mcp/get-yoast-metadata`, the SEOPress metadata ability `webmastery-site-toolkit-for-mcp/get-seopress-metadata`, the Rank Math and All in One SEO metadata abilities `webmastery-site-toolkit-for-mcp/get-rankmath-metadata` and `webmastery-site-toolkit-for-mcp/get-aioseo-metadata`, the webmaster verification ability `webmastery-site-toolkit-for-mcp/webmaster-verification-status`, the database health ability `webmastery-site-toolkit-for-mcp/database-health`, the performance status ability `webmastery-site-toolkit-for-mcp/performance-status`, the backup status ability `webmastery-site-toolkit-for-mcp/backup-status`, the plugin abilities `webmastery-site-toolkit-for-mcp/list-plugins`, `webmastery-site-toolkit-for-mcp/plugin-audit`, `webmastery-site-toolkit-for-mcp/activate-plugin`, and `webmastery-site-toolkit-for-mcp/deactivate-plugin`, the theme inventory ability `webmastery-site-toolkit-for-mcp/list-themes`, the updates overview ability `webmastery-site-toolkit-for-mcp/get-updates-overview`, the cron status ability `webmastery-site-toolkit-for-mcp/get-cron-status`, the navigation menu abilities `webmastery-site-toolkit-for-mcp/list-menus`, `webmastery-site-toolkit-for-mcp/get-menu`, and `webmastery-site-toolkit-for-mcp/update-menu-item`, plus the broken link scan ability `webmastery-site-toolkit-for-mcp/scan-broken-links`.

`update-cpt-mcp-book` regression coverage (issue #107) proves taxonomy assignment is pre-validated before `wp_update_post()` writes anything: each denial case (a nonexistent taxonomy, a registered taxonomy the actor lacks `assign_terms` capability for, and a mixed payload combining one allowed and one forbidden *registered* taxonomy alongside the existing allowed-plus-nonexistent case) submits a full `title`/`content`/`status`/`slug`/`taxonomy_terms` payload, and the paired read confirms the fixture's title, content, status, slug, and taxonomy terms are all unchanged. A second fixture taxonomy, `wstm107_restricted_shelf`, is registered only for `mcp_book` and granted to no role, so it is always forbidden and exercises the mixed allowed/forbidden registered-taxonomy path independently of the nonexistent-taxonomy case. The fixture post used for these cases (`wstm107_book_id`) is created with an explicit, deterministic slug so the unchanged-slug assertions are stable.

## Ranked coverage reconciliation (#120)

This ledger reconciles all ten groups in
[issue #120](https://github.com/DanielBoring/webmastery-site-toolkit-for-mcp/issues/120).
It is a requirement/evidence map, not a test-count-based closure claim. Groups
1/6/7/9/10 originated in the partial #160 follow-up; groups 2/3/8 have dedicated
real-core suites, group 4 is supplied by #105/#157, and group 5 combines #159
with the breaking metadata contract in #164. **The accepted #164 baseline is
integrated at `822f056cfaf2c61acfa1beddd0ddd7f2becabbee`.** The historical issue's
combined metadata success behavior is intentionally not restored.

Here, **manifest** means `abilities-manifest.json` executed by `ability-runner.php`
against actual WordPress; **direct** means a registered execute callback invoked
without the outer ability wrapper; **HTTP** means authenticated MCP Adapter
requests, not a mocked transport. PHPUnit helper/observer seams are identified
separately and do not establish WordPress authorization or persistence.

| Group / disposition | Permanent tests and execution boundary | Allowed/denied controls and state purpose | Retained runtime evidence |
| --- | --- | --- | --- |
| 1: permanent media deletion - covered | Manifest `wstm120 delete-media`, `get-media`; `coverage-fixture.php`. | Subscriber denial plus an Author who has `upload_files` but lacks `delete_post` on an Editor-owned attachment; original Author delete success retained. Snapshot denial checks include attachment/postmeta rows, parent thumbnail link and actual upload hashes; the owner subsequently reads the retained attachment. These snapshots do not observe transient hooks. | Manifest `coverage_evidence`: effective capabilities, callback denial, nonempty identical before/after state; owner read success. |
| 2: disabled trash - covered | `trash-safety-runner.php`, **fresh PHP processes** with `EMPTY_TRASH_DAYS=0` and `30`; real ability execution for posts, pages, both fixture CPTs and bulk trash. A per-case setup cannot redefine a boot constant. | Author-owned posts, Editor pages and a mapped-CPT actor have enabled-trash/restore controls. Subscriber, missing-ID and wrong-type failures retain their precedence. Disabled trash rejects authorized requests with `trash_disabled`; stored posts, revisions/descendants, postmeta, terms, comments/commentmeta remain. Permanent-deletion API/filter/action observations stay empty; mixed bulk results retain exact per-ID outcomes. | `trash-safety-disabled.json`, `trash-safety-enabled.json`: boot constant/version, row counts/hashes, deletion observations and restore checks. |
| 3: category/tag deletion - covered | Manifest Subscriber denials/default-category case; `taxonomy-write-runner.php` direct and wrapped execution; `TaxonomyWriteTest` for forced core return values. | Administrator/Editor and remapped delete-only successes contrast with Subscriber, manage-only, wrong remapped capability, per-term mapping and final `user_has_cap` denials. Raw terms/taxonomy/meta/relationship snapshots and write hooks remain unchanged on denial. Real default-category deletion returns zero; even a final meta-cap override must not turn it into success. Units separately force zero/false/`WP_Error` and true; they are not real storage failures. | `taxonomy-write-summary.json`: permission scenarios, unchanged hashes/empty hooks, successful persisted fields/deletion, default-category core result. |
| 4: comment moderation - covered by #105/#157 | `comments-fixture.php`, manifest `wstm105` cases, `comments-runner.php` direct/ability/HTTP; `CommentsProofTest` covers failed cleanup retention. | `comment_moderator` has only `read` and `moderate_comments`, not object edit rights. All four writes require both the moderation floor and effective `edit_comment`; Author, other-object and unmapped-CPT denials contrast with own-draft, Editor/Administrator and mapped-CPT successes. Content/status readback and all comment/commentmeta hashes survive denials, including malformed/global-comment controls. | `comments-direct.json`, `comments-ability.json`, `comments-http.json`: effective capabilities, canonical results/raw HTTP, stored content/status and table hashes. |
| 5: registered and combined metadata - covered with accepted #164 | `post-meta-authorization-fixture.php` / `post-meta-authorization-runner.php` direct/ability/HTTP plus manifest `wstm110`; #164 `metadata-batch-runner.php` and `seo-metadata-runner.php` add direct/ability/gateway/individual-tool proof. | Restricted registered keys on posts/pages deny reads, upserts/no-ops and deletes; Administrator/custom/primitive grants and distinct edit/delete-cap controls remain. Global/subtype policy and effective map/user-cap denials are exercised with real providers. Combined `meta`/raw keys/34 SEO aliases are **rejected**, including empty/null presence, before writes. Allowed draft, plain update, separately authorized exact-key metadata, then publish calls calibrate observers; this workflow is **non-atomic**. Standalone denials preserve post/meta state and mutation hooks; combined denials preserve posts/revisions, metadata, term tables/relationships and cron with no write hooks. SEO denied-key read observers contrast with allowed reads. | `post-meta-authorization-{direct,ability,http}.json`, `metadata-batch-{direct,ability,http,individual}.json`, `seo-metadata-{direct,ability,http,individual}.json`; raw wire, effective permissions, source hashes, snapshots and calibrated hook/read observers. |
| 6: Contributor boundaries - covered | Manifest `wstm120 contributor`, real core `contributor_test` role, dedicated objects in `coverage-fixture.php`. | Own-draft create/update/trash successes assert stored fields; publish/private/future creation and transitions, own-published deletion and unrelated read/update/delete fail with unchanged state. The successful observer-calibration write must change the snapshot. Under #164 the original combined transition inputs remain separate metadata-rejection cases; plain transition cases still test publishing permission rather than failing early for metadata. | Manifest role/capability evidence, stored-post assertions, before/after snapshots and independent follow-up reads; `MetadataMigrationTest` protects the distinct permission purpose. |
| 7: private/trashed getters - covered | Manifest `wstm120 get-post` / `get-page` with real `edit_post` mapping. | Allowed owners/Editors, denied Subscribers/other-object Contributors, page ownership without `edit_pages`, and limited page/other-object editors distinguish editing from reading/deleting. `_wp_trash_meta_status` differentiates former draft versus published trash. Success checks assert ID/status/content/author; denials omit `data`, and lower-privilege responses omit `author_login` where specified. | Manifest `coverage_evidence.capabilities` and callback result, persisted trash-origin metadata and response assertions. This is the direct-getter policy, not list filtering. |
| 8: patch HTML - covered | `patch-html-runner.php` invokes actual WordPress abilities for block-path/hash, heading/exact and nested block patches; manifest `wstm115`. | Effective `unfiltered_html` Editor controls retain untouched iframe/script/etc. bytes while sanitizing supplied replacements. Author and explicitly filtered Editor controls retain core save filtering; Subscriber/foreign-object and stale/missing/ambiguous target failures leave raw content unchanged. Full-content update and mapped-CPT controls preserve their separate contracts. | `patch-html-summary.json`: actual capability/save-filter state, raw persisted before/after/expected content, response hashes and untouched-block hashes. It is content-state proof, not whole-database/zero-hook proof. |
| 9: pure helper boundaries - covered by units | `MediaUrlTest`: `validate_public_image_url` through overridden DNS resolver methods; `PostsCharacterizationTest`: `parse_block_path`, `replace_block_by_segments`, `patch_content_by_heading`, metadata normalization/validation; `PostsHelpersTest`: raw `patch_content_by_exact_match`; `SiteKitUrlTest`: `is_same_site_url`. | Allowed/denied DNS/literal/alias cases, resolver failures/bounded cycles; valid/invalid paths, nested replacement/no partial mutation, heading boundaries/ambiguity, exact raw needles/duplicates; metadata depth 10/11 and encoded JSON 100000/100001-byte boundaries plus encoding failures; host/port/scheme/userinfo/fragment cases. These are deterministic helper seams, not WordPress parsing, DNS/network integration or capability evidence. | PHPUnit results; real-core patch evidence above and `media-download-fixed.json` are complementary integration evidence, not replacements for threshold units. |
| 10: formerly success-only paths - covered | Manifest `wstm120` media-read/SEO/list cases; `wstm122` media-update denial/readback; original category/tag create cases plus the taxonomy suite. | `get-media` object/floor denials retain owner success. Author media-update success seeds alt/title/caption; Subscriber denial retains alt metadata and a subsequent Author getter verifies title/caption/alt. SEO Contributor own-draft success contrasts with Subscriber/other-object failure. Post/page lists require editing capabilities; category/tag lists allow Subscriber `read` but deny `no_role`. Original allowed controls, response shapes, filtered totals and hidden identity fields remain. Editor category/tag creation contrasts with Subscriber and remapped taxonomy denials. | Manifest case outcomes/capability assertions and selected state snapshots/readbacks; taxonomy direct/wrapped state evidence. Not every readonly manifest case claims a full snapshot or HTTP execution. |

Direct post/page getters currently require **`edit_post`**, not the list helper's
`read_post` (private) or `delete_post` (trash) checks. An Author or Contributor
can edit their own private post through `edit_posts`; other-owned private posts
add `edit_others_posts` and `edit_private_posts`. Owning a page does not grant
`edit_pages`. A limited page editor can read their own private/trashed draft page,
and a limited editor can read another user's trashed draft despite lacking delete
permission. A Contributor's own formerly published trash still requires
`edit_published_posts`. These are characterization assertions, not a new policy.

| Fixture actor | Relevant coverage boundary |
| --- | --- |
| Contributor | Core `contributor` role: owns drafts, lacks publishing, editing/deleting published posts, other-object editing/deletion, and page editing. |
| Author | Own private/trashed draft post reads; `upload_files` does not authorize another user's attachment. |
| `wstm106_page_editor` | Existing page-limited role reused with dedicated owned private/trashed page fixtures; no private-other-page or deletion grant is added. |
| Subscriber / `no_role` | Category/tag lists require `read`: Subscriber allowed, no-role denied. Post/page lists instead require `edit_posts`/`edit_pages`: both are denied. |
| Editor / `limited_editor` | Allowed direct-get counterparts and the distinction between edit-capable direct reads and delete-filtered trash lists. |

`assert_unchanged` compares raw persisted posts (including revisions), all
postmeta, term relationships, the cron option, and every upload file's path and
SHA-256 before permission checking and after execution. Media fixtures start
with a real file, attachment metadata, alt text and a parent thumbnail link.
Evidence is retained per case in `e2e-summary.json`; failed comparisons are not
skipped just because the response was denied. `assert_stored_post` independently
reads persisted fields; a successful Contributor write with `assert_changed`
calibrates the snapshot observer. These checks prove persisted-state equality,
not absence of transient/no-op write-hook calls.

`assert_permission` distinguishes callback `forbidden` from WordPress's outer
`ability_invalid_permissions`. On Contributor status updates, object permission
succeeds, then execution returns canonical `forbidden` with the exact publication
denial message; it is **not** a legacy string-error exception. Required capability
denials cannot be replaced with not-found, invalid-input or missing-confirmation
failures.

Heading units load the unchanged Posts class into a test namespace, supplying
explicit block arrays and recording serialization input. They do **not** emulate
a WordPress parser or prove core sanitization/authorization. Metadata units use
the existing narrow sanitizer stubs and a native JSON encoder boundary (not
WordPress's invalid-UTF8 repair); `INF`/`NAN` exercise encoding failure.
Depth is zero-based: a scalar at depth 10 is accepted, at 11 rejected; null
children bypass recursive normalization, so an array at depth 10 can contain
null. Size cases encode to exactly 100000 and 100001 JSON bytes, not raw string
length. Same-site URL characterization retains the existing effective-port
comparison, including different HTTP(S) schemes with the same explicit port.
The existing 45-check real-core patch HTML runner remains the integration
counterpart; unit seams do not replace it.

Registered metadata assertions follow WordPress's **effective key capability**:
object editing plus `edit_post_meta` (reads/upserts) or `delete_post_meta`
(deletions), including global/subtype registrations and final capability filters.
A false `auth_callback` is not asserted to be an unconditional veto over an
explicit primitive grant. The unregistered allowlisted SEO compatibility default
does not bypass object editing or effective site policy, and temporary filters
must be restored on denial and exceptions.

### Permanent regression guards

`scripts/validate-security-qa.php` requires the destructive negative abilities,
exact callback/wrapper permission cases, Contributor success/failure and all
publication statuses, media-delete state evidence, moderator-only comment state,
restricted metadata allow/deny cases, and list/privacy controls. The separate
manifest validator checks actor names and assertion shapes. Neither static
validator proves actual runtime registration, effective permissions or no writes.

`CoverageManifestTest` retains its validator mutations and additionally guards
the existing Subscriber `assert_unchanged` cases for bulk trash, post/page/both-CPT
deletion and standalone metadata deletion, with their actual Editor or mapped-CPT
positive-write counterparts: bulk trash needs a positive success count and a
trash success tied to a submitted ID; metadata deletion needs a positive deleted
count; individual deletion needs the submitted ID and trash status. Dry-run
previews and zero-write results cannot substitute. It also requires media-update denial/alt-state evidence
between the Author's successful write and unchanged title/caption/alt readback.
Mutations of isolated decoded copies remove each denial, state assertion or
allowed control, substitute non-permission failures or preview/zero-write results,
break success target/state evidence, and corrupt media readback;
the same assertions used on the real manifest must reject them. No manifest
inputs, object/array shapes or scenario counts are rewritten or pinned by these
guards.

The metadata suite's `MetadataMigrationTest`, `MetadataBatchFixtureTest` and
`MetadataTransportTest` separately protect the migration's permission purpose,
snapshot/hook observation, read failures, required HTTP observer evidence and
error/cleanup handling. Their stubs validate test machinery, not real WordPress.

### Reviewed runtime provenance and accepted baseline

The reconciliation reviewed genuine [contract/HTTP CI run 35563863522](https://github.com/DanielBoring/webmastery-site-toolkit-for-mcp/actions/runs/35563863522)
and [original-ZIP package CI run 35563863520](https://github.com/DanielBoring/webmastery-site-toolkit-for-mcp/actions/runs/35563863520)
at metadata head `7fb2c04b0123ca9070b396b68828c49bdd7a2f38`,
on WordPress **7.1.1 / PHP 8.2.33**. The contract summary reports actual
`wp_get_abilities()` coverage of 85 registered and 85 manifest abilities,
518 passing cases (242 expected failures), not a static namespace count.
Detailed retained reports include enabled/disabled trash, taxonomy, patch HTML,
comments, standalone metadata, combined metadata and SEO observations.

Per-case manifest capabilities/snapshots were also reviewed in the retained
`primary-e57b9dc-accepted/e2e-summary.json` from the earlier local primary proof,
at `e57b9dc791d1e5891fe6d28e81c9d957c0362ff6`. This is **not** relabelled as
the later CI report: the only source difference to `7fb2c04` is the batch
runner's stricter exact-reason assertion; the manifest, ability runner, fixtures
and production files are identical. Its missing/unknown ability lists are empty,
effective capability assertions match, denial snapshots are nonempty and equal,
and the positive Contributor calibration changes state. The later CI logs
independently retain the manifest's named pass/fail outcomes.

For the accepted metadata head, all four combined-metadata boundaries retain the exact
`invalid_input` / `metadata_requires_separate_call` rejection, unchanged
nonempty snapshots and zero mutation hooks; successful migration steps exercise
the same observers. SEO evidence retains effective denials, zero denied-key
reads and allowed-read controls. Original-package evidence is separate from
checkout execution. These are reviewed observations, not permanent fixed-count
test thresholds or proof for an untested future SHA.

Final-head raw reports were subsequently reviewed from the metadata worker's
`floor-7fb2c04-accepted` (WordPress **6.9.4 / PHP 8.2.31**) and
`package-7fb2c04-accepted` (WordPress **7.1.1 / PHP 8.2.33**) evidence directories.
Each contains 28 green runtime reports, including the raw manifest summary:
85 registered/covered abilities, 518 passing cases, matching effective capability
observations, nonempty unchanged denial snapshots and a positive state calibration.
Each combined-metadata boundary passes 1180 checks; across four boundaries the
raw records retain 4704 distinct strict rejections and 16 successful migration
sequences. SEO retains 252 cases per boundary, 1016 observed calls overall and
zero denied-key reads. These are historical results, not minimum test counts.

The source audit matches Posts/CPT/SEO production bytes to the accepted head.
Three runner/fixture files have Windows CRLF bytes; normalizing only line endings
matches Git exactly, rather than treating unequal raw hashes as identical.
The local original ZIP has SHA-256
`9effb8a08167e2f31e13171028e49c9b8d9b71d67c7f3e318f16d694f5ee9123`;
its complete runtime reports, pinned/latest Plugin Check (both actually 2.1.0,
zero errors/warnings), and unchanged original-package production-tree check
were independently accepted. This is not proof for PHP 8.0 or exact WordPress
6.9.0, nor a release/publication claim.

#164 was accepted on `main` as `822f056cfaf2c61acfa1beddd0ddd7f2becabbee`,
whose tree `263654ade4e2f1863f91d99ff71e682ad6841250` matches the frozen metadata
head. This reconciliation integrates that baseline without importing unmerged
production branches. No local WordPress/Docker execution is claimed by this
reconciliation worker: the source-bound runtime artifacts above are separate
from its local unit/static QA. Retain final reconciliation QA and exact PR-head
CI results in the handoff; this ledger does not close #120 or supersede
independent coordinator review.

## Diagnostic configuration and privacy regressions

The manifest retains existing diagnostic success/role cases and adds both request/configuration scheme mismatches, admin-only TLS, all six database query error contexts, and explicit lower-privilege field absence. `setup.diagnostics` installs scoped option/request/query fixtures and restores them in `finally`. `assert_diagnostic_findings` matches a check's bucket and label without relying on its array index or unrelated findings. Intentionally failed queries suppress database errors only within the disposable fixture; production logging is unchanged.

For focused baseline/fixed evidence, run `wp eval-file tests/e2e/diagnostics-runner.php` from the plugin directory in an isolated, disposable WordPress installation with the plugin active, users `admin`, `editor_test`, and `subscriber_test`, and a fixture table named with the current prefix plus `wstm111_plugin_data` (`id int PRIMARY KEY, value varchar(20)`, one fixture row). The runner returns JSON with individual predicates, responses, source/runner hashes, SQL read traces, outbound-call counts, and before/after hashes of options, posts, postmeta, users, and usermeta. It exits nonzero if any predicate fails. Run the **same runner** against baseline and fixed production sources.

The default mode exercises direct callbacks and the real ability wrapper, malformed/case-varied home options, permissions, all six real failed-query contexts, successful counters, default-private table identifiers, and explicit raw-name opt-in with exact metric/order parity. It preserves the original raw core/plugin presence checks in the opt-in cases. Database health also checks `manage_options` in direct execution before querying. Registered denials use the canonical `forbidden` category with the `ability_invalid_permissions` reason; direct local errors remain native `WP_Error`.

For authority-syntax regressions, run `wp eval-file tests/e2e/diagnostics-authority-runner.php` with the same prerequisites. It retains the unchanged original direct-runner report and adds the shared `tests/fixtures/diagnostics-authority.json` cases through direct callbacks and real wrappers, including read-only snapshots, response shape, and zero-outbound checks. Use the same runner against both production revisions. The syntax guard checks percent triplets and authority grammar, including bracketed IP literals; it deliberately does not validate DNS/IDN normalization, routability, or every path/query character. Valid local, Unicode/IDN, and percent-escaped configurations must retain their configured HTTP/HTTPS classification.

Use argument `debug` in separate PHP processes with `WP_DEBUG_LOG` disabled, `true`, custom inside/outside-content paths containing JSON/HTML punctuation, and a neighboring `.htaccess` fixture. Enabled logging must warn that access is unverified; disabled logging must still pass. Use argument `home` with an HTTPS `WP_HOME` constant to exercise WordPress's normal option filter. Do not put fixture configuration or tables on a real site.

HTTPS request variables in these tests are simulations, not actual TLS, certificate, reachability, or redirect tests. Run authenticated MCP HTTP checks separately when changing these findings. WordPress 6.9/7.1 on PHP 8.2 covers the WordPress floor, not PHP 8.0; the PHP floor requires its own runtime.

### Database table privacy (3.0)

`DatabaseTablePrivacyTest` covers custom prefixes, current-blog versus global mappings, custom user-table mappings, core-looking custom names, plugin-extended mapping labels, unchanged SQL scope/order, response-local label resets, exact metric parity, and query-free direct denials/malformed-input failures. These controlled unit mappings do not replace real WordPress evidence.

Seven additional manifest cases preserve the earlier diagnostic cases and add default/false/private and true/raw modes, Subscriber raw-opt-in denial, and string/numeric/null rejection. `setup.diagnostics.table_privacy` replaces only the table-size metadata SELECT with deterministic core/custom/core-lookalike rows. Assertions compare every projected field; the opt-in case uses actual-prefix fixture placeholders. The direct method rejects boolean-like strings/numbers with reason `invalid_input`. In this strict-input candidate, registered validation rejects them before permissions with `ability_invalid_input`, as it already does for null. The exact two native reason corrections are separately recorded in the integration ledger above.

Run `WSTM111_DISPOSABLE_SITE=1 php tests/e2e/database-table-privacy-runner.php` inside the owned disposable installation. The explicit environment opt-in is mandatory: the runner fails closed before WordPress bootstrap, loading fixtures, writing tables, or creating credentials when absent or not exactly `1`. It creates unique owned Administrator/Subscriber actors and plugin/core-lookalike tables, refuses preexisting table names, and verifies each DROP and actor deletion in `finally`. It checks omitted input, default/explicit-false/raw responses, exact logical/opaque labels and actual `wpdb` classifications per row, full-payload physical-name/custom-fingerprint absence, exact counts/bytes/order/other-field parity, and direct/registered denial/query evidence. JSON is retained in `e2e-artifacts/database-table-privacy.json`, including failures and cleanup predicates. Set `WSTM111_PRIVACY_ARTIFACT` to retain separate runs. Use a custom-prefix installation beginning `wstm111_private_` for an additional full-payload sentinel-prefix assertion and repeat on a real multisite subsite; the scope must not expand to out-of-prefix global tables. Arbitrary prefix substrings are not privacy evidence: `wp_` occurs in unchanged `wp_post_revisions_*` keys, and short prefixes or `custom_` can coincide with public labels.

For actual MCP checks, install the test-only `error-contract-fixture.php` MU fixture **after** the normal ability-registration audit, then set `WSTM111_PRIVACY_HTTP=1`. This selects real authenticated gateway and individual-tool calls instead of native calls, with empty-object/default handling, opt-in/schema/denial checks, raw tool results, complete default-wire identifier absence, and checked session/application-password cleanup. It reuses the error-contract wire parser rather than treating `isError` alone as proof and discovers the individual tool by its advertised description. No credentials are written to the report. This fixture must never be installed on a real site. Run against immutable input sources under an exclusively owned disposable Compose project and retain the source/runner hashes with the report.

Before each three-call parity probe, a read-only query admits a 15-second horizon without imminent transient expirations, using the same timeout-name pattern and unsigned value conversion as the production count. Existing expirations are awaited through the first second when the production strict `< time()` predicate counts them. All pairs share one 90-second deadline; no failed payload is retried or resampled. Query failures, malformed deadlines, budget exhaustion, query-to-first-call delay beyond the horizon, and probe overruns fail closed. Reports retain only horizon timestamps/wait durations alongside the original complete responses, not transient names or values. Exact metric/order/privacy comparisons remain unchanged, so new or changed expirations and unrelated data drift still fail; no production clock, query, transient, or option is modified.

The contract lane runs native proof after the normal manifest audit; the HTTP lane runs transport proof while the shared individual-tool MU fixture is installed. Original-ZIP QA runs both. Each stage checks non-CLI HTTP 403 before execution. Separate `database-table-privacy-native.json` and `database-table-privacy-http.json` reports are retained for seven days, including failed runs; mocked package/bootstrap tests require the disposable opt-in and preserve all metadata/error stages.

For a real subdirectory multisite, set `WSTM111_PRIVACY_SITE_PATH=/privacy/` to the owned subsite path before bootstrap. Native and HTTP calls then address that same blog. The registered Subscriber negatives capture and assert the exact core permission diagnostic; only that deliberate diagnostic is suppressed from the debug log, and all unrelated diagnostics remain enabled.

## Backslash persistence regressions

The `wstm122` manifest cases cover plain post/page creation and updates followed by separate SEO metadata calls, media upload/update title/caption/alt text, and the already-correct direct structured metadata path. Assertions include repeated/trailing backslashes, escaped quotes, regex-style JSON text, sanitized HTML/text, and denied updates with unchanged stored metadata. Uploads use the existing in-process HTTP image fixture; they do not download a live image or relax production URL checks. The HTTP CRUD runner also asserts metadata backslashes through separate calls after both post creation and update. Existing ordinary content/backslash and allowed/denied cases remain in place.

## Parent-assignment regression proof (#106)

Normal manifest QA retains its 85 registered abilities and all existing cases.
Parent cases add a page-limited actor, allowed and denied assignments, ordinary
draft create/update controls without scheduling, and nonhierarchical CPT
parent-presence rejection, including zero. Hierarchical types retain zero-parent
detach and omitted-parent compatibility.

After normal manifest/transport QA, `scripts/e2e-test.sh` temporarily installs
`parent-assignment-fixture.php` and invokes the CLI-only
`parent-assignment-runner.php`. Four additional hierarchical fixture CPTs
exercise default, generated, explicit, and unmapped primitive capability maps.
The dedicated runtime therefore enumerates 105 abilities; it does not replace
or inflate the normal 85-ability manifest audit.

Each WordPress version has 453 dedicated cases: 151 direct registered execute
callbacks, 151 `WP_Ability::execute()` calls, and 151 real authenticated MCP
HTTP calls. Contract QA runs the first two boundaries; Full MCP E2E QA runs
HTTP. Reports retain raw responses, exact requested capabilities, mixed
payloads, before/after post and revision rows, metadata, term relationships,
relevant publish cron events, and pre-write/write hooks. Positive controls
verify both persistence and observation. HTTP hooks are observed in the actual
server request rather than inferred from an in-process mock.

The matrix covers inaccessible/missing/wrong-type parents, self/descendant
requests, pre-existing loops, 260-level valid ancestry, inaccessible ancestors,
same-parent, omitted-parent, detach-zero, final capability filters, negative-ID
`absint()` compatibility, and existing error precedence. Ordinary Authors are
page-denial controls, not assumed page editors. The page check uses `edit_post`,
not the page object's alias; unmapped CPT capability behavior is tested as-is.

Detailed update fixtures start published and request a future status/date, to
exercise mixed writes without depending on the separate draft scheduling
behavior tracked in #113. Draft positives remain in the normal manifest.
Calibration attempts must be kept separate from accepted baseline/fixed proof.

The sole direct database mutation seeds a pre-existing corrupt parent loop
inside the disposable fixture database. It is not evidence that a normal API
creates a stored cycle. WordPress 6.9 and 7.1 normally reset self/descendant
assignments to zero while saving other fields, and can repair an unrelated
ancestor loop during an update. Fixed rejections instead leave every observed
graph member unchanged and never enter those core write/repair hooks.

Run the identical runner against base and fixed source with `WSTM106_MODE`
set to `baseline` or `fixed`; use `WSTM106_BOUNDARY=all` for all three boundaries,
or `direct`, `ability`, or `http` individually. Set `WSTM106_ARTIFACT` to a
separate absolute container path for each run and copy the resulting JSON
outside the disposable runtime before cleanup. Baseline mode records unsafe
outcomes and checks positive/existing-denial controls; it does not assert the
fix. Preserve runner/fixture hashes and production revision alongside results.

Both standalone HTTP access rejection and required evidence-write failures
are explicit. CI retains `parent-assignment-direct.json`,
`parent-assignment-ability.json`, and `parent-assignment-http.json` as dedicated
seven-day artifacts on successful or failed runs. Do not use these mutating
fixtures on a shared/live site. Use an owned `wstm-issue106-*` Compose project,
ephemeral ports, and inventory its named/anonymous volumes before removing only
those resources. Fixture application passwords are revoked; destroying the
owned runtime removes its remaining test sessions and data.

## Scheduling regressions

The contract phase also runs the CLI-only `scheduling-runner.php`. It exercises post/page create and update plus both fixture CPT capability maps, including malformed/missing/past/near-now dates, calendar overflow, valid offsets and relative dates, draft/pending zero-GMT scheduling, existing schedules, explicit status changes, DST folds/gaps, and site timezone changes. The manifest separately includes allowed and denied scheduling cases for all eight affected abilities.

The dedicated runner retains all 264 original cases in order and adds four direct
counterparts, for 268 cases. The original `direct-invalid-status-overdue` inputs
still contain the string `status: "not-a-status"` and now require the registered
callback's exact `invalid_input` / `ability_invalid_input` envelope. Each is
immediately followed by `direct-existing-future-overdue`, using the same fixture
and fully constructed payload with only `status` removed. These schema-valid
direct calls retain the exact `invalid_input` / `scheduled_date_too_soon` purpose.
The schema failure requires `details:{"field":"$.status","reason":"enum"}`;
the scheduling failure retains empty object details. Both require the canonical
message, unchanged state, zero observed mutation hooks and the unchanged metadata sentinel. The other
260 cases keep their original inputs, boundaries and expectations.

`SchedulingCalibrationTest` and its sealed typed ledger derive the whole actual
input construction from frozen `735d31d` and the current runner, including the
initializer, actor, fixture and boundary choices. They protect original/counterpart
ordering, source bindings, exact errors and no-write predicates against mutations.
The unwrapped scheduling helper's invalid-status fallback, fixed-clock boundary
and timezone tests remain separate and unchanged. These isolated proofs do not
replace real WordPress execution: the retained `735d31d` CI artifact showed the
four old expectation mismatches and 260 passing controls; runtime acceptance of
the 268-case correction requires a new genuine run.

For rejected calls, the runner compares post/revision, metadata, term-relationship, and cron snapshots and asserts that relevant pre-write/save/publication/term/meta/cron hooks did not run. Successful controls exercise those observers. It checks stored local/GMT dates and actual future status, and calls core's future-publication guard early to verify that ambiguous local cron conversions do not publish before authoritative GMT. Existing stored local/GMT strings survive a site timezone change without a new pair-equality restriction or cron override.

Exact -1/0/+1/+59/+60/+61-second boundaries use a fixed clock in unit tests. Real WordPress success cases are comfortably in the future: core's later clock sample can cross the cutoff even after an exactly +60-second preflight. These tests establish preflight behavior, not an atomic guarantee against clock ticks, process delays, or arbitrary third-party hooks.

The dedicated `e2e-artifacts/scheduling-regression.json` includes the runner hash, runtime versions, results, state hashes, observed hooks, stored dates, and cron timestamps. Artifact creation or incomplete writes fail explicitly. CI uploads this JSON on success or failure, requires its presence, and retains it for **7 days**. Full MCP E2E separately preserves actual tool-result envelopes for the three new scheduling errors in `mcp-crud-summary.json`, including the successful gateway wrapping a failed ability response.

For baseline/fixed comparison, run the same runner on owned disposable WordPress before and after the production change, and copy both artifacts outside the disposable Docker resources and outside `e2e-artifacts` before the next wrapper invocation clears that directory. Capture owned named and anonymous volume IDs before teardown and remove only those resources. Never target a live or shared site.

## Taxonomy write regressions (issue #117)

The contract runner also executes `taxonomy-write-runner.php` on the disposable WordPress database and writes `e2e-artifacts/taxonomy-write-summary.json`. Contract CI always attempts to upload this synthetic-fixture evidence as the `taxonomy-write-summary` artifact, retained for seven days, including failed runs when the file exists. Its CLI-only guard prevents HTTP invocation. The unchanged original manifest cases remain, with added create/delete denials and a default-category failure/read-back pair. All six writes have positive and negative manifest coverage.

The supplemental runner exercises wrapped abilities and their direct execute callbacks for default Administrators, Editors, and Subscribers; remapped edit-only/delete-only/manage-only capabilities; a global capability without the remapped grant; WordPress core aliases; final `user_has_cap` denial; and per-object `map_meta_cap` denials with otherwise sufficient capabilities. Denied calls must leave the persisted terms, taxonomy rows (including parents/counts), metadata, and relationships identical, with no watched write hooks. Successful calls verify persisted names/slugs/descriptions/parents or deleted-term absence and the legacy success envelope. Missing/wrong-taxonomy IDs retain their authorized not-found envelopes.

The 3.0 strict-schema calibration expands this separate runner from **156 to
164 cases**, not the 589-case manifest. Eight original delete payloads (category
or tag, missing or wrong-taxonomy ID, wrapped or direct) retain their identical
integer IDs, `name: "Must not write"` and `confirm: true`. Their unadvertised
`name` field now has the exact `invalid_input` / `ability_invalid_input` schema
expectation, `details:{"field":"$.*","reason":"unknown_property"}` and unchanged-state/write-hook assertions.
Each original precedes a new counterpart removing only `name`; that counterpart
retains the original authorized `not_found` purpose, message, ID and state
checks. The other 148 original cases are unchanged.

`TaxonomyCalibrationTest` and the sealed `taxonomy-calibration-ledger.json`
derive the actual runner's typed construction from frozen `3f6e8e0`/`436191f`
source. They verify the retained originals, additive counterparts, order and
unrelated rows, and reject provenance, input-type, error, authorization and
no-write mutations. Isolated real production callbacks reproduce eight old
schema mismatches and pass the 16 calibrated paths with original-work counters;
that source proof does not replace execution on a disposable WordPress site.

Core's `delete_term` mapping denies the default category with `do_not_allow`. Separately, real `wp_delete_term()` returns integer `0` and leaves that category stored. The runner tests both, then temporarily overrides the meta-cap denial to reach the real zero-return guard. This last case is a **forced permission policy on real core**, not a normal configuration. Unit `TaxonomyWriteTest` uses **stubbed** zero, false, and `WP_Error` returns to cover otherwise rare deletion branches; these are not evidence of a real database failure.

Permission callbacks return `WP_Error( 'forbidden', ... )`; direct execute denials retain the taxonomy `success: false`/`error` array. WordPress's outer ability wrapper deliberately replaces permission details with its generic permission error, so manifest cases do not require the callback's internal error code. The supplemental runner checks that code via `check_permissions()` separately.

To reproduce before/after on an owned disposable stack, first bootstrap it with `scripts/e2e-test.sh all`, then run (Bash):

```bash
source scripts/qa-compose.sh
qa_wp eval \
  'require WP_PLUGIN_DIR . "/webmastery-site-toolkit-for-mcp/tests/e2e/taxonomy-write-runner.php"; $summary = wstm117_run_taxonomy_tests(); exit($summary["failed"] ? 1 : 0);'
```

Keep the new regression file while comparing the old versus fixed taxonomy class in an isolated checkout, and copy each summary outside the containers before teardown. Do not run this fixture against a live site. Pre-fix code wrongly permits remapped/per-term-denied writes and reports default-category success; fixed code rejects these without persisted changes. Creation uses taxonomy `edit_terms` to preserve management-level default access, not REST's more permissive nonhierarchical `assign_terms` policy.

## Targeted patch HTML regression coverage

The contract runner also executes `patch-html-runner.php` against real WordPress, after the manifest cases. It writes `e2e-artifacts/patch-html-summary.json` with case counts, effective `unfiltered_html` and core KSES-hook state, inputs/results, persisted raw content before/after, expected bytes, whole-content hashes, untouched-block hashes, PHP/WordPress versions, and the tested Posts source SHA-256. Any regression fails the contract command; its counts are separate from the manifest summary.

The disposable single-site fixture requires an Editor with effective `unfiltered_html` to seed unsanitized content through `wp_insert_post(wp_slash(...))`. It does not disable save filters or elevate the patch actor. Author, custom-capability CPT manager, and an Editor with an explicit `unfiltered_html` denial prove WordPress's normal save filtering remains in effect. These are effective-capability tests, not a claim that every Editor or Administrator has unfiltered HTML access, and not a full multisite test matrix.

Coverage includes both abilities and all four target modes; posts/pages and eligible CPT section/exact paths; iframe/script/style/form/SVG/event-attribute needles; still-filtered replacements and full-content updates; nested blocks; missing/duplicate/ambiguous targets; stale content/block hashes and denied object writes with no mutation; quotes, backslashes, and JSON block attributes. Canonical untouched blocks are byte-identical. Separate noncanonical fixtures document existing core parse/serialize normalization rather than requiring a new raw-splicing algorithm.

Run `bash scripts/e2e-test.sh all` on a fresh, uniquely named disposable Compose project as described below. Before a second run, copy the summaries and command logs outside `e2e-artifacts`, which the wrapper clears. To demonstrate the original bug, run these regression tests against the pre-fix Posts source in a separate disposable checkout and retain the failing raw-content evidence before testing the fixed source.

## Webmaster verification regression fixtures (issue #114)

The `wstm114` manifest cases preserve public Subscriber/Author access, retain both privileged Site Kit projections, and check both caller cache-warming orders and visible HTTP failures. `wstm114-verification-fixture.php` counts actual WordPress HTTP API invocations, checks the transient's public-only shape, and recomputes caller-visible summaries. Successful cold fixtures make four HTTP calls (three for the failure fixture with no sitemap); warm and denied cases make zero. HTTP responses are deterministic mocks in these cases; WordPress users, capabilities, transient storage, and ability execution are real. DNS in the WordPress contract runner is not mocked or presented as deterministic DNS evidence.

`tests/unit/WebmasterVerificationTest.php` loads the unmodified verification class body in the isolated `Wstm114` namespace. Test-only namespaced PHP/WordPress boundary functions count HTTP, DNS, plugin inspection, cache, and home access, with a controlled clock and transient store. These tests prove direct no-read denial does zero work on cold/warm caches, both caller orders never cache private state or summaries, authorized plugin state stays fresh, warm repeats do zero HTTP/DNS work through 59 seconds, expiry at 60 seconds refreshes, home/blog changes refresh, and HTTP/DNS failures stay visible and cached. This is fixture evidence, not live DNS or production WordPress testing.

The 60-second cache is not a strict rate limit: concurrent cold misses or transient eviction can repeat work. Full MCP E2E separately calls webmaster verification as a Subscriber over real HTTP JSON-RPC and checks both private paths are missing and the summary matches public checks. Transport success does not turn mocked contract responses into live Google/Bing verification evidence.

## Standalone metadata authorization

`post-meta-authorization-fixture.php` supplies restricted-key manifest cases and is installed temporarily as an MU plugin for `post-meta-authorization-runner.php`. The dedicated runner covers post/page metadata through direct execute callbacks, `WP_Ability::execute`, and authenticated MCP HTTP. It checks allowed/denied reads, filtered listings, absent/existing/unchanged upserts, absent/existing deletes, capability-specific policies, global/subtype precedence, actual SEO providers, effective `map_meta_cap` / `user_has_cap` denials, primitive/custom grants, and unregistered SEO fallback cleanup including exceptions.

Denied operations must retain the persisted object/metadata snapshot and never reach metadata mutation hooks. Success checks compare stored data and existing response fields. Provider cases compare effective core permission rather than assuming a false registration callback overrides a primitive grant; synthetic policy and real-provider evidence remain distinct.

The shell runs direct/ability boundaries in contract mode and HTTP in E2E mode, with `post-meta-authorization-<boundary>.json` evidence. Contract, HTTP, and package workflows retain these reports on success or failure. Cleanup attempts every session/password/post independently; return failures or exceptions fail the run and are recorded without suppressing its summary. The runner rejects web access before bootstrapping. The temporary MU plugin and application passwords are removed after the proof. Existing provider-create manifest cases retain their success expectations and values.

This coverage is deliberately limited to the three standalone post-meta tools. It does not validate key authorization in post/page create/update batches or separate SEO reads, does not claim atomic batch behavior, and does not close the creation-policy/release gate.

## Term list paging, audit findings and adapter notice (3.2.0)

Manifest cases (added in #238) cover term paging and the `auth_keys` finding: `list-categories` and `list-tags` with `{"per_page":1,"page":2}` return exactly one term, a page past the end (`{"per_page":200,"page":1000}`) returns an empty `data` list, and `security-audit` returns exactly one `auth_keys` finding (`pass`, `Auth keys and salts are set`, because the Docker image generates unique salts). The `wp_version` finding depends on cached core update data that the QA site does not control, so its exactly-one rule stays covered by unit tests and the manual check below. Manual verification on a disposable site:

- Create more than 3 categories, then call `list-categories` with `{"per_page":2,"page":1}`, `{"per_page":2,"page":2}` and so on until a page returns fewer than 2 items. Each `data` is a bare term array; no term repeats or is skipped. Repeat with `list-tags`.
- Run `security-audit` as an Administrator. With fresh core update data (Dashboard > Updates), `wp_version` passes or warns that an update is available; after `wp transient delete update_core --network`, it warns that the update status is unknown. Exactly one `wp_version` finding is returned.
- Remove or empty one `*_SALT` constant in `wp-config.php`: `auth_keys` warns and names the constant without its value. The default placeholder in any of the eight constants fails.
- `security-audit` baseline checks (#230): the manifest asserts only `db_prefix` (a default `wp_` prefix warns; the QA image does not change the prefix). Verify the rest manually on a disposable site: `php_version` fails/warns/passes by the running PHP branch (a branch newer than the plugin's table passes as "not known"); `force_ssl_admin` warns until `define( 'FORCE_SSL_ADMIN', true );` is set; install a second theme and a deactivated plugin to see `inactive_themes` (warns above one extra theme) and `inactive_plugins` counts, with no names in the output; `wp transient delete update_themes --network` makes `theme_updates` warn that status is unknown; with no 2FA plugin `two_factor` warns, with Two-Factor active it warns with a count until every administrator has a usable provider (an administrator whose only provider is recovery codes with none left still counts as missing), and other known 2FA plugins pass with an "enrollment not verified" detail. Subscribers/Editors are refused as before; no output contains the table prefix, plugin or theme names, or usernames.
- Deactivate the MCP Adapter: an Administrator sees the missing-adapter notice and an Editor does not. With the adapter active, or bundled by another plugin, no notice appears.

## Plugin audit and backup status accuracy (3.2.0)

Manifest cases (added in #238) assert `backup_verified: true` for UpdraftPlus and BackWPup, and that Jetpack alone gives `backup_plugin_detected: false`, `backup_verified: false` and the backup-capable warning (the case sets `active_plugins` the same way as the other backup cases). Plugin audit `tested_up_to` lookup is covered by unit tests. Manual verification on a disposable site, as an Administrator:

- Install a plugin that has no pending update and whose `readme.txt` says `Tested up to:` a WordPress version at least two minor releases behind the site. Run `plugin-audit`: its item reports that `tested_up_to` value and `abandoned: true`, and `potentially_abandoned_count` includes it. Change the readme value to the current WordPress version: `abandoned` becomes `false`.
- Set the readme value to something that is not a version (for example `latest`): `tested_up_to` falls back to the main-file header, or `null`, and `abandoned` is `false`.
- Temporarily filter `site_transient_update_plugins` to supply an array for one pending update and a valid `tested` version in the same plugin's `no_update` record. Verify that the audit completes, counts the update and uses the fallback version. Remove the filter after the check.
- Activate only Jetpack (or ManageWP Worker) and no dedicated backup plugin. Run `backup-status`: `backup_plugin_detected` is `false`, `plugin_name`, `last_backup` and `schedule` are `null`, `warning` names the backup-capable plugin and says backup configuration could not be verified, and `active_known_plugins` lists it with `backup_verified: false`.
- Also activate UpdraftPlus: `backup_plugin_detected` is `true`, `plugin_name` is `UpdraftPlus`, `warning` is `null`, and UpdraftPlus is listed first with `backup_verified: true`.
- With BackWPup active, set a job's `lastrun` in the `backwpup_jobs` option and name another job `monday`: `last_backup` is the `lastrun` time in UTC, not a date derived from the job name or other settings.

## Backup plugin details (3.2.0, #237)

The runner seeds `pb_backupbuddy` (`last_backup_finish` = `1747105200.25`) and `wpvivid_schedule_setting` (`enable` `'1'`, `type` `wpvivid_daily`) next to the UpdraftPlus and BackWPup options. Two cases set `active_plugins` the same way as the other backup cases: `backup-status Solid Backups last backup finish` expects `last_backup` `2025-05-13T03:00:00Z` and `schedule` `null`; `backup-status WPvivid schedule` expects `schedule` `daily` and `last_backup` `null`. Malformed and missing values are covered by `PluginAuditAccuracyTest`. Manual verification on a disposable site, as an Administrator:

- Install Solid Backups (BackupBuddy), run one complete backup, then run `backup-status`: `plugin_name` is `Solid Backups (BackupBuddy)` and `last_backup` is the finish time in UTC (compare `wp option pluck pb_backupbuddy last_backup_finish`). Before the first backup (`last_backup_finish` `0`) `last_backup` is `null`; a failed or cancelled backup leaves the previous finish time in place. No archive name, URL or destination appears in the response.
- Install WPvivid Backup & Migration. Enable a daily schedule on its Schedule tab and save: `schedule` is `daily` (12 hours, weekly, fortnightly and monthly give `every12hours`, `weekly`, `fortnightly`, `monthly`). Disable the schedule and save: `schedule` is `manual`. `last_backup` stays `null` even after a backup, and no storage or remote setting appears.
- With Duplicator, All-in-One WP Migration, BlogVault, VaultPress or Jetpack VaultPress Backup as the only backup plugin, `last_backup` and `schedule` stay `null` and `backup_verified` is `true`. Jetpack alone still gives `backup_verified: false` and the backup-capable warning.

## Diagnostics hardening (3.2.0, #232)

Manifest changes (no new cases): `site-health-check` now also asserts `data.summary.errors`, `data.summary.skipped`, `data.errors` and the `untrusted_fields` marker on the first `good` result (core's `php_default_timezone` test always passes because WordPress runs PHP in UTC). `assert_bucket_counts` accepts the extra `errors` and `skipped` summary counts only for site health and checks that `errors` is a list of `{ "test" }` records matching its count. `user-access-audit as admin` asserts `super_admins: []`, `super_admin_count: 0` and exactly two warnings (default `admin` username and the application password); the administrator-count warning no longer appears for one administrator. DNS pinning is covered by `MediaUrlTest` with a scripted resolver that changes its answer between validation and download and across redirect hops; `media-download-runner.php` routes an IP literal, which needs no pinning, so its evidence is unchanged. Manual verification on a disposable site, as an Administrator:

- Run `site-health-check`: results include core tests the former fixed list skipped (for example `php_extensions`, `php_default_timezone`, `persistent_object_cache`), `summary` has `critical`, `recommended`, `good`, `errors` and `skipped`, and every result has `untrusted_fields: ["label","description","actions"]`. A plugin test added with `add_filter( 'site_status_tests', ... )` appears under its key; one whose callback throws appears only as `{ "test": "<key>" }` in `errors`, with no exception text anywhere in the response. Async tests (loopback, REST, HTTPS, page cache) do not appear.
- Register more than 60 direct tests through the filter: 60 run and `summary.skipped` is the remainder.
- Run `user-access-audit` with 1 to 3 administrators: no administrator-count warning, `admin_count` is still reported. Add a fourth: the warning appears. On a single site `super_admins` is `[]`. On a multisite network, grant super admin to a user with no role on the current site and give them an application password: they appear in `super_admins` and their password in `application_passwords`, while `admin_count` counts site administrators only.
- With the cURL extension available, upload an image from a host you control with a short DNS TTL; change its A record to `127.0.0.1` after the request starts (or use a resolver that alternates answers): the download still connects to the address that passed validation, even if WordPress would otherwise pick another transport (the download forces cURL unless another component has explicitly selected a transport). A redirect to a host resolving to a private address is rejected with `download_failed`. Through an HTTP proxy (`WP_PROXY_HOST`), without cURL, or with another explicitly selected transport (as `media-download-runner.php` does for its fsockopen lane), the upload still succeeds but pinning is not applied.

## List themes (3.2.0, #228)

Manifest cases: `list-themes as admin` (`per_page` 100) asserts every item field on the first item, `untrusted_fields: ["name","version","author"]`, `next_page: null`, the absence of `total`, description, tags, screenshot, theme root, path and error fields, and, through the new `assert_list_item` assertion, that exactly one item has `is_active: true` and its `stylesheet` equals `data.active_stylesheet`. `list-themes paging with per_page 1` expects one item and `next_page: 2` (every supported WordPress image ships more than one default theme); a page past the end returns `items: []`; `per_page: 101` is rejected as `invalid_input` / `ability_invalid_input`; an Editor (no `switch_themes`) is refused with `forbidden` / `ability_invalid_permissions` by the permission callback. The QA site never switches themes, so the active theme's position is not fixed; `assert_list_item` (`{"path", "match", "equal_paths"}`, success cases only) passes only when exactly one record in the list at `path` has every `match` value (strict) and each `equal_paths` field equals the value at that result path. Broken themes, multisite filtering and update fields are covered by `ThemesTest`. Manual verification on a disposable site:

- As an Administrator, call `list-themes`: themes are sorted by stylesheet, the active theme has `is_active: true` and equals `active_stylesheet`, and `parent_stylesheet` is `null`. Install and activate a child theme of an installed theme: `parent_stylesheet` is the parent's slug, the parent item has `is_parent_of_active: true`, and the child item's `parent` is that slug.
- Call it with `{"per_page":1,"page":1}`, then follow `next_page` until it is `null`: every installed theme appears exactly once.
- Delete the parent theme's directory (or rename it) while a child theme of it is installed: the child appears with only `stylesheet`, `is_active`, `is_parent_of_active` and `broken: true`, and the response contains no error text or path.
- Run `wp transient delete update_themes --network`: `update_data_cached` is `false` and every `update_available` is `false`. After Dashboard > Updates finds a theme update, that item has `update_available: true` and `new_version`. Add `define( 'DISALLOW_FILE_MODS', true );` (which removes `update_themes`): `update_data_cached`, `update_available` and `new_version` disappear.
- On multisite, as a site administrator with `switch_themes`, network-disable a theme that is not enabled for the site: it is no longer listed. An Editor and a Subscriber are refused.

## Updates overview (3.2.0, #225)

Manifest cases: `get-updates-overview as admin` (no input) asserts that `data.core`, `data.plugins` and `data.themes` have all their documented keys (`assert_paths`, where a `null` value still counts as present), that `data.omitted_sections` is `[]`, that `data.total_updates` exists, and that package and download fields are absent. The QA site's update transients are not controlled, so no counts, versions or item records are asserted and item `untrusted_fields` markers are not asserted (the list may be empty). `get-updates-overview as editor` and `get-updates-overview as subscriber` expect `forbidden` / `ability_invalid_permissions`. No QA role has only some of `update_core`, `update_plugins` and `update_themes`, so per-section omission is covered by `UpdatesTest` only.

- As an Administrator, call `get-updates-overview`: `core`, `plugins` and `themes` are present, `omitted_sections` is `[]` and `total_updates` equals `plugins.count + themes.count` plus 1 when `core.update_available` is `true`.
- Run `wp transient delete update_core update_plugins update_themes --network` and call again: `core.update_available` is `null`, `core.latest_version` is `null`, `core.data_cached` is `false`, both lists are empty with `data_cached: false` and `last_checked: null`. The call must not recreate the transients (run `wp transient get update_plugins` afterwards: still empty) and makes no outbound request.
- After Dashboard > Updates finds updates, call again: `last_checked` is an ISO 8601 UTC time, each item has only `plugin` (or `stylesheet`), `name`, `current_version`, `new_version` and `untrusted_fields: ["name"]`, and no package URL, download link or changelog text appears anywhere in the response.
- Add `define( 'DISALLOW_FILE_MODS', true );` (which removes the update capabilities from everyone, including Administrators): the call is refused. With a custom role that has only `update_plugins`, only `plugins` is returned and `omitted_sections` is `["core","themes"]`.
- An Editor and a Subscriber are refused.

## Cron status (3.2.0, #226)

Manifest cases: `get-cron-status as admin` (`per_page` 100) asserts `data.config`, `data.summary` and `items.0` have all their documented keys and that `items.0.untrusted_fields` is exactly `["hook","schedule"]` (core always schedules events such as `wp_version_check` on a normal site, so the list is not empty), and that no `args` field exists. `get-cron-status paging with per_page 1` expects `next_page` 2 and no `items.1`. `get-cron-status overdue_only keeps the full summary` asserts presence only (the QA site runs with `DISABLE_WP_CRON`, so how many events are overdue is not controlled and no marker is required on that case). `get-cron-status rejects per_page above 100` expects `invalid_input`; the `editor` and `subscriber` cases expect `forbidden` / `ability_invalid_permissions`. Overdue boundary, the 5,000-event cap, config constants, corrupt cron data and the no-argument-leak check are covered by `CronTest`.

- As an Administrator, call `get-cron-status`: `config.wp_cron_disabled` matches `DISABLE_WP_CRON` in `wp-config.php`, `summary.total_events` equals the number of occurrences in `wp cron event list`, and items are in next-run order.
- Schedule a test event with an argument (`wp cron event schedule my_test_hook +1hour hourly secret-arg`): the item has `has_args: true`, `arg_count: 1`, a `schedule` of `hourly` and an `interval_seconds` of 3600, and `secret-arg` appears nowhere in the response.
- With `DISABLE_WP_CRON` true and an event more than a minute past due (`wp cron event schedule my_test_hook '-2 hours'`), call with `overdue_only: true`: the event is listed, `summary.overdue_events` is at least 1 and `summary.oldest_overdue_seconds` is positive. An event due within the last 60 seconds is not flagged. Calling the ability never runs the event (`wp cron event list` is unchanged afterwards).
- An Editor and a Subscriber are refused.

## Rank Math and All in One SEO metadata (3.2.0, #224)

Manifest cases: `get-rankmath-metadata without Rank Math reports inactive` and `get-aioseo-metadata without All in One SEO reports inactive` (admin, `__post_id__`) assert `assert_permission: true`, `data.rankmath_active` / `data.aioseo_active` false, a `data.note`, and no `metadata`, `post_id` or `untrusted_fields` (neither plugin is installed on the QA site). `get-rankmath-metadata as subscriber` and `get-aioseo-metadata as subscriber` expect `forbidden` / `ability_invalid_permissions` with `assert_permission: "forbidden"`; both abilities are in the security-QA validator's required negative and exact permission-denial lists. There are no positive E2E cases: the compatibility lanes install only real Yoast and SEOPress, and no fixture seeds Rank Math meta or creates the All in One SEO table. Active-provider behavior (allowlist, normalization, per-key omission into `unavailable_fields`, compatibility read default for Rank Math keys, the single prepared AIOSEO row read, legacy keyphrase fallback, missing record, database failure, denied/unsupported posts never queried) is covered by `SeoMetadataBoundaryTest`.

Manual checks on a disposable site:

- Install and activate Rank Math SEO. Edit a post: set an SEO title, description, two focus keywords, `noindex`, a canonical URL, Pillar Content and a primary category, and update. As an Editor, call `get-rankmath-metadata` with that `post_id`: `metadata` has those values, `robots` contains `noindex`, `robots_noindex` is true, `seo_score` is an integer, `pillar_content` is true and `untrusted_fields` is `["title","url","metadata"]`. No `rank_math_schema_*` data, no advanced robots and no `raw_meta` appear.
- Add a filter `add_filter( 'auth_post_meta_rank_math_title', '__return_false' );` (mu-plugin): the response omits `metadata.title` and lists `title` in `unavailable_fields`. An Author calling it on another user's post and a Subscriber are refused.
- Install All in One SEO (Lite, 5.x). Set a post's SEO title, description, focus keyphrase, canonical URL, "No Index" (with "Use Default Settings" off) and social titles. Call `get-aioseo-metadata`: `record_found` is true, the values match, `robots_default` is false, `robots_noindex` is true and `unavailable_fields` is `[]`. The `wp_aioseo_posts` row's `updated` timestamp is unchanged afterwards. For a post never edited in AIOSEO, `record_found` is false and all fields are `null`.
- Deactivate either plugin: the matching ability returns `<provider>_active: false` with a note.

## Navigation menus (3.2.0, #227)

Fixture: `ability-runner.php` deletes any menu named `MCP E2E Menu`, recreates it with `wp_create_nav_menu()` and adds one published custom link (`MCP E2E Link`, `https://example.com/mcp-e2e`, menu order 1) with `wp_update_nav_menu_item()`; the IDs are the `__menu_id__` and `__menu_item_id__` placeholders. The menu is not assigned to a location, and whether the QA theme supports classic menus is not controlled, so `classic_menus_supported`, `block_theme` and `registered_locations` are asserted present only.

Manifest cases: `list-menus as admin` (`assert_permission: true`, `truncated` false, `items.0.untrusted_fields` `["name","slug"]`, and `assert_list_item` finds exactly one record with the fixture ID, name, slug and `item_count` 1). `get-menu fixture menu as admin` asserts the menu record and its only item (`custom`, `object_id` equal to the item ID, `parent_item_id` 0, `target` "", `classes` [], `restricted` false, the exact item markers) and no `items.1`. `get-menu missing menu is not found` (987654321) and `get-menu category term id is not a menu` (`__category_id__`) expect `not_found`; `get-menu rejects per_page above 200` expects `ability_invalid_input`. `update-menu-item` rejection cases, all with `assert_unchanged`: a `javascript:` URL and a protocol-relative URL (`invalid_url`), an unknown `object_id` field (`ability_invalid_input`), no updatable field (`invalid_input`), the item as its own parent (`invalid_parent`), a missing item and a regular post ID (`not_found`). `update-menu-item title as admin` runs last (`assert_changed`): it asserts the new title, the unchanged URL, target and parent, `menu_id`, `previous.title` "MCP E2E Link" with `previous.untrusted_fields` `["title"]` and no `previous.url`. Each ability has an `editor` case expecting `forbidden` / `ability_invalid_permissions` with `assert_permission: "forbidden"` (Editors lack `edit_theme_options`); all three are in the security-QA validator's required negative and exact permission-denial lists. Private-post redaction, the full URL rejection table, cross-menu parents, cycles, untouched-field preservation and block-theme flags are covered by `MenusTest`.

Manual checks on a disposable site:

- With a classic theme (for example Twenty Twenty-One), create a menu in Appearance > Menus with a page, a category and a custom link, nest the category under the page and assign the menu to a location. As an Administrator, `list-menus` shows the menu with its `item_count` and location, `registered_locations` lists the theme's locations, `classic_menus_supported` is true and `block_theme` false. `get-menu` lists the three items in the screen's order with the right `type`, `object`, `object_id` and `parent_item_id`.
- Add a menu item for a private page owned by an Administrator, then grant a test role `edit_theme_options` without `read_private_pages` and call `get-menu` as that user: the item has `title` and `url` `null` and `restricted` true, and the page title appears nowhere in the response.
- `update-menu-item` on the custom link with `title`, `attr_title`, `classes` and `target: "_blank"`: Appearance > Menus shows the new values and the URL, description, XFN and position are unchanged. `previous` holds the old values; sending them back restores the item. A `url` on the page item, `javascript:alert(1)`, ` https://x.test`, `//x.test` and a `parent_item_id` from another menu or a descendant are refused and nothing changes.
- Switch to a block theme (Twenty Twenty-Five): `block_theme` is true, `classic_menus_supported` false, and the Navigation block's menus (`wp_navigation` posts) are not listed.
- An Editor is refused by all three abilities.

## Broken link scan (3.2.0, #229)

Fixture: `ability-runner.php` inserts a published post `MCP E2E Link Scan Target` (`__link_scan_target_id__`) and a published post `MCP E2E Link Scan` (`__link_scan_post_id__`, author `author_test`) whose content links to the target's permalink (`Link scan target`), to `home_url( '/mcp-e2e-link-scan-missing/' )` (`Missing page`, a same-host path no post maps to) and to `mailto:qa@example.com`. There are no external links: the QA site must not call the internet, so no manifest case sets `check_external: true` with a role allowed to use it, and external classification, the SSRF table, pinning, the HEAD-to-GET fallback and every per-call bound are covered by `LinkScanTest` with a scripted HTTP and DNS layer.

Manifest cases: `scan-broken-links as admin resolves internal links offline` (`assert_permission: true`, `assert_unchanged`) asserts `checked_external` false, `links.0` internal `ok` with `target_id` equal to the target and anchor text `Link scan target`, `links.1` internal `unresolved` with `target_id` null and a URL containing `/mcp-e2e-link-scan-missing/`, both records' `untrusted_fields` `["url","anchor_text"]`, no `links.2`, `summary` 2 total / 2 internal / 0 external / 1 skipped, `by_status` ok 1, unresolved 1, not_checked 0, and `next_offset` null. `scan-broken-links as editor without external checks` (`max_links` 1) asserts `links.0` `ok`, no `links.1` and `next_offset` 1. `scan-broken-links check_external as editor is forbidden` and `scan-broken-links as subscriber is forbidden` expect `forbidden` / `ability_invalid_permissions` with `assert_permission: "forbidden"`; the ability is in the security-QA validator's required negative and exact permission-denial lists. `scan-broken-links missing post is not found` (987654321, admin) expects `not_found`; `scan-broken-links rejects max_links above 50` expects `ability_invalid_input`.

Manual checks on a disposable site (external checks need a site that may reach the internet; use one you control):

- Create a post with links to a published page, a draft page, a trashed post (`/?p=<id>`), a category archive, an uploaded image (original size) and a resized copy (`-300x200`), plus `#top`, `mailto:` and `tel:` links. As an Editor, `scan-broken-links` reports `ok`, `not_published`, `not_found`, `unresolved`, `ok`, `unresolved`, and `summary.skipped` 3. As an Author who cannot read the draft page, its pretty link is `unresolved` (WordPress's own lookup does not match it for that user) and a `/?page_id=<draft id>` link is `not_found`, both with `target_id` null, and the draft's title appears nowhere. No request reaches the web server log for these internal URLs.
- As an Editor, `check_external: true` is refused with a message naming `manage_options`; as an Administrator it runs. Add links to a page that returns 200, one that returns 404, one that redirects once to a 200 page, one that redirects four times, `http://127.0.0.1/`, `http://169.254.169.254/` and a hostname that resolves to `10.0.0.1` (for example an `/etc/hosts` entry on the server): they are `ok`, `broken`, `ok`, `redirect`, `blocked`, `blocked`, `blocked`, and the web server of the private addresses receives nothing. On a server you control, the request log shows `HEAD` with User-Agent `WebmasterySiteToolkitForMCP-LinkCheck/1.0 (WordPress plugin)`, no Cookie, Authorization or Referer header, and the site URL does not appear.
- With 12 external links on different hosts, one call checks 10 and reports the other two `not_checked` with `next_offset` at the first of them; the follow-up call with that `offset` checks them. Three links on one host: the third is `not_checked`. Response bodies, headers, redirect targets and IP addresses never appear in the response, and no transient or option is created (`wp transient list` and `wp option list --search='*link*'` are unchanged).

## Rule for new abilities

When a PR adds a new ability, it must also add at least one manifest test case for that ability. If the ability is registered but missing from the manifest, E2E QA fails.

For abilities with role or capability restrictions, include both:

1. A positive case for a role that should be allowed.
2. A negative case for a role that should be denied.

For security-sensitive abilities, also include any assertions needed to prove the response does not leak data. Examples include `assert_missing_paths` for login names, emails, backend versions, protected metadata, private/trash totals, or other fields that lower-privilege users must not see. `composer validate:security-qa` enforces the current high-risk permission-hardening cases that protect against regressions like the WordPress.org review findings fixed in PR #90.

## Adding or changing manifest cases

The manifest started from a sealed 601-case version that historical QA-tooling tests still reconstruct. Every later addition or assertion change is recorded in `tests/unit/fixtures/manifest-case-ledger.json`, and those tests reverse the recorded steps before checking the sealed view. Add new cases instead of reordering, renaming or removing existing ones; a changed existing case may only change assertions or setup, not its ability, label, role, input or outcome. After editing the manifest:

```bash
php scripts/validate-e2e-manifest.php
php tests/unit/fixtures/manifest-case-ledger.php record <issue> "<summary>"
php tests/unit/fixtures/manifest-case-ledger.php check
```

Then update the case count in `tests/e2e/product-evidence-verifier.php` (`maintained manifest case inventory`) and run `ManifestCaseLedgerTest` with the other manifest tooling tests.

## What CI checks

`scripts/e2e-test.sh contract` runs `tests/e2e/ability-runner.php`, which:

1. Creates deterministic WordPress fixtures.
2. Installs and activates the MCP Adapter, Yoast SEO, and SEOPress plugin dependencies.
3. Reads `tests/e2e/abilities-manifest.json`.
4. Gets the currently registered abilities from `wp_get_abilities()`.
5. Fails if any registered `webmastery-site-toolkit-for-mcp/*` ability is missing from the manifest.
6. Fails if the manifest references an ability that is not registered.
7. Executes every manifest case through `wp_get_ability()->execute()`.
8. Supports positive assertions, negative assertions, missing-path assertions for sensitive fields, post meta assertions, and post thumbnail assertions.
9. Writes `e2e-artifacts/e2e-summary.json` with coverage and result counts.

`scripts/e2e-test.sh e2e` runs `tests/e2e/mcp-crud-runner.php`, which:

1. Creates temporary Application Password credentials for the existing E2E editor and subscriber users.
2. Initializes real MCP HTTP sessions against the MCP Adapter default server.
3. Verifies `tools/list` exposes the `mcp-adapter-execute-ability` gateway.
4. Discovers this plugin's post CRUD abilities through `mcp-adapter-discover-abilities`.
5. Calls `mcp-adapter-execute-ability` over HTTP JSON-RPC to create, read, update, and trash a real draft post.
6. Confirms a subscriber write attempt is denied through the MCP transport.
7. Confirms Subscriber webmaster verification succeeds without private Site Kit fields and summarizes only public checks.
8. Writes `e2e-artifacts/mcp-crud-summary.json` with protocol-level result counts.

## Local QA entry points

### Bounded image-download evidence

Run `bash scripts/qa-run.sh contract` and check the successful exact-limit
image cases in `media-download-fixed.json`. The attachment must retain the
fixture title, caption, alt text and featured-image association. For a manual
check, inspect `wp_handle_sideload_prefilter` on a disposable site during
`upload-image`. Verify that the file fields contain the name, temporary path
and MIME type, with no nested attachment metadata.

The contract phase also runs `media-download-runner.php` directly with PHP (not `wp eval-file`). Both this runner and `media-http-server.php` reject non-CLI access before arguments or WordPress bootstrap. They start an owned ephemeral loopback HTTP fixture and produce `media-download-fixed.json` and `media-server-fixed.jsonl`; contract CI retains these alongside its summary for seven days. Required evidence-write failures fail the runner.

The runner routes a syntactically public IPv4 URL to its own local fixture **only in test hooks**, preserving production safe URL checks, redirects, core write callbacks, and actual cURL/Fsockopen transports. This proves bounded storage and early cancellation, not public DNS/network isolation. The manifest's `pre_http_request` mocks instead prove permission/metadata/error contracts and bypass core network validation; its media URLs use a mocked public literal so an unresolvable test hostname is not silently accepted. Resolver unit tests use subclass-only seams, never remotely controllable filters.

Cases cover oversized, missing/dishonest Content-Length, chunked and compressed responses, exact/under-limit images, generic/wrong Content-Type, featured metadata, redirects, non-200 responses, MD5 failures, incomplete HTTP bodies, short PNG headers, timeout, tempfile/sideload failures, object/capability denials, invalid limits, subsequent requests on reused transports, nested unrelated requests, and pre-existing same-path stream preservation. Rejection checks compare attachment counts, featured-image state, temporary paths, and open output streams.

Client progress counts and peak file bytes are separate from the server's successful socket writes (not a claim of client receipt). Native cancellation permits chunk/socket buffering overshoot. Compressed cURL input may expand into several decoded callbacks before cancellation, but file storage is still clamped to `max + 1`; Fsockopen stores encoded bytes without a new decompression stage. Do not infer a CPU quota or complete image integrity from these tests.

For local baseline reproduction, activate an isolated copy of the baseline plugin in the disposable stack and run this **same runner** with `baseline`; reactivate the working plugin and run with `fixed`. The baseline mode records behavior and requires an observed over-limit download; only fixed mode enforces the corrected assertions. Preserve both JSON/log sets and their source/runner hashes outside the disposable container before cleanup. Baseline mode is not a passing security regression gate.

Each row retains `policy_passed` under the same assertions in both modes. Baseline `passed` reports cleanup/reproduction harness status separately; `policy_failed` reports the old behavior's failures, and `skipped` explicitly lists invalid-limit scenarios not exercised on the baseline. `peak_temp_bytes` measures the root download; `all_temp_peak_bytes` can include an intentionally unbounded, unrelated nested `download_url()` call. An earlier, same-URL streamed nested request is injected from an ordinary HTTP argument filter to verify root identification before nesting.

Small chunked PNGs succeed through cURL at their exact decoded limit. Fsockopen already cannot sideload the chunk-framed bytes; at an exact decoded-image limit it now reports `file_too_large` because framing counts toward that transport's stream limit, and with spare room it still reports `unsupported_mime_type`. This is not a newly rejected previously successful Fsockopen upload. `WSTM_MEDIA_WP_ROOT` can select another verified disposable core tree for CLI compatibility evidence; it is not used by production.

The labeled `limit-error-after-success` case is cleanup-only fault injection, not cancellation evidence: a trusted test hook deliberately disables cURL cancellation and replaces its completed file with a valid small PNG. It verifies that an already-observed overflow still returns an error and deletes the successful core return path, including a filename changed by core.

That test hook selects `CURLOPT_XFERINFOFUNCTION` when available and otherwise `CURLOPT_PROGRESSFUNCTION`, matching the production transport's API selection. PHP 8.1 can expose only the latter even with a recent libcurl; the same scenarios and assertions apply on both paths.

### Isolated trash safety regressions

`scripts/e2e-test.sh contract` (and `all`, including CI and release/compatibility callers) also runs `trash-safety-runner.php enabled` and `trash-safety-runner.php disabled` with container PHP. Each is a fresh process that defines `EMPTY_TRASH_DAYS` before `wp-load.php` and asserts the actual value (`30` or `0`). Do not use `wp eval-file` or per-case setup to try to redefine this constant after boot. Neither runner edits `wp-config.php` or changes the HTTP server's configuration.

The runner rejects non-CLI requests with HTTP 403 before reading arguments or bootstrapping WordPress, including when PHP exposes query arguments through `register_argc_argv`. Its safety does not depend on distribution packaging exclusions.

The same assertions fail against the unfixed post-trash implementation with trash disabled and pass after refusal guards are installed. Coverage includes posts, pages, both fixture CPT capability maps, allowed/denied roles, missing/wrong-type precedence, and a mixed bulk request with authorized, forbidden, missing, and wrong-type IDs. Disabled attempts compare raw persisted post rows, content/status, metadata, taxonomy relationships, child/revision rows, comments/replies, and comment metadata before/after; they observe `pre_delete_post`/`pre_delete_comment` API filters and permanent-delete hooks and require zero calls/events. Bulk responses must have exact totals, per-ID errors, and no false successes.

Enabled boots assert existing trash success shapes and restoration: post/page restore uses registered restore abilities, while CPT restoration uses core `wp_untrash_post()` because no CPT restore ability exists. Core's default restored status is `draft`; content, metadata, taxonomy relationships, descendants, and comments must survive. Comment trash and update-with-trash are characterized in both boots: `wp_set_comment_status()` retains the row, unlike `wp_trash_post()`'s disabled-trash fallback. No production comment behavior is changed. Core wraps permission callback errors as `ability_invalid_permissions`; tests inspect both the callback error precedence through `check_permissions()` and the wrapped `execute()` result, suppressing only the exact expected core permission notice.

Fixtures/users/role names are scoped to `wstm109` and live only in the disposable stack. The runner writes `e2e-artifacts/trash-safety-enabled.json` and `e2e-artifacts/trash-safety-disabled.json`; the PR contract job retains both for seven days. Their counts are separate from `e2e-summary.json`. These are real-core **direct ability** configuration checks, not disabled-trash HTTP MCP tests. Ordinary HTTP MCP CRUD and subscriber denial remain in the separate transport runner with its normal server configuration.

For an already-bootstrapped disposable Compose project, rerun just these processes:

```bash
source scripts/qa-compose.sh
compose exec -T wordpress php /var/www/html/wp-content/plugins/webmastery-site-toolkit-for-mcp/tests/e2e/trash-safety-runner.php enabled
compose exec -T wordpress php /var/www/html/wp-content/plugins/webmastery-site-toolkit-for-mcp/tests/e2e/trash-safety-runner.php disabled
```

### Full suites

For quick local checks that do not require WordPress, run:

```bash
composer validate:e2e-manifest
composer validate:security-qa
```

These commands validate manifest JSON structure, required fields, allowed roles, expected result values, labels, assertion shapes, required security-sensitive coverage, and risky static permission callback patterns. They cannot replace full E2E coverage because they do not bootstrap WordPress or compare the manifest to `wp_get_abilities()`.

For both Docker layers, use a disposable Compose project with automatically assigned host ports. In Bash:

```bash
export COMPOSE_PROJECT_NAME="webmastery-qa-$(date +%s)-$RANDOM"
export WORDPRESS_PORT=0
export E2E_ARTIFACTS_DIR="e2e-artifacts-${COMPOSE_PROJECT_NAME}"
E2E_MANAGE_COMPOSE=1 bash scripts/e2e-test.sh all
```

Use `contract` or `e2e` instead of `all` for a single layer. For an already-running disposable stack, keep its `COMPOSE_PROJECT_NAME` and omit `E2E_MANAGE_COMPOSE=1`.

Set `E2E_KEEP_COMPOSE=1` when you want to leave the containers running for debugging.

Use a unique `COMPOSE_PROJECT_NAME` for disposable validation, especially on a shared machine. The runner manages only that project; do not point automatic cleanup at an existing development stack.

The E2E bootstrap installs Yoast SEO from WordPress.org with the `wordpress-seo` slug and SEOPress from WordPress.org with the `wp-seopress` slug because SEO abilities and assertions cover both providers. Set `YOAST_PLUGIN_SLUG` or `SEOPRESS_PLUGIN_SLUG` only when testing against a specific compatible package. It also installs `tests/e2e/site-kit-fixture.php` as a controlled must-use plugin so Site Kit route and response changes fail deterministically without requiring Google account credentials.

### Site Kit permission regressions

PageSpeed defaults to `mobile` when `strategy` is omitted. On an authorized test
site, call `get-site-kit-pagespeed` with `{}`, then with
`{"url":"https://your-site.example/page/"}`: expect the home URL or supplied
same-site URL and `data.strategy:"mobile"`. Explicit `{"strategy":"desktop"}`
must still return desktop analysis. `{"strategy":null}`, boolean/array values,
and `{"strategy":"both"}` must fail validation. Repeat the omitted-strategy
calls as an ordinary Subscriber without Site Kit access: expect denial.

The automated `site-kit-defaults-runner.php` runs after metadata boundary QA
in the owned disposable source/package suite, with `WSTM202_DISPOSABLE=1`.
It covers permission/direct callbacks, native execution, HTTP gateway and
individual tools using temporary users/passwords that it removes afterward.
The controlled upstream fixture requires normalized URL/strategy parameters;
unit request spies separately verify the exact strategy reaching permission and dispatch.
External URLs retain execution-stage `invalid_input` / `invalid_url` for an
authorized caller; permission checks still delegate the normalized parameters
to Site Kit. Native/HTTP callers denied by Site Kit retain permission errors,
while direct execution validates URLs before any provider data dispatch.
Local no-read denial is checked separately from upstream denial. These current
regressions preserve the historical 601-case manifest and 152-case schema
inventories and their existing allowed/denied assertions.

The Site Kit fixture is **not the real Google plugin**. Its dashboard grant models an allowed upstream route, including the distinct `wstm125_read` and `wstm125_no_read` custom roles and a shared Subscriber. The manifest retains ordinary Subscriber upstream denial, adds local no-read denial despite an upstream grant, and preserves response projection and same-site URL assertions. `validate:security-qa` requires these cases for all three delegated abilities.

Ability Contract QA also runs `site-kit-permissions-runner.php`: 126 permission/direct-execution cases cover all three abilities, local read/no-read and Subscriber users, upstream allow/false/null/WP_Error, and missing/non-callable permission callbacks or routes. Instrumented route lookup, permission, data, and HTTP counters must remain zero for no-read callers. Read users must still pass upstream authorization; a denied or unsupported target must not execute its controller. Unit tests additionally cover provider discovery counts, missing providers, version diagnostics, input validation, and the unchanged status `manage_options` gate (including a custom user without `read`).

The same cases assert actionable, tentative Dashboard sharing/Google sign-in
guidance on upstream denials, no diagnostic dispatch after denial, generic local
read failures, and omission of a private upstream message/data sentinel.
`SiteKitPermissionsTest` additionally models dispatched 401/403 versus 429/500
and native permission/execute, gateway and individual-tool result boundaries.
These unit lifecycle/Adapter doubles are not real-core or HTTP evidence. Native
execute-time permission failures retain WordPress's generic permission masking;
preflight and dispatched 401/403 preserve the authored guidance.

Manual verification on an owned disposable fixture installation:

1. As an ordinary Subscriber, call each delegated Site Kit ability. Confirm
   `forbidden` names possible sharing/sign-in causes, the dashboard-header
   sharing icon, and the status/permissions diagnostics without asserting the
   user is disconnected or a service is definitely unshared.
2. Run `site-kit-permissions-runner.php` to verify local no-read users perform
   zero provider work and missing/non-callable checks stay unsupported.
3. Run `site-kit-mcp-runner.php` to check the authored denial through real HTTP
   gateway preflight. The default endpoint's no-read rejection remains separate.
4. For a connected-provider review, an authorized administrator can consult
   [Google's sharing instructions](https://sitekit.withgoogle.com/documentation/features/dashboard-sharing/)
   and inspect the dashboard header sharing icon. Keep this separate from
   controlled fixtures; the automated checks do not change sharing settings,
   sign in to Google, or establish a specific real-account failure cause.

Full MCP E2E also runs `site-kit-mcp-runner.php` through real HTTP JSON-RPC and temporary Application Passwords. It verifies allowed read-only custom users, allowed fixture-shared Subscribers, denied ordinary Subscribers, and safe response projections for all three abilities. MCP Adapter 0.5.0 rejects no-read users at its default HTTP endpoint with 403 **before ability execution**; that boundary result is recorded separately and is not evidence of the ability-level floor. The direct WordPress and unit cases establish that floor. Results are written under `e2e-artifacts/issue125-permission-summary.json` and `e2e-artifacts/issue125-mcp-summary.json`.

For a separate real-provider inspection, use a disposable installation with the official Site Kit package active and the Site Kit MU-plugin fixture absent. Verify the package using `wp plugin verify-checksums google-site-kit`, then run `wp --user=<test-user> eval-file wp-content/plugins/webmastery-site-toolkit-for-mcp/tests/e2e/inspect-site-kit-permissions.php`. The inspector calls only registered GET permission callbacks, records their source file/lines and effective capability checks, and blocks/records any attempted external HTTP. It never dispatches a data callback or needs Google credentials. Do not install the real provider into a running manifest fixture: the manifest creates a placeholder plugin file at the same slug.

Confirmed inspection: WordPress.org Site Kit **1.187.0**, WordPress **7.1**, PHP **8.2**, unconnected single-site setup. Administrator callbacks allowed; ordinary Subscriber callbacks denied; zero data callbacks or HTTP attempts. The route table below records exact route semantics and tagged sources. This is not a real connected/shared-dashboard or Google API integration test, nor proof of compatibility across historical versions. Reinspect when supported upstream versions or the minimum version change; no dependency pin or support minimum was changed by these tests.

**Upstream permission inspection:** the official WordPress.org Site Kit **1.187.0** package was checksum-verified and inspected on a disposable WordPress 7.1 / PHP 8.2 installation, without Google credentials or data/API calls. These are version-specific observations, not guarantees about historical or future releases:

| GET route under `/google-site-kit/v1` | Site Kit 1.187.0 permission semantics |
| --- | --- |
| `/core/modules/data/list` | `googlesitekit_view_splash` OR `googlesitekit_view_dashboard` ([source](https://plugins.svn.wordpress.org/google-site-kit/tags/1.187.0/includes/Core/Modules/REST_Modules_Controller.php), lines 209-225) |
| `/core/user/data/permissions` | `googlesitekit_view_splash` OR `googlesitekit_view_dashboard` ([source](https://plugins.svn.wordpress.org/google-site-kit/tags/1.187.0/includes/Core/Permissions/Permissions.php), lines 709-718) |
| `/modules/pagespeed-insights/data/pagespeed` | Registered through the generic module/datapoint route. The resolver honors a permission-aware datapoint's own check; this version's PageSpeed definition uses the default `googlesitekit_setup` OR `googlesitekit_view_posts_insights` ([controller](https://plugins.svn.wordpress.org/google-site-kit/tags/1.187.0/includes/Core/Modules/REST_Modules_Controller.php), lines 613-623, 655-657, 1027-1058; [datapoint](https://plugins.svn.wordpress.org/google-site-kit/tags/1.187.0/includes/Modules/PageSpeed_Insights.php), lines 77-84). |

These effective Site Kit capabilities incorporate setup, authentication, verification, sharing, and network rules; they are not fixed WordPress role checks. In 1.187.0 the default dynamic grants map dashboard/insights capabilities to `edit_posts` and setup/authentication to `manage_options`, with additional restrictions. The unconnected inspection allowed the administrator's route permission checks and denied an ordinary Subscriber's; no PageSpeed data request was executed. This plugin does **not** add an `edit_posts` or `manage_options` floor to the delegated abilities, so a Subscriber whom Site Kit legitimately authorizes is not excluded locally. The controlled shared-Subscriber fixture proves that local behavior, not that an ordinary Subscriber receives all real Site Kit routes. Unknown versions remain route-probed; reverify these semantics when supported upstream versions or the minimum version change.

The runner fails early if either dependency is not active. Coexistence assertions seed SEOPress meta on a post that receives Yoast-backed updates and verify those Yoast paths do not mutate SEOPress meta; separate SEOPress assertions verify SEOPress-specific write and read paths.

Routine QA uses reviewed WP-CLI, MCP Adapter, SEO-plugin, and Plugin Check pins from `.github/compatibility-versions.json`. WP-CLI and adapter downloads must pass digest verification before execution/installation. Candidate overrides must supply the matching digest; do not reuse the baseline digest for a different release. The scheduled compatibility workflow explicitly opts into floating dependencies and records the versions it actually tests.

For a WordPress 6.9 runtime, set `DEPENDENCY_POLICY=wp69-seo` to select the
separately maintained `wp69_yoast` and `wp69_seopress` pins. The compatibility
matrix and genuine PHP 8.0 launcher select this policy explicitly. Global SEO
baseline promotion preserves these floor pins; `latest-seo` continues testing
current providers on latest WordPress. See the [provider policy](../../docs/07-compatibility-qa.md#provider-policy-by-runtime)
before updating the floor pins. Verify selection without Docker using
`bash tests/compatibility-dependency-policy-test.sh`; runtime acceptance still
requires the full suites on both WordPress 6.9 lanes.

Set `MCP_CRUD_ENDPOINT` only when you need the secondary CRUD runner to target a non-default MCP Adapter endpoint. By default it uses `http://localhost/wp-json/mcp/mcp-adapter-default-server` from inside the WordPress container.

PowerShell users can run:

```powershell
$env:COMPOSE_PROJECT_NAME = "webmastery-qa-$([guid]::NewGuid().ToString('N').Substring(0, 12))"
$env:WORDPRESS_PORT = '0'
powershell -ExecutionPolicy Bypass -File scripts/qa-local.ps1 -Contract
powershell -ExecutionPolicy Bypass -File scripts/qa-local.ps1 -E2E
```

Unix, macOS, and Git Bash users can run:

```bash
scripts/qa-local.sh --contract
scripts/qa-local.sh --e2e
```

## PR comment coverage summary

The E2E PR comment includes:

- registered `webmastery-site-toolkit-for-mcp/*` ability count
- manifest-covered ability count
- manifest test case count
- negative permission case count

These counts make it visible when an enhancement adds new ability coverage.

Full E2E artifacts also include `mcp-crud-summary.json` for the secondary protocol-level CRUD QA phase.

GitHub Actions retains available JSON summaries on successful runs as well as failures, with bounded retention. Fork/read-only bot PRs use job summaries without requiring a write token for comments. `03-04 - Docker QA` accepts skipped Docker jobs only when successful change detection explicitly identifies a non-runtime change.

## Local product stages and environment

Use a trusted disposable Docker engine and reviewed images. Every Compose
operation goes through `scripts/qa-compose.sh`, with a unique explicit project
and opaque resource ownership. HTTP is loopback-only; the database has no host
port. Source/package mounts are read-only. Candidate PHP and WP-CLI run as
UID/GID 33:33; a fixed trusted directory initialization alone runs as root.
No engine socket, whole-host attestation or production/shared WordPress is
part of this test environment.

Product QA uses an explicitly owned disposable Docker project, nonroot
candidate execution, read-only source/package mounts and private evidence.
The trusted engine and image initialization are environment assumptions, not
whole-host attestation. Failed cleanup retains owned resources and original
evidence; recovery does not turn an interrupted campaign into passing acceptance.

`scripts/qa-local.sh` and `scripts/qa-local.ps1` generate distinct source/package
projects and output paths. Raw entrypoints require an explicit project, managed
Compose and fresh artifacts. Existing output and unknown resources are refused,
not removed. Passwords/ownership state remain outside the candidate bind;
installation reads private stdin without printing credentials or sending mail.

The parent supplies a regular single-link 0600 context at
`/qa-artifacts/context.json` in a UID/GID33:33 0700 artifact volume. Its exact
12-field `wstm-product-context-v1` binds run/token/project, fixed WordPress/plugin/
artifact roots, source-inventory or original-ZIP SHA256, UID and actual expected
PHP lane. Use `E2E_OPT_IN=1`, `WSTM_PRODUCT_CONTEXT`, `WSTM_PRODUCT_RUN` and
`WSTM_PRODUCT_TOKEN`. `php_floor` means the expected actual major/minor:
8.0, 8.1, 8.2 and 8.4 are distinct, with strict CLI/HTTP matching. PHP8.1
compatibility does not prove the advertised PHP8.0 minimum.

The protected `/wp-json/wstm167-qa/v1/runtime` observation requires the private
token header, returns ten closed fields without the raw token, and refuses
missing/incorrect tokens with 403. Parent lifecycle owns the exact context
marker and exclusively installed MU fixture. Remove the product-only fixture
before later checks that expect 94 native registrations. Never precreate or
reuse `/qa-artifacts/<run>/untrusted` or `/qa-artifacts/<run>/bounded`.

### Untrusted-content coverage (3.0, #108)

`untrusted-content-runner.php` executes 307 independently planned ordered labels:
104 gateway, 104 individual-tool and 99 annotation observations (94 native
abilities plus five owned fixture abilities). Keep authorized values/types/
HTML/block delimiters unchanged, add only record-local present-field markers,
and retain canonical errors, role/privacy/no-write controls and stored-content/
trusted-message separation. Check actual advertised tool names and Adapter
hints, not source registration alone.

Metadata oracles preserve actual native row cardinality: no rows, one
empty-string row and multiple rows are different results. Provider read
availability follows the same actor's native per-key capability, including
the actual restricted HTTP header boundary. Do not derive it from standalone
writable-key tool access or copy provider output into its own expectations.
Inspect-only fields still require exact value, privacy and no-write assertions.
Collect native observations by actor/post/key tuple. Score and readability
lists may observe multiple owned posts; host replay checks their original
ledger membership and requires the primary post's allowed score-key proof.
Repeated identical tuples are idempotent, while conflicting, foreign or
missing primary observations refuse.

Private evidence includes `runner.json`, its HTTP journal, `resources.json`,
the closed `product-verdict.private.json`, private-wire ledger and ordinal
original frames. Retain object/list/scalar distinctions and actual raw request/
response bindings. Label counts, supplied passed flags, HMACs or successful
copying alone do not establish semantic acceptance or live resource absence.
Current client/operator protections are documented in the
[agent threat model](../../docs/90-security-strategy.md#agent-threat-model).

Capture original responses and per-case records once, with one complete final
summary. Repeated cumulative summary snapshots are not required proof.
Independent replay still requires all 307 ordered cases and their exact
request/response/oracle associations. Keep journal/index overhead and terminal
failure reservations inside the existing wire budget. A partial run or a
successful cleanup cannot substitute for complete semantic replay.
Use the explicit typed-summary encoding for the final summary commitment:
repeated descriptor values must not depend on PHP object aliases crossing
separately captured frames. Original per-case serialized commitments, exact
typed values/key order and the mandatory scope seal comparison remain required.
Use the bounded typed commitment for private PHP case comparisons too, retaining
native comment snapshots' NUL-prefixed protected-property keys. Keep HTTP JSON
canonicalization, original serialized hashes and strict no-write equality.
Live cleanup requires a single unconditional literal-true cron definition.
A completed top-level brace before that definition is supported; nested,
conditional, namespace, duplicate and false-policy forms still refuse.

Manual checks of record markers use
[explicit disposable-runtime opt-in](#manual-verification-on-a-disposable-site);
examples are not runtime proof.
Its serial source/package stage uses exclusive MU loaders rather than config
edits and retains source-bound catalog, typed-wire and cleanup evidence.
Original wire/process bytes stay private; public reports contain validated
catalog/hint projections and hash/length/verdict witnesses. Unexpected failed
responses retain evidence even when resource cleanup succeeds. The proof
requires an explicitly independent native POSIX host authority root and
validated prepare/retire outcomes; native-Windows positive authority remains
blocked. Missing or incomplete restoration proof retains the disposable runtime.
An independently bound companion guard covers the unchanged primary guard's
unlink/output interval. Its final unlink is the irreversible release commit,
after all required checks and local receipt writes. The public release receipt
records **precommit authorization**, not committed release or successful QA.
A later failed/lost acknowledgment remains nonzero/unknown; it must not be
reported as a retained guard or a green runtime run.

### Bounded-list coverage and oracle migration (3.0)

Only fresh SQL failures advance the current blog's post-query cache
generation to prevent cached false EOFs; ordinary warm caches remain supported.
Failures remain errors even when a later native priming read clears WordPress's
last database error. The scoped check adds no queries and does not treat a stale
error on a zero-query cache hit as a new failure.
Controlled payload/memory benchmarks are not universal limits on large
titles/excerpts, metadata, taxonomy, or plugin filters.

The bounded implementation uses the shared Post Access and Post Content
owners, with metadata, revisions and block patches in their extracted owners.
The [product integration map](../../docs/reference/shared-helpers.md#product-integration-and-evidence)
records current owner contracts and separate source/package evidence
requirements. The ordinary manifest preserves all 601 cases and adds only reviewed
record-relative assertions. Full-content HTTP proofs request `fields:"full"`;
separate default/explicit-summary cases require omitted content and its marker.
Source and installed original-ZIP acceptance remain separate. Unit or isolated
controls do not replace actual runtime measurement, independent evidence replay
or verified owned cleanup.

Product QA runs once before legacy suites, on the fresh owned installation.
During installation and default preparation, the owned HTTP service and its
health probes are stopped. A temporary isolated UID33 CLI uses the same verified
image, database network and installed/artifact volumes without serving HTTP.
This prevents frontend navigation fallback writes outside the installer observer.
Private originals are exported and the CLI is retired before HTTP is restored;
installation or unresolved CLI cleanup failures do not restore HTTP. Native
permalink auto-detection fails truthfully while HTTP is unavailable. The normal
rewrite verification and all later source/package HTTP checks remain required.
Preparation attributes sample content to the pinned native initializer and
removes only verified bootstrap defaults through native APIs. Its private
receipts preserve native before/inserts/after evidence; foreign content or
unproved existing installations refuse. Bounded seeding still requires empty
posts/postmeta tables. Before and insert originals persist before default
comparison, so a refusal retains the evidence needed for diagnosis. Incomplete
receipts contain bounded table counts and hash-associated query outcomes;
insert attempts are not counted as successful writes without their outcomes.
Raw row evidence remains private, and count diagnostics do not permit foreign
or missing defaults.
Captured after originals also persist before dependency and preservation checks.
Incomplete private receipts bind a bounded, content-free first-difference
diagnostic to the exact snapshot hashes. Unreadable captures refuse without
inventing evidence; failed preparation still rolls back and cannot satisfy
acceptance.
Calendar cache changes caused by the pinned native pre-delete hook require exact
query/result evidence. Expected fields are derived from native behavior, with
new IDs supplied only by the authenticated insert result. This is not an option
allowlist: foreign writes, missing provenance and unrelated option changes still
refuse.

Upload fixtures establish the ordinary native uploads base/date prerequisite
only after verifying the owned root, exact paths and parent custody. WordPress
creates missing native directories; path, symlink, access and configuration
checks remain mandatory afterward. Those directories are not cleanup targets.
Attachment metadata retains the run-owned file path relative to the
authenticated uploads base. Executed source/package regressions cover that
sequence, including refusal before metadata writing for an invalid reference.
The fixture journals and retires only its exclusive child and verified files
and attachments.

Failed pre-acquisition cleanup requires an explicit phase record, unchanged
native snapshots, a closed artifact inventory and zero owned resources in fresh
readback. State remains mandatory once acquisition begins. Bounded runtime and
live cleanup share config-owned cron checks without redefining the constant.
Neither cleanup readiness nor a verified empty baseline makes a failed run pass.
The bounded export/import contract admits only the existing `small` and `large`
catalog `pre-acquisition.json` roles alongside its other closed evidence roles.
Unknown files, symlinks and special paths remain errors. SEO-score verification
requires record-local markers for present `title`, `url` and `score` fields and
preserves the exact authorized values and types.

Windowed content/media/score/orphan lists return `items`, `page`, `per_page`
and `next_page` without exact filtered totals. Empty candidate windows may
continue. Post/page/CPT/revision lists default to summary; use `fields:"full"`
for content. See the [migration contract](../../docs/reference/3.0-migration.md#bounded-list-windows-and-summary-projection).
Existing typed migration/permission/no-write guards remain; do not regenerate
their goldens or relax canonical errors to accept a new result.

`bounded-list-benchmark.php` executes 336 large observations across seven
surfaces, two request-local cache regimes, three authorization regimes,
P20/P100 and four predetermined windows. Large setup has 20,000 posts,
10,000 fileless attachments, 203 page candidates, 205 CPT candidates and 100
selected 55-KiB bodies. Small setup has 43 posts/attachments/CPT candidates and 46
page candidates; 1,059 full traversal observations plus 66 projection/filter/tie
edges total 1,125. Derive exact eligible ordered IDs before calls, including
sparse empty windows, all-denied and EOF.

Recompute raw SQL/query/capability/response facts with `Wstm121Verifier`.
For P, candidates<=P+1, distinct authorized objects<=P, capability calls<=5P+10
and SQL<=3P+12 plus ceil(2P/50) for orphan-reference allowance. Require one
IDs/no_found_rows candidate query, correct offset, at most 50 reference patterns
per batch and one thumbnail IN batch. No measured mutation, incremental
allocated memory above 64 MiB or controlled default 20 summary above 64 KiB is
allowed. Do not subtract a historical peak or call request-local cache flush
a fresh database/process.
Reference-parity SQL observations occur once at the late pre-injection boundary.
The injector requires the exact observed original before replacing it. Native
placeholder handling does not permit query normalization or weaker SQL,
reference-association and failure assertions.
Candidate and priming fault controls require the canonical error even when
later native reads clear the database's last error. Retaining a current failure
must not add queries, reject stale zero-query cache hits or leave observers
registered after completion or an exception.
Cache-fault probes retain a closed execution-time witness: exact injected-query
hash, completed counter, failed result and error presence at the next-query or
final boundary. Replay rejects missing, stale, foreign or nonexecuted witnesses.
The final database error is recorded truthfully even when later reads clear it.

Check independent legacy-reference parity and forced-delete failure, getter/
revision projection and no-write records, candidate/priming faults, retry/
generation invalidation and stale warm database errors. Evidence lives in
`small|large/operation-<index>/result.json`, state/plan/setup/before/after files,
the three large probe files and cleanup readbacks. Every entered catalog,
including a failed active catalog omitted from the final verdict, needs
bound zero remaining counts and setup-snapshot equality.

### Shared-helper consolidation coverage

All 12 helper rows retain permission and lookup/type ordering, response/error
contracts, normalization/defaults, scheduling/slashing, active-plugin inventory,
SEO key tables and pagination. Current-source helper/namespace spies compare
the selected main behavior with explicit bounded-window/projection/marker
exceptions, without reconstructing historical whole source trees.

`PostsExtractionTest` covers the six owners Post Access, Post Meta, Bulk Posts,
Post Revisions, Featured Image and Content Patch, with dispatcher/bootstrap/
registration/schema/callback/permission wiring. `PostsCharacterizationTest`
retains block paths, nested replacement, heading boundaries, raw replacement
bytes and metadata limits. The manifest remains 85 abilities/601 cases/313
negatives, preserving all 589 inherited labels plus 12 additions. Units do not
substitute actual WordPress/MCP/original-ZIP acceptance.

### Private outputs, cleanup and package distinction

Raw context, credentials, HTTP, SQL, wire frames, ledgers and errors stay
private. Untrusted output and wire domains each have 128 MiB attempted-write
limits, at most 4,096 frames and 32 MiB per file/frame. Bounded output has 4,096
paths, 32 MiB per file and 512 MiB attempted writes. Final export sizes do not
prove attempted-write accounting. Upload only a validated closed public
summary, not the raw stage directories. Private file reads allocate the locked,
identity-checked observed length instead of the 32 MiB ceiling. Existing
reservation, custody, before/after size, exact-length and expected-content
checks remain required. Reader regressions run under an unchanged 128 MiB cap,
including empty and near/exact-limit files and mutation/refusal controls.
File observations and creation readbacks share that reader; updates use their
existing exclusive-lock handle for guarded pre/post-write checks. Conflicting
locks refuse rather than permit an unprotected snapshot. Native file, creation
and update allocation controls retain the same 128 MiB limit.
`product-qa.summary.json` has exactly
`schema`, `status`, `lane`, `uid`, `untrusted_cases` and `bounded_observations`.
It is published only after full record replay, current live resource absence,
owned MU/marker retirement and restoration of the 94 native registrations.

Keep original nonzero exits and partial private evidence. Flags alone cannot
clear outer retention: independently verify restoration and actual absence of
owned posts/meta/actors/credentials/sessions/comments/files/control scopes.
Missing or failed cleanup proof blocks restart/teardown until exact owned
recovery. Successful cleanup does not convert a failed run to acceptance.

Source and original-package evidence remain separate. Package QA reserves fresh
`build/release-qa-<owner>/{checker,runtime}` roots, mounts original installed
production read-only with test support, and runs Plugin Check against
`/qa-package-pristine`. Verify unchanged production hashes, permitted empty
mount placeholders and original ZIP SHA256 after runtime. No release is
published by these checks.
Prepare those placeholders before Compose starts, after strict pristine-tree
validation: empty `tests`, `scripts` and `.github` directories, then empty
`scripts/compatibility-baselines.php`, `scripts/compatibility-download.sh` and
`.github/compatibility-versions.json` files. Preparation rejects links,
collisions, unexpected entries and partial state, and rechecks production
hashes. Failed preparation retains evidence and refuses retry. It does not
alter the ZIP, checker extraction or read-only mount policy.
Bound root, ancestry, captured identities and inventory checks surround every
creation. Changes stop subsequent writes without foreign cleanup. This is
observation-based custody on a trusted disposable host, not atomic protection
against a swap inside a filesystem call; the corresponding regression permits
that call's directory but requires refusal before any further creation.

## Manual verification on a disposable site

These hand checks complement the automated suites above. Run them only on a
disposable WordPress site you own, never on a production or shared site. The
behavior they check is described in the
[ability contracts](../../docs/reference/ability-contracts.md).

### Input validation diagnostics

Call `get-post` with `{"id":2447}` and expect `invalid_input` /
`ability_invalid_input` with `details:{"field":"$.post_id","reason":"required"}`.
Use `{"post_id":2447,"private-extra-key":"private-value"}` and expect
`details:{"field":"$.*","reason":"unknown_property"}` without either private
string. A numeric-string `post_id` should identify `$.post_id` and `type`.
Repeat via native execution, the gateway, and individually exposed tools; decode the single MCP
error text block and compare details. No ID aliases are accepted.

The existing separate error-contract runner adds 42 diagnostic cases across
direct callbacks, permission checks, native validation/execution and both HTTP
exposure modes. It checks required/unknown/type/enum/bounds, nested array and
dynamic-map privacy, immutable input, and local original-callback/action counts.
This does not change the historical 152-case schema stage, its configuration,
resource identity/cleanup evidence, or the ability manifest inventory. Unit
composition tests use a lifecycle double; source and original-ZIP Docker runs
remain required to establish actual WordPress/MCP behavior.

### Published SEO and readability audit defaults

With Yoast active, prepare owned published, draft, pending, and private posts
and pages. As an Editor with effective score-key access, call both
`get-seo-scores` and `get-readability-scores` with `{"per_page":100}`. Follow
every `next_page` with identical filters until null, including empty windows;
verify only the published fixtures appear. Repeat with `{"status":"any"}`
to include the otherwise eligible unpublished fixtures, then with each explicit
`draft`, `pending`, and `private` filter to verify only that status is selected.
Score records do not expose status: determine expected membership independently
from the owned fixture IDs and native post status before invoking either tool.
Check post/page selection and `modified_after` independently when those filters
are used. No run should expose exact `total` or `total_pages` fields.

Repeat with denied object/score-key access: denied fixtures must be omitted
without score reads, and empty windows may still continue. A Subscriber must
remain denied with omitted status and explicit `any`. With Yoast inactive,
expect empty items, `yoast_active:false`, and `next_page:null`. Retain raw
responses and restore/remove only your owned fixtures after verification.

### Standalone metadata authorization

For verification on a disposable site, register a nonprotected string key with an authorization callback requiring `manage_options`, seed a draft, and call the standalone abilities as its Author without primitive metadata grants. An explicit read, an upsert (including the same value), and a deletion must return `forbidden`; the listing must omit the key and storage must remain unchanged. An Administrator with effective object/key permission can use it. A combined create/update containing that key must instead return `invalid_input` with reason `metadata_requires_separate_call`, leaving posts, metadata, terms, and save hooks untouched.

### Backslash persistence

On a disposable draft, call `update-post-meta` with `{"post_id":123,"meta_key":"_yoast_wpseo_metadesc","meta_value":"C:\\path\\"}`, then read the same explicit key using `get-post-meta`. Compare storage with `data.current_value` from the update response, allowing provider sanitization.

### Default category deletion

On a disposable site, a `delete-category` request with `{ "category_id": <default-category-ID>, "confirm": true }` must fail and a subsequent `get-category` must still find it.

### Patch preservation

To verify patch preservation on a disposable site, use an account with effective `unfiltered_html`, save a Custom HTML block beside a paragraph, and call `list-content-blocks`. Patch only the paragraph with `patch-content-block`, supplying its path and the returned content/block hashes as preconditions. List the blocks again: the untouched Custom HTML block's hash should be unchanged. For an exact patch, use the original raw markup as `old_content`, not rendered or sanitized HTML.

### Image URL uploads

For example, on a disposable site, upload an image you control with `{"image_url":"https://your-public-host.example/image.png","post_id":123,"set_featured":true,"title":"Example","alt_text":"Example image","caption":"Example caption"}`. Verify the returned attachment metadata and the target's featured image. For DNS pinning checks, see [Diagnostics hardening](#diagnostics-hardening-320-232).

### Scheduling

On a disposable test site, verify a future create with an explicit offset, an update with no new date, and a malformed-date attempt. Check the actual status and stored local/GMT dates, and confirm the rejected attempt left the item unchanged. The automated regression matrix is described in [the E2E guide](#scheduling-regressions).

### Parent assignments

On a test site, verify an allowed page-parent update, a denied update under
another user's inaccessible parent, and a detach with `parent: 0`. Include a
title change with the denied request and confirm that the title is unchanged.

### Strict inputs

Verify on a disposable site that `list-posts` with `{"order":"DESC!"}` fails,
`update-post` with an extra `parent:0` cannot change its title, and omitted
filters still work for an Editor but do not grant Subscriber access.

### Comment permissions

For comment permission checks, use a disposable site: a custom account with only `read` and `moderate_comments` must be denied when updating, approving, trashing, or marking a comment as spam on a post it cannot edit. Confirm both comment content and status remain unchanged, including when an update supplies a status. An Editor with access to that post should succeed.

### Scheduling error format

On a disposable site, also try an authorized future create with `scheduled_date:"bad date"`: the wire error must be `invalid_input/invalid_scheduled_date`, with no created post.

### Untrusted result fields

To verify on an owned disposable site, read a seeded draft as its authorized
Author and compare marked values with the existing normalized response,
including HTML and backslashes. Check each marked key exists exactly once,
then repeat as a denied Subscriber: no content or markers may be added to its
canonical error. Check lower-privilege user lookup omissions and denied SEO
keys without reintroducing values or marker names. The
[dedicated QA guidance](#untrusted-content-coverage-30-108)
requires explicit disposable-runtime opt-in; examples are not runtime proof.

### Database table privacy

For a disposable-site check, call `database-health` as Administrator with omitted input or `{"include_table_names":false}` and verify that table identifiers are logical/opaque, then deliberately opt in with `{"include_table_names":true}` and compare every row's metrics and `is_core_table`. A Subscriber must be refused in both modes. Opaque labels restart per response and are **not stable identifiers** for comparing reports; the opt-in is required only when physical names are genuinely needed. See the [3.0 diagnostic migration](../../docs/reference/3.0-migration.md#database-diagnostic-table-privacy).

### Classic content inspection (#207)

On an owned disposable site, call `list-content-blocks` with `content_id` and
`content_type:"post"` (repeat for a page). Raw Classic HTML, empty, and whitespace
bodies return `data.is_classic:true` and a fixed `data.hint` recommending
`patch-post-content` with `target_type:"exact"`. Heading targets require parsed
`core/heading` blocks; raw Classic HTML headings are not heading targets. Gutenberg, mixed
raw HTML plus blocks, and explicit `<!-- wp:freeform -->` bodies return false
and omit `hint`. The flag uses core `has_blocks()` marker detection, not markup
validation or proof of which editor saved the post. Compare unchanged raw
content hashes, normalized block paths/values/hashes and record-local markers.
Repeat as Subscriber and as Author against an Editor-owned draft: both must
fail without returning content, `is_classic` or `hint`. Empty content has no
existing exact/heading target. The existing allowed/denied manifest cases stay
unchanged; classification assertions run separately in product units and the
real-core patch probe. Static/unit results alone do not establish real-core QA.

### Compact featured-image confirmations

The normal owned contract run (`scripts/qa-run.sh all`) and package run execute
`featured-image-runner.php` from `ability-runner.php`. Its current cases are
separate from the unchanged 601 manifest cases and frozen historical marker
inventories. The existing manifest still checks legacy full responses and
permission denials. `e2e-summary.json` adds `featured_image_regressions`, including
case results, actual returned responses, persisted-image checks, measured counters,
and cleanup errors. Each case retains observations before assertions so failed
comparisons and partial observer failures remain reviewable after fixture cleanup.
No separate stack or runtime gate is required.

On a disposable site, as an Editor, run `set-featured-image` with
`{"post_id":123,"attachment_id":456,"response_format":"compact"}`. Confirm that
`data` contains only `post_id`, `featured_image_id`, `featured_image_url`,
`previous_featured_image_id`, and the URL's record-local `untrusted_fields`.
Compare IDs and URL with actual WordPress state. An Author setting an existing
foreign image on their own post retains assignment eligibility, but must receive
a null URL when attachment `edit_post` is denied; the runtime covers this case. Replace the image and check the
previous ID, then remove it with
`{"post_id":123,"response_format":"compact"}` twice: the second remove should
report previous/current IDs zero and URL null. Repeat on a page.

Omit `response_format`, then try explicit `"full"`: both must retain the existing
full normalized post, including long stored content. Re-setting the same image
retains the existing `featured_image_failed` behavior. Missing/non-image
attachments retain their existing errors and leave the selected image intact.
A Subscriber must be denied without reading thumbnail metadata. Invalid
`response_format` values (null, boolean, integer, empty string, `"COMPACT"`,
`"summary"`) must fail before capability calls, metadata reads, or queries.
Unit spies additionally prove compact skips full normalization and preserves
core false-return behavior; those forced failures are not storage-failure tests.
The runtime case observer checks that compact never requests author display-name
normalization. Owned posts and uploaded media are removed in `finally`, with row and upload-file
absence checks.

The previous ID supports a separate authorized reversal while that attachment
still exists; it cannot restore a deleted attachment.
