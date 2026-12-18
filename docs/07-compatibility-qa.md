# 07 - Compatibility QA

Workflow: [`.github/workflows/07-compatibility-qa.yml`](../.github/workflows/07-compatibility-qa.yml)
· Required: no (gates baseline promotion) · Overview: [00 - SDLC overview](00-sdlc-overview.md)

## What it proves

The current `main` still works against new upstream releases. It discovers
the latest stable WordPress and MCP Adapter, runs the full contract and MCP
transport suites across eight version lanes, runs the current Plugin Check,
and, when newer versions pass everywhere, opens a reviewed PR to promote them
in `.github/compatibility-versions.json`. Fresh images and exact resolved
versions make upstream drift visible.

## When it runs

- **Weekly**, Mondays at 09:17 UTC, and **manual dispatch** on `main`.
  Running on any other branch fails on purpose.
- Manual runs open a baseline PR only when `open_update_pr` is selected.
- Runs are serialized (`compatibility-baseline-promotion`) and never cancelled.
- Not part of PR checks. Dispatch it for release candidates, dependency-sensitive
  changes, or WordPress and PHP support changes.

## What the workflow does

Each lane uses `qa_wp` for setup and version reporting. It selects CLI
context explicitly and checks the Toolkit's status in a new process before
running product tests. The lane JSON and job summary include `activation`
even if the later plugin inventory is empty or invalid. A successful run
requires both `active:0` and an active Toolkit in that inventory.

| Job | Timeout | Does |
| --- | --- | --- |
| `07 - Compatibility QA / discover versions` | 10 min | Requires the run to be on current `main`, then `scripts/discover-compatibility.sh` queries the WordPress version API and the latest stable MCP Adapter release, verifies digests, rejects version regressions, builds the lane matrix and uploads `compatibility-proposal` (30 days). Also runs the download and dependency-policy rejection tests. |
| `07 - Compatibility QA / <lane>` | 45 min each | For each lane below: applies proposed auxiliary pins while retaining the maintained WordPress 6.9 SEO pins, builds the backported PHP 8.1 image for the WordPress 6.9 lane, pulls registry images with up to three attempts, runs `scripts/qa-run.sh all` with the lane's dependency policy (contract, MCP transport, debug log), records policy and installed versions, uploads `compatibility-lane-<lane>`. |
| `07 - Compatibility QA / current Plugin Check` | 45 min | After every lane passes: generates candidate metadata with `scripts/update-compatibility-baselines.php`, then `scripts/release-qa.sh` with `PLUGIN_CHECK_VERSION=latest`. Uploads `compatibility-current-plugin-check`. |
| `07 - Compatibility QA / open baseline PR` | 60 min | Only if all lanes and the checker passed, an update is needed, and the run is scheduled or `open_update_pr` is set. Rebuilds the candidate commit, runs `scripts/release-qa.sh` on it, refuses if `main` moved, pushes a new branch (never overwriting one) and opens "Update tested compatibility baselines". |
| `07 - Compatibility QA` | 10 min | Report: writes the lane table to the job summary and fails if any required job failed or a requested promotion did not happen. After **two consecutive** failed scheduled runs it opens, reopens or updates one tracking issue, "Compatibility QA: persistent scheduled failure". No checkout. |

Lanes (from `scripts/compatibility-matrix.php`; PHP 8.2 and MySQL 8.0.36
unless noted):

| Lane | WordPress | MCP Adapter | Other |
| --- | --- | --- | --- |
| `wp69-php81-compatibility` | 6.9 | pinned | Backported PHP 8.1 CLI and Apache module, built locally; maintained `wp69-seo` pins |
| `current-baseline` | pinned | pinned | |
| `latest-mcp-adapter` | pinned | latest | |
| `latest-wordpress` | latest | pinned | |
| `combined-latest` | latest | latest | |
| `php-8-4` | pinned | pinned | PHP 8.4 |
| `mysql-8-4` | pinned | pinned | MySQL 8.4 |
| `latest-seo` | latest | latest | Current Yoast SEO and SEOPress |

All eight lanes run every time, even when there is no new upstream release;
then the `latest` lanes repeat the pinned versions.

### Provider policy by runtime

`.github/compatibility-versions.json` keeps `wp69_yoast` and `wp69_seopress`
separate from the global `yoast` and `seopress` baselines. The `wp69-seo`
policy selects those exact maintained versions for WordPress 6.9. It is used
by this matrix's PHP 8.1 lane and by `scripts/qa-floor.sh` for genuine PHP 8.0.
Discovery and automatic baseline promotion preserve these fields unchanged;
promoting a provider that requires newer WordPress cannot change either floor
lane's selected providers.

All eight lanes remain required. Proposed WP-CLI pins run on every lane.
Six `pinned` lanes exercise the proposed global SEO versions; `latest-seo`
installs the current providers on the latest WordPress. The proposal, effective
lane configuration, selected policy and actual installed plugin versions remain
separate evidence: `lane-versions.json` includes both provider pin sets, and
the lane JSON's `dependency_policy` identifies which set was selected while
`plugins` records the observed versions. Only a successful full matrix can
proceed to candidate package checks and a reviewed baseline PR.

The maintained WordPress 6.9 pins are Yoast 28.6 and SEOPress 10.3. Their
published package headers require WordPress 6.9 and 6.5 respectively, and PHP
7.4: [Yoast package](https://downloads.wordpress.org/plugin/wordpress-seo.28.6.zip),
[SEOPress package](https://downloads.wordpress.org/plugin/wp-seopress.10.3.zip).
These are explicit QA fixtures, not a recommendation to keep production
providers on old versions. Review provider updates and security fixes regularly;
change `wp69_*` only through a reviewed edit with upstream requirement inspection
and passing WordPress 6.9/PHP 8.1 and genuine PHP 8.0 runtime evidence. If a safe
compatible provider is unavailable, report the support decision rather than
silently raising the plugin's WordPress minimum or skipping either lane.

Permissions: `contents: read` for discovery and lanes; the PR job alone has
`contents: write` and `pull-requests: write`; the report job has issue access
and no checkout.

## Run locally

The simplest reproduction is a manual dispatch on `main` (no PR is opened
unless you tick `open_update_pr`):

```bash
gh workflow run 07-compatibility-qa.yml --ref main
```

Each lane is `scripts/qa-run.sh all` with these variables set from the matrix:
`WORDPRESS_IMAGE`, `MYSQL_IMAGE`, `MCP_ADAPTER_ZIP`, `MCP_ADAPTER_SHA256` and
`DEPENDENCY_POLICY`, plus a unique `COMPOSE_PROJECT_NAME`. Setting the same
variables locally reproduces one lane in a fresh project. For
`wp69-php81-compatibility`, build the WordPress image first and pass the
returned image ID to Compose:

```bash
image="$(bash scripts/qa-build-legacy-image.sh 8.1)" &&
  WORDPRESS_IMAGE="$image" DEPENDENCY_POLICY=wp69-seo \
  COMPOSE_PROJECT_NAME=mcp-compat-local-81 bash scripts/qa-run.sh all
```

## Reading failures

The [December 7 run](https://github.com/DanielBoring/webmastery-site-toolkit-for-mcp/actions/runs/47939911264)
stopped with the Toolkit inactive in all eight lanes.
[WP-CLI 3 changed the default context to auto](https://make.wordpress.org/cli/2026/12/01/wp-cli-v3-0-0-release-notes/).
Plugin commands can now run admin hooks. In a fresh installation,
SEOPress redirected to its setup wizard and exited successfully before
the next command could activate the Toolkit. Even `plugin is-active`
could exit zero without checking the plugin.

Look at `activation` in the lane JSON before investigating the test suites.

| Value | Meaning |
| --- | --- |
| `active:0` | A separate `plugin get --field=status` returned exactly `active`. |
| `activate_failed:N` | The activation command exited with status N. |
| `inactive:1` | Activation exited zero but the Toolkit remained inactive. |
| `check_failed:N` | The status query failed, or its response was missing or unexpected (1). |
| `unavailable` | No valid activation record was available. Check earlier setup steps. |

Keep raw output and debug logs private. For a local reproduction, apply
the run's `lane-versions.json` as `.github/compatibility-versions.json` in
a disposable checkout and use the matrix settings above. Each comparison
needs a fresh installation because the redirect consumes a one-time flag.

Triage each failure as a supported-version regression, upstream drift, or
workflow and infrastructure maintenance before changing pins or merge policy.
Supported-version failures can block a release; transient infrastructure or
unsupported upstream combinations need separate triage, not silent skips. An
unavailable candidate image is an infrastructure failure, not permission to
promote an untested baseline. Reproduce scheduled failures before acting.

The [October 31 run's WordPress 6.9 lane](https://github.com/DanielBoring/webmastery-site-toolkit-for-mcp/actions/runs/41196359238/job/124523250003)
failed while installing discovered Yoast 28.8: WordPress rejected the package
because it requires 7.0. The maintained `wp69-seo` policy addresses this
dependency mismatch without changing the plugin's WordPress 6.9 support or
the current-provider lane. Pin selection tests are not passing runtime proof;
the next complete matrix must still validate installation and plugin behavior.

The October 26, 2026 run for [issue #209](https://github.com/DanielBoring/webmastery-site-toolkit-for-mcp/issues/209)
installed Adapter 0.7.1 successfully in the three failing latest-Adapter lanes.
The first product runner still admitted only 0.6.1 and 0.7.0; the later error
contract runner had the same restriction. Evaluating those exact guards with
0.7.1 reproduces their rejection before transport assertions. The uploaded lane
artifacts contain versions and outcomes, not the private original failure, so
that evidence alone cannot rule out a later runtime failure.

Both guards now admit 0.7.1 explicitly and continue rejecting unreviewed versions.
The [upstream changes](https://github.com/WordPress/mcp-adapter/compare/54ed266a8c46b71fdb8e5b8a7d35668f90fb8994...5bdb40b49c307e517413f77f9157272d46d52e07)
from 0.7.0 (`54ed266a8c46b71fdb8e5b8a7d35668f90fb8994`) to
0.7.1 (`5bdb40b49c307e517413f77f9157272d46d52e07`)
add session-storage limits, omit stored client icons, improve unavailable-ability
errors and adjust autoloader selection; admission does not certify those changes.
The complete existing source/package assertions, permission/result-hook ordering,
private evidence verification and cleanup guards remain required. No dependency
baseline is promoted by this admission change.

Reproduce the 0.7.1 lane in a fresh owned local project using the release digest
recorded in that run (the remaining dependencies use the current checked-in pins):

```bash
export MCP_ADAPTER_ZIP=https://github.com/WordPress/mcp-adapter/releases/download/v0.7.1/mcp-adapter.zip
export MCP_ADAPTER_SHA256=c8bc28f83d3c39beffa2add4f6becc0b1ae54097df433697d1dbe6520a80d769
bash scripts/qa-run.sh all
```

The [November 23, 2026 run](https://github.com/DanielBoring/webmastery-site-toolkit-for-mcp/actions/runs/45270501483)
reopened issue #209 the same way: Adapter 0.7.2 installed in the
`latest-mcp-adapter`, `latest-seo` and `combined-latest` lanes, and product QA
stopped right after setup, while every lane still on 0.7.1 passed (including
WordPress 7.1.5). Both guards now admit 0.7.2 explicitly and keep rejecting
unreviewed versions. The
[upstream changes](https://github.com/WordPress/mcp-adapter/compare/5bdb40b49c307e517413f77f9157272d46d52e07...6f10591a6415cc2d29a13f488348ce12b635a685)
from 0.7.1 to 0.7.2 (`6f10591a6415cc2d29a13f488348ce12b635a685`) prepare and
validate ability input before the Adapter's permission pre-check, accept a
session request without the `MCP-Protocol-Version` header, and update Jetpack
Autoloader. The Toolkit already validates input before its permission
callbacks and does not use `mcp_adapter_pre_tool_call`, and the E2E clients
always send the header; admission still does not certify those changes. The
complete assertions and verified cleanup must pass on 0.7.2 before a baseline
is promoted. To reproduce, use the same commands with
`MCP_ADAPTER_ZIP=https://github.com/WordPress/mcp-adapter/releases/download/v0.7.2/mcp-adapter.zip`
and
`MCP_ADAPTER_SHA256=baab734f26bd347a87947d141bb0728a8594ab7f17af03d2ae2e95e31d828b5b`.

[Adapter 0.7.4](https://github.com/WordPress/mcp-adapter/releases/tag/v0.7.4)
changes exception handling but still checks permissions before calling the
result filter. Test the invalid-input response on the gateway and individual
tools. A plain text failure is insufficient because clients use the error
reason and field path. Keep unreviewed Adapter releases outside the bridge.

The [0.7.3 release](https://github.com/WordPress/mcp-adapter/releases/tag/v0.7.3)
retains the Adapter's permission precheck. WordPress 7.2 adds
[native input preparation](https://developer.wordpress.org/reference/classes/wp_ability/prepare_input/).
The gateway and individual tool tests require the same early rejection on
0.7.2, 0.7.3 and 0.7.4 whether core or the Toolkit prepares input. A native caller
must still receive the original error. For 0.7.3, use
`MCP_ADAPTER_ZIP=https://github.com/WordPress/mcp-adapter/releases/download/v0.7.3/mcp-adapter.zip`
and `MCP_ADAPTER_SHA256=425fe58a58a4ab938d8135556c8baf272f11cd2622b49b3ddfed43cdebff942d`.

Use a separate checkout/project with `bash scripts/qa-run.sh package` for original
ZIP evidence. A failed run retains its owned stack and private captures when
cleanup is unresolved; inspect those captures locally without uploading them.
Static guard tests or a blocked Docker startup are not runtime acceptance.
Run the guard regression with
`python -B -m unittest discover -s tests/unit -p test_adapter_release_assessment.py -v`;
it evaluates both real entrypoint expressions with admitted, future, prerelease
and missing versions. On Windows, put Git for Windows Bash ahead of WSL Bash
in `PATH` for the shell-based tests in that module.

## Details

### Baseline promotion

Only passing candidates may update `.github/compatibility-versions.json`,
concrete image pins or `readme.txt` `Tested up to`. Missing images, failed
discovery, stale history and unavailable dependencies fail explicitly. Newer
passing versions produce maintainer-reviewed PRs, never automatic merges.

Metadata generation uses the maintained updater CLI with all eight version
and digest options, including `--mcp-adapter-sha256`, `--wp-cli-sha512` and
`--confirmed-wordpress`. A metadata parser failure is not a Plugin Check result
or a successful promotion. Changed `main` history, stale candidate branches
and closed PRs need explicit handling rather than overwriting earlier
decisions.

### Bot PRs need real PR checks

The repository lets Actions create PRs. A PR created with `GITHUB_TOKEN`
starts approval-required PR-event runs: a maintainer must select **Approve
workflows to run**. Those PR-event checks, not dispatched runs, must satisfy
the ruleset. If `main` changes, update and retest the PR through real PR
events; older matrix results are not evidence for another head. A GitHub App
is an alternative if automatic check start-up becomes necessary; the current
flow needs no long-lived token.

### Promotion to required checks

Keep 07 scheduled and manual until the matrix is stable enough to promote
selected lanes to the ruleset. PHP 8.0 is the advertised minimum; the PHP 8.1
lane here is not WordPress integration evidence for it (see
[06](06-minimum-runtime-qa.md)).
