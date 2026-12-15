<?php

namespace Tests\Unit\App\Service\CombatLog\FactSet;

use App\Service\CombatLog\FactSet\FactSet;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

/**
 * serde_json writes a whole-number float with its `.0` and negative zero as `-0.0`; no FactSet field is a float, so
 * the canonical fixture cannot hold one and this pins the flags directly.
 */
#[Group('CombatLog')]
#[Group('FactSet')]
final class FactSetJsonFlagsTest extends PublicTestCase
{
    #[Test]
    public function jsonFlags_givenWholeNumberAndNegativeZeroFloats_writesThemAsSerdeJsonDoes(): void
    {
        // Arrange
        $value = ['whole' => 250000.0, 'negative_zero' => -0.0];

        // Act
        $json = json_encode($value, FactSet::JSON_FLAGS);

        // Assert
        $this->assertSame('{"whole":250000.0,"negative_zero":-0.0}', $json);
    }
}
