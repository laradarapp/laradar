#!/bin/sh
set -e

# Here and never while the image is built, because it freezes the settings of the environment it runs in.
php artisan config:cache

# Without exec the shell would keep the signals that stop a container from the process.
exec "$@"
