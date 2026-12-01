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

# Mock only transport: the production checksum commands and control flow remain real.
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
export -f curl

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
	local expected_exit="$1" checksum="$2" actual_exit=0
	local release_url=https://example.invalid/release
	shift 2
	printf '%s\n' "$@" > "$COMPATIBILITY_FIXTURE/responses"
	: > "$COMPATIBILITY_FIXTURE/requests"
	bash "$helper" "$release_url" "$checksum" sha512 "$COMPATIBILITY_FIXTURE/download" || actual_exit=$?
	if [ "$actual_exit" != "$expected_exit" ]; then
		echo "HTTP sequence $* returned exit $actual_exit, expected $expected_exit." >&2
		return 1
	fi
	diff -u <(for _ in "$@"; do echo "$release_url"; done) "$COMPATIBILITY_FIXTURE/requests"
}

check_responses 0 "$digest" 618 200
check_responses 22 "$digest" 618 618 618
check_responses 22 "$digest" 404
check_responses 1 "$bad_digest" 618 200
echo "Compatibility verified-download tests passed."
