<?php

namespace Tests\Feature\App\Repository;

use App\Models\CharacterClassSpecialization;
use App\Repositories\Interfaces\CharacterClassSpecializationRepositoryInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('CharacterClassSpecializationRepository')]
#[Group(Tier::FULL)]
final class CharacterClassSpecializationRepositoryTest extends PublicTestCase
{
    #[Test]
    public function getCharacterClassIdsByIds_givenUnknownIds_returnsTheClassOfTheExistingOnes(): void
    {
        // Arrange - ids as a form submits them, and "0" for a select that was left unset
        $submittedIds = ['0', '2', '1', '999999999'];

        // Act
        $result = app(CharacterClassSpecializationRepositoryInterface::class)->getCharacterClassIdsByIds($submittedIds);

        // Assert
        $this->assertEquals([
            1 => CharacterClassSpecialization::findOrFail(1)->character_class_id,
            2 => CharacterClassSpecialization::findOrFail(2)->character_class_id,
        ], $result->all());
    }
}
