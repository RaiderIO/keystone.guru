<?php

namespace Tests\Feature\App\Repository;

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Swoole\Interfaces\DungeonRepositorySwooleInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('DungeonRepositorySwoole')]
#[Group(Tier::FULL)]
final class DungeonRepositorySwooleTest extends PublicTestCase
{
    #[Test]
    public function getByChallengeModeIdOrFail_givenChallengeModeId_returnsThatDungeon(): void
    {
        // Arrange
        $dungeon = Dungeon::query()->whereNotNull('challenge_mode_id')->where('challenge_mode_id', '>', 0)->orderByDesc('id')->firstOrFail();

        // Act
        $result = app(DungeonRepositorySwooleInterface::class)->getByChallengeModeIdOrFail((int)$dungeon->challenge_mode_id);

        // Assert
        $this->assertSame($dungeon->id, $result->id);
    }

    #[Test]
    public function getByChallengeModeIdOrFail_givenUnknownChallengeModeId_throwsModelNotFoundException(): void
    {
        // Arrange
        $unknownChallengeModeId = (int)Dungeon::query()->max('challenge_mode_id') + 1;

        // Assert
        $this->expectException(ModelNotFoundException::class);

        // Act
        app(DungeonRepositorySwooleInterface::class)->getByChallengeModeIdOrFail($unknownChallengeModeId);
    }

    #[Test]
    public function getMappingVersionByVersion_givenGameVersionAndVersion_returnsThatMappingVersion(): void
    {
        // Arrange
        $mappingVersion = MappingVersion::query()
            ->whereExists(static fn($query) => $query->from('mapping_versions as newer')
                ->whereColumn('newer.dungeon_id', 'mapping_versions.dungeon_id')
                ->whereColumn('newer.game_version_id', 'mapping_versions.game_version_id')
                ->whereColumn('newer.version', '>', 'mapping_versions.version'))
            ->orderBy('id')
            ->firstOrFail();
        $dungeon     = $mappingVersion->dungeon;
        $gameVersion = GameVersion::query()->findOrFail($mappingVersion->game_version_id);

        // Act
        $result = app(DungeonRepositorySwooleInterface::class)->getMappingVersionByVersion($dungeon, $gameVersion, $mappingVersion->version);

        // Assert
        $this->assertSame($mappingVersion->id, $result?->id);
    }

    #[Test]
    public function getMappingVersionByVersion_givenOtherGameVersion_returnsNull(): void
    {
        // Arrange
        $mappingVersion   = MappingVersion::query()->orderByDesc('id')->firstOrFail();
        $dungeon          = $mappingVersion->dungeon;
        $otherGameVersion = GameVersion::query()
            ->where('id', '!=', $mappingVersion->game_version_id)
            ->whereNotIn('id', MappingVersion::query()
                ->where('dungeon_id', $dungeon->id)
                ->where('version', $mappingVersion->version)
                ->select('game_version_id'))
            ->firstOrFail();

        // Act
        $result = app(DungeonRepositorySwooleInterface::class)->getMappingVersionByVersion($dungeon, $otherGameVersion, $mappingVersion->version);

        // Assert
        $this->assertNull($result);
    }
}
