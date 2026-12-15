#!/usr/bin/env bash
# Compares the facts PHP (combatlog:dumpfacts, in this checkout's app container) and Rust (ingest
# facts) write for the same combat logs, and prints aggregates only: files, lines, diffs. Exits 1
# when any file differs. Both failing on a file counts as agreeing.
#
# Usage: rust/compare-facts.sh [--reference=<file>] <file|directory>...
#   Every path must lie inside this checkout, which the app container mounts. Without --reference
#   the reference data is exported from the database first. INGEST_BINARY overrides the binary
#   (default: the static build of rust/build-musl.sh).
set -euo pipefail

repo="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
binary="${INGEST_BINARY:-${repo}/rust/target/x86_64-unknown-linux-musl/release/ingest}"

reference=""
paths=()
for argument in "$@"; do
    case "${argument}" in
        --reference=*) reference="$(realpath "${argument#--reference=}")" ;;
        *) paths+=("$(realpath "${argument}")") ;;
    esac
done
if [ "${#paths[@]}" -eq 0 ]; then
    echo "Usage: $0 [--reference=<file>] <file|directory>..." >&2
    exit 2
fi

files=()
while IFS= read -r file; do
    files+=("${file}")
done < <(find "${paths[@]}" -type f -name '*.txt' | LC_ALL=C sort)

relative() {
    local path="$1"
    if [ "${path#"${repo}"/}" = "${path}" ]; then
        echo "${path} is outside ${repo}" >&2
        exit 2
    fi
    echo "${path#"${repo}"/}"
}

work="$(mktemp -d)"
trap 'rm -rf "${work}"' EXIT

if [ -z "${reference}" ]; then
    reference="${repo}/storage/app/facts-reference.json"
    (cd "${repo}" && docker compose exec -T app php artisan combatlog:exportfactsreference "$(relative "${reference}")")
fi

relative_files=()
for file in "${files[@]}"; do
    relative_files+=("$(relative "${file}")")
done

(cd "${repo}" && docker compose exec -T app php artisan combatlog:dumpfacts \
    --reference="$(relative "${reference}")" "${relative_files[@]}") > "${work}/php.jsonl" || true
"${binary}" facts --reference="${reference}" "${files[@]}" > "${work}/rust.jsonl" || true

lines="$(cat "${files[@]}" | wc -l)"
paste -d '\n' "${work}/php.jsonl" "${work}/rust.jsonl" | awk -v files="${#files[@]}" -v lines="${lines}" '
    NR % 2 == 1 { php = $0; next }
    {
        compared++
        if (php == $0) { same++ }
        else if (index(php, "{\"error\":") == 1 && index($0, "{\"error\":") == 1) { failed++ }
        else { diffs++ }
    }
    END {
        diffs += files - compared
        printf "files=%d lines=%d diffs=%d both_failed=%d\n", files, lines, diffs, failed
        exit diffs > 0
    }'
