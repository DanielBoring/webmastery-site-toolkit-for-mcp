#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
policy_test_root="$root"
matrix="$(php "$root/scripts/compatibility-matrix.php" "$root/.github/compatibility-versions.json" "$root/.github/compatibility-versions.json")"
grep -F '"label":"wp69-php81-compatibility","build-php":"8.1"' <<< "$matrix" >/dev/null
if grep -Eq '"label":"supported-floor"|wordpress:6\.9-php8\.0-apache' <<< "$matrix"; then
	echo 'PHP 8.1 compatibility must not masquerade as PHP 8.0 floor proof or invent an image tag.' >&2
	exit 1
fi
# shellcheck source=scripts/e2e-test.sh
source "$root/scripts/e2e-test.sh"

compose() {
	case "$*" in
		"port wordpress 80")
			printf '%s\n' '127.0.0.1:18080'
			;;
		*curl*"/tests/e2e/database-table-privacy-runner.php")
			printf '%s' "${WSTM111_MOCK_HTTP_STATUS:-403}"
			;;
		*"/tests/e2e/database-table-privacy-runner.php")
			assert_cron_isolated
			if [[ "$*" != "exec -T -e WSTM111_DISPOSABLE_SITE=1 -e WSTM111_PRIVACY_HTTP="* ]]; then
				echo 'Database privacy QA must explicitly opt in to disposable-site execution.' >&2
				exit 1
			fi
			;;
		*curl*"/tests/e2e/metadata-batch-runner.php"|*curl*"/tests/e2e/seo-metadata-runner.php")
			printf '%s' "${WSTM110_MOCK_HTTP_STATUS:-403}"
			;;
		*"/tests/e2e/metadata-batch-runner.php"|*"/tests/e2e/seo-metadata-runner.php")
			assert_cron_isolated
			if [[ "$*" != "exec -T -e WSTM110_BATCH_DISPOSABLE=1 -e WSTM110_BATCH_BOUNDARY="* ]]; then
				echo 'Metadata boundary QA must explicitly opt in to disposable-site execution.' >&2
				exit 1
			fi
			;;
		*curl*"/tests/e2e/error-contract-runner.php")
			printf '%s' "${WSTM118_MOCK_HTTP_STATUS:-403}"
			;;
		*"/tests/e2e/error-contract-runner.php")
			assert_cron_isolated
			if [[ "$*" != "exec -T -e WSTM118_DISPOSABLE=1 wordpress php "* ]]; then
				echo 'Error-contract QA must explicitly opt in to disposable-site execution.' >&2
				exit 1
			fi
			;;
	esac
}
wp() {
	case "$*" in
		"plugin activate $PLUGIN_SLUG") echo 'private-activation-output'; return "$activate_code" ;;
		"plugin get $PLUGIN_SLUG --field=status")
			echo 'private-activation-output' >&2
			printf '%s\n' "$observed_status"
			return "$check_code" ;;
		*) printf '%s\n' "$*" ;;
	esac
}

# #209: never start product tests with a silently inactive plugin, or publish
# raw WP-CLI diagnostics when activation or its independent check fails.
check_install() (
	local activate_code="${1:-0}" check_code="${2:-0}" observed_status="${3-active}" expected="${4:-active:0}" actual=0 log
	E2E_ARTIFACTS_DIR="$(mktemp -d)" || exit 1
	trap 'rm -f -- "$E2E_ARTIFACTS_DIR/activation-status.txt"; rmdir -- "$E2E_ARTIFACTS_DIR"' EXIT
	log="$(install_plugins 2>&1)" || actual=$?
	[[ "$actual" == "${expected#*:}" && "$log" != *private-activation-output* ]] || exit 1
	[[ "$(< "$E2E_ARTIFACTS_DIR/activation-status.txt")" == "$expected" ]] || exit 1
	if [[ "$actual" != 0 ]]; then
		[[ "$log" == *"$expected"* && "$log" != *"plugin list"* ]] || exit 1
	fi
	printf '%s\n' "$log"
)
MCP_ADAPTER_ZIP=https://example.invalid/adapter.zip
MCP_ADAPTER_SHA256=unused-by-mocked-transport

# Model a later global promotion: the real loader must still select the
# independently maintained WordPress 6.9 pins, never the global SEO versions.
baseline() {
	case "$1" in
		yoast) printf '%s\n' '99.1' ;;
		seopress) printf '%s\n' '99.2' ;;
		*) host_php "$policy_test_root/scripts/compatibility-baselines.php" "$1" ;;
	esac
}
DEPENDENCY_POLICY=wp69-seo
load_dependencies
[[ "$YOAST_VERSION" == "$(baseline wp69_yoast)" && "$SEOPRESS_VERSION" == "$(baseline wp69_seopress)" ]]
output="$(check_install)"
grep -Fx "plugin install wordpress-seo --version=$(baseline wp69_yoast) --activate --force" <<< "$output"
grep -Fx "plugin install wp-seopress --version=$(baseline wp69_seopress) --activate --force" <<< "$output"

DEPENDENCY_POLICY=pinned
load_dependencies
[[ "$YOAST_VERSION" == 99.1 && "$SEOPRESS_VERSION" == 99.2 ]]
YOAST_VERSION=28.5
SEOPRESS_VERSION=10.2
output="$(check_install)"
grep -Fx 'plugin install wordpress-seo --version=28.5 --activate --force' <<< "$output"
grep -Fx 'plugin install wp-seopress --version=10.2 --activate --force' <<< "$output"

DEPENDENCY_POLICY=latest-seo
load_dependencies
[[ "$YOAST_VERSION" == latest && "$SEOPRESS_VERSION" == latest ]]
output="$(check_install)"
grep -Fx 'plugin install wordpress-seo --activate --force' <<< "$output"
grep -Fx 'plugin install wp-seopress --activate --force' <<< "$output"
if grep -q -- '--version=' <<< "$output"; then
	echo 'Floating SEO must omit --version rather than request a release literally named latest.' >&2
	exit 1
fi
check_install 0 0 inactive inactive:1 >/dev/null
check_install 0 0 '' check_failed:1 >/dev/null
check_install 0 0 private-activation-output check_failed:1 >/dev/null
check_install 0 255 active check_failed:255 >/dev/null
check_install 17 0 active activate_failed:17 >/dev/null
if ( E2E_ARTIFACTS_DIR=/dev/null; activate_code=0; check_code=0; observed_status=active; install_plugins ) >/dev/null 2>&1; then
	echo 'Setup must fail if it cannot record activation status.' >&2
	exit 1
fi
if ( DEPENDENCY_POLICY=unknown; load_dependencies ) >/dev/null 2>&1; then
	echo 'Unknown dependency policies must fail instead of installing floating SEO.' >&2
	exit 1
fi
grep -Fx 'export DEPENDENCY_POLICY=wp69-seo' "$policy_test_root/scripts/qa-floor.sh" >/dev/null
assert_cron_isolated() {
	if [ "$cron_configured" != 1 ]; then
		echo 'Request-triggered cron must be disabled before bootstrap and fixtures.' >&2
		exit 1
	fi
}

# Exercise main's ordering without Docker, network, or filesystem mutations.
export COMPOSE_PROJECT_NAME=compatibility-bootstrap-fixture
E2E_ARTIFACTS_DIR="e2e-artifacts-${COMPOSE_PROJECT_NAME}"
rm() { :; }
mkdir() { :; }
docker() { echo 'Bootstrap model must not invoke the engine.' >&2; exit 1; }
start_compose() { :; }
cleanup_compose() { :; }
wait_for_wordpress_files() { :; }
qa_initialize_artifacts() { :; }
load_dependencies() { :; }
install_wp_cli() { :; }
wp() {
	if [ "$*" != 'config set DISABLE_WP_CRON true --raw' ]; then
		echo "Unexpected bootstrap command: $*" >&2
		exit 1
	fi
	cron_configured=$(( cron_configured + 1 ))
}
install_wordpress() { assert_cron_isolated; }
configure_http_auth_forwarding() { assert_cron_isolated; }
configure_application_passwords() { assert_cron_isolated; }
install_plugins() { assert_cron_isolated; }
run_php_lint() { assert_cron_isolated; }
run_ability_manifest() { assert_cron_isolated; }
run_trash_safety() { assert_cron_isolated; }
run_mcp_crud() { assert_cron_isolated; }
run_parent_assignment_qa() { assert_cron_isolated; }
run_post_meta_authorization_qa() {
	assert_cron_isolated
	metadata_stage_calls=$(( metadata_stage_calls + 1 ))
}
run_destructive_safety_qa() {
	assert_cron_isolated
	destructive_stage_calls=$(( destructive_stage_calls + 1 ))
}
run_input_schema_qa() {
	assert_cron_isolated
	schema_stage_calls=$(( schema_stage_calls + 1 ))
	[[ "$destructive_stage_calls" == 1 && "$metadata_stage_calls" == 1 ]] || { echo 'Schema stage must follow safety and metadata authorization.' >&2; exit 1; }
}
run_product_qa() {
	assert_cron_isolated
	product_stage_calls=$(( product_stage_calls + 1 ))
}
run_debug_log_check() { assert_cron_isolated; }
for QA_MODE in contract e2e all; do
	cron_configured=0
	metadata_stage_calls=0
	destructive_stage_calls=0
	schema_stage_calls=0
	product_stage_calls=0
	main >/dev/null
	assert_cron_isolated
	if [ "$metadata_stage_calls" != 1 ]; then
		echo "Metadata authorization QA must run exactly once in ${QA_MODE} mode." >&2
		exit 1
	fi
	if [ "$destructive_stage_calls" != 1 ]; then
		echo "Destructive safety QA must run exactly once in ${QA_MODE} mode." >&2
		exit 1
	fi
	if [ "$schema_stage_calls" != 1 ]; then
		echo "Schema QA must run exactly once in ${QA_MODE} mode." >&2
		exit 1
	fi
	if [ "$product_stage_calls" != 1 ]; then
		echo "Untrusted-content and bounded product QA must run exactly once in ${QA_MODE} mode." >&2
		exit 1
	fi
done
if output="$(WSTM118_MOCK_HTTP_STATUS=200 run_error_contract_qa 2>&1)"; then
	echo 'Error-contract QA must reject an HTTP-accessible runner.' >&2
	exit 1
fi
grep -Fx 'Error-contract runner must reject non-CLI requests (HTTP 200).' <<< "$output"
if output="$(WSTM110_MOCK_HTTP_STATUS=200 run_metadata_boundary_qa 2>&1)"; then
	echo 'Metadata boundary QA must reject an HTTP-accessible runner.' >&2
	exit 1
fi
grep -Fx 'Metadata boundary runner must reject non-CLI requests (HTTP 200).' <<< "$output"
if output="$(WSTM111_MOCK_HTTP_STATUS=200 run_database_privacy_qa native 2>&1)"; then
	echo 'Database privacy QA must reject an HTTP-accessible runner.' >&2
	exit 1
fi
grep -Fx 'Database privacy runner must reject non-CLI requests (HTTP 200).' <<< "$output"
echo 'Compatibility dependency policy and QA bootstrap tests passed without Docker or network.'
