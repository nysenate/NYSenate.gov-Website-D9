#!/usr/bin/env bash
set -euo pipefail

root=$(cd "$(dirname "$0")/.." && pwd)
tmp=$(mktemp -d)
trap 'rm -f "$tmp/hook.php" "$tmp/inc/copyGinCss.php" "$tmp/drush" "$tmp/output" "$tmp/status"; rmdir "$tmp/inc" "$tmp"' EXIT
mkdir "$tmp/inc"
cp "$root/web/private/hooks/quicksilverDefault.php" "$tmp/hook.php"
printf '%s\n' '<?php' > "$tmp/inc/copyGinCss.php"
printf '%s\n' '#!/usr/bin/env bash' 'exit "$DRUSH_STATUS"' > "$tmp/drush"
chmod +x "$tmp/drush"
export PATH="$tmp:$PATH"
cd "$tmp"

export DRUSH_STATUS=0
php hook.php > "$tmp/output"
grep -Fq 'All drush commands have been executed!' "$tmp/output"

export DRUSH_STATUS=7
status=0
php -r 'register_shutdown_function(static function () {fwrite(STDERR, (string) http_response_code());}); require "hook.php";' \
  > "$tmp/output" 2> "$tmp/status" || status=$?
if [[ "$status" != 7 ]] || ! grep -Fxq '500' "$tmp/status" ||
   grep -Fq 'All drush commands have been executed!' "$tmp/output"; then
  echo "Quicksilver did not propagate the Drush failure." >&2
  exit 1
fi

echo "Quicksilver deploy tests passed."
