<?php

namespace Tests\Unit\App\Service\Traits;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Fixtures\SendsHttpRequestsConsumer;
use Tests\TestCases\PublicTestCase;

#[Group('Http')]
final class SendsHttpRequestsTest extends PublicTestCase
{
    private const string URL = 'https://upstream.test/file';

    /** @var array<string, mixed> */
    private array $sentOptions = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    #[Test]
    public function httpGet_givenNoRequest_sendsTheDefaults(): void
    {
        // Arrange
        $this->fakeAndRecordOptions();

        // Act
        $body = new SendsHttpRequestsConsumer()->httpGet(self::URL);

        // Assert
        $this->assertSame('body', $body);
        $this->assertSame(3, $this->sentOptions['connect_timeout']);
        $this->assertSame(10, $this->sentOptions['timeout']);
        $this->assertSame([CURLOPT_ENCODING => ''], $this->sentOptions['curl'] ?? null);
        $this->assertSame(10, $this->sentOptions['allow_redirects']['max']);
        Http::assertSent(static fn(Request $request): bool => $request->toPsrRequest()->getProtocolVersion() === '2.0'
            && $request->header('Accept') === ['*/*']
            && str_starts_with($request->header('User-Agent')[0] ?? '', 'Mozilla/5.0 (Windows NT 10.0'));
    }

    #[Test]
    public function httpGet_givenRequest_sendsItsTimeoutAndUserAgent(): void
    {
        // Arrange
        $this->fakeAndRecordOptions();
        $consumer = new SendsHttpRequestsConsumer();

        // Act
        $consumer->httpGet(self::URL, $consumer->http('Mozilla/5.0')->timeout(120));

        // Assert
        $this->assertSame(3, $this->sentOptions['connect_timeout']);
        $this->assertSame(120, $this->sentOptions['timeout']);
        Http::assertSent(static fn(Request $request): bool => $request->header('User-Agent') === ['Mozilla/5.0']);
    }

    #[Test]
    public function http_givenAnotherHttpUser_leavesItsTimeoutsAlone(): void
    {
        // Arrange
        $this->fakeAndRecordOptions();
        new SendsHttpRequestsConsumer()->http();

        // Act
        Http::get(self::URL);

        // Assert
        $this->assertSame(10, $this->sentOptions['connect_timeout']);
        $this->assertSame(30, $this->sentOptions['timeout']);
    }

    #[Test]
    public function httpGet_givenErrorStatus_returnsTheBody(): void
    {
        // Arrange
        Http::fake([self::URL => Http::response('error page', 503)]);

        // Act
        $body = new SendsHttpRequestsConsumer()->httpGet(self::URL);

        // Assert
        $this->assertSame('error page', $body);
    }

    #[Test]
    public function httpGet_givenTimedOutRequest_throwsRuntimeException(): void
    {
        // Arrange
        Http::fake([self::URL => Http::failedConnection('cURL error 28: Operation timed out')]);
        $exception = null;

        // Act
        try {
            new SendsHttpRequestsConsumer()->httpGet(self::URL);
        } catch (RuntimeException $e) {
            $exception = $e;
        }

        // Assert
        $this->assertSame(sprintf('Unable to fetch %s', self::URL), $exception?->getMessage());
        $this->assertInstanceOf(ConnectionException::class, $exception->getPrevious());
    }

    #[Test]
    public function httpSaveToFile_givenSuccessfulResponse_replacesTheFile(): void
    {
        // Arrange
        $filePath = $this->createFile();
        Http::fake([self::URL => Http::response('body')]);

        try {
            // Act
            $result = new SendsHttpRequestsConsumer()->httpSaveToFile(self::URL, $filePath);

            // Assert
            $this->assertTrue($result);
            $this->assertSame([$filePath], glob(sprintf('%s*', $filePath)));
            $this->assertStringEqualsFile($filePath, 'body');
        } finally {
            File::delete($filePath);
        }
    }

    #[Test]
    public function httpSaveToFile_givenSameFileTwice_streamsToAFileOfItsOwnEachTime(): void
    {
        // Arrange
        $filePath = $this->createFile();
        $this->fakeAndRecordOptions();
        $consumer = new SendsHttpRequestsConsumer();

        try {
            // Act
            $consumer->httpSaveToFile(self::URL, $filePath);
            $firstSink = $this->sentOptions['sink'];
            $consumer->httpSaveToFile(self::URL, $filePath);
            $secondSink = $this->sentOptions['sink'];

            // Assert
            $this->assertNotSame($firstSink, $secondSink);
            $this->assertSame([dirname($filePath), dirname($filePath)], [dirname($firstSink), dirname($secondSink)]);
        } finally {
            File::delete($filePath);
        }
    }

    #[Test]
    #[DataProvider('failedResponseProvider')]
    public function httpSaveToFile_givenFailure_returnsFalseAndKeepsTheFile(?int $status): void
    {
        // Arrange
        $filePath = $this->createFile();
        Http::fake([
            self::URL => $status === null
                ? Http::failedConnection('cURL error 28: Operation timed out')
                : Http::response('<Error><Code>AccessDenied</Code></Error>', $status),
        ]);

        try {
            // Act
            $result = new SendsHttpRequestsConsumer()->httpSaveToFile(self::URL, $filePath);

            // Assert
            $this->assertFalse($result);
            $this->assertSame([$filePath], glob(sprintf('%s*', $filePath)));
            $this->assertStringEqualsFile($filePath, 'previous');
        } finally {
            File::delete($filePath);
        }
    }

    /**
     * @return array<string, array{int|null}>
     */
    public static function failedResponseProvider(): array
    {
        return [
            'timed out'       => [null],
            'denied request'  => [403],
            'server error'    => [500],
            'unread redirect' => [304],
        ];
    }

    private function fakeAndRecordOptions(): void
    {
        Http::fake(function (Request $request, array $options): PromiseInterface {
            $this->sentOptions = $options;

            return Http::response('body');
        });
    }

    private function createFile(): string
    {
        $filePath = sprintf('%s/sends-http-requests-%s', sys_get_temp_dir(), uniqid());
        file_put_contents($filePath, 'previous');

        return $filePath;
    }
}
