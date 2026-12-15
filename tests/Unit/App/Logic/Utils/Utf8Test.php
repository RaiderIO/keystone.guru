<?php

namespace Tests\Unit\App\Logic\Utils;

use App\Logic\Utils\Utf8;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('Utf8')]
#[Group('CombatLog')]
final class Utf8Test extends TestCase
{
    #[Test]
    #[DataProvider('toValidUtf8_dataProvider')]
    public function toValidUtf8_givenValue_returnsLossyUtf8(string $value, string $expected): void
    {
        // Act
        $result = Utf8::toValidUtf8($value);

        // Assert
        $this->assertSame($expected, $result);
    }

    /**
     * Expected values are what Rust's String::from_utf8_lossy returns for the same bytes.
     *
     * @return array<string, array{string, string}>
     */
    public static function toValidUtf8_dataProvider(): array
    {
        return [
            'ascii'                         => ['Mistcaller', 'Mistcaller'],
            'valid multibyte'               => ["Zul'jin \u{00E9}\u{4E2D}\u{1F600}", "Zul'jin \u{00E9}\u{4E2D}\u{1F600}"],
            'empty'                         => ['', ''],
            'invalid byte'                  => ["Mist\xFFcaller", "Mist\u{FFFD}caller"],
            'lone continuation byte'        => ["a\x80b", "a\u{FFFD}b"],
            'truncated three-byte sequence' => ["a\xE2\x82b", "a\u{FFFD}b"],
            'truncated sequence at end'     => ["Mistcaller\xE2\x82", "Mistcaller\u{FFFD}"],
            'two invalid bytes in a row'    => ["a\xFF\xFEb", "a\u{FFFD}\u{FFFD}b"],
        ];
    }

    #[Test]
    public function toValidUtf8_givenInvalidValue_restoresSubstituteCharacter(): void
    {
        // Arrange
        $originalSubstituteCharacter = mb_substitute_character();
        mb_substitute_character(0x3F);

        try {
            // Act
            Utf8::toValidUtf8("Mist\xFFcaller");

            // Assert
            $this->assertSame(0x3F, mb_substitute_character());
        } finally {
            mb_substitute_character($originalSubstituteCharacter);
        }
    }
}
