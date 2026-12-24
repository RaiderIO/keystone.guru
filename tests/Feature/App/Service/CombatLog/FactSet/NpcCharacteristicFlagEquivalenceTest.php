<?php

namespace Tests\Feature\App\Service\CombatLog\FactSet;

use App\Models\Characteristic;
use App\Models\CombatLog\CombatLogEncounterObservation;
use App\Models\CombatLog\CombatLogNpcCharacteristicObservation;
use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogNpcEventType;
use App\Models\CombatLog\CombatLogNpcWorthObservation;
use App\Models\CombatLog\CombatLogPullObservation;
use App\Models\CombatLog\CombatLogSpellEvent;
use App\Models\CombatLog\CombatLogSpellPropertyObservation;
use App\Models\CombatLog\CombatLogWalkGraphContribution;
use App\Models\GameVersion\GameVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcAggressiveness;
use App\Models\Npc\NpcCharacteristic;
use App\Models\Npc\NpcClassification;
use App\Models\Npc\NpcDungeon;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellCategory;
use App\Models\Spell\SpellDungeon;
use App\Models\Spell\SpellEffect;
use App\Models\Spell\SpellMechanic;
use App\Repositories\Interfaces\CombatLog\ParsedCombatLogRepositoryInterface;
use App\Repositories\Swoole\SpellRepositorySwoole;
use App\Service\CombatLog\CombatLogAffixGroupResolver;
use App\Service\CombatLog\CombatLogDataExtractionService;
use App\Service\CombatLog\CombatLogGameVersionResolver;
use App\Service\CombatLog\CombatLogServiceInterface;
use App\Service\CombatLog\DataExtractors\CreateMissingNpcDataExtractor;
use App\Service\CombatLog\DataExtractors\DataExtractorInterface;
use App\Service\CombatLog\DataExtractors\FixedDataExtractorFactory;
use App\Service\CombatLog\DataExtractors\NpcCharacteristicDataExtractor;
use App\Service\CombatLog\DataExtractors\SpellDataExtractor;
use App\Service\CombatLog\DataExtractors\SpellPropertyObservationBuffer;
use App\Service\CombatLog\DataExtractors\SpellPropertyObservationFlushDataExtractor;
use App\Service\CombatLog\FactSet\CreateMissingNpcFactsPersister;
use App\Service\CombatLog\FactSet\FactSet;
use App\Service\CombatLog\FactSet\FactSetApplier;
use App\Service\CombatLog\FactSet\FactSetCreateMissingNpcDataExtractor;
use App\Service\CombatLog\FactSet\FactSetNpcCharacteristicDataExtractor;
use App\Service\CombatLog\FactSet\FactSetProcessInterface;
use App\Service\CombatLog\FactSet\FactSetReference;
use App\Service\CombatLog\FactSet\FactSetReferenceFactory;
use App\Service\CombatLog\FactSet\FactSetSpellDataDataExtractor;
use App\Service\CombatLog\FactSet\FactSetSubprocessDataExtractor;
use App\Service\CombatLog\FactSet\Logging\FactSetSubprocessDataExtractorLoggingInterface;
use App\Service\CombatLog\FactSet\NpcCharacteristicFactsPersister;
use App\Service\CombatLog\FactSet\SpellDataFactsPersister;
use App\Service\CombatLog\Logging\CombatLogDataExtractionServiceLoggingInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * One synthetic combat log, applied once with the facts subprocess flag off (the per-line PHP extractors) and once
 * with it on (the committed Rust facts), each into the same clean state: every NpcCharacteristic row, observation and
 * event, and the result's counters, must come out the same.
 *
 * Spell 950_0NN proves characteristic NN and lands on NPC 940_0NN, so every characteristic is covered and a swapped
 * mapping lands on the wrong NPC.
 */
#[Group('CombatLog')]
#[Group('NpcCharacteristicDataExtractor')]
#[Group(Tier::FULL)]
final class NpcCharacteristicFlagEquivalenceTest extends PublicTestCase
{
    use CreatesDungeon;

    private const string FIXTURE = 'rust/ingest/tests/fixtures/npccharacteristic_aura_sightings';

    private const array NPC_ID_RANGE = [940_000, 940_099];

    private const array SPELL_ID_RANGE = [950_000, 950_999];

    private const int BOSS_NPC_ID = 940_040;

    private const int INCONCLUSIVE_NPC_ID = 940_041;

    private const int UNKNOWN_NPC_ID = 940_042;

    private const int STUNNED_NPC_ID = 940_043;

    /**
     * Per characteristic, a spell-level mechanic or (for those without one) an aura type that proves it.
     *
     * @var array<string, SpellMechanic|int>
     */
    private const array EVIDENCE = [
        Characteristic::CHARACTERISTIC_TAUNT           => 11,
        Characteristic::CHARACTERISTIC_INCAPACITATE    => SpellMechanic::Incapacitated,
        Characteristic::CHARACTERISTIC_SUBJUGATE_DEMON => SpellMechanic::Charmed,
        Characteristic::CHARACTERISTIC_CONTROL_UNDEAD  => SpellMechanic::Charmed,
        Characteristic::CHARACTERISTIC_SILENCE         => SpellMechanic::Silenced,
        Characteristic::CHARACTERISTIC_KNOCK           => 0,
        Characteristic::CHARACTERISTIC_GRIP            => SpellMechanic::Gripped,
        Characteristic::CHARACTERISTIC_SHACKLE_UNDEAD  => SpellMechanic::Shackled,
        Characteristic::CHARACTERISTIC_MIND_CONTROL    => SpellMechanic::Charmed,
        Characteristic::CHARACTERISTIC_POLYMORPH       => SpellMechanic::Polymorphed,
        Characteristic::CHARACTERISTIC_ROOT            => SpellMechanic::Rooted,
        Characteristic::CHARACTERISTIC_FEAR            => SpellMechanic::Fleeing,
        Characteristic::CHARACTERISTIC_BANISH          => SpellMechanic::Banished,
        Characteristic::CHARACTERISTIC_DISORIENT       => SpellMechanic::Disoriented,
        Characteristic::CHARACTERISTIC_REPENTANCE      => SpellMechanic::Incapacitated,
        Characteristic::CHARACTERISTIC_IMPRISON        => SpellMechanic::Sapped,
        Characteristic::CHARACTERISTIC_SAP             => SpellMechanic::Sapped,
        Characteristic::CHARACTERISTIC_STUN            => SpellMechanic::Stunned,
        Characteristic::CHARACTERISTIC_SLOW            => SpellMechanic::Snared,
        Characteristic::CHARACTERISTIC_SLEEP_WALK      => SpellMechanic::Asleep,
        Characteristic::CHARACTERISTIC_SCARE_BEAST     => SpellMechanic::Fleeing,
        Characteristic::CHARACTERISTIC_HIBERNATE       => SpellMechanic::Asleep,
        Characteristic::CHARACTERISTIC_TURN_EVIL       => SpellMechanic::Turned,
        Characteristic::CHARACTERISTIC_MIND_SOOTHE     => 91,
    ];

    private string $logPath;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['keystoneguru.combat_log_staleness.event_density_gate_enabled' => false]);

        $logPath = tempnam(sys_get_temp_dir(), 'npccharacteristic-equivalence-');
        $this->assertIsString($logPath);
        $this->logPath = $logPath;
        copy(base_path(sprintf('%s.txt', self::FIXTURE)), $this->logPath);

        $this->cleanUpTestData();
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            $this->cleanUpTestData();
            unlink($this->logPath);
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    #[DataProvider('gameVersionProvider')]
    public function extractData_givenTheSameLogWithTheFlagOffAndOn_writesTheSameRows(bool $withMappingVersion, ?string $expectedGameVersionKey): void
    {
        // Arrange - the fixture's synthetic dungeon 1
        $dungeonIds = [
            1 => $this->createDungeon(['challenge_mode_id' => 9001, 'map_id' => 9101, 'zone_id' => 9101], withMappingVersion: $withMappingVersion)->id,
            2 => $this->createDungeon(['challenge_mode_id' => 9002, 'map_id' => 9102, 'zone_id' => 9102], withMappingVersion: $withMappingVersion)->id,
        ];
        Carbon::setTestNow('2026-12-15 12:00:00');

        // Act
        $flagOff = $this->extract(false, $dungeonIds);
        $this->cleanUpTestData();
        $flagOn = $this->extract(true, $dungeonIds);

        // Assert
        $this->assertSame($flagOff, $flagOn);
        $created = [];
        foreach (Characteristic::ALL as $characteristicId) {
            $created[] = [940_000 + $characteristicId, $characteristicId];
        }

        $this->assertSame(
            [...$created, [self::STUNNED_NPC_ID, Characteristic::ALL[Characteristic::CHARACTERISTIC_STUN]]],
            array_map(static fn(array $row) => [$row['npc_id'], $row['characteristic_id']], $flagOn['npc_characteristics']),
        );
        $this->assertSame(
            [...$created, [self::STUNNED_NPC_ID, Characteristic::ALL[Characteristic::CHARACTERISTIC_STUN]]],
            array_map(static fn(array $row) => [$row['npc_id'], $row['characteristic_id']], $flagOn['observations']),
        );
        $characteristicEvents = array_values(array_filter($flagOn['npc_events'], static fn(array $row) => $row['event_type'] === CombatLogNpcEventType::CharacteristicAdded->value));
        $this->assertSame(array_column($created, 0), array_column($characteristicEvents, 'npc_id'));
        $this->assertSame(
            array_fill(0, count($created), $expectedGameVersionKey === null ? null : GameVersion::ALL[$expectedGameVersionKey]),
            array_column($characteristicEvents, 'game_version_id'),
        );
        $this->assertSame(24, $flagOn['result']['createdNpcCharacteristics']);
        $this->assertNotContains(self::UNKNOWN_NPC_ID, array_column($flagOn['npcs'], 'id'));
    }

    /**
     * @return array<string, array{bool, string|null}>
     */
    public static function gameVersionProvider(): array
    {
        return [
            // The default game version is Retail, the one candidate of the fixture's Retail project that maps them
            'dungeons mapped in Retail' => [true, GameVersion::GAME_VERSION_RETAIL],
            // Nothing tells the Retail project's candidates apart
            'dungeons mapped in no game version' => [false, null],
        ];
    }

    /**
     * @param  array<int, int>                         $dungeonIds fixture dungeon id => dungeon id
     * @return array<string, array<int|string, mixed>>
     */
    private function extract(bool $factsSubprocess, array $dungeonIds): array
    {
        $this->createNpcsAndSpells();
        $reference         = FactSetReference::fromJson((string)file_get_contents(base_path(sprintf('%s/reference.json', dirname(self::FIXTURE)))));
        $observationBuffer = new SpellPropertyObservationBuffer();
        if ($factsSubprocess) {
            $factSetExtractor = new FactSetSubprocessDataExtractor(
                $this->createCommittedFactsProcess($dungeonIds),
                app(FactSetReferenceFactory::class),
                app(FactSetApplier::class),
                app(CombatLogAffixGroupResolver::class),
                app(CombatLogServiceInterface::class),
                $this->createStubPublic(FactSetSubprocessDataExtractorLoggingInterface::class),
                app(CombatLogGameVersionResolver::class),
            );
            $extractors = [
                new FactSetCreateMissingNpcDataExtractor($factSetExtractor),
                new FactSetSpellDataDataExtractor($factSetExtractor, $observationBuffer),
                new FactSetNpcCharacteristicDataExtractor($factSetExtractor, new SpellRepositorySwoole(), app(NpcCharacteristicFactsPersister::class)),
                $factSetExtractor,
            ];
        } else {
            $extractors = [
                new CreateMissingNpcDataExtractor(app(CreateMissingNpcFactsPersister::class), $reference),
                new SpellDataExtractor(app(SpellDataFactsPersister::class), $observationBuffer, $reference),
                new NpcCharacteristicDataExtractor(new SpellRepositorySwoole()),
            ];
        }

        /** @var Collection<int, DataExtractorInterface> $extractorCollection */
        $extractorCollection = collect([...$extractors, new SpellPropertyObservationFlushDataExtractor($observationBuffer)]);
        $result              = new CombatLogDataExtractionService(
            app(CombatLogServiceInterface::class),
            app(CombatLogAffixGroupResolver::class),
            app(ParsedCombatLogRepositoryInterface::class),
            $this->createStubPublic(CombatLogDataExtractionServiceLoggingInterface::class),
            new FixedDataExtractorFactory($extractorCollection),
            app(CombatLogGameVersionResolver::class),
        )->extractData($this->logPath, true);

        $this->assertNotNull($result);

        return [
            'result'              => $result->toArray(),
            'npc_characteristics' => $this->rows(NpcCharacteristic::query()->toBase()->whereBetween('npc_id', self::NPC_ID_RANGE)->orderBy('npc_id')->orderBy('characteristic_id')->get(['npc_id', 'characteristic_id'])),
            'observations'        => $this->rows(CombatLogNpcCharacteristicObservation::query()->toBase()->whereBetween('npc_id', self::NPC_ID_RANGE)->orderBy('npc_id')->orderBy('characteristic_id')->get(['npc_id', 'characteristic_id', 'observed_on', 'combat_log_path', 'created_at', 'updated_at'])),
            'npc_events'          => $this->rows(CombatLogNpcEvent::query()->toBase()->where('combat_log_path', $this->logPath)->orderBy('npc_id')->orderBy('model_id')->get(['npc_id', 'event_type', 'model_class', 'model_id', 'game_version_id'])),
            'npcs'                => $this->rows(Npc::query()->toBase()->whereBetween('id', self::NPC_ID_RANGE)->orderBy('id')->get(['id', 'classification_id'])),
        ];
    }

    private function createNpcsAndSpells(): void
    {
        foreach (Characteristic::ALL as $characteristicId) {
            $this->createNpc(940_000 + $characteristicId);
        }

        foreach ([940_030, self::INCONCLUSIVE_NPC_ID, self::STUNNED_NPC_ID, 940_044, 940_045, 940_050, 940_051, 940_052] as $npcId) {
            $this->createNpc($npcId);
        }

        $this->createNpc(self::BOSS_NPC_ID, NpcClassification::NPC_CLASSIFICATION_BOSS);
        NpcCharacteristic::create(['npc_id' => self::STUNNED_NPC_ID, 'characteristic_id' => Characteristic::ALL[Characteristic::CHARACTERISTIC_STUN]]);

        foreach (self::EVIDENCE as $characteristicKey => $evidence) {
            $characteristicId = Characteristic::ALL[$characteristicKey];
            $this->createSpell(950_000 + $characteristicId, $characteristicId, $evidence);
        }

        // A second taunt on the first NPC, and a slow without any evidence
        $this->createSpell(950_101, Characteristic::ALL[Characteristic::CHARACTERISTIC_TAUNT], 11);
        $this->createSpell(950_200, Characteristic::ALL[Characteristic::CHARACTERISTIC_SLOW], null);
    }

    private function createNpc(int $npcId, string $classificationKey = NpcClassification::NPC_CLASSIFICATION_NORMAL): void
    {
        Npc::create([
            'id'                => $npcId,
            'classification_id' => NpcClassification::ALL[$classificationKey],
            'npc_type_id'       => 1,
            'npc_class_id'      => 1,
            'display_id'        => null,
            'name'              => 'Synthetic Foe',
            'aggressiveness'    => NpcAggressiveness::Aggressive,
            'dangerous'         => 0,
            'truesight'         => 0,
        ]);
    }

    /**
     * @param SpellMechanic|int|null $evidence the spell's mechanic, or the aura type of its one aura effect
     */
    private function createSpell(int $spellId, int $characteristicId, SpellMechanic|int|null $evidence): void
    {
        Spell::create([
            'id'                => $spellId,
            'game_version_id'   => 1,
            'category'          => SpellCategory::Unknown->translationKey(),
            'dispel_type'       => '',
            'mechanic'          => $evidence instanceof SpellMechanic ? $evidence->translationKey() : '',
            'icon_name'         => '',
            'name'              => 'Synthetic Spell',
            'schools_mask'      => 1,
            'miss_types_mask'   => 0,
            'aura'              => false,
            'debuff'            => false,
            'cast_time'         => 0,
            'duration'          => 0,
            'selectable'        => false,
            'hidden_on_map'     => false,
            'characteristic_id' => $characteristicId,
            'is_pvp_talent'     => false,
        ]);

        if (is_int($evidence)) {
            SpellEffect::create([
                'spell_id'      => $spellId,
                'effect_index'  => 0,
                'effect_type'   => 6,
                'aura_type'     => $evidence,
                'base_points'   => 0,
                'variance'      => 0,
                'period_ms'     => 0,
                'chain_targets' => 0,
                'radius'        => 0,
                'max_radius'    => 0,
            ]);
        }
    }

    /**
     * The committed Rust facts of the fixture, with its synthetic dungeon ids replaced.
     *
     * @param array<int, int> $dungeonIds fixture dungeon id => dungeon id
     */
    private function createCommittedFactsProcess(array $dungeonIds): FactSetProcessInterface
    {
        return new class(base_path(sprintf('%s.facts.json', self::FIXTURE)), $dungeonIds) implements FactSetProcessInterface {
            /**
             * @param array<int, int> $dungeonIds
             */
            public function __construct(private readonly string $factsPath, private readonly array $dungeonIds)
            {
            }

            public function extract(string $filePath, FactSetReference $reference, ?int $runKeyLevel, ?array $runAffixIds): FactSet
            {
                // Decoded as objects, so an empty map stays one when re-encoded
                $facts = json_decode((string)file_get_contents($this->factsPath), false, 512, JSON_THROW_ON_ERROR);
                if (!$facts instanceof \stdClass) {
                    throw new \UnexpectedValueException('The committed facts are not an object');
                }

                return FactSet::fromJson(json_encode($this->withDungeonIds($facts), JSON_THROW_ON_ERROR));
            }

            private function withDungeonIds(mixed $value): mixed
            {
                if (is_array($value)) {
                    return array_map($this->withDungeonIds(...), $value);
                }

                if ($value instanceof \stdClass) {
                    foreach (get_object_vars($value) as $key => $item) {
                        $value->{$key} = $key === 'dungeon_id' && is_int($item) ? $this->dungeonIds[$item] : $this->withDungeonIds($item);
                    }
                }

                return $value;
            }
        };
    }

    /**
     * @param  iterable<object>   $rows
     * @return list<array<mixed>>
     */
    private function rows(iterable $rows): array
    {
        $result = [];
        foreach ($rows as $row) {
            $result[] = (array)$row;
        }

        return $result;
    }

    private function cleanUpTestData(): void
    {
        CombatLogSpellEvent::query()->where('combat_log_path', $this->logPath)->delete();
        CombatLogNpcEvent::query()->where('combat_log_path', $this->logPath)->delete();
        CombatLogSpellPropertyObservation::query()->where('combat_log_path', $this->logPath)->delete();
        CombatLogNpcWorthObservation::query()->where('combat_log_path', $this->logPath)->delete();
        CombatLogPullObservation::query()->where('combat_log_path', $this->logPath)->delete();
        CombatLogWalkGraphContribution::query()->where('combat_log_path', $this->logPath)->delete();
        CombatLogEncounterObservation::query()->where('combat_log_path', $this->logPath)->delete();
        CombatLogNpcCharacteristicObservation::query()->whereBetween('npc_id', self::NPC_ID_RANGE)->delete();
        NpcCharacteristic::query()->whereBetween('npc_id', self::NPC_ID_RANGE)->delete();
        NpcSpell::query()->whereBetween('npc_id', self::NPC_ID_RANGE)->delete();
        NpcDungeon::query()->whereBetween('npc_id', self::NPC_ID_RANGE)->delete();
        Npc::query()->whereBetween('id', self::NPC_ID_RANGE)->delete();
        SpellDungeon::query()->whereBetween('spell_id', self::SPELL_ID_RANGE)->delete();
        SpellEffect::query()->whereBetween('spell_id', self::SPELL_ID_RANGE)->delete();
        Spell::query()->whereBetween('id', self::SPELL_ID_RANGE)->delete();
    }
}
