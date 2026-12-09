#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
mkdir -p database/schema
rm -f database/testing-schema.sqlite
touch database/testing-schema.sqlite

export DB_CONNECTION=sqlite
export DB_DATABASE="$(pwd)/database/testing-schema.sqlite"
export APP_ENV=testing

php artisan migrate:fresh --force
php artisan schema:dump --database=sqlite
