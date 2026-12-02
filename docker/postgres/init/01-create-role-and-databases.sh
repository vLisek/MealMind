#!/usr/bin/env bash
# Creates the application role and the development and test databases.
#
# The official postgres image runs this script only once, on the first start
# with an empty data directory. Changing it later has no effect on an
# already initialized volume.
#
# Required environment variables:
#   DB_DATABASE       development database name
#   DB_USERNAME       application role (no superuser privileges)
#   DB_PASSWORD       password of the application role
#
# The test database name is fixed to mealmind_test, matching
# backend/tests/bootstrap.php.
#
# Values are read by psql with \getenv and quoted with :"name" (identifiers)
# and :'name' (literals), so they never pass through shell or SQL
# string concatenation and do not appear in the process list.
set -euo pipefail

: "${DB_DATABASE:?DB_DATABASE is required}"
: "${DB_USERNAME:?DB_USERNAME is required}"
: "${DB_PASSWORD:?DB_PASSWORD is required}"

TEST_DATABASE="mealmind_test"

if [ "${DB_DATABASE}" = "${TEST_DATABASE}" ]; then
    echo "DB_DATABASE must differ from the test database (${TEST_DATABASE})." >&2
    exit 1
fi

if [ "${DB_USERNAME}" = "${POSTGRES_USER:-postgres}" ]; then
    echo "DB_USERNAME must differ from the bootstrap superuser." >&2
    exit 1
fi

psql -v ON_ERROR_STOP=1 --username "${POSTGRES_USER:-postgres}" --dbname postgres <<'EOSQL'
\getenv app_user DB_USERNAME
\getenv app_password DB_PASSWORD
\getenv dev_db DB_DATABASE

CREATE ROLE :"app_user" WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS PASSWORD :'app_password';

CREATE DATABASE :"dev_db" OWNER :"app_user" ENCODING 'UTF8';
CREATE DATABASE mealmind_test OWNER :"app_user" ENCODING 'UTF8';
EOSQL
