<?php

namespace Tests\Unit\App\Logic\SimulationCraft;

use App\Logic\SimulationCraft\RaidEventPull;
use App\Logic\SimulationCraft\RaidEventsCollection;
use App\Logic\Structs\IngameXY;
use App\Logic\Structs\LatLng;
use App\Logic\Structs\PathStep;
use App\Models\CharacterClass;
use App\Models\CharacterClassSpecialization;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemy;
use App\Models\Floor\Floor;
use App\Models\GameVersion\GameVersion;
use App\Models\KillZone\KillZone;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcClassification;
use App\Models\Npc\NpcEncounterMechanic;
use App\Models\Npc\NpcEncounterMechanicType;
use App\Models\Npc\NpcHealth;
use App\Models\SimulationCraft\SimulationCraftRaidEventsOptions;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\KillZonePath\KillZonePathServiceInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesSimulationCraftRaidEventsOptions;
use Tests\TestCase;

#[Group('SimulationCraft')]
final class RaidEventsCollectionTest extends TestCase
{
    use CreatesSimulationCraftRaidEventsOptions;

    private const int GAME_VERSION_ID = 1;
    private const int FRIENDLY_NPC_ID = 246409;
    private const int TRASH_NPC_ID    = 900_000_001;

    private const int CLASS_ID_WARRIOR      = 1;
    private const int CLASS_ID_DEATH_KNIGHT = 3;
    private const int CLASS_ID_MAGE         = 4;
    private const int CLASS_ID_PRIEST       = 5;
    private const int CLASS_ID_ROGUE        = 7;
    private const int CLASS_ID_PALADIN      = 10;
    private const int CLASS_ID_DEMON_HUNTER = 12;

    private const int SPEC_BLOOD       = 250;
    private const int SPEC_HOLY_PRIEST = 257;
    private const int SPEC_FIRE        = 63;
    private const int SPEC_HAVOC       = 577;
    private const int SPEC_ARMS        = 71;

    #[Test]
    public function toString_givenAPullOfOnlyFriendlyNpcs_skipsIt(): void
    {
        // Arrange - a friendly NPC only counts as one with the boss of its encounter in the pull; here it is both
        $mechanics = collect([
            new NpcEncounterMechanic(['encounter_id' => 3209, 'type' => NpcEncounterMechanicType::Boss, 'npc_id' => self::FRIENDLY_NPC_ID]),
            new NpcEncounterMechanic(['encounter_id' => 3209, 'type' => NpcEncounterMechanicType::Friendly, 'npc_id' => self::FRIENDLY_NPC_ID]),
        ]);
        $options = $this->makeOptions([
            $this->makeKillZone(1, $this->makeNpc(self::TRASH_NPC_ID, 'Trash')),
            $this->makeKillZone(2, $this->makeNpc(self::FRIENDLY_NPC_ID, "Zul'jarra")),
            $this->makeKillZone(3, $this->makeNpc(self::TRASH_NPC_ID, 'Trash')),
        ]);
        $killZonePathService = $this->createStub(KillZonePathServiceInterface::class);
        $killZonePathService->method('findPathsToKillZones')->willReturn([]);

        $raidEventsCollection = new RaidEventsCollection(
            $this->createStub(CoordinatesServiceInterface::class),
            $killZonePathService,
            $options,
            $mechanics,
        );

        // Act
        $result = $raidEventsCollection->calculateRaidEvents()->toString();

        // Assert
        Assert::assertStringContainsString('raid_events+=/pull,pull=01,', $result);
        Assert::assertStringContainsString('raid_events+=/pull,pull=02,', $result);
        Assert::assertStringNotContainsString('pull=03', $result);
        Assert::assertStringNotContainsString('zuljarra', $result);
    }

    #[Test]
    public function calculateRaidEvents_givenAnEmptyAndAFriendlyOnlyKillZoneInTheMiddle_numbersThePullsWithoutAGap(): void
    {
        // Arrange
        $mechanics = collect([
            new NpcEncounterMechanic(['encounter_id' => 3209, 'type' => NpcEncounterMechanicType::Boss, 'npc_id' => self::FRIENDLY_NPC_ID]),
            new NpcEncounterMechanic(['encounter_id' => 3209, 'type' => NpcEncounterMechanicType::Friendly, 'npc_id' => self::FRIENDLY_NPC_ID]),
        ]);
        $options = $this->makeOptions([
            $this->makeKillZone(1, $this->makeNpc(self::TRASH_NPC_ID, 'Trash')),
            $this->makeKillZone(2),
            $this->makeKillZone(3, $this->makeNpc(self::FRIENDLY_NPC_ID, "Zul'jarra")),
            $this->makeKillZone(4, $this->makeNpc(self::TRASH_NPC_ID, 'Trash')),
            $this->makeKillZone(5, $this->makeNpc(self::TRASH_NPC_ID, 'Trash')),
        ]);
        $killZonePathService = $this->createStub(KillZonePathServiceInterface::class);
        $killZonePathService->method('findPathsToKillZones')->willReturn([]);

        $raidEventsCollection = new RaidEventsCollection(
            $this->createStub(CoordinatesServiceInterface::class),
            $killZonePathService,
            $options,
            $mechanics,
        );

        // Act
        $result = $raidEventsCollection->calculateRaidEvents();

        // Assert
        preg_match_all('/^raid_events\+=\/pull,pull=(\d+),/m', $result->toString(), $matches);
        Assert::assertSame(['01', '02', '03'], $matches[1]);
        Assert::assertSame(
            [1, 4, 5],
            $result->getRaidEventPulls()->map(static fn(RaidEventPull $raidEventPull): int => $raidEventPull->getPullIndex())->all(),
        );
    }

    #[Test]
    public function toString_givenAPartyWithThreeDamageDealers_letsSimulationCraftAddTwoOfThem(): void
    {
        // Arrange
        $options = $this->makeOptions([$this->makeKillZone(1, $this->makeNpc(self::TRASH_NPC_ID, 'Trash'))], 27);
        $this->setParty($options, [
            $this->makeSpecialization(self::SPEC_BLOOD, self::CLASS_ID_DEATH_KNIGHT),
            $this->makeSpecialization(self::SPEC_HOLY_PRIEST, self::CLASS_ID_PRIEST),
            $this->makeSpecialization(self::SPEC_FIRE, self::CLASS_ID_MAGE),
            $this->makeSpecialization(self::SPEC_HAVOC, self::CLASS_ID_DEMON_HUNTER),
            $this->makeSpecialization(self::SPEC_ARMS, self::CLASS_ID_WARRIOR),
        ]);

        // Act
        $result = $this->makeRaidEventsCollection($options)->calculateRaidEvents()->toString();

        // Assert
        Assert::assertMatchesRegularExpression('/^single_actor_batch=0$/m', $result);
        Assert::assertMatchesRegularExpression('/^dungeon_route_simple_dps_members=2$/m', $result);
        Assert::assertMatchesRegularExpression('/^keystone_pct_hp=27$/m', $result);
        Assert::assertStringNotContainsString('single_actor_batch=1', $result);
    }

    #[Test]
    public function getSimpleDpsMembers_givenTwoMembersOfOneClassAndOneSpecialization_countsBoth(): void
    {
        // Arrange - every mage deals damage, so the one without a specialization counts as well
        $options = $this->makeOptions([$this->makeKillZone(1, $this->makeNpc(self::TRASH_NPC_ID, 'Trash'))], 27);
        $this->setParty(
            $options,
            [
                $this->makeSpecialization(self::SPEC_FIRE, self::CLASS_ID_MAGE),
                $this->makeSpecialization(self::SPEC_HAVOC, self::CLASS_ID_DEMON_HUNTER),
            ],
            [
                $this->makeClass(self::CLASS_ID_MAGE, CharacterClass::CHARACTER_CLASS_MAGE),
                $this->makeClass(self::CLASS_ID_MAGE, CharacterClass::CHARACTER_CLASS_MAGE),
                $this->makeClass(self::CLASS_ID_DEMON_HUNTER, CharacterClass::CHARACTER_CLASS_DEMON_HUNTER),
            ],
        );

        // Act
        $result = $this->makeRaidEventsCollection($options)->calculateRaidEvents()->getSimpleDpsMembers();

        // Assert
        Assert::assertSame(2, $result);
    }

    #[Test]
    public function toString_givenARouteWithoutAParty_simulatesThePlayerAlone(): void
    {
        // Arrange
        $options = $this->makeOptions([$this->makeKillZone(1, $this->makeNpc(self::TRASH_NPC_ID, 'Trash'))], 27);

        // Act
        $result = $this->makeRaidEventsCollection($options)->calculateRaidEvents()->toString();

        // Assert
        Assert::assertMatchesRegularExpression('/^single_actor_batch=1$/m', $result);
        Assert::assertStringNotContainsString('dungeon_route_simple_dps_members', $result);
        Assert::assertStringNotContainsString('keystone_pct_hp', $result);
    }

    #[Test]
    public function toString_givenAPartyAndAHealthPercentageAboveForty_simulatesThePlayerAlone(): void
    {
        // Arrange
        $options = $this->makeOptions([$this->makeKillZone(1, $this->makeNpc(self::TRASH_NPC_ID, 'Trash'))], 41);
        $this->setParty($options, [
            $this->makeSpecialization(self::SPEC_FIRE, self::CLASS_ID_MAGE),
            $this->makeSpecialization(self::SPEC_HAVOC, self::CLASS_ID_DEMON_HUNTER),
            $this->makeSpecialization(self::SPEC_ARMS, self::CLASS_ID_WARRIOR),
        ]);

        // Act
        $result = $this->makeRaidEventsCollection($options)->calculateRaidEvents()->toString();

        // Assert
        Assert::assertMatchesRegularExpression('/^single_actor_batch=1$/m', $result);
        Assert::assertStringNotContainsString('dungeon_route_simple_dps_members', $result);
    }

    #[Test]
    public function getSimpleDpsMembers_givenTanksHealersAndAClassWithoutSpecialization_countsOnlyTheOtherDamageDealers(): void
    {
        // Arrange - Fire Mage and a Rogue without a specialization deal damage; the Mage class is the Fire Mage's
        $options = $this->makeOptions([$this->makeKillZone(1, $this->makeNpc(self::TRASH_NPC_ID, 'Trash'))], 27);
        $this->setParty($options, [
            $this->makeSpecialization(self::SPEC_BLOOD, self::CLASS_ID_DEATH_KNIGHT),
            $this->makeSpecialization(self::SPEC_HOLY_PRIEST, self::CLASS_ID_PRIEST),
            $this->makeSpecialization(self::SPEC_FIRE, self::CLASS_ID_MAGE),
        ], [
            $this->makeClass(self::CLASS_ID_DEATH_KNIGHT, CharacterClass::CHARACTER_CLASS_DEATH_KNIGHT),
            $this->makeClass(self::CLASS_ID_PRIEST, CharacterClass::CHARACTER_CLASS_PRIEST),
            $this->makeClass(self::CLASS_ID_MAGE, CharacterClass::CHARACTER_CLASS_MAGE),
            $this->makeClass(self::CLASS_ID_ROGUE, CharacterClass::CHARACTER_CLASS_ROGUE),
            $this->makeClass(self::CLASS_ID_PALADIN, CharacterClass::CHARACTER_CLASS_PALADIN),
        ]);

        // Act
        $result = $this->makeRaidEventsCollection($options)->calculateRaidEvents();

        // Assert
        Assert::assertSame(1, $result->getSimpleDpsMembers());
    }

    /**
     * @param list<bool>   $chained          The flag of each pull.
     * @param list<int>    $emptyPullIndexes
     * @param list<string> $expectedDelays
     */
    #[Test]
    #[DataProvider('chainedPullsProvider')]
    public function toString_givenChainedPulls_returnsNoDelayForThePullsThatChainIntoAnother(array $chained, array $emptyPullIndexes, array $expectedDelays): void
    {
        // Arrange - every pull is a walk of 70 yards at 7 yards per second away from the one before it
        config([
            'keystoneguru.character.default_movement_speed_yards_second'     => 7,
            'keystoneguru.simulationcraft.travel.drift_fraction_after_trash' => 0,
            'keystoneguru.simulationcraft.travel.overhead_seconds'           => 1,
        ]);
        $killZones = [];
        $paths     = [];
        foreach ($chained as $i => $isChained) {
            $killZone          = $this->makeKillZone($i + 1, in_array($i + 1, $emptyPullIndexes, true) ? null : $this->makeNpc(self::TRASH_NPC_ID, 'Trash'));
            $killZone->chained = $isChained;
            $killZones[]       = $killZone;

            $floor                = new Floor();
            $floor->id            = 1;
            $paths[$killZone->id] = [new PathStep(new LatLng(0, 0, $floor)), new PathStep(new LatLng(0, 7, $floor))];
        }
        $coordinatesService = $this->createStub(CoordinatesServiceInterface::class);
        $coordinatesService->method('calculateIngameLocationForMapLocation')->willReturn(new IngameXY());
        $coordinatesService->method('distanceBetweenPoints')->willReturn(70.0);
        $killZonePathService = $this->createStub(KillZonePathServiceInterface::class);
        $killZonePathService->method('findPathsToKillZones')->willReturn($paths);

        // Act
        $result = new RaidEventsCollection($coordinatesService, $killZonePathService, $this->makeOptions($killZones))
            ->calculateRaidEvents()
            ->toString();

        // Assert
        preg_match_all('/^raid_events\+=\/pull,.*delay=(\d+),/m', $result, $matches);
        Assert::assertSame($expectedDelays, $matches[1]);
    }

    /**
     * @return array<string, array{list<bool>, list<int>, list<string>}>
     */
    public static function chainedPullsProvider(): array
    {
        return [
            'no chained pulls'                                       => [[false, false, false], [], ['010', '011', '011']],
            'a chained pull in the middle'                           => [[false, true, false], [], ['010', '000', '011']],
            'a chained first pull is still walked to'                => [[true, false], [], ['010', '011']],
            'chained into an empty first pull'                       => [[false, true, false], [1], ['010', '011']],
            'chained into an empty pull that is not chained itself'  => [[false, false, true], [2], ['010', '011']],
            'chained into an empty pull that is chained itself'      => [[false, true, true], [2], ['010', '000']],
            'not chained into an empty pull that is chained itself'  => [[false, true, false], [2], ['010', '011']],
            'chained behind two empty pulls of which one is chained' => [[false, false, true, true], [2, 3], ['010', '011']],
        ];
    }

    /**
     * @param list<KillZone> $killZones
     */
    private function makeOptions(array $killZones, int $hpPercent = 100): SimulationCraftRaidEventsOptions
    {
        $gameVersion     = new GameVersion();
        $gameVersion->id = self::GAME_VERSION_ID;
        $mappingVersion  = new MappingVersion();
        $mappingVersion->setRelation('gameVersion', $gameVersion);
        $dungeonRoute        = new DungeonRoute();
        $dungeonRoute->title = 'Route';
        $dungeonRoute->setRelation('mappingVersion', $mappingVersion);
        $dungeonRoute->setRelation('killZones', new EloquentCollection($killZones));
        $dungeonRoute->setRelation('specializations', new EloquentCollection());
        $dungeonRoute->setRelation('classes', new EloquentCollection());

        $options = $this->createSimulationCraftRaidEventsOptions([
            'key_level'                   => 16,
            'affix'                       => SimulationCraftRaidEventsOptions::AFFIX_FORTIFIED,
            'hp_percent'                  => $hpPercent,
            'raid_buffs_mask'             => 0,
            'simulate_bloodlust_per_pull' => '',
            'use_mounts'                  => false,
        ]);
        $options->setRelation('dungeonRoute', $dungeonRoute);

        return $options;
    }

    private function makeRaidEventsCollection(SimulationCraftRaidEventsOptions $options): RaidEventsCollection
    {
        $killZonePathService = $this->createStub(KillZonePathServiceInterface::class);
        $killZonePathService->method('findPathsToKillZones')->willReturn([]);

        return new RaidEventsCollection(
            $this->createStub(CoordinatesServiceInterface::class),
            $killZonePathService,
            $options,
        );
    }

    /**
     * @param list<CharacterClassSpecialization> $specializations
     * @param list<CharacterClass>               $classes
     */
    private function setParty(SimulationCraftRaidEventsOptions $options, array $specializations, array $classes = []): void
    {
        $options->dungeonRoute->setRelation('specializations', new EloquentCollection($specializations));
        $options->dungeonRoute->setRelation('classes', new EloquentCollection($classes));
    }

    private function makeSpecialization(int $specializationId, int $characterClassId): CharacterClassSpecialization
    {
        return new CharacterClassSpecialization([
            'specialization_id'  => $specializationId,
            'character_class_id' => $characterClassId,
        ]);
    }

    private function makeClass(int $id, string $key): CharacterClass
    {
        $characterClass     = new CharacterClass(['key' => $key]);
        $characterClass->id = $id;

        return $characterClass;
    }

    private function makeKillZone(int $index, ?Npc $npc = null): KillZone
    {
        $enemies = [];
        if ($npc !== null) {
            $enemy         = new Enemy();
            $enemy->npc_id = $npc->id;
            $enemy->setRelation('npc', $npc);
            $enemies[] = $enemy;
        }

        $killZone        = new KillZone();
        $killZone->id    = $index;
        $killZone->index = $index;
        $killZone->setRelation('enemies', new EloquentCollection($enemies));

        return $killZone;
    }

    private function makeNpc(int $id, string $name): Npc
    {
        $npc                    = new Npc();
        $npc->id                = $id;
        $npc->name              = $name;
        $npc->classification_id = NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_NORMAL];

        $npcHealth                  = new NpcHealth();
        $npcHealth->game_version_id = self::GAME_VERSION_ID;
        $npcHealth->health          = 1_000_000;
        $npc->setRelation('npcHealths', new EloquentCollection([$npcHealth]));

        return $npc;
    }
}
