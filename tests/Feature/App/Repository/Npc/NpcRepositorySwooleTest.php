<?php

namespace Tests\Feature\App\Repository\Npc;

use App\Models\Mapping\MappingVersion;
use App\Repositories\Database\Npc\NpcRepository;
use App\Repositories\Swoole\Interfaces\NpcRepositorySwooleInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('NpcRepositorySwoole')]
#[Group(Tier::FULL)]
final class NpcRepositorySwooleTest extends PublicTestCase
{
    #[Test]
    public function getInUseNpcs_givenSecondMappingVersionAfterFirstIsCached_returnsSecondMappingVersionsNpcs(): void
    {
        // Arrange
        [$first, $second] = $this->getMappingVersionsOfTwoDungeons();
        $repository       = app(NpcRepositorySwooleInterface::class);
        $repository->getInUseNpcs($first);

        // Act
        $result = $repository->getInUseNpcs($second);

        // Assert
        $expected = new NpcRepository()->getInUseNpcs($second)->pluck('id')->sort()->values()->all();
        $this->assertNotEmpty($expected);
        $this->assertSame($expected, $result->pluck('id')->sort()->values()->all());
    }

    #[Test]
    public function getInUseNpcIds_givenSecondMappingVersionAfterFirstIsCached_returnsSecondMappingVersionsNpcIds(): void
    {
        // Arrange
        [$first, $second] = $this->getMappingVersionsOfTwoDungeons();
        $repository       = app(NpcRepositorySwooleInterface::class);
        $repository->getInUseNpcIds($first);

        // Act
        $result = $repository->getInUseNpcIds($second);

        // Assert
        $expected = new NpcRepository()->getInUseNpcIds($second)->sort()->values()->all();
        $this->assertCount(count($expected), $result);
        $this->assertSame($expected, $result->sort()->values()->all());
    }

    /**
     * @return array{0: MappingVersion, 1: MappingVersion}
     */
    private function getMappingVersionsOfTwoDungeons(): array
    {
        $first  = MappingVersion::query()->whereHas('dungeon.npcs')->orderByDesc('id')->firstOrFail();
        $second = MappingVersion::query()
            ->whereHas('dungeon.npcs')
            ->where('dungeon_id', '!=', $first->dungeon_id)
            ->orderByDesc('id')
            ->firstOrFail();

        return [$first, $second];
    }
}
