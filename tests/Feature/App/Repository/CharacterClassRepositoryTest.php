<?php

namespace Tests\Feature\App\Repository;

use App\Repositories\Interfaces\CharacterClassRepositoryInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('CharacterClassRepository')]
#[Group(Tier::FULL)]
final class CharacterClassRepositoryTest extends PublicTestCase
{
    #[Test]
    public function getExistingIdsKeyedById_givenUnknownIds_returnsOnlyTheExistingOnes(): void
    {
        // Arrange - ids as a form submits them, and "0" for a select that was left unset
        $submittedIds = ['0', '2', '1', '999999999'];

        // Act
        $result = app(CharacterClassRepositoryInterface::class)->getExistingIdsKeyedById($submittedIds);

        // Assert
        $this->assertEquals([1 => 1, 2 => 2], $result->all());
    }
}
