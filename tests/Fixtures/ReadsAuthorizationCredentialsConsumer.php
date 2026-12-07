<?php

namespace Tests\Fixtures;

use App\Console\Commands\Traits\ReadsAuthorizationCredentials;
use Illuminate\Console\Command;

/**
 * A minimal command hosting the ReadsAuthorizationCredentials trait, exposing its methods and collecting the errors it
 * prints instead of writing them to an output.
 */
class ReadsAuthorizationCredentialsConsumer extends Command
{
    use ReadsAuthorizationCredentials;

    /** @var list<string> */
    public array $errors = [];

    public function convert(string $credentials, string $credentialsSource): ?string
    {
        return $this->toAuthorization($credentials, $credentialsSource);
    }

    public function readFile(string $credentialsPath, string $missingFileHint): ?string
    {
        return $this->readAuthorizationFromFile($credentialsPath, $missingFileHint);
    }

    /**
     * @param string          $string
     * @param int|string|null $verbosity
     */
    public function error($string, $verbosity = null): void
    {
        $this->errors[] = $string;
    }
}
