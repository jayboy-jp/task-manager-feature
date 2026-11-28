#!/bin/sh
# First-run flow of the api container (docs/architecture.md, section 3.2):
# wait for the database, migrate, optionally seed, flag readiness, start FPM.
set -eu

cd /var/www/html

# `docker restart` keeps the container filesystem: drop the previous run's flag.
rm -f /tmp/tm-ready

php bin/console db:wait --timeout=60
php bin/console migrate

if [ "${SEED_DEMO_DATA:-false}" = "true" ]; then
    php bin/console seed
fi

# The Compose healthcheck passes only once this file exists.
touch /tmp/tm-ready

exec "$@"
