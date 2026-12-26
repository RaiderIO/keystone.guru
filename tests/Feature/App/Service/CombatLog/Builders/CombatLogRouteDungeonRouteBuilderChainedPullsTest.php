<?php

namespace Tests\Feature\App\Service\CombatLog\Builders;

use App\Dto\Request\CombatLog\Route\CombatLogRouteRequestDto;
use App\Models\Dungeon;
use App\Models\DungeonKey;
use App\Models\Enemy;
use App\Models\KillZone\KillZone;
use App\Repositories\Interfaces\DungeonRepositoryInterface;
use App\Repositories\Interfaces\EnemyRepositoryInterface;
use App\Repositories\Interfaces\Floor\FloorRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use App\Repositories\Interfaces\SpellRepositoryInterface;
use App\Repositories\Stub\DungeonRoute\DungeonRouteAffixGroupRepository;
use App\Repositories\Stub\DungeonRoute\DungeonRouteRepository;
use App\Repositories\Stub\KillZone\KillZoneEnemyRepository;
use App\Repositories\Stub\KillZone\KillZoneRepository;
use App\Repositories\Stub\KillZone\KillZoneSpellRepository;
use App\Service\CombatLog\Builders\CombatLogRouteDungeonRouteBuilder;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('CombatLog')]
#[Group('DungeonRouteBuilder')]
final class CombatLogRouteDungeonRouteBuilderChainedPullsTest extends PublicTestCase
{
    /** @var float Further from any mapped enemy than an engagement is allowed to be */
    private const float UNMAPPED_INGAME_OFFSET = 100000.0;

    /**
     * @param list<array{engagedAt: float, diedAt: float, resolvable?: bool}> $kills
     * @param list<bool>                                                      $expectedChained
     */
    #[Test]
    #[DataProvider('killTimesProvider')]
    public function build_givenKillTimes_returnsPullsChainedWhereTheLogShowsAnOverlap(array $kills, array $expectedChained): void
    {
        // Arrange
        $builder = $this->createBuilder($this->createCombatLogRoute($kills));

        // Act
        $dungeonRoute = $builder->build();

        // Assert
        $this->assertSame(
            $expectedChained,
            $dungeonRoute->killZones->map(static fn(KillZone $killZone): bool => (bool)$killZone->chained)->values()->all(),
        );
    }

    /**
     * @return array<string, array{list<array{engagedAt: float, diedAt: float, resolvable?: bool}>, list<bool>}> Seconds into the run
     */
    public static function killTimesProvider(): array
    {
        return [
            'engaged before the previous pull died' => [
                [['engagedAt' => 0, 'diedAt' => 20], ['engagedAt' => 15, 'diedAt' => 30]],
                [false, true],
            ],
            'engaged half a second after the previous pull died' => [
                [['engagedAt' => 0, 'diedAt' => 20], ['engagedAt' => 20.5, 'diedAt' => 30]],
                [false, false],
            ],
            'engaged at the moment the previous pull died' => [
                [['engagedAt' => 0, 'diedAt' => 20], ['engagedAt' => 20, 'diedAt' => 30]],
                [false, false],
            ],
            // The second kill is a pull of its own until it completes before the first one, which it then becomes part of
            'measured against the whole of a merged pull' => [
                [
                    ['engagedAt' => 0, 'diedAt' => 100],
                    ['engagedAt' => 80, 'diedAt' => 90],
                    ['engagedAt' => 95, 'diedAt' => 120],
                    ['engagedAt' => 125, 'diedAt' => 140],
                ],
                [false, true, false],
            ],
            'an npc without a mapped enemy does not stretch a pull' => [
                [
                    ['engagedAt' => 0, 'diedAt' => 20],
                    ['engagedAt' => 18, 'diedAt' => 60, 'resolvable' => false],
                    ['engagedAt' => 25, 'diedAt' => 40],
                ],
                [false, false],
            ],
        ];
    }

    /**
     * One kill per given time, each logged at the exact ingame location of a mapped enemy unless it must not resolve.
     *
     * @param list<array{engagedAt: float, diedAt: float, resolvable?: bool}> $kills
     */
    private function createCombatLogRoute(array $kills): CombatLogRouteRequestDto
    {
        $dungeon        = Dungeon::query()->where('key', DungeonKey::ARA_KARA_CITY_OF_ECHOES->value)->firstOrFail();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);

        $enemies = Enemy::query()
            ->with('floor')
            ->where('mapping_version_id', $mappingVersion->id)
            ->whereNull('teeming')
            ->whereIn('npc_id', app(NpcRepositoryInterface::class)->getInUseNpcIds($mappingVersion))
            ->whereRelation('floor', 'facade', false)
            ->whereRelation('npc', 'classification_id', 1)
            ->orderBy('id')
            ->limit(count($kills))
            ->get();
        $this->assertCount(count($kills), $enemies, 'Precondition: the dungeon has an enemy for every kill');

        $coordinatesService = app(CoordinatesServiceInterface::class);
        $start              = Carbon::parse('2026-01-01T12:00:00.000+00:00');
        $formatTime         = static fn(float $seconds): string => $start->copy()
            ->addMilliseconds((int)($seconds * 1000))
            ->format(CombatLogRouteRequestDto::DATE_TIME_FORMAT);

        $npcs = [];
        foreach ($kills as $index => $kill) {
            /** @var Enemy $enemy */
            $enemy    = $enemies->get($index);
            $ingameXY = $coordinatesService->calculateIngameLocationForMapLocation($enemy->getLatLng());
            $offset   = ($kill['resolvable'] ?? true) ? 0.0 : self::UNMAPPED_INGAME_OFFSET;

            $npcs[] = [
                'npcId'     => $enemy->npc_id,
                'spawnUid'  => sprintf('00000000%02d', $index),
                'engagedAt' => $formatTime($kill['engagedAt']),
                'diedAt'    => $formatTime($kill['diedAt']),
                'coord'     => [
                    'x'       => $ingameXY->getX() + $offset,
                    'y'       => $ingameXY->getY(),
                    'uiMapId' => $enemy->floor->ui_map_id,
                ],
            ];
        }

        return CombatLogRouteRequestDto::createFromArray([
            'metadata' => [
                'runId'         => 'chained-pulls',
                'keystoneRunId' => 98765,
                'loggedRunId'   => 87654,
                'period'        => 99,
                'season'        => 'season-test',
                'regionId'      => 2,
                'realmType'     => 'live',
            ],
            'settings' => [
                'temporary'      => true,
                'debugIcons'     => false,
                'mappingVersion' => $mappingVersion->version,
            ],
            'challengeMode' => [
                'start'           => $formatTime(0),
                'end'             => $formatTime(600),
                'success'         => true,
                'durationMs'      => 600000,
                'challengeModeId' => $dungeon->challenge_mode_id,
                'level'           => 10,
                'affixes'         => [],
            ],
            'npcs'   => $npcs,
            'spells' => [],
        ]);
    }

    /**
     * Writes nothing: every write-side repository is a stub.
     */
    private function createBuilder(CombatLogRouteRequestDto $combatLogRoute): CombatLogRouteDungeonRouteBuilder
    {
        return new CombatLogRouteDungeonRouteBuilder(
            app(SeasonServiceInterface::class),
            app(SeasonAffixGroupServiceInterface::class),
            app(CoordinatesServiceInterface::class),
            new DungeonRouteRepository(),
            new DungeonRouteAffixGroupRepository(),
            new KillZoneRepository(),
            new KillZoneEnemyRepository(),
            new KillZoneSpellRepository(),
            app(EnemyRepositoryInterface::class),
            app(NpcRepositoryInterface::class),
            app(SpellRepositoryInterface::class),
            app(FloorRepositoryInterface::class),
            app(DungeonRepositoryInterface::class),
            $combatLogRoute,
        );
    }
}
