#!/usr/bin/env bash

set -euo pipefail

repo_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$repo_root"

if [[ $# -ne 1 ]]; then
	echo "Usage: $0 <release-tag>" >&2
	exit 1
fi

release_version="${1#v}"

if [[ ! "$release_version" =~ ^[0-9]+\.[0-9]+\.[0-9]+(\.[0-9]+)?$ ]]; then
	echo "Release tag must have three or four numeric parts, such as 3.9.7 or 3.9.7.1 (an optional v prefix is allowed)." >&2
	exit 1
fi

plugin_header_version="$(awk '/^[[:space:]]*\*[[:space:]]*Version:/ { print $3; exit }' simply-static.php)"
plugin_constant_version="$(awk -F"'" '/SIMPLY_STATIC_VERSION/ { print $4; exit }' simply-static.php)"
stable_tag="$(awk '/^Stable tag:/ { print $3; exit }' readme.txt)"
admin_package_version="$(node -p "require('./src/admin/package.json').version")"

# wp-scripts requires SemVer, so carry the fourth component as build metadata.
expected_admin_version="$release_version"
if [[ "$release_version" == *.*.*.* ]]; then
	expected_admin_version="${release_version%.*}+hotfix.${release_version##*.}"
fi

assert_version() {
	local label="$1"
	local actual="$2"
	local expected="${3:-$release_version}"

	if [[ "$actual" != "$expected" ]]; then
		echo "$label is '$actual'; expected '$expected' from the release tag." >&2
		exit 1
	fi
}

assert_version "Plugin header version" "$plugin_header_version"
assert_version "SIMPLY_STATIC_VERSION" "$plugin_constant_version"
assert_version "readme.txt stable tag" "$stable_tag"
assert_version "Admin package version" "$admin_package_version" "$expected_admin_version"

echo "Release version $release_version is consistent."
