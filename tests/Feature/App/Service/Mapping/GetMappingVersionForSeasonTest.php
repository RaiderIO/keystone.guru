<?php

namespace Tests\Feature\App\Service\Mapping;

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Models\Season;
use App\Models\SeasonDungeon;
use App\Service\Mapping\MappingServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Fixtures\Traits\CreatesSeason;
use Tests\TestCases\PublicTestCase;

#[Group('MappingService')]
#[Group('GetMappingVersionForSeason')]
final class GetMappingVersionForSeasonTest extends PublicTestCase
{
    use CreatesDungeon;
    use CreatesSeason;

    private Dungeon $dungeon;

    private Season $olderSeason;

    private Season $newerSeason;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->dungeon     = $this->createDungeon(withMappingVersion: false);
        $this->olderSeason = $this->createSeason(['start' => '2024-01-01 00:00:00'], [$this->dungeon->id]);
        // The dungeon is not in the season in between, so that one does not end the older season's mapping
        $this->createSeason(['start' => '2024-06-01 00:00:00']);
        $this->newerSeason = $this->createSeason(['start' => '2025-01-01 00:00:00'], [$this->dungeon->id]);
    }

    #[Test]
    public function getMappingVersionForSeason_givenTheDungeonsLatestSeason_returnsTheCurrentMappingVersion(): void
    {
        // Arrange
        $this->createMappingVersion(1, '2024-02-01 00:00:00');
        $current = $this->createMappingVersion(2, '2026-01-01 00:00:00');

        // Act
        $result = app(MappingServiceInterface::class)->getMappingVersionForSeason($this->newerSeason, $current);

        // Assert
        $this->assertSame($current->id, $result->id);
    }

    #[Test]
    public function getMappingVersionForSeason_givenAnEarlierSeason_returnsTheLastVersionBeforeTheDungeonsNextSeason(): void
    {
        // Arrange
        $this->createMappingVersion(1, '2024-02-01 00:00:00');
        $expected = $this->createMappingVersion(2, '2024-07-01 00:00:00');
        $current  = $this->createMappingVersion(3, '2025-02-01 00:00:00');

        // Act
        $result = app(MappingServiceInterface::class)->getMappingVersionForSeason($this->olderSeason, $current);

        // Assert
        $this->assertSame($expected->id, $result->id);
    }

    #[Test]
    public function getMappingVersionForSeason_givenAPinnedMappingVersion_returnsItOverAVersionMadeLaterInThatSeason(): void
    {
        // Arrange
        $pinned = $this->createMappingVersion(1, '2024-02-01 00:00:00');
        $this->createMappingVersion(2, '2024-12-20 00:00:00');
        $current = $this->createMappingVersion(3, '2025-02-01 00:00:00');
        $this->pin($pinned);

        // Act
        $result = app(MappingServiceInterface::class)->getMappingVersionForSeason($this->olderSeason, $current);

        // Assert
        $this->assertSame($pinned->id, $result->id);
    }

    #[Test]
    public function getMappingVersionForSeason_givenAPinnedMappingVersionOfAnotherGameVersion_returnsTheOneByDate(): void
    {
        // Arrange
        $pinned   = $this->createMappingVersion(1, '2024-02-01 00:00:00', GameVersion::ALL[GameVersion::GAME_VERSION_CLASSIC_ERA]);
        $expected = $this->createMappingVersion(1, '2024-03-01 00:00:00');
        $current  = $this->createMappingVersion(2, '2025-02-01 00:00:00');
        $this->pin($pinned);

        // Act
        $result = app(MappingServiceInterface::class)->getMappingVersionForSeason($this->olderSeason, $current);

        // Assert
        $this->assertSame($expected->id, $result->id);
    }

    #[Test]
    public function getMappingVersionForSeason_givenADungeonMappedAfterTheSeason_returnsTheOldestVersion(): void
    {
        // Arrange
        $oldest  = $this->createMappingVersion(1, '2025-02-01 00:00:00');
        $current = $this->createMappingVersion(2, '2025-03-01 00:00:00');

        // Act
        $result = app(MappingServiceInterface::class)->getMappingVersionForSeason($this->olderSeason, $current);

        // Assert
        $this->assertSame($oldest->id, $result->id);
    }

    private function pin(MappingVersion $mappingVersion): void
    {
        SeasonDungeon::query()
            ->where('season_id', $this->olderSeason->id)
            ->where('dungeon_id', $this->dungeon->id)
            ->firstOrFail()
            ->update(['mapping_version_id' => $mappingVersion->id]);
    }

    private function createMappingVersion(int $version, string $createdAt, ?int $gameVersionId = null): MappingVersion
    {
        return MappingVersion::create([
            'game_version_id'       => $gameVersionId ?? GameVersion::getDefaultGameVersion()->id,
            'dungeon_id'            => $this->dungeon->id,
            'version'               => $version,
            'enemy_forces_required' => 100,
            'timer_max_seconds'     => 1800,
            'facade_enabled'        => false,
            'mdt_changes_pending'   => false,
            'created_at'            => $createdAt,
            'updated_at'            => $createdAt,
        ]);
    }
}
