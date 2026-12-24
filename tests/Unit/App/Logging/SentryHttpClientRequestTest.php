<?php

namespace Tests\Unit\App\Logging;

use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Sentry\Breadcrumb;
use Sentry\ClientBuilder;
use Sentry\Event;
use Sentry\EventType;
use Sentry\Laravel\Features\HttpClientIntegration;
use Sentry\SentrySdk;
use Sentry\State\HubInterface;
use Sentry\Tracing\Span;
use Sentry\Tracing\TransactionContext;
use Tests\TestCases\PublicTestCase;

/**
 * Sends requests through the Http facade with sentry-laravel's own listeners and this application's Sentry config, and
 * reads what the client hands to the transport.
 */
#[Group('Logging')]
final class SentryHttpClientRequestTest extends PublicTestCase
{
    private const string URL = 'https://files.example.com/logs/1.zip?part=2&X-Amz-Credential=examplecredential&X-Amz-Security-Token=exampletoken&X-Amz-Signature=examplesignature&X-Amz-Expires=300';

    private const string REDACTED_QUERY = 'part=2&X-Amz-Credential=[Filtered]&X-Amz-Security-Token=[Filtered]&X-Amz-Signature=[Filtered]&X-Amz-Expires=300';

    private HubInterface $originalHub;

    private HubInterface $hub;

    private CapturingTransport $transport;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'sentry.dsn'                => 'https://publickey@sentry.example.com/1',
            'sentry.traces_sample_rate' => 1.0,
        ]);

        $this->originalHub = SentrySdk::getCurrentHub();
        $this->transport   = new CapturingTransport();

        $clientBuilder = $this->app->make(ClientBuilder::class)->setTransport($this->transport);
        $this->app->instance(ClientBuilder::class, $clientBuilder);
        $this->app->forgetInstance(HubInterface::class);
        // Resolving the hub also makes it the SDK's current one
        $this->hub = $this->app->make(HubInterface::class);

        Http::fake(['https://files.example.com/*' => Http::response('body')]);
        $this->app->make(HttpClientIntegration::class)->boot();
    }

    #[\Override]
    protected function tearDown(): void
    {
        SentrySdk::setCurrentHub($this->originalHub);

        parent::tearDown();
    }

    #[Test]
    public function httpRequest_givenSignedUrlAndErrorEvent_recordsTheBreadcrumbWithoutTheSignature(): void
    {
        // Act
        Http::get(self::URL);
        $this->hub->captureMessage('Something failed');

        // Assert
        $this->assertRedactedHttpBreadcrumb($this->capturedEvent(EventType::event()));
    }

    #[Test]
    public function httpRequest_givenSignedUrlAndTransaction_recordsTheBreadcrumbWithoutTheSignature(): void
    {
        // Act
        $this->sendRequestInTransaction();

        // Assert
        $this->assertRedactedHttpBreadcrumb($this->capturedEvent(EventType::transaction()));
    }

    #[Test]
    public function httpRequest_givenSignedUrlAndTransaction_recordsTheSpanWithoutTheSignature(): void
    {
        // Act
        $this->sendRequestInTransaction();

        // Assert
        $spans = array_values(array_filter(
            $this->capturedEvent(EventType::transaction())->getSpans(),
            static fn(Span $span): bool => $span->getOp() === 'http.client',
        ));
        self::assertCount(1, $spans);
        self::assertSame('GET https://files.example.com/logs/1.zip', $spans[0]->getDescription());
        self::assertSame('https://files.example.com/logs/1.zip', $spans[0]->getData('url'));
        self::assertSame(self::REDACTED_QUERY, $spans[0]->getData('http.query'));
        self::assertSame(200, $spans[0]->getData('http.response.status_code'));
    }

    private function sendRequestInTransaction(): void
    {
        $transaction = $this->hub->startTransaction(new TransactionContext('test'));
        $this->hub->setSpan($transaction);

        Http::get(self::URL);

        $transaction->finish();
    }

    private function capturedEvent(EventType $type): Event
    {
        $events = array_values(array_filter(
            $this->transport->capturedEvents,
            static fn(Event $event): bool => $event->getType() === $type,
        ));
        self::assertCount(1, $events);

        return $events[0];
    }

    private function assertRedactedHttpBreadcrumb(Event $event): void
    {
        $breadcrumbs = array_values(array_filter(
            $event->getBreadcrumbs(),
            static fn(Breadcrumb $breadcrumb): bool => $breadcrumb->getCategory() === 'http',
        ));
        self::assertCount(1, $breadcrumbs);
        self::assertSame('https://files.example.com/logs/1.zip', $breadcrumbs[0]->getMetadata()['url']);
        self::assertSame(self::REDACTED_QUERY, $breadcrumbs[0]->getMetadata()['http.query']);
    }
}
