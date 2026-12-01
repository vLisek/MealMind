#!/usr/bin/env bash
# Creates the application role and the development and test databases.
#
# The official postgres image runs this script only once, on the first start
# with an empty data directory. Changing it later has no effect on an
# already initialized volume.
#
# Required environment variables:
#   DB_DATABASE       development database name
#   DB_TEST_DATABASE  test database name
#   DB_USERNAME       application role (no superuser privileges)
#   DB_PASSWORD       password of the application role
#
# Values are read by psql with \getenv and quoted with :"name" (identifiers)
# and :'name' (literals), so they never pass through shell or SQL
# string concatenation and do not appear in the process list.
set -euo pipefail

: "${DB_DATABASE:?DB_DATABASE is required}"
: "${DB_TEST_DATABASE:?DB_TEST_DATABASE is required}"
: "${DB_USERNAME:?DB_USERNAME is required}"
: "${DB_PASSWORD:?DB_PASSWORD is required}"

if [ "${DB_DATABASE}" = "${DB_TEST_DATABASE}" ]; then
    echo "DB_DATABASE and DB_TEST_DATABASE must be different." >&2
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
\getenv test_db DB_TEST_DATABASE

CREATE ROLE :"app_user" WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS PASSWORD :'app_password';

CREATE DATABASE :"dev_db" OWNER :"app_user" ENCODING 'UTF8';
CREATE DATABASE :"test_db" OWNER :"app_user" ENCODING 'UTF8';
EOSQL
