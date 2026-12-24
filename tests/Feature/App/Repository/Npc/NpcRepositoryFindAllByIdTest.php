<?php

namespace Tests\Feature\App\Repository\Npc;

use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('NpcRepository')]
#[Group(Tier::FULL)]
final class NpcRepositoryFindAllByIdTest extends PublicTestCase
{
    use CreatesNpc;

    #[Test]
    public function findAllById_givenNpcIds_returnsOnlyThoseNpcsKeyedById(): void
    {
        // Arrange
        $requestedA = $this->createNpcInDatabase();
        $requestedB = $this->createNpcInDatabase(['id' => $requestedA->id + 1]);
        $notAsked   = $this->createNpcInDatabase(['id' => $requestedA->id + 2]);

        // Act
        $result = app(NpcRepositoryInterface::class)->findAllById(collect([$requestedB->id, $requestedA->id]));

        // Assert
        $this->assertEqualsCanonicalizing([$requestedA->id, $requestedB->id], $result->keys()->all());
        $this->assertFalse($result->has($notAsked->id));
        $this->assertSame($requestedA->id, $result->get($requestedA->id)?->id);
        $this->assertSame($requestedB->id, $result->get($requestedB->id)?->id);
    }

    #[Test]
    public function findAllById_givenUnknownNpcId_returnsEmptyCollection(): void
    {
        // Arrange
        $existing = $this->createNpcInDatabase();

        // Act
        $result = app(NpcRepositoryInterface::class)->findAllById(collect([$existing->id + 1]));

        // Assert
        $this->assertCount(0, $result);
    }
}
