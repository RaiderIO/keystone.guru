<?php

namespace Tests\Feature\App\Service\CombatLog;

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcHealth;
use App\Service\CombatLog\Dtos\DataExtraction\NpcHealthChange;
use App\Service\CombatLog\Dtos\DataExtraction\NpcHealthObservation;
use App\Service\CombatLog\NpcHealthExtractionServiceInterface;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('CombatLog')]
#[Group('NpcHealthExtractionService')]
#[Group(Tier::FULL)]
final class NpcHealthExtractionServiceTest extends PublicTestCase
{
    private NpcHealthExtractionServiceInterface $service;

    private GameVersion $gameVersion;

    private Dungeon $dungeon;

    /** A non-boss NPC of $dungeon that has a real (non-placeholder) health row for $gameVersion */
    private Npc $npc;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->service     = app(NpcHealthExtractionServiceInterface::class);
        $this->gameVersion = GameVersion::getDefaultGameVersion();

        // Any seeded dungeon with a mapped non-boss NPC that carries a real health value will do
        $npcHealth = NpcHealth::query()
            ->where('game_version_id', $this->gameVersion->id)
            ->where('health', '>', NpcHealth::HEALTH_PLACEHOLDER)
            ->whereNull('percentage')
            ->whereHas('npc', static function ($query) {
                $query->whereHas('dungeons')->where('classification_id', '<', 3);
            })
            ->with(['npc.dungeons', 'npc.npcHealths'])
            ->firstOrFail();

        $this->npc     = $npcHealth->npc;
        $this->dungeon = $this->npc->dungeons->firstOrFail();
        $this->assertFalse($this->npc->isBoss());
    }

    #[Test]
    public function compareNpcHealths_givenObservationOfDungeonNpc_reversesTheScalingFactor(): void
    {
        // Arrange - an NPC seen at +2 with twice the health the factor predicts for its stored base
        $existingHealth = $this->npcHealth()->health;
        $factor         = $this->npc->getScalingFactor(2, []);
        $observations   = $this->observations($this->npc->id, 2, (int)round($existingHealth * 2 * $factor));

        // Act
        $changes = $this->service->compareNpcHealths($observations, $this->dungeon, $this->gameVersion);

        // Assert
        $this->assertCount(1, $changes);
        $change = $this->changeFor($changes);
        $this->assertSame($factor, $change->scalingFactor);
        $this->assertEqualsWithDelta($existingHealth * 2, $change->newHealth, 1);
        $this->assertSame($change->newHealth, $change->observedBaseHealth);
        $this->assertFalse($change->isMissing());
        $this->assertFalse($change->isPlaceholder());
        $this->assertEqualsWithDelta(100.0, $change->getDeltaPercent(), 0.01);
        $this->assertFalse($change->shouldWrite(false));
        $this->assertTrue($change->shouldWrite(true));
    }

    #[Test]
    public function compareNpcHealths_givenObservationMatchingTheStoredHealth_isUnchanged(): void
    {
        // Arrange
        $existingHealth = $this->npcHealth()->health;
        $observations   = $this->observations($this->npc->id, 5, (int)round($existingHealth * $this->npc->getScalingFactor(5, [])));

        // Act
        $change = $this->changeFor($this->service->compareNpcHealths($observations, $this->dungeon, $this->gameVersion));

        // Assert
        $this->assertTrue($change->isUnchanged());
        $this->assertFalse($change->shouldWrite(true));
    }

    #[Test]
    public function compareNpcHealths_givenNpcNotInDungeon_ignoresIt(): void
    {
        // Arrange - an NPC id that no dungeon maps
        $observations = $this->observations(999_999_999, 2, 1_000_000);

        // Act
        $changes = $this->service->compareNpcHealths($observations, $this->dungeon, $this->gameVersion);

        // Assert
        $this->assertTrue($changes->isEmpty());
    }

    #[Test]
    public function compareNpcHealths_givenSameNpcAtTwoKeyLevels_usesTheLowestKeyLevel(): void
    {
        // Arrange
        $observations = $this->observations($this->npc->id, 10, 10_000_000)
            ->merge($this->observations($this->npc->id, 2, 1_000_000));

        // Act
        $change = $this->changeFor($this->service->compareNpcHealths($observations, $this->dungeon, $this->gameVersion));

        // Assert
        $this->assertSame(2, $change->observation->keyLevel);
    }

    #[Test]
    public function compareNpcHealths_givenRowWithPercentage_newHealthRoundTripsThroughCalculateHealthForKey(): void
    {
        // Arrange - temporarily give the row a percentage
        $npcHealth = $this->npcHealth();
        $original  = ['health' => $npcHealth->health, 'percentage' => $npcHealth->percentage];

        try {
            $npcHealth->update(['percentage' => 40]);
            $this->refreshNpc();
            $observedMaxHp = 4_000_000;
            $observations  = $this->observations($this->npc->id, 6, $observedMaxHp);

            // Act
            $change = $this->changeFor($this->service->compareNpcHealths($observations, $this->dungeon, $this->gameVersion));

            // Assert - health * 40% * factor must give back what the log showed
            $this->assertSame((int)round($observedMaxHp / $change->scalingFactor), $change->observedBaseHealth);
            $this->assertSame((int)round($change->observedBaseHealth * 100 / 40), $change->newHealth);

            $npcHealth->update(['health' => $change->newHealth]);
            $this->refreshNpc();
            $this->assertEqualsWithDelta($observedMaxHp, $this->npc->calculateHealthForKey($this->gameVersion, 6, []), 3);
        } finally {
            $npcHealth->update($original);
        }
    }

    #[Test]
    public function applyNpcHealths_givenPlaceholderRow_writesWithoutOverwrite(): void
    {
        // Arrange
        $npcHealth = $this->npcHealth();
        $original  = ['health' => $npcHealth->health, 'percentage' => $npcHealth->percentage];

        try {
            $npcHealth->update(['health' => NpcHealth::HEALTH_PLACEHOLDER]);
            $this->refreshNpc();
            $changes = $this->service->compareNpcHealths($this->observations($this->npc->id, 2, 2_140_000), $this->dungeon, $this->gameVersion);
            $this->assertTrue($this->changeFor($changes)->isPlaceholder());

            // Act
            $written = $this->service->applyNpcHealths($changes, $this->gameVersion, false);

            // Assert
            $this->assertSame(1, $written);
            $this->assertSame(
                $this->changeFor($changes)->newHealth,
                $this->storedHealth($this->gameVersion),
            );
        } finally {
            NpcHealth::query()->where('npc_id', $this->npc->id)->where('game_version_id', $this->gameVersion->id)->update($original);
        }
    }

    #[Test]
    public function applyNpcHealths_givenRealRow_writesOnlyWithOverwrite(): void
    {
        // Arrange
        $npcHealth = $this->npcHealth();
        $original  = ['health' => $npcHealth->health, 'percentage' => $npcHealth->percentage];
        $changes   = $this->service->compareNpcHealths($this->observations($this->npc->id, 2, 2_140_000), $this->dungeon, $this->gameVersion);
        $this->assertFalse($this->changeFor($changes)->isUnchanged());

        try {
            // Act
            $writtenWithoutOverwrite = $this->service->applyNpcHealths($changes, $this->gameVersion, false);
            $healthWithoutOverwrite  = $this->storedHealth($this->gameVersion);
            $writtenWithOverwrite    = $this->service->applyNpcHealths($changes, $this->gameVersion, true);
            $healthWithOverwrite     = $this->storedHealth($this->gameVersion);

            // Assert
            $this->assertSame(0, $writtenWithoutOverwrite);
            $this->assertSame($original['health'], $healthWithoutOverwrite);
            $this->assertSame(1, $writtenWithOverwrite);
            $this->assertSame($this->changeFor($changes)->newHealth, $healthWithOverwrite);
        } finally {
            NpcHealth::query()->where('npc_id', $this->npc->id)->where('game_version_id', $this->gameVersion->id)->update($original);
        }
    }

    #[Test]
    public function applyNpcHealths_givenMissingRow_createsIt(): void
    {
        // Arrange - pick a game version the NPC has no row for
        $otherGameVersion = GameVersion::query()->where('id', '!=', $this->gameVersion->id)->firstOrFail();
        $this->assertNull($this->npc->getHealthByGameVersion($otherGameVersion));
        $changes = $this->service->compareNpcHealths($this->observations($this->npc->id, 2, 2_140_000), $this->dungeon, $otherGameVersion);
        $this->assertTrue($this->changeFor($changes)->isMissing());

        try {
            // Act
            $written = $this->service->applyNpcHealths($changes, $otherGameVersion, false);

            // Assert
            $this->assertSame(1, $written);
            $this->assertSame(
                $this->changeFor($changes)->newHealth,
                $this->storedHealth($otherGameVersion),
            );
        } finally {
            NpcHealth::query()->where('npc_id', $this->npc->id)->where('game_version_id', $otherGameVersion->id)->delete();
        }
    }

    #[Test]
    public function applyNpcHealths_givenOnlyTheParentGameVersionsRow_createsTheChildsRowAndLeavesTheParentsAlone(): void
    {
        // Arrange
        $classicEra = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $tbc        = GameVersion::query()->where('key', GameVersion::GAME_VERSION_TBC)->firstOrFail();
        $this->assertSame($classicEra->id, $tbc->parent_game_version_id);
        $this->assertNull($this->storedHealth($classicEra));
        $this->assertNull($this->storedHealth($tbc));

        try {
            NpcHealth::create([
                'npc_id'          => $this->npc->id,
                'game_version_id' => $classicEra->id,
                'health'          => 1_000_000,
                'percentage'      => null,
            ]);
            $this->refreshNpc();
            $changes = $this->service->compareNpcHealths($this->observations($this->npc->id, 2, 2_140_000), $this->dungeon, $tbc);

            // Act
            $written = $this->service->applyNpcHealths($changes, $tbc, false);

            // Assert
            $this->assertTrue($this->changeFor($changes)->isMissing());
            $this->assertSame(1, $written);
            $this->assertSame($this->changeFor($changes)->newHealth, $this->storedHealth($tbc));
            $this->assertSame(1_000_000, $this->storedHealth($classicEra));
        } finally {
            NpcHealth::query()->where('npc_id', $this->npc->id)->whereIn('game_version_id', [$classicEra->id, $tbc->id])->delete();
        }
    }

    #[Test]
    public function applyNpcHealths_givenCuratedNpc_neverWritesEvenWithOverwrite(): void
    {
        // Arrange - a curated NPC's stored health deliberately differs from what the game shows (Murder Row's Infernal
        // is 2.7M against ~205M in game), so an observation that disagrees is expected rather than a correction
        config()->set('keystoneguru.npc.curated_npc_data_npc_ids', [$this->npc->id]);

        $original = $this->storedHealth($this->gameVersion);
        $changes  = $this->service->compareNpcHealths($this->observations($this->npc->id, 6, 2_140_000), $this->dungeon, $this->gameVersion);
        $change   = $this->changeFor($changes);
        $this->assertFalse($change->isUnchanged(), 'The observation must differ from the stored health, or this test proves nothing.');

        try {
            // Act
            $written = $this->service->applyNpcHealths($changes, $this->gameVersion, true);

            // Assert
            $this->assertTrue($change->curated);
            $this->assertFalse($change->shouldWrite(true));
            $this->assertSame(0, $written);
            $this->assertSame($original, $this->storedHealth($this->gameVersion));
        } finally {
            NpcHealth::query()->where('npc_id', $this->npc->id)->where('game_version_id', $this->gameVersion->id)->update(['health' => $original]);
        }
    }

    #[Test]
    public function applyNpcHealths_givenCuratedNpcWithPlaceholderRow_stillDoesNotWrite(): void
    {
        // Arrange - curation beats even the placeholder rule, which normally writes without --overwrite
        config()->set('keystoneguru.npc.curated_npc_data_npc_ids', [$this->npc->id]);

        $npcHealth = $this->npcHealth();
        $original  = ['health' => $npcHealth->health, 'percentage' => $npcHealth->percentage];

        try {
            $npcHealth->update(['health' => NpcHealth::HEALTH_PLACEHOLDER]);
            $this->refreshNpc();
            $changes = $this->service->compareNpcHealths($this->observations($this->npc->id, 6, 2_140_000), $this->dungeon, $this->gameVersion);

            // Act
            $written = $this->service->applyNpcHealths($changes, $this->gameVersion, false);

            // Assert
            $this->assertTrue($this->changeFor($changes)->isPlaceholder());
            $this->assertSame(0, $written);
            $this->assertSame(NpcHealth::HEALTH_PLACEHOLDER, $this->storedHealth($this->gameVersion));
        } finally {
            NpcHealth::query()->where('npc_id', $this->npc->id)->where('game_version_id', $this->gameVersion->id)->update($original);
        }
    }

    #[Test]
    public function getCuratedDataNpcIds_givenTheShippedConfig_holdsEveryDocumentedNpc(): void
    {
        // Arrange - the ids both the MDT import and this service must leave alone, with their reasons in the config
        $expected = [
            211289, // Priory of the Sacred Flame mini boss
            211290, // Priory of the Sacred Flame mini boss
            211291, // Priory of the Sacred Flame mini boss
            238414, // Murder Row, Infernal (#4207)
            133943, // King's Rest, Minion of Zul (#4208)
            138493, // King's Rest, Minion of Zul (#4208)
        ];

        // Act
        $curatedNpcIds = Npc::getCuratedDataNpcIds();

        // Assert
        $this->assertSame($expected, $curatedNpcIds);
    }

    private function npcHealth(): NpcHealth
    {
        $npcHealth = $this->npc->getHealthByGameVersion($this->gameVersion);
        $this->assertNotNull($npcHealth);

        return $npcHealth;
    }

    /**
     * @param Collection<int, NpcHealthChange> $changes
     */
    private function changeFor(Collection $changes): NpcHealthChange
    {
        $change = $changes->get($this->npc->id);
        $this->assertNotNull($change);

        return $change;
    }

    private function refreshNpc(): void
    {
        $this->npc->load('npcHealths');
    }

    private function storedHealth(GameVersion $gameVersion): ?int
    {
        return NpcHealth::query()->where('npc_id', $this->npc->id)->where('game_version_id', $gameVersion->id)->value('health');
    }

    /**
     * @return Collection<string, NpcHealthObservation>
     */
    private function observations(int $npcId, int $keyLevel, int $maxHp): Collection
    {
        $observation = new NpcHealthObservation($npcId, $this->dungeon->id, $keyLevel, []);
        $observation->addSample($maxHp);

        return collect([sprintf('%d-%d', $npcId, $keyLevel) => $observation]);
    }
}
