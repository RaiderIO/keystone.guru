<?php

namespace Tests\Feature\App\Service\MDT;

use App\Logic\MDT\Exception\MDT2DecodeException;
use App\Logic\MDT\Exception\MDTStringPasteDefectException;
use App\Logic\MDT\Exception\MDTStringPastedTwiceException;
use App\Logic\MDT\Exception\MDTStringTruncatedException;
use App\Service\MDT\Logging\MDTImportStringServiceLoggingInterface;
use App\Service\MDT\MDTBaseService;
use App\Service\MDT\MDTImportStringServiceInterface;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use RuntimeException;
use Tests\Fixtures\MDTPasteFixtures;

#[Group('UsesLua')]
#[Group('MDTImportStringService')]
#[Group('MDTImportStringServicePasteDefect')]
class MDTImportStringServicePasteDefectTest extends MDTImportStringServiceTestBase
{
    #[Test]
    public function getDecoded_givenTruncatedMdt2String_throwsTruncatedException(): void
    {
        // Arrange
        $logSpy  = $this->bindLogSpy();
        $service = app()->make(MDTImportStringServiceInterface::class)
            ->setEncodedString(MDTPasteFixtures::truncatedMdt2String(1000));

        // Act
        $exception = $this->catchPasteDefectException(static fn() => $service->getDecoded());

        // Assert - the levels these events map onto are asserted by MDTBaseServiceLoggingTest
        $this->assertInstanceOf(MDTStringTruncatedException::class, $exception);
        $this->assertSame(__('exceptions.mdt.mdt_string_truncated'), $exception->getMessage());
        $logSpy->shouldHaveReceived('decodePasteDefectFailed')->with(Mockery::any(), MDT2DecodeException::class, Mockery::any(), 'truncated');
        $logSpy->shouldNotHaveReceived('decodeFailed');
    }

    #[Test]
    public function getDecoded_givenMdt2StringPastedIntoItself_throwsPastedTwiceException(): void
    {
        // Arrange
        $logSpy  = $this->bindLogSpy();
        $service = app()->make(MDTImportStringServiceInterface::class)
            ->setEncodedString(MDTPasteFixtures::mdt2StringPastedIntoItself());

        // Act
        $exception = $this->catchPasteDefectException(static fn() => $service->getDecoded());

        // Assert
        $this->assertInstanceOf(MDTStringPastedTwiceException::class, $exception);
        $this->assertSame(__('exceptions.mdt.mdt_string_pasted_twice'), $exception->getMessage());
        $logSpy->shouldHaveReceived('decodePasteDefectFailed')->with(Mockery::any(), MDT2DecodeException::class, Mockery::any(), 'pasted_twice');
        $logSpy->shouldNotHaveReceived('decodeFailed');
    }

    #[Test]
    public function getDecoded_givenMdt2StringPastedTwiceInARow_decodesTheFirstExport(): void
    {
        // Arrange
        $logSpy = $this->bindLogSpy();

        // Act
        $decoded = app()->make(MDTImportStringServiceInterface::class)
            ->setEncodedString(MDTPasteFixtures::mdt2StringPastedTwiceInARow())
            ->getDecoded();

        // Assert
        $this->assertSame(
            app()->make(MDTImportStringServiceInterface::class)->setEncodedString(MDTPasteFixtures::validMdt2String())->getDecoded(),
            $decoded,
        );
        $logSpy->shouldNotHaveReceived('decodePasteDefectFailed');
    }

    #[Test]
    public function getDecoded_givenMdt2PrefixWithGarbagePayload_returnsNullAndLogsDecodeFailed(): void
    {
        // Arrange
        $logSpy = $this->bindLogSpy();

        // Act
        $decoded = app()->make(MDTImportStringServiceInterface::class)
            ->setEncodedString(MDTPasteFixtures::mdt2StringWithGarbagePayload())
            ->getDecoded();

        // Assert
        $this->assertNull($decoded);
        $logSpy->shouldHaveReceived('decodeFailed')->with(Mockery::any(), MDT2DecodeException::class, Mockery::any());
        $logSpy->shouldNotHaveReceived('decodePasteDefectFailed');
        $logSpy->shouldNotHaveReceived('decodeUnexpectedExceptionFailed');
    }

    #[Test]
    public function handleDecodeFailure_givenNonCodecThrowableForMdtString_logsDecodeUnexpectedExceptionFailed(): void
    {
        // Arrange - no input makes the codecs throw anything but their own decode exceptions, so the
        // failure handler is called with one directly
        $logSpy              = $this->bindLogSpy();
        $service             = app()->make(MDTImportStringServiceInterface::class);
        $handleDecodeFailure = new ReflectionMethod(MDTBaseService::class, 'handleDecodeFailure');

        // Act
        $handleDecodeFailure->invoke($service, MDTPasteFixtures::mdt2StringWithGarbagePayload(), new RuntimeException('Codec bug'));

        // Assert
        $logSpy->shouldHaveReceived('decodeUnexpectedExceptionFailed')->with(Mockery::any(), RuntimeException::class, 'Codec bug');
        $logSpy->shouldNotHaveReceived('decodeFailed');
        $logSpy->shouldNotHaveReceived('decodePasteDefectFailed');
    }

    /**
     * A spy (rather than a strict mock) only observes calls, without failing the test over any other log
     * event raised along the way. It must be bound before the service is resolved, since the service
     * receives it through its constructor.
     */
    private function bindLogSpy(): MockInterface
    {
        $logSpy = Mockery::spy(MDTImportStringServiceLoggingInterface::class);
        $this->app->instance(MDTImportStringServiceLoggingInterface::class, $logSpy);

        return $logSpy;
    }

    private function catchPasteDefectException(callable $callable): ?MDTStringPasteDefectException
    {
        try {
            $callable();
        } catch (MDTStringPasteDefectException $mdtStringPasteDefectException) {
            return $mdtStringPasteDefectException;
        }

        return null;
    }
}
