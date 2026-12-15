#!/usr/bin/env bash
# Builds the static ingest binary the app container runs, at the path
# keystoneguru.combat_log_worth_observations.facts_subprocess.binary_path defaults to:
# rust/target/x86_64-unknown-linux-musl/release/ingest. Needs Docker, not a local cargo.
set -euo pipefail

rust_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

docker run --rm \
    -u "$(id -u):$(id -g)" \
    -e CARGO_HOME=/w/target/.cargo \
    -v "${rust_dir}:/w" \
    -w /w \
    rust:1.100.1 \
    sh -c 'rustup target add x86_64-unknown-linux-musl >/dev/null 2>&1 || true; cargo build --release --locked --target x86_64-unknown-linux-musl'
