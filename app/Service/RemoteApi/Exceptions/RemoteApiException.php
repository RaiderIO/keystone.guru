<?php

namespace App\Service\RemoteApi\Exceptions;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * A request of the RemoteApiClient that did not get a usable answer. The message is safe to print: it never holds the
 * request's headers, so no credentials either.
 */
class RemoteApiException extends RuntimeException
{
    /**
     * @param int|null $status The HTTP status that was answered, null when the host could not be reached.
     */
    private function __construct(
        string                 $message,
        public readonly string $url,
        public readonly ?int   $status,
        ?ConnectionException   $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function fromConnectionException(string $url, ConnectionException $exception): self
    {
        return new self($exception->getMessage(), $url, null, $exception);
    }

    public static function fromResponse(string $url, Response $response): self
    {
        $error = $response->json('error') ?? $response->json('message');

        return new self(
            is_string($error)
                ? sprintf('HTTP %d (%s)', $response->status(), $error)
                : sprintf('HTTP %d', $response->status()),
            $url,
            $response->status(),
        );
    }

    /**
     * For a successful response that holds something else than the API's JSON, such as a proxy's HTML page.
     */
    public static function fromResponseWithoutData(string $url, Response $response): self
    {
        return new self(sprintf('HTTP %d without JSON data', $response->status()), $url, $response->status());
    }

    public function isConnectionFailure(): bool
    {
        return $this->status === null;
    }
}
