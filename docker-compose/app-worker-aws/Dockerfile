ARG STAGE=staging

# Builds rust/ingest from the same commit the image checks out, static (musl), with the toolchain
# rust/rust-toolchain.toml pins. Only the binary and its commit reach the final image. GIT_SHA (an exact
# commit, for the CI check of this stage alone) wins over GIT_REF (a branch or tag).
FROM rust:1.100.1-bookworm AS ingest-builder
ARG STAGE
ARG GIT_REF
ARG GIT_SHA
WORKDIR /src
RUN if [ -n "${GIT_SHA}" ]; then \
      git init -q . && \
      git fetch -q --depth 1 https://github.com/RaiderIO/keystone.guru.git "${GIT_SHA}" && \
      git checkout -q FETCH_HEAD; \
    else \
      BRANCH=$([ "${STAGE}" = "production" ] && echo "master" || echo "development") && \
      git clone --depth 1 --branch "${GIT_REF:-$BRANCH}" https://github.com/RaiderIO/keystone.guru.git .; \
    fi && \
    git rev-parse HEAD > /src/.git-sha
WORKDIR /src/rust
RUN rustup target add x86_64-unknown-linux-musl && \
    cargo build --release --locked --target x86_64-unknown-linux-musl

FROM keystone.guru-worker

ENV DEBIAN_FRONTEND=noninteractive

# Set working directory
WORKDIR /var/www/html

RUN apt-get update && apt-get install -y awscli

ARG STAGE
# GIT_REF optionally pins the checkout to a specific tag/commit (e.g. a release tag),
# falling back to the branch matching STAGE when not provided. It is also written to the
# `version` file so the worker shares the web images' cache namespace and compiled/<tag>
# asset keying (ViewService and ksgCompiledAsset both read this file).
ARG GIT_REF
COPY --from=ingest-builder /src/.git-sha /tmp/ingest.git-sha
# Checkout the correct version of the repo; a moving branch must not have moved since the ingest binary was built
RUN git config --global --add safe.directory /var/www/html && \
    BRANCH=$([ "${STAGE}" = "production" ] && echo "master" || echo "development") && \
    REF="${GIT_REF:-$BRANCH}" && \
    echo "Using ref: $REF" && \
    git clone --depth 1 --branch "$REF" https://github.com/RaiderIO/keystone.guru.git . && \
    if [ "$(git rev-parse HEAD)" != "$(cat /tmp/ingest.git-sha)" ]; then \
      echo "The ingest binary was built from $(cat /tmp/ingest.git-sha), the image checks out $(git rev-parse HEAD)" >&2; \
      exit 1; \
    fi && \
    printf '%s' "${GIT_REF:-$(git rev-list HEAD -1)}" > version && \
    cat version; \
    rm -rf .git

# The path keystoneguru.combat_log_facts_subprocess.binary_path defaults to
COPY --from=ingest-builder /src/rust/target/x86_64-unknown-linux-musl/release/ingest ./rust/target/x86_64-unknown-linux-musl/release/ingest

# Install composer packages (token is already configured in main image)
RUN composer install --no-dev --optimize-autoloader && \
      php artisan vendor:publish --tag=laravel-assets --ansi --force

# Install NPM packages. The worker base image bakes Chrome into PUPPETEER_CACHE_DIR
# (/opt/puppeteer-cache) via a global puppeteer install pinned to package.json's version; as long
# as the repo's puppeteer resolves the same Chrome build, its postinstall detects the cached binary
# and skips the download. When the versions drift it downloads that version's Chrome as well — still
# correct, just image bloat.
RUN npm install

# Generate Swagger related files
RUN php artisan l5-swagger:generate --all && \
      php artisan vendor:publish --provider="L5Swagger\L5SwaggerServiceProvider"

# Ensure that storage and bootstrap/cache are writable for the web server
RUN chmod o+w ./storage/ -R && \
      chown -R www-data:www-data storage bootstrap/cache
