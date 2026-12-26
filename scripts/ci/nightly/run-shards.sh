#!/usr/bin/env bash
# Runs the shards `shards.mjs split` wrote: the numbered ones at the same time, each on its own copy of the
# test schemas (TEST_TOKEN, as paratest does), then the serial one on the base schemas. Every shard runs to its
# end; the exit code is 1 when any of them failed.
#
# Usage: scripts/ci/nightly/run-shards.sh <shards>
set -uo pipefail

shards="$1"

run_shard() { # <name>
  TEST_IMPACT_MAP_OUTPUT="test-impact-map-$1.json" \
    php -d memory_limit=6G -d pcov.directory=. -d 'pcov.exclude=~(/vendor/|/storage/|/node_modules/|Test\.php$)~' \
    ./vendor/bin/phpunit \
    --configuration "phpunit.shard-$1.xml" \
    --do-not-cache-result \
    --coverage-clover="coverage-$1.xml" \
    --log-junit "phpunit-junit-$1.xml" \
    --extension 'Tests\Ci\TestImpactMapExtension' \
    > "phpunit-output-$1.txt" 2>&1
}

failed=""
report_shard() { # <name> <exit code>
  echo "::group::Shard $1 (exit code $2)"
  cat "phpunit-output-$1.txt"
  echo "::endgroup::"
  [ "$2" -eq 0 ] || failed="$failed $1"
}

pids=()
for ((shard = 1; shard <= shards; shard++)); do
  TEST_TOKEN="$shard" run_shard "$shard" &
  pids+=("$!")
done
for ((shard = 1; shard <= shards; shard++)); do
  code=0
  wait "${pids[shard - 1]}" || code=$?
  report_shard "$shard" "$code"
done

code=0
run_shard serial || code=$?
report_shard serial "$code"

if [ -n "$failed" ]; then
  echo "::error::Failed shards:$failed"
  exit 1
fi
