<?php

namespace App\Service\Patreon\Logging;

use App\Logging\EventStructuredLogging;
use Illuminate\Support\Arr;

class PatreonServiceLogging extends EventStructuredLogging implements PatreonServiceLoggingInterface
{
    /**
     * @param array<string, mixed> $tokens
     */
    public function linkToUserAccountTokens(array $tokens): void
    {
        $this->debug(__METHOD__, [
            'tokens' => Arr::except($tokens, ['access_token', 'refresh_token']),
        ]);
    }
}
