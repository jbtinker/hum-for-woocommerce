#!/usr/bin/env bash
# Fails if the plugin header, the version constant, readme.txt's Stable tag and
# (on a tag build) the git tag don't all say the same version.
#
#   bin/check-versions.sh [tag]     e.g. v0.1.0
set -euo pipefail

cd "$(dirname "$0")/.."

header=$(sed -nE 's/^[[:space:]]*\*[[:space:]]*Version:[[:space:]]*([^[:space:]]+).*/\1/p' hum-for-woocommerce.php | head -n1)
constant=$(sed -nE "s/.*define\\( 'HUM_FOR_WOOCOMMERCE_VERSION', '([^']+)' \\);.*/\\1/p" hum-for-woocommerce.php | head -n1)
stable=$(sed -nE 's/^Stable tag:[[:space:]]*([^[:space:]]+).*/\1/p' readme.txt | head -n1)

echo "Header:     $header"
echo "Constant:   $constant"
echo "Stable tag: $stable"

fail=0
[ -n "$header" ] || { echo "No Version in the plugin header."; fail=1; }
[ "$header" = "$constant" ] || { echo "The version constant doesn't match the header."; fail=1; }
[ "$header" = "$stable" ] || { echo "readme.txt's Stable tag doesn't match the header."; fail=1; }

grep -qE "^= ${header//./\\.} =" readme.txt || { echo "readme.txt has no changelog entry for $header."; fail=1; }

TAG=${1:-}
if [ -n "$TAG" ]; then
	echo "Tag:        $TAG"
	[ "$TAG" = "v$header" ] || { echo "The tag $TAG doesn't match the version $header."; fail=1; }
fi

[ "$fail" -eq 0 ] && echo "Versions match."
exit "$fail"
