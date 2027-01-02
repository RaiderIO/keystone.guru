<?php

namespace Tests\Feature\App\Repository;

use App\Repositories\Database\SpellRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesSpell;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('SpellRepository')]
#[Group(Tier::FULL)]
final class SpellRepositoryNamesTest extends PublicTestCase
{
    use CreatesSpell;

    #[Test]
    public function getNamesOfSelectableOrInIds_givenIdOfUnselectableSpell_returnsItAndTheSelectableSpellsById(): void
    {
        // Arrange
        $givenSpell      = $this->createSpell(['selectable' => false]);
        $selectableSpell = $this->createSpell(['selectable' => true]);
        $otherSpell      = $this->createSpell(['selectable' => false]);

        // Act
        $result = new SpellRepository()->getNamesOfSelectableOrInIds([$givenSpell->id]);

        // Assert
        $this->assertSame(
            [$givenSpell->id, $selectableSpell->id],
            $result->pluck('id')->intersect([$givenSpell->id, $selectableSpell->id, $otherSpell->id])->values()->all(),
        );
        $this->assertSame($result->pluck('id')->sort()->values()->all(), $result->pluck('id')->all());
        $this->assertSame(['id', 'name'], array_keys($result->firstOrFail()->getAttributes()));
    }
}
