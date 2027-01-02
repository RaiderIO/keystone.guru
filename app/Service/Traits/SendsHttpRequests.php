<?php

namespace App\Service\Traits;

use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Outbound HTTP calls with the project's default timeouts. A call that needs another one says so on the request it
 * passes: `$this->http()->timeout(self::DOWNLOAD_TIMEOUT_SECONDS)`.
 */
trait SendsHttpRequests
{
    protected const int DEFAULT_CONNECT_TIMEOUT_SECONDS = 3;

    protected const int DEFAULT_TIMEOUT_SECONDS = 10;

    protected const string BROWSER_USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36';

    /**
     * @param string|null $userAgent Null for Guzzle's own
     */
    protected function http(?string $userAgent = self::BROWSER_USER_AGENT): PendingRequest
    {
        $request = $userAgent === null ? Http::createPendingRequest() : Http::withUserAgent($userAgent);

        return $request
            ->connectTimeout(self::DEFAULT_CONNECT_TIMEOUT_SECONDS)
            ->timeout(self::DEFAULT_TIMEOUT_SECONDS)
            ->accept('*/*')
            ->maxRedirects(10)
            ->withOptions([
                // Guzzle speaks HTTP/1.1 unless told otherwise; this negotiates HTTP/2 over TLS, as curl itself does
                'version' => 2.0,
                // Guzzle does not ask for a compressed response by itself; an empty string asks for all that curl supports
                'curl' => [CURLOPT_ENCODING => ''],
            ]);
    }

    /**
     * The body of the response, whatever its status.
     *
     * @throws RuntimeException When there was no complete response, a timeout included
     */
    protected function httpGet(string $url, ?PendingRequest $request = null): string
    {
        return $this->httpGetResponse($url, $request)->body();
    }

    /**
     * The response, whatever its status.
     *
     * @throws RuntimeException When there was no complete response, a timeout included
     */
    protected function httpGetResponse(string $url, ?PendingRequest $request = null): Response
    {
        try {
            return ($request ?? $this->http())->get($url);
        } catch (HttpClientException $e) {
            throw new RuntimeException(sprintf('Unable to fetch %s', $url), previous: $e);
        }
    }

    /**
     * Streams a successful response to $filePath. Any other outcome returns false and leaves $filePath as it was.
     */
    protected function httpSaveToFile(string $url, string $filePath, ?PendingRequest $request = null): bool
    {
        // A name of its own, so two downloads to the same file cannot write to or remove each other's
        $temporaryFilePath = sprintf('%s.%s.download', $filePath, Str::random(16));

        try {
            return ($request ?? $this->http())->sink($temporaryFilePath)->get($url)->successful()
                && rename($temporaryFilePath, $filePath);
        } catch (HttpClientException) {
            return false;
        } finally {
            if (file_exists($temporaryFilePath)) {
                unlink($temporaryFilePath);
            }
        }
    }
}
