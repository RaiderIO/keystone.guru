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
final class SpellRepositorySelectableIdsTest extends PublicTestCase
{
    use CreatesSpell;

    #[Test]
    public function getAllSelectableIds_givenASelectableAndANonSelectableSpell_returnsOnlyTheSelectableOne(): void
    {
        // Arrange
        $selectableSpell    = $this->createSpell(['selectable' => true]);
        $nonSelectableSpell = $this->createSpell(['selectable' => false]);

        // Act
        $result = new SpellRepository()->getAllSelectableIds();

        // Assert
        $this->assertSame(
            [$selectableSpell->id],
            $result->intersect([$selectableSpell->id, $nonSelectableSpell->id])->values()->all(),
        );
    }
}
