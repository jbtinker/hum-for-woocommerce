#!/usr/bin/env bash
# Puts WordPress, WordPress's test library and WooCommerce in place for PHPUnit.
#
#   bin/install-wp-tests.sh <db-name> <db-user> <db-pass> <db-host> <wp-version> <wc-version>
#
# wp-version: an exact version such as 7.0.9, or "latest".
# wc-version: an exact version such as 11.0.2 or 11.5.0-rc.1, or "latest".
#
# Uses git and curl only (no svn). The database is emptied: never point it at one you need.
set -euo pipefail

DB_NAME=${1:?db name}
DB_USER=${2:?db user}
DB_PASS=${3:?db password}
DB_HOST=${4:?db host}
WP_VERSION=${5:-latest}
WC_VERSION=${6:-latest}

TMP=${TMPDIR:-/tmp}
TMP=${TMP%/}
WP_CORE_DIR=${WP_CORE_DIR:-$TMP/wordpress}
WP_TESTS_DIR=${WP_TESTS_DIR:-$TMP/wordpress-tests-lib}

if [ "$WP_VERSION" = "latest" ]; then
	WP_VERSION=$(curl -fsSL --retry 5 --retry-all-errors https://api.wordpress.org/core/version-check/1.7/ | php -r '$d = json_decode(stream_get_contents(STDIN), true); echo $d["offers"][0]["version"];')
fi
if [ "$WC_VERSION" = "latest" ]; then
	WC_VERSION=$(curl -fsSL --retry 5 --retry-all-errors "https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&request%5Bslug%5D=woocommerce" | php -r '$d = json_decode(stream_get_contents(STDIN), true); echo $d["version"];')
fi

echo "WordPress $WP_VERSION, WooCommerce $WC_VERSION"

# WordPress itself.
rm -rf "$WP_CORE_DIR"
mkdir -p "$WP_CORE_DIR"
# Downloaded to a file first, so a retried download never feeds tar half a file.
curl -fsSL --retry 5 --retry-all-errors "https://wordpress.org/wordpress-${WP_VERSION}.tar.gz" -o "$TMP/wordpress.tar.gz"
# --force-local: on Windows (Git Bash), "E:/..." would otherwise be read as a remote host.
tar --force-local -xzf "$TMP/wordpress.tar.gz" --strip-components=1 -C "$WP_CORE_DIR"

# WordPress's test library, from the matching wordpress-develop tag.
rm -rf "$WP_TESTS_DIR"
for attempt in 1 2 3 4 5; do
	rm -rf "$TMP/wordpress-develop"
	if git clone --quiet --depth 1 --branch "$WP_VERSION" --filter=blob:none --sparse \
		https://github.com/WordPress/wordpress-develop.git "$TMP/wordpress-develop" &&
		git -C "$TMP/wordpress-develop" sparse-checkout set tests/phpunit/includes tests/phpunit/data; then
		break
	fi
	[ "$attempt" -eq 5 ] && { echo "Couldn't fetch WordPress's test library."; exit 1; }
	sleep $((attempt * 5))
done
mkdir -p "$WP_TESTS_DIR"
cp -r "$TMP/wordpress-develop/tests/phpunit/includes" "$WP_TESTS_DIR/includes"
cp -r "$TMP/wordpress-develop/tests/phpunit/data" "$WP_TESTS_DIR/data"
cp "$TMP/wordpress-develop/wp-tests-config-sample.php" "$WP_TESTS_DIR/wp-tests-config.php"

CONFIG="$WP_TESTS_DIR/wp-tests-config.php"
sed -i "s#dirname( __FILE__ ) . '/src/'#'$WP_CORE_DIR/'#" "$CONFIG"
sed -i "s#__DIR__ . '/src/'#'$WP_CORE_DIR/'#" "$CONFIG"
sed -i "s/youremptytestdbnamehere/$DB_NAME/" "$CONFIG"
sed -i "s/yourusernamehere/$DB_USER/" "$CONFIG"
sed -i "s/yourpasswordhere/$DB_PASS/" "$CONFIG"
sed -i "s|localhost|$DB_HOST|" "$CONFIG"

# WooCommerce.
rm -rf "$WP_CORE_DIR/wp-content/plugins/woocommerce"
curl -fsSL --retry 5 --retry-all-errors "https://downloads.wordpress.org/plugin/woocommerce.${WC_VERSION}.zip" -o "$TMP/woocommerce.zip"
unzip -q "$TMP/woocommerce.zip" -d "$WP_CORE_DIR/wp-content/plugins/"

# A fresh test database.
mysqladmin drop "$DB_NAME" --force --user="$DB_USER" --password="$DB_PASS" --host="$DB_HOST" --protocol=tcp >/dev/null 2>&1 || true
mysqladmin create "$DB_NAME" --user="$DB_USER" --password="$DB_PASS" --host="$DB_HOST" --protocol=tcp

echo "Ready: WP_CORE_DIR=$WP_CORE_DIR WP_TESTS_DIR=$WP_TESTS_DIR"
