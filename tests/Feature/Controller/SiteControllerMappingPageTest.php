<?php

namespace Tests\Feature\Controller;

use App\Models\Enemy;
use App\Models\Floor\Floor;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MapObjectTeeming;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\NpcClassification;
use App\Models\Npc\NpcDungeon;
use App\Models\Npc\NpcEnemyForces;
use App\Models\User;
use Database\Factories\FloorFactory;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('SiteController')]
#[Group('GetCurrentMappingVersion')]
#[Group(Tier::FULL)]
final class SiteControllerMappingPageTest extends PublicTestCase
{
    use CreatesDungeon;
    use CreatesNpc;

    #[Test]
    public function mapping_givenUserOnAnotherGameVersionForDungeonMappedInSeveral_countsTheEnemiesOfThatGameVersionsMapping(): void
    {
        // Arrange
        $classicEra  = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $user        = User::factory()->create(['game_version_id' => $classicEra->id]);
        $dungeonName = sprintf('Mapping Page Dungeon %s', uniqid());
        unset($_COOKIE['game_version']);

        try {
            $dungeon               = $this->createDungeon(['active' => true, 'name' => $dungeonName, 'abbreviation' => 'MPD']);
            $floor                 = Floor::query()->where('dungeon_id', $dungeon->id)->sole();
            $classicMappingVersion = MappingVersion::create([
                'game_version_id'       => $classicEra->id,
                'dungeon_id'            => $dungeon->id,
                'version'               => 2,
                'enemy_forces_required' => 100,
                'timer_max_seconds'     => 1800,
                'facade_enabled'        => false,
                'mdt_changes_pending'   => false,
            ]);
            Enemy::factory()->create(['mapping_version_id' => $classicMappingVersion->id, 'floor_id' => $floor->id, 'npc_id' => null]);
            Enemy::factory()->create(['mapping_version_id' => $classicMappingVersion->id, 'floor_id' => $floor->id]);

            // Act
            $response = $this->actingAs($user)->get(route('misc.mapping'));

            // Assert
            $response->assertOk();
            $response->assertSeeInOrder([
                $dungeonName,
                sprintf('%s 1/2 50%%', __('view_misc.mapping.npcs_assigned')),
            ], false);
        } finally {
            $user->delete();
        }
    }

    #[Test]
    public function mapping_givenPartlyMappedDungeon_showsItsAssignedNpcsAndEnemies(): void
    {
        // Arrange
        $dungeonName = sprintf('Mapping Page Dungeon %s', uniqid());
        unset($_COOKIE['game_version']);

        $otherDungeon        = $this->createDungeon(['active' => true, 'name' => 'Mapping Page Other Dungeon', 'abbreviation' => 'MPO']);
        $otherFloor          = Floor::query()->where('dungeon_id', $otherDungeon->id)->sole();
        $dungeon             = $this->createDungeon(['active' => true, 'name' => $dungeonName, 'abbreviation' => 'MPD']);
        $floor               = Floor::query()->where('dungeon_id', $dungeon->id)->sole();
        $mappingVersion      = $dungeon->mappingVersions()->sole();
        $olderMappingVersion = $otherDungeon->mappingVersions()->sole();

        // Known: 0 is a value. Unknown: none at all, and -1 on the newest mapping version whatever an older one says.
        $this->createNpcInDungeon($dungeon->id, [$mappingVersion->id => 0]);
        $this->createNpcInDungeon($dungeon->id, [$olderMappingVersion->id => -1, $mappingVersion->id => 5]);
        $this->createNpcInDungeon($dungeon->id, [$olderMappingVersion->id => -1, $mappingVersion->id => 5]);
        $this->createNpcInDungeon($dungeon->id, [$olderMappingVersion->id => 5, $mappingVersion->id => -1]);
        $this->createNpcInDungeon($dungeon->id, []);
        $this->createNpcInDungeon($dungeon->id, [], NpcClassification::NPC_CLASSIFICATION_BOSS);

        $enemy = ['mapping_version_id' => $mappingVersion->id, 'floor_id' => $floor->id];
        Enemy::factory()->create([...$enemy, 'teeming' => MapObjectTeeming::Visible]);
        Enemy::factory()->create([...$enemy, 'teeming' => MapObjectTeeming::Hidden]);
        Enemy::factory()->count(2)->create([...$enemy, 'npc_id' => null]);
        Enemy::factory()->create([...$enemy, 'floor_id' => $otherFloor->id]);
        Enemy::factory()->create(['mapping_version_id' => $olderMappingVersion->id, 'floor_id' => $floor->id]);
        Enemy::factory()->create(['mapping_version_id' => $olderMappingVersion->id, 'floor_id' => $otherFloor->id, 'teeming' => MapObjectTeeming::Hidden]);

        // Act
        $response = $this->get(route('misc.mapping'));

        // Assert
        $response->assertOk();
        $response->assertSeeInOrder([
            $dungeonName,
            sprintf('%s 3/5 60%%', __('view_misc.mapping.enemy_forces')),
            sprintf('%s 2/4 50%%', __('view_misc.mapping.npcs_assigned')),
        ], false);
        $this->assertTrue($this->isTeemingChecked((string)$response->getContent(), $dungeon->key));
        $this->assertFalse($this->isTeemingChecked((string)$response->getContent(), $otherDungeon->key));
    }

    #[Test]
    public function mapping_givenDungeonWithoutNpcsEnemiesOrMappingVersion_showsZeroes(): void
    {
        // Arrange
        $dungeonName = sprintf('Mapping Page Dungeon %s', uniqid());
        unset($_COOKIE['game_version']);
        $dungeon = $this->createDungeon(['active' => true, 'name' => $dungeonName, 'abbreviation' => 'MPD'], withMappingVersion: false);

        // Act
        $response = $this->get(route('misc.mapping'));

        // Assert
        $response->assertOk();
        $response->assertSeeInOrder([
            $dungeonName,
            sprintf('%s 0/0 0%%', __('view_misc.mapping.enemy_forces')),
            sprintf('%s 0/0 0%%', __('view_misc.mapping.npcs_assigned')),
        ], false);
        $this->assertFalse($this->isTeemingChecked((string)$response->getContent(), $dungeon->key));
    }

    #[Test]
    public function mapping_givenMoreDungeons_runsAsManyQueries(): void
    {
        // Arrange
        unset($_COOKIE['game_version']);
        $classicEra = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        // The first request fills what a request caches for the next
        $this->get(route('misc.mapping'))->assertOk();
        $this->createFilledDungeon($classicEra);
        $queriesBefore = $this->captureMappingPageQueries();

        // Act
        for ($i = 0; $i < 3; ++$i) {
            $this->createFilledDungeon($classicEra);
        }
        $queriesAfter = $this->captureMappingPageQueries();

        // Assert
        $this->assertNotEmpty($queriesBefore);
        $this->assertSame($queriesBefore, $queriesAfter);
    }

    /**
     * An active dungeon with two floors that the default game version does not have, so its mapping version is only
     * found through every fallback.
     */
    private function createFilledDungeon(GameVersion $gameVersion): void
    {
        $dungeon = $this->createDungeon(
            ['active' => true, 'name' => 'Mapping Page Dungeon', 'abbreviation' => 'MPD'],
            mappingVersionAttributes: ['game_version_id' => $gameVersion->id],
        );
        FloorFactory::new()->create(['dungeon_id' => $dungeon->id, 'index' => 2, 'name' => 'Test Floor 2']);
        $mappingVersionId = $dungeon->mappingVersions()->sole()->id;

        $this->createNpcInDungeon($dungeon->id, [$mappingVersionId => 5]);
        foreach (Floor::query()->where('dungeon_id', $dungeon->id)->pluck('id') as $floorId) {
            Enemy::factory()->create(['mapping_version_id' => $mappingVersionId, 'floor_id' => $floorId]);
        }
    }

    /**
     * @param array<int, int> $enemyForcesByMappingVersionId
     */
    private function createNpcInDungeon(
        int    $dungeonId,
        array  $enemyForcesByMappingVersionId,
        string $classification = NpcClassification::NPC_CLASSIFICATION_NORMAL,
    ): void {
        $npc = $this->createNpcInDatabase(['classification_id' => NpcClassification::ALL[$classification]]);
        NpcDungeon::query()->create(['npc_id' => $npc->id, 'dungeon_id' => $dungeonId]);
        foreach ($enemyForcesByMappingVersionId as $mappingVersionId => $enemyForces) {
            NpcEnemyForces::query()->create([
                'npc_id'             => $npc->id,
                'mapping_version_id' => $mappingVersionId,
                'enemy_forces'       => $enemyForces,
            ]);
        }
    }

    /**
     * @return array<int, string> The SQL of every query, with the number of values of an IN list left out.
     */
    private function captureMappingPageQueries(): array
    {
        /** @var array<int, string> $queries */
        $queries = [];
        DB::listen(static function (QueryExecuted $query) use (&$queries): void {
            $queries[] = (string)preg_replace('/ in \([^()]*\)/', ' in (...)', $query->sql);
        });

        $this->get(route('misc.mapping'))->assertOk();

        return $queries;
    }

    private function isTeemingChecked(string $html, string $dungeonKey): bool
    {
        $this->assertSame(1, preg_match(sprintf('/<input[^>]*name="%s_teeming"[^>]*>/', preg_quote($dungeonKey, '/')), $html, $matches));

        return str_contains($matches[0], ' checked');
    }
}
