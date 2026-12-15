<?php

namespace Tests\Feature\App\Service\CombatLog\FactSet;

use App\Service\CombatLog\FactSet\FactSet;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

/**
 * The fixture is exactly what Rust's serde_json writes for it (the Rust fixture test proves that), and it puts a `/`,
 * non-ASCII text, U+2028/U+2029, a control character, whole-number and negative-zero floats, an empty map and a map
 * keyed "0" into the sections, so PHP's encoding must agree with serde_json on each of them.
 */
#[Group('CombatLog')]
#[Group('FactSet')]
final class FactSetCanonicalEncodingTest extends PublicTestCase
{
    private const string FIXTURE = 'rust/ingest/tests/fixtures/canonical_encoding.factset.json';

    #[Test]
    public function toJson_givenTheCanonicalEncodingFixture_returnsItByteForByte(): void
    {
        // Arrange
        $expected = (string)file_get_contents(base_path(self::FIXTURE));

        // Act
        $actual = FactSet::fromJson($expected)->toJson() . "\n";

        // Assert
        $this->assertSame($expected, $actual);
    }
}
