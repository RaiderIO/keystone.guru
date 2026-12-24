<?php

namespace Tests\Feature\App\Console\Commands\CombatLog;

use App\Models\CombatLog\CombatLogRouteEnemyResolution;
use App\Models\Dungeon;
use App\Models\Enemy;
use App\Models\Floor\Floor;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('CombatLog')]
#[Group('AnalyzeEnemyResolutionsCommand')]
#[Group(Tier::FULL)]
final class AnalyzeEnemyResolutionsCommandTest extends PublicTestCase
{
    use CreatesDungeon;
    use ProvidesDungeon;

    private Dungeon $dungeon;

    private MappingVersion $mappingVersion;

    private Floor $floor;

    /** @var array<int, int> */
    private array $createdResolutionIds = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        [$this->dungeon, $this->mappingVersion] = $this->findDungeon(facadeEnabled: false, constraint: static function (Builder $query): void {
            $query->whereHas('floors', static fn(Builder $floors) => $floors->where('facade', 0)->where('ingame_max_x', '!=', 0));
        });

        /** @var Floor $floor */
        $floor       = $this->dungeon->floors()->where('facade', 0)->where('ingame_max_x', '!=', 0)->firstOrFail();
        $this->floor = $floor;
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            CombatLogRouteEnemyResolution::query()->whereIn('id', $this->createdResolutionIds)->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function handle_givenUnknownDungeonKey_returnsFailure(): void
    {
        $this->artisan('combatlog:analyzeenemyresolutions', ['dungeon' => 'no-such-dungeon-key'])
            ->assertFailed();
    }

    #[Test]
    public function handle_givenUnknownMappingVersion_returnsFailure(): void
    {
        $this->artisan('combatlog:analyzeenemyresolutions', ['dungeon' => $this->dungeon->key, '--mapping-version' => 999999999])
            ->assertFailed();
    }

    #[Test]
    public function handle_givenMappingVersionOfAnotherDungeon_returnsFailure(): void
    {
        // Arrange
        /** @var MappingVersion $otherMappingVersion */
        $otherMappingVersion = MappingVersion::query()->where('dungeon_id', '!=', $this->dungeon->id)->firstOrFail();

        // Act + Assert
        $this->artisan('combatlog:analyzeenemyresolutions', ['dungeon' => $this->dungeon->key, '--mapping-version' => $otherMappingVersion->id])
            ->expectsOutputToContain(sprintf('No mapping version %d', $otherMappingVersion->id))
            ->assertFailed();
    }

    #[Test]
    public function handle_givenNoMappingVersionWhileAGuestCookieOnAnotherGameVersion_analysesTheDefaultGameVersionsMappingVersion(): void
    {
        // Arrange
        $classicEra = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $this->withUnencryptedCookie('game_version', $classicEra->key);
        $this->app['request']->cookies->set('game_version', $classicEra->key);

        try {
            $dungeon               = $this->createDungeon();
            $defaultMappingVersion = $dungeon->mappingVersions()->sole();
            $classicMappingVersion = $this->createMappingVersionForGameVersion($dungeon, $classicEra);

            // Act + Assert
            $this->assertNotSame($defaultMappingVersion->id, $classicMappingVersion->id);
            $this->artisan('combatlog:analyzeenemyresolutions', ['dungeon' => $dungeon->key])
                ->expectsOutputToContain(sprintf('mapping version %d:', $defaultMappingVersion->id))
                ->assertSuccessful();
        } finally {
            unset($_COOKIE['game_version']);
        }
    }

    #[Test]
    public function handle_givenUnknownFormat_returnsFailure(): void
    {
        $this->artisan('combatlog:analyzeenemyresolutions', ['dungeon' => $this->dungeon->key, '--format' => 'xml'])
            ->assertFailed();
    }

    #[Test]
    public function handle_givenFormatMarkdown_outputsTableWithTheGroup(): void
    {
        // Arrange - an enemy id no seeded enemy has, so it forms its own packless group
        $enemyId = $this->getUnusedEnemyId(1);
        $this->createResolutions($enemyId, 6);

        // Act + Assert
        $this->artisan('combatlog:analyzeenemyresolutions', [
            'dungeon'           => $this->dungeon->key,
            '--mapping-version' => $this->mappingVersion->id,
            '--format'          => 'markdown',
        ])
            ->expectsOutputToContain('| # | Verdict | Pack |')
            ->expectsOutputToContain((string)$enemyId)
            ->assertSuccessful();
    }

    #[Test]
    public function handle_givenFormatJsonAndHideLowVolume_leavesLowVolumeGroupsOut(): void
    {
        // Arrange - one route only: low volume
        $enemyId = $this->getUnusedEnemyId(2);
        $this->createResolutions($enemyId, 1);

        // Act
        $exitCode = Artisan::call('combatlog:analyzeenemyresolutions', [
            'dungeon'           => $this->dungeon->key,
            '--mapping-version' => $this->mappingVersion->id,
            '--format'          => 'json',
            '--hide-low-volume' => true,
        ]);
        $output = Artisan::output();

        // Assert - decoded, because the whole document is one written line: an expected and an unexpected substring
        // of the same line only ever check the first
        $this->assertSame(0, $exitCode, $output);
        $result = json_decode($output, true);
        $this->assertIsArray($result, $output);
        $this->assertArrayHasKey('min_route_share', $result);
        /** @var array{data: array<int, array{enemy_ids: array<int, int>}>} $result */
        $this->assertNotContains($enemyId, $this->getGroupEnemyIds($result));
    }

    #[Test]
    public function handle_givenFormatJsonWithoutHideLowVolume_keepsTheLowVolumeGroup(): void
    {
        // Arrange - the same single route as above
        $enemyId = $this->getUnusedEnemyId(3);
        $this->createResolutions($enemyId, 1);

        // Act
        $exitCode = Artisan::call('combatlog:analyzeenemyresolutions', [
            'dungeon'           => $this->dungeon->key,
            '--mapping-version' => $this->mappingVersion->id,
            '--format'          => 'json',
        ]);
        $output = Artisan::output();

        // Assert
        $this->assertSame(0, $exitCode, $output);
        $result = json_decode($output, true);
        $this->assertIsArray($result, $output);
        /** @var array<int, array{enemy_ids: array<int, int>, low_volume: bool}> $data */
        $data   = $result['data'];
        $groups = array_values(array_filter($data, static fn(array $group): bool => in_array($enemyId, $group['enemy_ids'], true)));
        $this->assertCount(1, $groups);
        $this->assertTrue($groups[0]['low_volume']);
    }

    /**
     * @param  array{data: array<int, array{enemy_ids: array<int, int>}>} $result
     * @return array<int, int>
     */
    private function getGroupEnemyIds(array $result): array
    {
        return array_merge(...array_column($result['data'], 'enemy_ids'));
    }

    /**
     * Seeded enemy ids grow with every mapping import, so no fixed id is safe to assume unused.
     */
    private function getUnusedEnemyId(int $offset): int
    {
        return (int)Enemy::query()->max('id') + $offset;
    }

    /**
     * $routeCount resolutions of the same enemy, each on its own route, all engaged the same way off its mapped spot.
     */
    private function createResolutions(int $enemyId, int $routeCount): void
    {
        for ($i = 0; $i < $routeCount; $i++) {
            $this->createdResolutionIds[] = CombatLogRouteEnemyResolution::create([
                'dungeon_route_id'   => 8000 + $i,
                'dungeon_id'         => $this->dungeon->id,
                'floor_id'           => $this->floor->id,
                'mapping_version_id' => $this->mappingVersion->id,
                'npc_id'             => null,
                'enemy_id'           => $enemyId,
                'lat'                => -100.0,
                'lng'                => 150.0,
                'enemy_lat'          => -101.0,
                'enemy_lng'          => 150.0,
                'distance'           => 60,
                'weighted_distance'  => 60,
            ])->id;
        }
    }
}
