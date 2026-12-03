#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
php "$ROOT/tests/file-rate-limiter-contract.php"
php "$ROOT/tests/local-device-identity-contract.php"
php "$ROOT/tests/smtp-settings-store-contract.php"
php "$ROOT/tests/mail-contact-contract.php"
php "$ROOT/tests/oauth-service-contract.php"
php "$ROOT/tests/mcp-oauth-contract.php"
php "$ROOT/tests/dc16-performance-usage-contract.php"
php "$ROOT/app/tests/test-single-db-connection-contract.php"
php "$ROOT/tests/tenant-account-store-contract.php"
php "$ROOT/tests/trial-tenant-store-contract.php"
find "$ROOT/app" "$ROOT/legacy" "$ROOT/tests" -name '*.php' -print0 | xargs -0 -n1 php -l >/tmp/dcp-cloud-php-lint.txt
php -l "$ROOT/index.php" >>/tmp/dcp-cloud-php-lint.txt
node --check "$ROOT/assets/js/world-map.js"
node --check "$ROOT/assets/js/network-fx.js"
node --check "$ROOT/assets/js/quickbar.js"
node --check "$ROOT/assets/js/webmcp-tools.js"
echo "PHP_LINT_FILES=$(wc -l </tmp/dcp-cloud-php-lint.txt)"
php "$ROOT/tests/mobile-public-ux-contract.php"
php "$ROOT/tests/design-system-integration-contract.php"
echo "DCP_CLOUD_CONTRACTS_PASS"
