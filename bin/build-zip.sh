#!/usr/bin/env bash
# Builds build/hum-for-woocommerce.zip from the committed code (git archive), so
# only what is committed and not marked export-ignore in .gitattributes goes in.
# It unpacks to hum-for-woocommerce/. Then checks what's inside.
#
#   bin/build-zip.sh [ref]     (default HEAD)
#
# Also builds build/hum-test-payment.zip, the separate test-shop plugin.
set -euo pipefail

cd "$(dirname "$0")/.."
REF=${1:-HEAD}
SLUG=hum-for-woocommerce
ZIP=build/$SLUG.zip

rm -rf build
mkdir -p build

git archive --format=zip --prefix="$SLUG/" -o "$ZIP" "$REF"
git archive --format=zip --prefix=hum-test-payment/ -o build/hum-test-payment.zip "$REF:tools/hum-test-payment"

# What's in the zip.
LIST=$(unzip -Z1 "$ZIP")

fail=0

# Allow-list: only the plugin itself may ship. A new top-level file or folder
# fails here until it is added on purpose (and to .gitattributes if it mustn't ship).
ALLOWED='^'"$SLUG"'/($|'"$SLUG"'\.php$|uninstall\.php$|readme\.txt$|LICENSE$|src/($|[a-z0-9-]+\.php$)|assets/|languages/)'
if stray=$(grep -vE "$ALLOWED" <<< "$LIST"); then
	echo "Not on the zip's allow-list:"
	echo "$stray"
	fail=1
fi

for required in "$SLUG/$SLUG.php" "$SLUG/readme.txt" "$SLUG/uninstall.php" "$SLUG/src/class-plugin.php"; do
	grep -qxF "$required" <<< "$LIST" || { echo "Missing: $required"; fail=1; }
done

# A second guard: never in the release zip, even inside an allowed folder:
# tests, CI, tools (the test payment plugin), docs, development files, or
# anything that looks like a secret.
FORBIDDEN='^'"$SLUG"'/(tests|tools|bin|vendor|node_modules|build|\.github|\.claude)/|^'"$SLUG"'/(CLAUDE\.md|README\.md|composer\.(json|lock)|phpcs\.xml\.dist|phpunit\.xml\.dist|\.git.*)$|\.env|\.pem$|\.key$|hum-test-payment'
if bad=$(grep -E "$FORBIDDEN" <<< "$LIST"); then
	echo "These must not be in the zip:"
	echo "$bad"
	fail=1
fi

if [ "$fail" -ne 0 ]; then
	echo "The zip check failed."
	exit 1
fi

# An unpacked copy, so the CI download is the zip itself (not a zip inside a zip)
# and Plugin Check can run on exactly what ships.
mkdir -p build/unpacked build/test-payment-unpacked
unzip -q "$ZIP" -d build/unpacked
unzip -q build/hum-test-payment.zip -d build/test-payment-unpacked

# Playground blueprints next to the zips, so Playground installs exactly the zip
# (mounting a folder fails on Windows drives).
cp tests/playground/*.json build/

echo "Built $ZIP ($(wc -l <<< "$LIST") entries) and build/hum-test-payment.zip"
