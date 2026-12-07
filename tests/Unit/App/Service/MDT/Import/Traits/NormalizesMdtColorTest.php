<?php

namespace Tests\Unit\App\Service\MDT\Import\Traits;

use App\Service\MDT\Import\Traits\NormalizesMdtColor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('MDTImport')]
final class NormalizesMdtColorTest extends TestCase
{
    private const string FALLBACK = '#00ff00';

    #[Test]
    #[DataProvider('normalizeMdtColor_dataProvider')]
    public function normalizeMdtColor_givenColor_returnsExpectedColor(mixed $color, string $expected): void
    {
        // Arrange
        $normalizer = new class {
            use NormalizesMdtColor;

            public function normalize(mixed $color, ?string $fallback): ?string
            {
                return $this->normalizeMdtColor($color, $fallback);
            }
        };

        // Act
        $result = $normalizer->normalize($color, self::FALLBACK);

        // Assert
        $this->assertSame($expected, $result);
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function normalizeMdtColor_dataProvider(): array
    {
        return [
            'six digits without pound sign' => ['ff00AA', '#ff00AA'],
            'three digits with pound sign'  => ['#abc', '#abc'],
            'integer of six digits'         => [123456, '#123456'],
            'trailing newline'              => ["ff0000\n", self::FALLBACK],
            'non hex digit'                 => ['ff00zz', self::FALLBACK],
            'not a string or integer'       => [1.5, self::FALLBACK],
        ];
    }
}
