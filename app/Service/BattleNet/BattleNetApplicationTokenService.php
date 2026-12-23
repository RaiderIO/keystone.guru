<?php

namespace App\Service\BattleNet;

use App\Service\BattleNet\Logging\BattleNetApplicationTokenServiceLoggingInterface;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Throwable;

class BattleNetApplicationTokenService implements BattleNetApplicationTokenServiceInterface
{
    public const string CACHE_KEY = 'battlenet:application_token';

    private const string TOKEN_URL = 'https://oauth.battle.net/token';

    private const int TIMEOUT_SECONDS = 4;

    /** The token is replaced this long before it expires, so it does not expire halfway through a batch. */
    private const int EXPIRY_MARGIN_SECONDS = 300;

    public function __construct(
        private readonly BattleNetApplicationTokenServiceLoggingInterface $log,
    ) {
    }

    public function getToken(): ?string
    {
        return $this->getCachedToken() ?? $this->requestToken();
    }

    public function forgetToken(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private function getCachedToken(): ?string
    {
        $encryptedToken = Cache::get(self::CACHE_KEY);

        try {
            return is_string($encryptedToken) ? Crypt::decryptString($encryptedToken) : null;
        } catch (DecryptException) {
            return null;
        }
    }

    private function requestToken(): ?string
    {
        $clientId     = config('services.battlenet.client_id');
        $clientSecret = config('services.battlenet.client_secret');
        if (empty($clientId) || empty($clientSecret)) {
            $this->log->requestTokenNoCredentials();

            return null;
        }

        try {
            $response = Http::withBasicAuth($clientId, $clientSecret)
                ->asForm()
                ->acceptJson()
                ->withoutRedirecting()
                ->timeout(self::TIMEOUT_SECONDS)
                ->post(self::TOKEN_URL, ['grant_type' => 'client_credentials']);
        } catch (Throwable $throwable) {
            // Only the class: the trace can hold the secret
            $this->log->requestTokenFailed(exceptionClass: $throwable::class);

            return null;
        }

        $token     = $response->successful() ? $response->json('access_token') : null;
        $expiresIn = $response->successful() ? $response->json('expires_in') : null;
        if (!is_string($token) || $token === '') {
            $this->log->requestTokenRefused(status: $response->status());

            return null;
        }

        $cacheSeconds = is_int($expiresIn) ? $expiresIn - self::EXPIRY_MARGIN_SECONDS : 0;
        if ($cacheSeconds > 0) {
            Cache::put(self::CACHE_KEY, Crypt::encryptString($token), $cacheSeconds);
        }
        $this->log->requestTokenReceived(cacheSeconds: $cacheSeconds);

        return $token;
    }
}
