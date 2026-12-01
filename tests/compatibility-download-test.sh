#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
export COMPATIBILITY_FIXTURE="$root/tests/.compatibility-download-$$"
mkdir "$COMPATIBILITY_FIXTURE"
trap 'rm -rf "$COMPATIBILITY_FIXTURE"' EXIT
helper="$root/scripts/compatibility-download.sh"
# The verified payload expands the fixture path only when executed.
# shellcheck disable=SC2016
printf 'printf executed > "$COMPATIBILITY_FIXTURE/executed"\n' > "$COMPATIBILITY_FIXTURE/source"

# Stub transport and retry delays. The production checksum checks run on fixture data.
curl() {
	local destination="" url="" status=200 write_status=false
	while [ "$#" -gt 0 ]; do
		case "$1" in
			-o) destination="$2"; shift ;;
			--write-out) [[ "$2" == '%{http_code}' ]] && write_status=true; shift ;;
			https://*) url="$1" ;;
		esac
		shift
	done
	if [ -f "$COMPATIBILITY_FIXTURE/responses" ]; then
		printf '%s\n' "$url" >> "$COMPATIBILITY_FIXTURE/requests"
		status="$(sed -n "$(wc -l < "$COMPATIBILITY_FIXTURE/requests")p" "$COMPATIBILITY_FIXTURE/responses")"
	fi
	if [ "$write_status" = true ]; then printf '%s' "$status"; fi
	if [ "$status" != 200 ]; then return 22; fi
	cp "$COMPATIBILITY_FIXTURE/source" "$destination"
}
sleep() { :; }
export -f curl sleep

for algorithm in sha256 sha512; do
	digest="$("${algorithm}sum" "$COMPATIBILITY_FIXTURE/source" | awk '{print $1}')"
	bad_digest="$(printf '%*s' "${#digest}" '' | tr ' ' 0)"
	if bash "$helper" https://example.invalid/release "$bad_digest" "$algorithm" "$COMPATIBILITY_FIXTURE/download" &&
		bash "$COMPATIBILITY_FIXTURE/download"; then
		echo "Checksum mismatch unexpectedly executed payload." >&2
		exit 1
	fi
	test ! -f "$COMPATIBILITY_FIXTURE/executed"
	bash "$helper" https://example.invalid/release "$digest" "$algorithm" "$COMPATIBILITY_FIXTURE/download"
	bash "$COMPATIBILITY_FIXTURE/download"
	test "$(cat "$COMPATIBILITY_FIXTURE/executed")" = executed
	rm "$COMPATIBILITY_FIXTURE/executed"
done
if bash "$helper" http://example.invalid/release "$digest" sha512 "$COMPATIBILITY_FIXTURE/download"; then
	echo "Insecure transport unexpectedly accepted." >&2
	exit 1
fi
if bash "$helper" https://example.invalid/release 123 sha512 "$COMPATIBILITY_FIXTURE/download"; then
	echo "Malformed expected digest unexpectedly accepted." >&2
	exit 1
fi

# The list of expected responses also defines how many requests the helper may make.
check_responses() {
	local release_url="$1" expected_exit="$2" checksum="$3" actual_exit=0
	shift 3
	printf '%s\n' "$@" > "$COMPATIBILITY_FIXTURE/responses"
	: > "$COMPATIBILITY_FIXTURE/requests"
	bash "$helper" "$release_url" "$checksum" sha512 "$COMPATIBILITY_FIXTURE/download" || actual_exit=$?
	if [ "$actual_exit" != "$expected_exit" ]; then
		echo "HTTP sequence $* returned exit $actual_exit, expected $expected_exit." >&2
		return 1
	fi
	test "$(wc -l < "$COMPATIBILITY_FIXTURE/requests")" -eq "$#"
}

release=https://github.com/example/project/releases/download/v1/test.phar
check_responses "$release" 0 "$digest" 618 618 200
mapfile -t requests < "$COMPATIBILITY_FIXTURE/requests"
test "${requests[0]}" = "$release"
for retry in "${requests[@]:1}"; do
	[[ "$retry" == "$release?qa_retry="?* ]]
done
test "${requests[1]}" != "${requests[2]}"

for unchanged in https://example.invalid/release "$release?signed=abc" "$release#section"; do
	check_responses "$unchanged" 0 "$digest" 618 200
	diff -u <(printf '%s\n' "$unchanged" "$unchanged") "$COMPATIBILITY_FIXTURE/requests"
done
check_responses "$release" 22 "$digest" 618 618 618
check_responses "$release" 22 "$digest" 404
check_responses "$release" 1 "$bad_digest" 618 200
echo "Compatibility verified-download tests passed."
