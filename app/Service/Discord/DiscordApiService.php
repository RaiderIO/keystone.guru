<?php

namespace App\Service\Discord;

use App\Service\Discord\Logging\DiscordApiServiceLoggingInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\RequestOptions;
use InvalidArgumentException;

class DiscordApiService implements DiscordApiServiceInterface
{
    private const int LOGGED_BODY_LENGTH = 500;

    /** The cURL errors that can follow after Discord has received the whole post */
    private const array UNANSWERED_CURL_ERRORS = [CURLE_OPERATION_TIMEDOUT, CURLE_GOT_NOTHING, CURLE_RECV_ERROR];

    /**
     * @param Client $client Guzzle rather than the Http facade: Telescope and Sentry record the URL of every facade
     *                       request, and a webhook's URL is its credential
     */
    public function __construct(
        private readonly Client                            $client,
        private readonly DiscordApiServiceLoggingInterface $log,
    ) {
    }

    /**
     * @param array<int, array<string, mixed>> $embeds
     */
    public function sendMessage(string $webhookUrl, string $message, ?string $username = null, array $embeds = []): ?bool
    {
        $payload = ['content' => $message];
        if ($username !== null) {
            $payload['username'] = $username;
        }
        if ($embeds !== []) {
            $payload['embeds'] = $embeds;
        }

        return $this->post($webhookUrl, $payload);
    }

    /**
     * @param array<int, array<string, mixed>> $embeds
     */
    public function sendEmbeds(string $webhookUrl, array $embeds): ?bool
    {
        return $this->post($webhookUrl, ['embeds' => $embeds]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function post(string $webhookUrl, array $payload): ?bool
    {
        if ($webhookUrl === '') {
            $this->log->postWithoutWebhookUrl();

            return false;
        }

        try {
            $response = $this->client->post($webhookUrl, [
                RequestOptions::JSON        => $payload,
                RequestOptions::HTTP_ERRORS => false,
            ]);
        } catch (GuzzleException|InvalidArgumentException $e) {
            $context = $this->getTransportContext($e);
            // The exception's own message quotes the webhook URL
            $this->log->postFailed(exceptionClass: $e::class, transportError: $context['error'] ?? null);

            return in_array($context['errno'] ?? null, self::UNANSWERED_CURL_ERRORS, true) ? null : false;
        }

        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            $this->log->postRejected(
                status: $status,
                body: mb_substr((string)$response->getBody(), 0, self::LOGGED_BODY_LENGTH),
            );

            return false;
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function getTransportContext(GuzzleException|InvalidArgumentException $e): array
    {
        return $e instanceof ConnectException || $e instanceof RequestException ? $e->getHandlerContext() : [];
    }
}
