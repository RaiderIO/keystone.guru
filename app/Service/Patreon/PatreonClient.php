<?php

namespace App\Service\Patreon;

use App\Service\Patreon\Logging\PatreonApiServiceLoggingInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\RequestOptions;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;

/**
 * Sends the requests to Patreon. A request never throws and never outlasts its timeout, `keystoneguru.patreon.timeout`
 * unless it is given another; one that got no answer in time returns false.
 */
class PatreonClient
{
    /** What Patreon's own PHP library sends, like the Accept header; Patreon can refuse a request for its User-Agent. */
    private const string USER_AGENT = 'Patreon-PHP, version 1.0.0, platform %s-%s';

    public function __construct(
        private readonly Client                            $client,
        private readonly PatreonApiServiceLoggingInterface $log,
    ) {
    }

    /**
     * @param string $path The path and query below the API's root, already encoded.
     *
     * @return mixed The decoded answer, null when it is not JSON, the raw body for an error status, false for no answer
     */
    public function get(string $accessToken, string $path): mixed
    {
        $response = $this->send('GET', sprintf('%s%s', config('keystoneguru.patreon.api_url'), $path), [
            'Authorization' => sprintf('Bearer %s', $accessToken),
        ]);

        if ($response === null) {
            return false;
        }

        $body = (string)$response->getBody();

        return $response->getStatusCode() >= 400 ? $body : json_decode($body, true);
    }

    /**
     * @return mixed The decoded answer whatever its status, null when it is not JSON, false for no answer
     */
    public function getTokensFromCode(string $code, string $redirectUrl): mixed
    {
        return $this->requestTokens([
            'grant_type'   => 'authorization_code',
            'code'         => $code,
            'redirect_uri' => $redirectUrl,
        ]);
    }

    /**
     * @param int|null $timeoutSeconds The configured timeout when null.
     *
     * @return mixed The decoded answer whatever its status, null when it is not JSON, false for no answer
     */
    public function getTokensFromRefreshToken(string $refreshToken, ?int $timeoutSeconds = null): mixed
    {
        return $this->requestTokens([
            'grant_type'    => 'refresh_token',
            'refresh_token' => $refreshToken,
        ], $timeoutSeconds);
    }

    /**
     * @param array<string, string> $params
     */
    private function requestTokens(array $params, ?int $timeoutSeconds = null): mixed
    {
        $response = $this->send('POST', config('keystoneguru.patreon.oauth.token_url'), [], [
            RequestOptions::FORM_PARAMS => [
                ...$params,
                'client_id'     => config('keystoneguru.patreon.oauth.client_id'),
                'client_secret' => config('keystoneguru.patreon.oauth.secret'),
            ],
        ], $timeoutSeconds);

        return $response === null ? false : json_decode((string)$response->getBody(), true);
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>  $options
     */
    private function send(string $method, string $url, array $headers, array $options = [], ?int $timeoutSeconds = null): ?ResponseInterface
    {
        try {
            return $this->client->request($method, $url, [
                ...$options,
                RequestOptions::HEADERS => [
                    ...$headers,
                    'Accept'     => '*/*',
                    'User-Agent' => sprintf(self::USER_AGENT, php_uname('s'), php_uname('r')),
                ],
                // Guzzle pins HTTP/1.1. Left to cURL it is HTTP/2 where the server offers it, and HTTP/1.1 where not
                'curl'                          => [CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_NONE],
                RequestOptions::CONNECT_TIMEOUT => config('keystoneguru.patreon.connect_timeout'),
                RequestOptions::TIMEOUT         => $timeoutSeconds ?? config('keystoneguru.patreon.timeout'),
                RequestOptions::ALLOW_REDIRECTS => false,
                RequestOptions::HTTP_ERRORS     => false,
            ]);
        } catch (GuzzleException|InvalidArgumentException $e) {
            $context = $e instanceof ConnectException || $e instanceof RequestException ? $e->getHandlerContext() : [];
            // Never the exception's own message: it can quote the request, and with it a token
            $this->log->sendNoAnswer(
                exceptionClass: $e::class,
                errorNumber: $context['errno'] ?? null,
                errorText: $context['error'] ?? null,
            );

            return null;
        }
    }
}
