#!/usr/bin/env bash
# Read-only LWS migration reconciliation report. Never print DB credentials or row data.
set -euo pipefail

app_dir="${1:-/home/htdocs/backend}"
php_bin="${PHP_BIN:-/usr/base/opt/php8.4/bin/php}"
cd "$app_dir"
sql() {
    APP_ENV=prod APP_DEBUG=0 "$php_bin" bin/console doctrine:query:sql "$1" --env=prod --no-interaction
}

echo '===== Relevant column definitions ====='
sql "SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('checkout_email_delivery','payment_checkout','refreshment_order','refreshment_product') ORDER BY TABLE_NAME, ORDINAL_POSITION"
echo '===== Index definitions ====='
sql "SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME, SUB_PART FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('checkout_email_delivery','payment_checkout','refreshment_order','refreshment_product') ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX"
echo '===== Foreign keys ====='
sql "SELECT k.TABLE_NAME, k.CONSTRAINT_NAME, k.COLUMN_NAME, k.ORDINAL_POSITION, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME, r.DELETE_RULE, r.UPDATE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME IN ('checkout_email_delivery','payment_checkout','refreshment_order','refreshment_product') AND k.REFERENCED_TABLE_NAME IS NOT NULL ORDER BY k.TABLE_NAME, k.CONSTRAINT_NAME, k.ORDINAL_POSITION"
echo '===== Doctrine migration status ====='
APP_ENV=prod APP_DEBUG=0 "$php_bin" bin/console doctrine:migrations:status --env=prod --no-interaction
echo '===== Doctrine mapping and schema ====='
APP_ENV=prod APP_DEBUG=0 "$php_bin" bin/console doctrine:schema:validate --env=prod --no-interaction
