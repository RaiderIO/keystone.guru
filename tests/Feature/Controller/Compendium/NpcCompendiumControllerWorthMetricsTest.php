<?php

namespace Tests\Feature\Controller\Compendium;

use App\Models\Dungeon;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcClassification;
use App\Models\Npc\NpcEnemyForces;
use App\Models\Npc\NpcWorthMetric;
use App\Models\Season;
use App\Service\Npc\NpcWorthScoreServiceInterface;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\Fixtures\Traits\GeneratesRetailCompendiumUrls;
use Tests\TestCases\PublicTestCase;

#[Group('Controller')]
#[Group('Compendium')]
#[Group('NpcWorth')]
final class NpcCompendiumControllerWorthMetricsTest extends PublicTestCase
{
    use GeneratesRetailCompendiumUrls;

    use CreatesNpc;

    private Dungeon $dungeon;

    private Season $season;

    /** @var list<int> */
    private array $createdNpcIds = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'keystoneguru.combat_log_worth_observations.metrics.min_runs'              => 5,
            'keystoneguru.combat_log_worth_observations.metrics.score.min_runs_killed' => 3,
        ]);

        $npcWorthScoreService = app(NpcWorthScoreServiceInterface::class);
        $dungeon              = Dungeon::query()
            ->where('active', true)
            ->get()
            ->first(static fn(Dungeon $dungeon) => $dungeon->getCurrentMappingVersionOrDefault(null) !== null
                && $npcWorthScoreService->getSeasonForDungeon($dungeon) !== null);
        $this->assertNotNull($dungeon, 'The seeded test database holds no active dungeon of a season');
        $season = $npcWorthScoreService->getSeasonForDungeon($dungeon);
        $this->assertNotNull($season);
        $this->dungeon = $dungeon;
        $this->season  = $season;
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            NpcWorthMetric::query()->whereIn('npc_id', $this->createdNpcIds)->delete();
            NpcEnemyForces::query()->whereIn('npc_id', $this->createdNpcIds)->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function show_givenMetricsOfTwoBrackets_showsTheComponentsOfEachWithTheirSampleSize(): void
    {
        // Arrange
        $npc = $this->createNpcInDatabase(['name' => 'Test Spineshield Beetle']);
        $this->createMetric($npc, [
            'key_level_min'       => 2,
            'key_level_max'       => 6,
            'run_count'           => 8,
            'runs_killed'         => 6,
            'killed_max_hp'       => 1_000_000,
            'killed_damage_taken' => 2_280_000,
            'engaged_ms'          => 120_000,
            'damage_done'         => 6_000_000,
            'player_deaths'       => 3,
            'casts_started'       => 20,
            'casts_interrupted'   => 19,
            'dispelled'           => 4,
            'purged'              => 0,
            'healing'             => 0,
        ]);
        $this->createMetric($npc, ['key_level_min' => 20, 'key_level_max' => null, 'run_count' => 5, 'runs_killed' => 1]);

        // Act
        $response = $this->get(route('npc.compendium.show', $npc));

        // Assert
        $response->assertOk();
        $response->assertSeeText(__('view_compendium.npc.sections.worth_metrics.title'));
        $response->assertSeeTextInOrder([
            __('view_compendium.npc.sections.worth_metrics.season', ['season' => $this->season->name_long]),
            '+2 to +6',
            '75% (6 of 8)',
            '8',
            '+20 and up',
            '20% (1 of 5)',
            '5',
            __('view_compendium.npc.sections.worth_metrics.components_toggle_show'),
            '+2 to +6',
            '8',
            '2.28x',
            '50.0k/s',
            '3',
            '9.5/min (95%)',
            '2.0/min',
            '+20 and up',
            '5',
        ]);
        $response->assertDontSeeText(__('view_compendium.npc.sections.worth_metrics.header_wipes'));
        // No row has purges or healing, so their columns are left out
        $response->assertDontSeeText(__('view_compendium.npc.sections.worth_metrics.header_purges'));
        $response->assertDontSeeText(__('view_compendium.npc.sections.worth_metrics.header_healing'));
    }

    #[Test]
    public function show_givenAScoredNpc_showsItsScoreAndRatingBesideItsKillRateAndTheComponentsBehindAToggle(): void
    {
        // Arrange
        $dungeon        = $this->dungeon;
        $mappingVersion = $dungeon->getCurrentMappingVersionOrDefault(null);
        $this->assertNotNull($mappingVersion);
        // 1M effective health per unit: 50k per force for the scored NPC, 100k for the other, so the median is 75k
        $npc      = $this->createNpcWithEnemyForces('Test Bribed Guard', $mappingVersion->id, 20);
        $otherNpc = $this->createNpcWithEnemyForces('Test Demon Fly', $mappingVersion->id, 10);
        foreach ([$npc, $otherNpc] as $metricNpc) {
            NpcWorthMetric::factory()->create([
                'season_id'  => $this->season->id,
                'dungeon_id' => $dungeon->id,
                'npc_id'     => $metricNpc->id,
                // A bracket no real row uses, so the test owns its median
                'key_level_min'       => 97,
                'key_level_max'       => 98,
                'run_count'           => 10,
                'runs_seen'           => 10,
                'runs_killed'         => 8,
                'units_engaged'       => 10,
                'units_killed'        => 10,
                'killed_damage_taken' => 10_000_000,
                'damage_done'         => 0,
                'casts_interrupted'   => 0,
                'dispelled'           => 0,
                'purged'              => 0,
                'player_deaths'       => 0,
            ]);
        }

        // Act
        $response = $this->get(route('npc.compendium.show', $npc));

        // Assert
        $response->assertOk();
        $response->assertSeeTextInOrder([
            __('view_compendium.npc.sections.worth_metrics.header_score'),
            __('view_compendium.npc.sections.worth_metrics.header_killed'),
            '+97 to +98',
            '+0.6',
            __('view_compendium.npc.sections.worth_metrics.rating_good'),
            '80% (8 of 10)',
            __('view_compendium.npc.sections.worth_metrics.score_explanation'),
            __('view_compendium.npc.sections.worth_metrics.components_toggle_show'),
            __('view_compendium.npc.sections.worth_metrics.components_toggle_hide'),
            __('view_compendium.npc.sections.worth_metrics.components_value'),
            __('view_compendium.npc.sections.worth_metrics.components_formula'),
            __('view_compendium.npc.sections.worth_metrics.header_value'),
            '+97 to +98',
            '1.50x (50.0k per force)',
            '1.00x',
        ]);
        $response->assertSee(sprintf('data-bs-target="#worth_components_%d"', $dungeon->id), false);
        $response->assertSee(sprintf('id="worth_components_%d" class="collapse"', $dungeon->id), false);
        // The info icon is bound to the last word of its header, so it never wraps onto a line of its own
        $response->assertSee(sprintf(
            '<span class="text-nowrap">%s&nbsp;<i class="fas fa-info-circle"',
            Str::afterLast(__('view_compendium.npc.sections.worth_metrics.header_score'), ' '),
        ), false);
    }

    #[Test]
    public function show_givenABoss_showsItsWipeRate(): void
    {
        // Arrange
        $boss = $this->createNpcInDatabase([
            'name'              => 'Test Queen Wasi',
            'classification_id' => NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_BOSS],
        ]);
        $this->createMetric($boss, ['run_count' => 6, 'runs_killed' => 6, 'boss_attempts' => 8, 'boss_kills' => 6]);

        // Act
        $response = $this->get(route('npc.compendium.show', $boss));

        // Assert
        $response->assertOk();
        $response->assertSeeText(__('view_compendium.npc.sections.worth_metrics.header_wipes'));
        $response->assertSeeText('25% (2 of 8 pulls)');
    }

    #[Test]
    public function show_givenOnlyBracketsBelowTheMinimumSample_hidesTheSection(): void
    {
        // Arrange
        $npc = $this->createNpcInDatabase(['name' => 'Test Venom Leech']);
        $this->createMetric($npc, ['run_count' => 4, 'runs_killed' => 4]);

        // Act
        $response = $this->get(route('npc.compendium.show', $npc));

        // Assert
        $response->assertOk();
        $response->assertSeeText(__('view_compendium.npc.sections.spells.title'));
        $response->assertDontSeeText(__('view_compendium.npc.sections.worth_metrics.title'));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createMetric(Npc $npc, array $attributes): void
    {
        $this->createdNpcIds[] = $npc->id;

        NpcWorthMetric::factory()->create(array_merge([
            'season_id'  => $this->season->id,
            'dungeon_id' => $this->dungeon->id,
            'npc_id'     => $npc->id,
        ], $attributes));
    }

    private function createNpcWithEnemyForces(string $name, int $mappingVersionId, int $enemyForces): Npc
    {
        $npc                   = $this->createNpcInDatabase(['name' => $name]);
        $this->createdNpcIds[] = $npc->id;

        NpcEnemyForces::query()->create([
            'mapping_version_id' => $mappingVersionId,
            'npc_id'             => $npc->id,
            'enemy_forces'       => $enemyForces,
        ]);

        return $npc;
    }
}
