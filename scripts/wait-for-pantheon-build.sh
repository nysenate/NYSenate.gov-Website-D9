#!/usr/bin/env bash
set -euo pipefail

if [[ $# -ne 4 ]]; then
  echo "Usage: $0 <site.environment> <commit> <start-epoch> <changed|unchanged>" >&2
  exit 2
fi

site_env=$1
commit=$2
start=$3
mode=$4
environment=${site_env##*.}

if [[ "$mode" == unchanged ]]; then
  echo "::notice::The remote revision was unchanged; checking its most recent matching code-sync workflow."
  start=1
elif [[ "$mode" != changed ]]; then
  echo "::error::Unknown deployment mode: $mode"
  exit 2
fi

wait_log=$(mktemp "${RUNNER_TEMP:-/tmp}/pantheon-workflow.XXXXXX")
trap 'rm -f -- "$wait_log"' EXIT

terminus workflow:wait "$site_env" --commit="$commit" --start="$start" --max=1200 2>&1 | tee "$wait_log"

# Terminus may exit successfully when no workflow was found or it timed out.
if ! { grep -Fq "with description \"Sync code on \"$environment\"\" for commit $commit" "$wait_log" ||
       grep -Fq "with description \"Sync code on $environment\" for commit $commit" "$wait_log"; } ||
   ! grep -Fq "completed successfully for commit $commit" "$wait_log"; then
  echo "::error::Pantheon did not confirm a successful code-sync workflow for this revision. Inspect its workflow logs."
  exit 1
fi
