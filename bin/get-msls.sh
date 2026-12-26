#!/bin/bash
# Downloads Multisite Language Switcher (MSLS) from its GitHub repository into a folder: PHP only, with its class
# autoloader (no dependency needed at run time). Used by bin/install-wp-tests.sh (PHPUnit) and by CI for PHPStan.
# Usage: bin/get-msls.sh <folder>
# Environment: MSLS_REF (tag or commit; default the release the plugin is tested with: 3.2.0).
set -euo pipefail
dir=$1
ref=${MSLS_REF:-3.2.0}
mkdir -p "$dir"
curl -fsSL --retry 4 --retry-delay 30 "https://github.com/lloc/Multisite-Language-Switcher/archive/$ref.tar.gz" | tar -xz --strip-components=1 -C "$dir"
composer dump-autoload --working-dir="$dir" --no-dev --no-plugins --no-scripts --quiet
