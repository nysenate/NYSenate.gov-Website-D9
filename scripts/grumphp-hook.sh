#!/bin/sh
set -eu

if [ -n "${PANTHEON_ENVIRONMENT:-}" ]; then
  echo "Skipping GrumPHP for Pantheon's generated artifact commit."
  exit 0
fi

exec "$@"
