#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
php "$ROOT/tests/file-rate-limiter-contract.php"
php "$ROOT/tests/dc16-performance-usage-contract.php"
php "$ROOT/app/tests/test-single-db-connection-contract.php"
php "$ROOT/tests/tenant-account-store-contract.php"
find "$ROOT/app" "$ROOT/legacy" -name '*.php' -print0 | xargs -0 -n1 php -l >/tmp/dcp-cloud-php-lint.txt
php -l "$ROOT/index.php" >>/tmp/dcp-cloud-php-lint.txt
node --check "$ROOT/assets/js/world-map.js"
node --check "$ROOT/assets/js/network-fx.js"
node --check "$ROOT/assets/js/webmcp-tools.js"
echo "PHP_LINT_FILES=$(wc -l </tmp/dcp-cloud-php-lint.txt)"
echo "DCP_CLOUD_CONTRACTS_PASS"
