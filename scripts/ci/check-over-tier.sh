#!/usr/bin/env bash
# Fails when a test that declares the full tier passes on the light runtime (Tests\Tier\OverTierCheckExtension): it then
# needs no database and no booted application, and should not pay for them. Needs no database or Redis itself.
#
# Usage: scripts/ci/check-over-tier.sh <test file>...
#        scripts/ci/check-over-tier.sh --changed-since <commit>
set -uo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../.."

if [ "${1:-}" = "--changed-since" ]; then
  if ! changed=$(git -c core.quotePath=false diff --name-only --no-renames --diff-filter=d "${2:-}" -- 'tests/Feature/*Test.php' 'tests/Unit/*Test.php'); then
    echo "::error::The over-tier check cannot tell which tests changed since '${2:-}', see git's message."
    exit 2
  fi
  files=()
  [ -z "$changed" ] || mapfile -t files <<< "$changed"
else
  files=("$@")
fi
if [ "${#files[@]}" -eq 0 ]; then
  echo "No changed test files."
  exit 0
fi

report=$(mktemp)
log=$(mktemp)
# Every full test of the repository together takes under a minute here
seconds=${OVER_TIER_TIMEOUT:-300}
trap 'rm -f "$report" "$log"' EXIT

# Its exit code says nothing: a test that rightly declares the full tier fails here. The light runtime refuses only
# connections made through Laravel, so the servers get a name that never resolves: a raw one has to fail as well.
OVER_TIER_REPORT="$report" DB_URL='' DB_HOST=over-tier-check.invalid DB_COMBATLOG_HOST=over-tier-check.invalid \
  timeout --kill-after=10 "$seconds" php vendor/bin/phpunit --extension 'Tests\Tier\OverTierCheckExtension' \
  --group=full --exclude-group=Nightly --exclude-group=over-tier-check-skips --do-not-fail-on-empty-test-suite --no-progress "${files[@]}" > "$log" 2>&1

if [ ! -s "$report" ]; then
  tail -n 30 "$log"
  echo "::error::The over-tier check did not finish: PHPUnit stopped early, see its output above, or ran for ${seconds} s."
  echo "A test that ends or hangs PHP on the light runtime is left out once it states why it declares the full tier:"
  echo "#[NeedsFullApplication('<reason>')] (Tests\Attributes\NeedsFullApplication)."
  exit 2
fi

echo "$(head -n 1 "$report") tests that declare the full tier ran on the light runtime."
over_tier=$(tail -n +2 "$report")
if [ -z "$over_tier" ]; then
  exit 0
fi

echo "::error::$(wc -l <<< "$over_tier") test(s) need no database and no booted application - remove the full declaration."
cat <<MESSAGE

$over_tier

These declare #[Group(Tier::FULL)] and pass without the full application. Remove the declaration; when it is on the
class and other tests of the class need it, move it to those. If a test passes only because something is absent on the
light runtime (a listener, an exception handler), keep the declaration and say so next to it:
#[NeedsFullApplication('<what is absent>')] (Tests\\Attributes\\NeedsFullApplication).

Then, from the checkout:
  docker compose exec -T app composer run fix
  docker compose exec -T app php artisan test --compact <test file>
  docker compose exec -T app scripts/ci/check-over-tier.sh <test file>
MESSAGE
exit 1
