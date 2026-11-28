#!/bin/sh
# Runs once, on the first start of an empty data volume (mysql image contract).
# Creates the database used by the PHPUnit suite and gives the application user
# rights on it, so `composer test` works inside the api container:
#
#   docker compose exec api composer test
#
# Windows clones lose the executable bit; the mysql image then sources the file
# instead of executing it, so this script avoids anything but plain POSIX sh.
set -e

TEST_DB="${MYSQL_DATABASE}_test"

mysql -uroot -p"${MYSQL_ROOT_PASSWORD}" <<SQL
CREATE DATABASE IF NOT EXISTS \`${TEST_DB}\`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
GRANT ALL PRIVILEGES ON \`${TEST_DB}\`.* TO '${MYSQL_USER}'@'%';
FLUSH PRIVILEGES;
SQL

echo "Created test database ${TEST_DB} for ${MYSQL_USER}"
