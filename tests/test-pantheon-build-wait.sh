#!/usr/bin/env bash
set -euo pipefail

root=$(cd "$(dirname "$0")/.." && pwd)
tmp=$(mktemp -d)
trap 'rm -f "$tmp/terminus" "$tmp/args"; rmdir "$tmp"' EXIT

cat > "$tmp/terminus" <<'EOF'
#!/usr/bin/env bash
printf '%s\n' "$@" > "$MOCK_ARGS"
case "$MOCK_RESULT" in
  success|unquoted)
    if [[ "$MOCK_RESULT" == success ]]; then
      echo '2026-12-03 21:30:48 UTC[+0000] [notice] Found workflow 123 with description "Sync code on "pr-437"" for commit abcdef0123456789'
    else
      echo 'Found workflow 123 with description "Sync code on pr-437" for commit abcdef0123456789'
    fi
    echo '2026-12-03 21:41:53 UTC[+0000] [notice] Workflow 123 completed successfully for commit abcdef0123456789'
    ;;
  unrelated)
    echo 'Found workflow 123 with description "Clone database" for commit abcdef0123456789'
    echo 'Workflow 123 completed successfully for commit abcdef0123456789'
    ;;
  other_env)
    echo 'Found workflow 123 with description "Sync code on "pr-438"" for commit abcdef0123456789'
    echo 'Workflow 123 completed successfully for commit abcdef0123456789'
    ;;
  incomplete)
    echo 'Found workflow 123 with description "Sync code on "pr-437"" for commit abcdef0123456789'
    ;;
  other_commit)
    echo 'Found workflow 123 with description "Sync code on "pr-437"" for commit 9999999999999999'
    echo 'Workflow 123 completed successfully for commit 9999999999999999'
    ;;
  timeout)
    echo 'Workflow not found'
    ;;
  error)
    exit 1
    ;;
esac
EOF
chmod +x "$tmp/terminus"
export PATH="$tmp:$PATH" MOCK_ARGS="$tmp/args" RUNNER_TEMP="$tmp"

export MOCK_RESULT=success
bash "$root/scripts/wait-for-pantheon-build.sh" site.pr-437 abcdef0123456789 12345 changed > /dev/null
grep -Fxq -- '--start=12345' "$MOCK_ARGS"
export MOCK_RESULT=unquoted
bash "$root/scripts/wait-for-pantheon-build.sh" site.pr-437 abcdef0123456789 12345 unchanged > /dev/null
grep -Fxq -- '--start=1' "$MOCK_ARGS"

for MOCK_RESULT in unrelated other_env other_commit incomplete timeout error; do
  export MOCK_RESULT
  if bash "$root/scripts/wait-for-pantheon-build.sh" site.pr-437 abcdef0123456789 12345 changed > /dev/null; then
    echo "Expected failure for $MOCK_RESULT" >&2
    exit 1
  fi
done

echo "Pantheon build wait tests passed."
