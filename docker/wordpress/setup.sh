#!/bin/bash
set -euo pipefail

# Wait for WordPress files
until [ -f /var/www/html/wp-config.php ] || [ -f /var/www/html/wp-config-sample.php ]; do
  sleep 2
done

# This script is mounted for documentation; use bin/setup.sh from the host for full seeding.
