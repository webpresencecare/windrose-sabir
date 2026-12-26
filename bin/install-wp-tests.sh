#!/bin/bash
# Installs WordPress, the WordPress test library and Multisite Language Switcher (MSLS), for PHPUnit on GitHub
# (.github/workflows/ci.yml) or locally.
# Usage: bin/install-wp-tests.sh <folder>
# Environment: DB_NAME, DB_USER, DB_PASSWORD, DB_HOST; WP_BUILD: "release" (default: the newest WordPress release, with
# the test library of its branch, for example 7.2) or "nightly" (the nightly build, with the test library of trunk: the
# next WordPress version); WP_DEVELOP_REF: another wordpress-develop branch or tag for the test library; MSLS_REF (MSLS
# tag or commit on GitHub, default the release the plugin is tested with: 3.2.0).
set -euo pipefail
dir=$1
bin=$(cd "$(dirname "$0")" && pwd)
build=${WP_BUILD:-release}
msls_ref=${MSLS_REF:-3.2.0}
mkdir -p "$dir"
cd "$dir"
# A second run in the same folder starts clean. Never in a folder that holds anything else: an empty folder, or one
# this script made (it holds wp-tests-config.php).
if [ -n "$(ls -A .)" ] && [ ! -f wp-tests-config.php ]; then
	echo "$dir is not empty and was not made by this script: choose another folder." >&2
	exit 1
fi
rm -rf develop wordpress msls

if [ "$build" = nightly ]; then
	curl -fsSL -o wordpress.zip https://wordpress.org/nightly-builds/wordpress-latest.zip
else
	curl -fsSL -o wordpress.zip https://wordpress.org/latest.zip
fi
unzip -q -o wordpress.zip
version=$(sed -n "s/^\$wp_version = '\([^']*\)';.*/\1/p" wordpress/wp-includes/version.php)
if [ "$build" = nightly ]; then
	ref=${WP_DEVELOP_REF:-trunk}
else
	ref=${WP_DEVELOP_REF:-$(echo "$version" | grep -oE '^[0-9]+\.[0-9]+')}
fi

git clone --quiet --depth 1 --filter=blob:none --sparse --branch "$ref" https://github.com/WordPress/wordpress-develop.git develop
git -C develop sparse-checkout set tests/phpunit/includes tests/phpunit/data src/wp-content/themes/twentytwentyone
# A classic theme for the tests (WordPress ships block themes only).
cp -r develop/src/wp-content/themes/twentytwentyone wordpress/wp-content/themes/

# MSLS from its GitHub repository: PHP only (its class autoloader, no dependency needed at run time).
MSLS_REF=$msls_ref bash "$bin/get-msls.sh" msls

sed -e "s#^define( 'ABSPATH'.*#define( 'ABSPATH', '$dir/wordpress/' );#" \
	-e "s/youremptytestdbnamehere/${DB_NAME}/" \
	-e "s/yourusernamehere/${DB_USER}/" \
	-e "s/yourpasswordhere/${DB_PASSWORD}/" \
	-e "s|localhost|${DB_HOST}|" \
	develop/wp-tests-config-sample.php > wp-tests-config.php

echo "MSLS $(sed -n "s/^.*Version: *//p" msls/MultisiteLanguageSwitcher.php | head -1) ($msls_ref)"
echo "WordPress $version, test library wordpress-develop $ref $(git -C develop rev-parse --short HEAD)"
