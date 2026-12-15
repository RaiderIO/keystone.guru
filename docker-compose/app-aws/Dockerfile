ARG STAGE=staging

# Builds rust/ingest from the same ref the image checks out, static (musl), with the toolchain
# rust/rust-toolchain.toml pins. Only the binary reaches the final image.
FROM rust:1.100.1-bookworm AS ingest-builder
ARG STAGE
ARG GIT_REF
WORKDIR /src
RUN BRANCH=$([ "${STAGE}" = "production" ] && echo "master" || echo "development") && \
    git clone --depth 1 --branch "${GIT_REF:-$BRANCH}" https://github.com/RaiderIO/keystone.guru.git .
WORKDIR /src/rust
RUN rustup target add x86_64-unknown-linux-musl && \
    cargo build --release --locked --target x86_64-unknown-linux-musl

FROM keystone.guru-app

ENV DEBIAN_FRONTEND=noninteractive

# Set working directory
WORKDIR /var/www/html

RUN apt-get update && apt-get install -y awscli

ARG STAGE
# GIT_REF optionally pins the checkout to a specific tag/commit (e.g. a release tag),
# falling back to the branch matching STAGE when not provided.
ARG GIT_REF
# Checkout the correct version of the repo
RUN git config --global --add safe.directory /var/www/html && \
    BRANCH=$([ "${STAGE}" = "production" ] && echo "master" || echo "development") && \
    REF="${GIT_REF:-$BRANCH}" && \
    echo "Using ref: $REF" && \
    git clone --depth 1 --branch "$REF" https://github.com/RaiderIO/keystone.guru.git . && \
    printf '%s' "${GIT_REF:-$(git rev-list HEAD -1)}" > version && \
    cat version; \
    rm -rf .git

# The path keystoneguru.combat_log_facts_subprocess.binary_path defaults to
COPY --from=ingest-builder /src/rust/target/x86_64-unknown-linux-musl/release/ingest ./rust/target/x86_64-unknown-linux-musl/release/ingest

# Install composer packages (token is already configured in main image)
RUN composer install --no-dev --optimize-autoloader && \
      php artisan vendor:publish --tag=laravel-assets --ansi --force

# Install NPM packages. Chrome is not needed in the web image; skip its download.
ENV PUPPETEER_SKIP_DOWNLOAD=true
RUN npm install

# Generate Swagger related files
RUN php artisan l5-swagger:generate --all && \
      php artisan vendor:publish --provider="L5Swagger\L5SwaggerServiceProvider"

# Ensure that storage and bootstrap/cache are writable for the web server
RUN chmod o+w ./storage/ -R && \
      chown -R www-data:www-data storage bootstrap/cache

COPY /usr/local/etc/php-fpm.d/zz-overrides.conf /usr/local/etc/php-fpm.d/zz-overrides.conf

