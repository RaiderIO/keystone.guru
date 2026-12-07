<?php

namespace App\Console\Commands\Traits;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * @mixin Command
 */
trait ReadsAuthorizationCredentials
{
    /**
     * Reads a credentials file into an `Authorization` header value. A path starting with `~/` is resolved against
     * the user's home directory.
     *
     * @param  string      $missingFileHint How to fix a missing or unreadable file, appended to the error.
     * @return string|null The `Authorization` header value, or null (after printing why) when there is none.
     */
    private function readAuthorizationFromFile(string $credentialsPath, string $missingFileHint): ?string
    {
        if (str_starts_with($credentialsPath, '~/')) {
            $credentialsPath = sprintf('%s%s', getenv('HOME') ?: '', substr($credentialsPath, 1));
        }

        if (!is_file($credentialsPath) || !is_readable($credentialsPath)) {
            $this->error(sprintf('Credentials file %s does not exist or is not readable; %s', $credentialsPath, $missingFileHint));

            return null;
        }

        return $this->toAuthorization(File::get($credentialsPath), sprintf('Credentials file %s', $credentialsPath));
    }

    /**
     * Accepts an `Authorization` header value (`Basic ...`/`Bearer ...`) as it is, and turns a single `user:password`
     * line into a Basic header value.
     *
     * @param  string      $credentialsSource Where the credentials came from, named in the error.
     * @return string|null The `Authorization` header value, or null (after printing why) when there is none.
     */
    private function toAuthorization(string $credentials, string $credentialsSource): ?string
    {
        $credentials = trim($credentials);
        if (preg_match('/^(Basic|Bearer)\s+\S+$/i', $credentials) === 1) {
            return $credentials;
        }

        if (str_contains($credentials, ':') && preg_match('/[\r\n]/', $credentials) !== 1) {
            return sprintf('Basic %s', base64_encode($credentials));
        }

        $this->error(sprintf(
            '%s must hold an Authorization header value ("Bearer <token>") or one "user:password" line',
            ucfirst($credentialsSource),
        ));

        return null;
    }
}
