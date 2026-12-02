<?php

namespace Tests\Unit\App\Logic\MDT\IO;

use App\Logic\MDT\IO\MDT2Codec;
use App\Logic\MDT\IO\MDTPasteDefect;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\MDTPasteFixtures;
use Tests\TestCase;

#[Group('MDT')]
#[Group('MDTPasteDefect')]
final class MDTPasteDefectTest extends TestCase
{
    #[Test]
    #[DataProvider('detect_givenTruncatedMdt2String_returnsTruncated_Provider')]
    public function detect_givenTruncatedMdt2String_returnsTruncated(int $payloadLength): void
    {
        // Arrange
        $string = MDTPasteFixtures::truncatedMdt2String($payloadLength);

        // Act
        $defect = MDTPasteDefect::detect($string);

        // Assert
        $this->assertSame(MDTPasteDefect::Truncated, $defect);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function detect_givenTruncatedMdt2String_returnsTruncated_Provider(): array
    {
        return [
            'cut inside a Base64 quantum'          => [1001],
            'cut at a 4-character boundary'        => [1000],
            'cut two characters short of the end'  => [-2],
            'cut to its first couple of hundred'   => [200],
            'cut five characters short of the end' => [-5],
        ];
    }

    #[Test]
    public function detect_givenMdt2StringPastedIntoItself_returnsPastedTwice(): void
    {
        // Arrange
        $string = MDTPasteFixtures::mdt2StringPastedIntoItself();

        // Act
        $defect = MDTPasteDefect::detect($string);

        // Assert
        $this->assertSame(MDTPasteDefect::PastedTwice, $defect);
    }

    #[Test]
    #[DataProvider('detect_givenStringThatIsNeitherDefect_returnsNull_Provider')]
    public function detect_givenStringThatIsNeitherDefect_returnsNull(string $string): void
    {
        // Act
        $defect = MDTPasteDefect::detect($string);

        // Assert
        $this->assertNull($defect);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function detect_givenStringThatIsNeitherDefect_returnsNull_Provider(): array
    {
        return [
            'complete export'                      => [MDTPasteFixtures::validMdt2String()],
            'payload is not a DEFLATE stream'      => [MDTPasteFixtures::mdt2StringWithGarbagePayload()],
            'complete DEFLATE stream of a non-map' => [sprintf('%s%s', MDT2Codec::PREFIX, base64_encode((string)gzdeflate('not cbor')))],
            'cut DEFLATE stream of a non-map'      => [sprintf('%s%s', MDT2Codec::PREFIX, substr(base64_encode((string)gzdeflate(implode(',', range(1, 2000)))), 0, 400))],
            'payload outside the Base64 alphabet'  => ['!~MDT2~%%%not-base64%%%'],
            'cut before any byte inflates'         => ['!~MDT2~nZjPjxRFFMfBnwvGCAgJBw4d'],
            'prefix only'                          => [MDT2Codec::PREFIX],
            'legacy-shaped string'                 => ['!ThisIsNotReallyValidButLooksLegacyXXX123'],
        ];
    }
}
