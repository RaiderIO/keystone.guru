<?php

namespace Tests\Feature\App\Service\MDT;

use App\Logic\MDT\Exception\ImportWarning;
use App\Logic\MDT\Exception\MDT2DecodeException;
use App\Logic\MDT\Exception\MDTStringPasteDefectException;
use App\Logic\MDT\Exception\MDTStringPastedTwiceException;
use App\Logic\MDT\Exception\MDTStringTruncatedException;
use App\Logic\MDT\IO\MDT2Codec;
use App\Models\GameServerRegion;
use App\Service\MDT\MDTBaseService;
use App\Service\MDT\MDTImportStringServiceInterface;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use RuntimeException;
use Tests\Fixtures\MDTPasteFixtures;
use Tests\Tier\Tier;

#[Group('UsesLua')]
#[Group('MDTImportStringService')]
#[Group('MDTImportStringServicePasteDefect')]
class MDTImportStringServicePasteDefectTest extends MDTImportStringServiceTestBase
{
    #[Test]
    public function getDecoded_givenTruncatedMdt2String_throwsTruncatedException(): void
    {
        // Arrange
        $decodeEvents = $this->bindDecodeEventRecorder();
        $service      = app()->make(MDTImportStringServiceInterface::class)
            ->setEncodedString(MDTPasteFixtures::truncatedMdt2String(1000));

        // Act
        $exception = $this->catchPasteDefectException(static fn() => $service->getDecoded());

        // Assert - the levels these events map onto are asserted by MDTBaseServiceLoggingTest
        $this->assertInstanceOf(MDTStringTruncatedException::class, $exception);
        $this->assertSame(__('exceptions.mdt.mdt_string_truncated'), $exception->getMessage());
        $this->assertDecodeEventLogged($decodeEvents, 'decodePasteDefectFailed', [1 => MDT2DecodeException::class, 3 => 'truncated']);
        $this->assertArrayNotHasKey('decodeFailed', $decodeEvents);
    }

    #[Test]
    public function getDecoded_givenMdt2StringPastedIntoItself_throwsPastedTwiceException(): void
    {
        // Arrange
        $decodeEvents = $this->bindDecodeEventRecorder();
        $service      = app()->make(MDTImportStringServiceInterface::class)
            ->setEncodedString(MDTPasteFixtures::mdt2StringPastedIntoItself());

        // Act
        $exception = $this->catchPasteDefectException(static fn() => $service->getDecoded());

        // Assert
        $this->assertInstanceOf(MDTStringPastedTwiceException::class, $exception);
        $this->assertSame(__('exceptions.mdt.mdt_string_pasted_twice'), $exception->getMessage());
        $this->assertDecodeEventLogged($decodeEvents, 'decodePasteDefectFailed', [1 => MDT2DecodeException::class, 3 => 'pasted_twice']);
        $this->assertArrayNotHasKey('decodeFailed', $decodeEvents);
    }

    #[Test]
    public function getDecoded_givenMdt2StringPastedTwiceInARow_decodesTheFirstExport(): void
    {
        // Arrange
        $decodeEvents = $this->bindDecodeEventRecorder();

        // Act
        $decoded = app()->make(MDTImportStringServiceInterface::class)
            ->setEncodedString(MDTPasteFixtures::mdt2StringPastedTwiceInARow())
            ->getDecoded();

        // Assert
        $this->assertSame(
            app()->make(MDTImportStringServiceInterface::class)->setEncodedString(MDTPasteFixtures::validMdt2String())->getDecoded(),
            $decoded,
        );
        $this->assertArrayNotHasKey('decodePasteDefectFailed', $decodeEvents);
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function getDetails_givenMdt2StringPastedTwiceInARow_returnsPastedTwiceWarning(): void
    {
        // Arrange
        $service = app()->make(MDTImportStringServiceInterface::class)
            ->setEncodedString(MDTPasteFixtures::reportedMdt2StringPastedTwiceInARow());

        // Act
        $details = $service->getDetails(collect(), collect(), GameServerRegion::getDefaultRegion());

        // Assert
        $this->assertSame(1, $this->countPastedTwiceWarnings($details->getWarnings()));
        $this->assertTrue($details->getErrors()->isEmpty());
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function getDetails_givenMdt2StringPastedOnce_returnsNoPastedTwiceWarning(): void
    {
        // Arrange
        $singleExport = sprintf('%s%s', MDT2Codec::PREFIX, explode(MDT2Codec::PREFIX, MDTPasteFixtures::reportedMdt2StringPastedTwiceInARow())[1]);
        $service      = app()->make(MDTImportStringServiceInterface::class)->setEncodedString($singleExport);

        // Act
        $details = $service->getDetails(collect(), collect(), GameServerRegion::getDefaultRegion());

        // Assert
        $this->assertGreaterThan(0, $details->getPulls());
        $this->assertSame(0, $this->countPastedTwiceWarnings($details->getWarnings()));
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function getDungeonRoute_givenMdt2StringPastedTwiceInARow_addsPastedTwiceWarning(): void
    {
        $dungeonRoute = null;

        try {
            // Arrange
            $warnings = collect();
            $service  = app()->make(MDTImportStringServiceInterface::class)
                ->setEncodedString(MDTPasteFixtures::reportedMdt2StringPastedTwiceInARow());

            // Act
            $dungeonRoute = $service->getDungeonRoute($warnings, collect(), GameServerRegion::getDefaultRegion(), sandbox: true);

            // Assert
            $this->assertGreaterThan(0, $dungeonRoute->killZones->count());
            $this->assertSame(1, $this->countPastedTwiceWarnings($warnings));
        } finally {
            $dungeonRoute?->delete();
        }
    }

    #[Test]
    public function getDecoded_givenMdt2PrefixWithGarbagePayload_returnsNullAndLogsDecodeFailed(): void
    {
        // Arrange
        $decodeEvents = $this->bindDecodeEventRecorder();

        // Act
        $decoded = app()->make(MDTImportStringServiceInterface::class)
            ->setEncodedString(MDTPasteFixtures::mdt2StringWithGarbagePayload())
            ->getDecoded();

        // Assert
        $this->assertNull($decoded);
        $this->assertDecodeEventLogged($decodeEvents, 'decodeFailed', [1 => MDT2DecodeException::class]);
        $this->assertArrayNotHasKey('decodePasteDefectFailed', $decodeEvents);
        $this->assertArrayNotHasKey('decodeUnexpectedExceptionFailed', $decodeEvents);
    }

    #[Test]
    public function handleDecodeFailure_givenNonCodecThrowableForMdtString_logsDecodeUnexpectedExceptionFailed(): void
    {
        // Arrange - no input makes the codecs throw anything but their own decode exceptions, so the
        // failure handler is called with one directly
        $decodeEvents        = $this->bindDecodeEventRecorder();
        $service             = app()->make(MDTImportStringServiceInterface::class);
        $handleDecodeFailure = new ReflectionMethod(MDTBaseService::class, 'handleDecodeFailure');

        // Act
        $handleDecodeFailure->invoke($service, MDTPasteFixtures::mdt2StringWithGarbagePayload(), new RuntimeException('Codec bug'));

        // Assert
        $this->assertDecodeEventLogged($decodeEvents, 'decodeUnexpectedExceptionFailed', [1 => RuntimeException::class, 2 => 'Codec bug']);
        $this->assertArrayNotHasKey('decodeFailed', $decodeEvents);
        $this->assertArrayNotHasKey('decodePasteDefectFailed', $decodeEvents);
    }

    /**
     * @param Collection<int, ImportWarning> $warnings
     */
    private function countPastedTwiceWarnings(Collection $warnings): int
    {
        return $warnings
            ->filter(static fn(ImportWarning $warning): bool => $warning->getMessage() === __('services.mdt.io.import_string.mdt_string_pasted_twice'))
            ->count();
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
