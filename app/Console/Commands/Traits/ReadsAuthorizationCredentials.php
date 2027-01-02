<?php

namespace App\Console\Commands\Traits;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Console\Input\StreamableInputInterface;

/**
 * @mixin Command
 */
trait ReadsAuthorizationCredentials
{
    /**
     * Reads the one "user:password" line of a command with a `--credentials-file` option: from that file, or from
     * stdin when the option is omitted.
     *
     * @param  string|null $credentialsFile  The option's value.
     * @param  string      $exampleArguments The arguments of the example call printed when nothing is piped on stdin.
     * @return string|null The `Authorization` header value, or null (after printing why) when there is none.
     */
    private function readBasicAuthorization(?string $credentialsFile, string $exampleArguments): ?string
    {
        if ($credentialsFile !== null) {
            if (!is_file($credentialsFile) || !is_readable($credentialsFile)) {
                $this->error(sprintf('Credentials file %s does not exist or is not readable', $credentialsFile));

                return null;
            }

            $credentials = File::get($credentialsFile);
        } else {
            $credentials = $this->readPipedCredentials(sprintf(
                'No --credentials-file given and nothing piped on stdin. Pipe a "user:password" line, e.g.: ' .
                'docker compose exec -T app php artisan %s %s < ~/.config/keystone-guru/combatlog-production-basic-auth',
                $this->getName(),
                $exampleArguments,
            ));
            if ($credentials === null) {
                return null;
            }
        }

        $credentials = trim($credentials);
        if (!str_contains($credentials, ':')) {
            $this->error('Credentials must be a single "user:password" line');

            return null;
        }

        return sprintf('Basic %s', base64_encode($credentials));
    }

    /**
     * @return string|null What was piped on stdin, or null (after printing the error) when stdin is a terminal.
     */
    private function readPipedCredentials(string $nothingPipedError): ?string
    {
        $stdin = ($this->input instanceof StreamableInputInterface ? $this->input->getStream() : null) ?? STDIN;
        if (function_exists('posix_isatty') && posix_isatty($stdin)) {
            $this->error($nothingPipedError);

            return null;
        }

        return (string)stream_get_contents($stdin);
    }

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
