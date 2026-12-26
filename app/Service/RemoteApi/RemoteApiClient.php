<?php

namespace App\Service\RemoteApi;

use App\Service\RemoteApi\Exceptions\RemoteApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;
use Throwable;

/**
 * Reads from the API of another keystone.guru deployment, production by default. Not container-bound: an instance
 * belongs to one deployment and one set of credentials, which only the calling command knows.
 */
class RemoteApiClient
{
    /** The Patreon campaign endpoints walk every page of the Patreon API before they answer. */
    private const int TIMEOUT_SECONDS = 180;

    /**
     * Rate-limited requests only: a connection failure or a 5xx is retried once, since every try of a failing Patreon
     * campaign endpoint walks the Patreon API again.
     */
    private const int MAX_ATTEMPTS = 4;

    private const int RETRY_DELAY_MILLISECONDS = 500;

    /** Longest `Retry-After` honoured; the API's rate limit window is one minute. */
    private const int MAX_RETRY_AFTER_SECONDS = 60;

    private readonly string $baseUrl;

    /**
     * @param string $authorization The `Authorization` header value.
     */
    public function __construct(
        string                  $baseUrl,
        #[SensitiveParameter]
        private readonly string $authorization,
    ) {
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    public function url(string $path): string
    {
        return sprintf('%s/%s', $this->baseUrl, ltrim($path, '/'));
    }

    /**
     * @param  array<string, mixed>                                     $query
     * @return array{data: array<array-key, mixed>, ...<string, mixed>} The decoded JSON body.
     *
     * @throws RemoteApiException When the host is unreachable, answers an error, or answers no JSON with a `data` array.
     */
    public function get(string $path, array $query = []): array
    {
        $response = $this->send($path, $query);
        $body     = $response->json();
        if (!is_array($body) || !is_array($body['data'] ?? null)) {
            throw RemoteApiException::fromResponseWithoutData($this->url($path), $response);
        }

        return $body;
    }

    /**
     * @return string The response body as it was sent.
     *
     * @throws RemoteApiException When the host is unreachable or answers an error.
     */
    public function getRaw(string $path): string
    {
        return $this->send($path)->body();
    }

    /**
     * @param array<string, mixed> $query
     *
     * @throws RemoteApiException
     */
    private function send(string $path, array $query = []): Response
    {
        $url       = $this->url($path);
        $hasFailed = false;

        try {
            $response = Http::withHeaders(['Authorization' => $this->authorization])
                ->acceptJson()
                ->timeout(self::TIMEOUT_SECONDS)
                ->retry(
                    self::MAX_ATTEMPTS,
                    static fn(int $attempt, Throwable $exception): int => self::retryDelayInMilliseconds($exception),
                    // Laravel passes null for an answer that is neither successful nor an error, such as a 304.
                    static function (?Throwable $exception) use (&$hasFailed): bool {
                        if ($exception === null) {
                            return false;
                        }

                        if (self::isRateLimited($exception)) {
                            return true;
                        }

                        $isRetried = !$hasFailed && self::isTransient($exception);
                        $hasFailed = true;

                        return $isRetried;
                    },
                    throw: false,
                )
                ->get($url, $query);
        } catch (ConnectionException $exception) {
            throw RemoteApiException::fromConnectionException($url, $exception);
        }

        if (!$response->successful()) {
            throw RemoteApiException::fromResponse($url, $response);
        }

        return $response;
    }

    /**
     * Only what a retry can fix: a connection failure or a 5xx, never a 4xx.
     */
    private static function isTransient(Throwable $exception): bool
    {
        return $exception instanceof ConnectionException ||
            ($exception instanceof RequestException && $exception->response->serverError());
    }

    private static function isRateLimited(Throwable $exception): bool
    {
        return $exception instanceof RequestException && $exception->response->status() === 429;
    }

    /**
     * A rate-limited request is retried once its `Retry-After` has passed, anything else after a short pause.
     */
    private static function retryDelayInMilliseconds(Throwable $exception): int
    {
        if (!$exception instanceof RequestException || !self::isRateLimited($exception)) {
            return self::RETRY_DELAY_MILLISECONDS;
        }

        $retryAfterSeconds = (int)$exception->response->header('Retry-After');

        return max(1, min(self::MAX_RETRY_AFTER_SECONDS, $retryAfterSeconds)) * 1000;
    }
}
