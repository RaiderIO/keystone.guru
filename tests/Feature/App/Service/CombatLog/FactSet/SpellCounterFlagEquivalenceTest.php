<?php

namespace Tests\Feature\App\Service\CombatLog\FactSet;

use App\Models\CombatLog\CombatLogEncounterObservation;
use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogNpcWorthObservation;
use App\Models\CombatLog\CombatLogPullObservation;
use App\Models\CombatLog\CombatLogSpellEvent;
use App\Models\CombatLog\CombatLogSpellPropertyObservation;
use App\Models\CombatLog\CombatLogWalkGraphContribution;
use App\Models\CombatLog\SpellProperty;
use App\Models\GameVersion\GameVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcAggressiveness;
use App\Models\Npc\NpcClass;
use App\Models\Npc\NpcClassification;
use App\Models\Npc\NpcDungeon;
use App\Models\Npc\NpcSpell;
use App\Models\Npc\NpcType;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellCategory;
use App\Models\Spell\SpellCounter;
use App\Models\Spell\SpellDispelType;
use App\Models\Spell\SpellDungeon;
use App\Models\Spell\SpellMechanic;
use App\Repositories\Interfaces\CombatLog\ParsedCombatLogRepositoryInterface;
use App\Service\CombatLog\CombatLogAffixGroupResolver;
use App\Service\CombatLog\CombatLogDataExtractionService;
use App\Service\CombatLog\CombatLogGameVersionResolver;
use App\Service\CombatLog\CombatLogServiceInterface;
use App\Service\CombatLog\DataExtractors\CreateMissingNpcDataExtractor;
use App\Service\CombatLog\DataExtractors\DataExtractorInterface;
use App\Service\CombatLog\DataExtractors\FixedDataExtractorFactory;
use App\Service\CombatLog\DataExtractors\ImmunityBypassDataExtractor;
use App\Service\CombatLog\DataExtractors\SpellCounter\SpellCounterFactsCollector;
use App\Service\CombatLog\DataExtractors\SpellCounterDataExtractor;
use App\Service\CombatLog\DataExtractors\SpellDataExtractor;
use App\Service\CombatLog\DataExtractors\SpellPropertyObservationBuffer;
use App\Service\CombatLog\DataExtractors\SpellPropertyObservationFlushDataExtractor;
use App\Service\CombatLog\FactSet\CreateMissingNpcFactsPersister;
use App\Service\CombatLog\FactSet\FactSet;
use App\Service\CombatLog\FactSet\FactSetApplier;
use App\Service\CombatLog\FactSet\FactSetCreateMissingNpcDataExtractor;
use App\Service\CombatLog\FactSet\FactSetProcessInterface;
use App\Service\CombatLog\FactSet\FactSetReference;
use App\Service\CombatLog\FactSet\FactSetReferenceFactory;
use App\Service\CombatLog\FactSet\FactSetSpellCounterDataExtractor;
use App\Service\CombatLog\FactSet\FactSetSpellDataDataExtractor;
use App\Service\CombatLog\FactSet\FactSetSubprocessDataExtractor;
use App\Service\CombatLog\FactSet\Logging\FactSetSubprocessDataExtractorLoggingInterface;
use App\Service\CombatLog\FactSet\SpellCounterFactsPersister;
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
 * One synthetic combat log, applied once with the facts subprocess flag off (the per-line PHP extractors) and once with
 * it on (the committed Rust facts), each into the same clean state and the same spell catalog: every row the
 * SpellCounter facts touch, and the result's counters, must come out the same.
 */
#[Group('CombatLog')]
#[Group('SpellCounterDataExtractor')]
#[Group(Tier::FULL)]
final class SpellCounterFlagEquivalenceTest extends PublicTestCase
{
    use CreatesDungeon;

    private const string FIXTURE = 'rust/ingest/tests/fixtures/spellcounter_counters';

    private const array NPC_IDS = [940_101, 940_102, 940_103, 940_104, 940_105, 940_106, 940_107, 940_108, 940_109, 940_110, 940_111, 940_112, 940_113, 940_114, 940_115];

    private const int FIRST_SPELL_ID = 940_001;

    private const int LAST_SPELL_ID = 940_040;

    private string $logPath;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['keystoneguru.combat_log_staleness.event_density_gate_enabled' => false]);

        $logPath = tempnam(sys_get_temp_dir(), 'spellcounter-equivalence-');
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
        // Arrange - the fixture's synthetic dungeons; an uncategorised and a categorised countered spell, each cast by
        // an NPC the database has, and the spells whose duration, mechanic or dispel type decide a counter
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
        $this->assertSame(SpellCounter::Vanish->value, $flagOn['spells'][940_001]['counters_mask']);
        $this->assertSame(SpellCounter::Shadowmeld->value, $flagOn['spells'][940_003]['counters_mask']);
        $this->assertSame(SpellCounter::CloakOfShadows->value, $flagOn['spells'][940_031]['counters_mask']);
        $this->assertSame(SpellCounter::Shadowmeld->value, $flagOn['spells'][940_040]['counters_mask']);
        $this->assertSame(0, $flagOn['spells'][940_010]['counters_mask']);
        $this->assertSame(0, $flagOn['spells'][940_030]['counters_mask']);
        $this->assertSame(0, $flagOn['spells'][940_011]['counters_mask']);
        $this->assertSame(SpellCounter::Shadowmeld->value, $flagOn['spells'][940_013]['counters_mask']);
        $this->assertSame([[940_101, 940_001], [940_103, 940_005]], array_map(static fn(array $row) => [$row['npc_id'], $row['spell_id']], $flagOn['npc_spells']));
        $this->assertSame(
            ['createdNpcSpells' => 2, 'addedSpellCounters' => 7],
            array_intersect_key($flagOn['result'], array_flip(['addedSpellCounters', 'createdNpcSpells'])),
        );
        $expectedGameVersionId = $expectedGameVersionKey === null ? null : GameVersion::ALL[$expectedGameVersionKey];
        $counterEvents         = array_values(array_filter(
            $flagOn['spell_events'],
            static fn(array $row) => SpellProperty::tryFrom((string)$row['property'])?->isCounter() === true,
        ));
        $this->assertSame(array_fill(0, 7, $expectedGameVersionId), array_column($counterEvents, 'game_version_id'));
        $this->assertSame(array_fill(0, 2, $expectedGameVersionId), array_column($flagOn['npc_events'], 'game_version_id'));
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

    #[Test]
    public function extractData_givenTheSpellsSpellDataCreatesFromTheLog_givesThemNoColumnThatVetoesACounter(): void
    {
        // Arrange - SpellData creates these in the same flush, before the SpellCounter apply reads the catalog
        $dungeonIds = [
            1 => $this->createDungeon(['challenge_mode_id' => 9001, 'map_id' => 9101, 'zone_id' => 9101], withMappingVersion: false)->id,
            2 => $this->createDungeon(['challenge_mode_id' => 9002, 'map_id' => 9102, 'zone_id' => 9102], withMappingVersion: false)->id,
        ];

        // Act
        $this->extract(false, $dungeonIds);

        // Assert
        $createdSpells = Spell::query()->toBase()->where('name', '!=', 'Existing')->whereBetween('id', [self::FIRST_SPELL_ID, self::LAST_SPELL_ID])->get();
        $this->assertNotEmpty($createdSpells);
        $disturbingMechanics = array_map(static fn(SpellMechanic $mechanic) => $mechanic->translationKey(), SpellCounterFactsPersister::CAST_DISTURBING_MECHANICS);
        foreach ($createdSpells as $spell) {
            $this->assertLessThanOrEqual(0, (int)$spell->duration);
            $this->assertNotContains($spell->mechanic, $disturbingMechanics);
            $this->assertContains($spell->dispel_type, ['', null, SpellDispelType::Unknown->translationKey(), SpellDispelType::NotAvailable->translationKey()]);
        }
    }

    #[Test]
    public function definitions_givenTheCodeDefinitions_matchTheFixtureTheRustPortIsPinnedTo(): void
    {
        // Arrange
        $fixture = json_decode((string)file_get_contents(base_path(sprintf('%s/spellcounter_definitions.json', dirname(self::FIXTURE)))), true, 512, JSON_THROW_ON_ERROR);

        // Act
        $definitions = SpellCounterFactsCollector::definitions();

        // Assert
        $this->assertSame($fixture, $definitions);
    }

    /**
     * @param  array<int, int>                         $dungeonIds fixture dungeon id => dungeon id
     * @return array<string, array<int|string, mixed>>
     */
    private function extract(bool $factsSubprocess, array $dungeonIds): array
    {
        $reference = FactSetReference::fromJson((string)file_get_contents(base_path(sprintf('%s/reference.json', dirname(self::FIXTURE)))));
        foreach ([940_101, 940_102] as $npcId) {
            Npc::create([
                'id'                => $npcId,
                'classification_id' => NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_ELITE],
                'npc_type_id'       => NpcType::HUMANOID,
                'npc_class_id'      => NpcClass::ALL[NpcClass::NPC_CLASS_MELEE],
                'name'              => 'Existing',
                'aggressiveness'    => NpcAggressiveness::Aggressive,
                'dangerous'         => 0,
                'truesight'         => 0,
            ]);
        }
        $this->createExistingSpell(940_001, null);
        $this->createExistingSpell(940_003, SpellCategory::General->translationKey());
        // A debuff that runs its natural duration, a loss-of-control debuff, one Cloak cannot strip, a long debuff
        $this->createExistingSpell(940_010, SpellCategory::Unknown->translationKey(), 5000);
        $this->createExistingSpell(940_020, SpellCategory::Unknown->translationKey(), mechanic: SpellMechanic::Stunned->translationKey());
        $this->createExistingSpell(940_030, SpellCategory::Unknown->translationKey(), dispelType: SpellDispelType::Poison->translationKey());
        $this->createExistingSpell(940_040, SpellCategory::Unknown->translationKey(), 20000);
        // Two abandoned casts: one with a loss-of-control debuff on its caster, one with a debuff the catalog lacks
        $this->createExistingSpell(940_011, SpellCategory::Unknown->translationKey());
        $this->createExistingSpell(940_013, SpellCategory::Unknown->translationKey());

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
                new FactSetSpellCounterDataExtractor($factSetExtractor, $observationBuffer),
                new ImmunityBypassDataExtractor($observationBuffer),
                $factSetExtractor,
            ];
        } else {
            $extractors = [
                new CreateMissingNpcDataExtractor(app(CreateMissingNpcFactsPersister::class), $reference),
                new SpellDataExtractor(app(SpellDataFactsPersister::class), $observationBuffer, $reference),
                new SpellCounterDataExtractor($observationBuffer, $reference->blockedSpellIds),
                new ImmunityBypassDataExtractor($observationBuffer),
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
        $spellIds = [self::FIRST_SPELL_ID, self::LAST_SPELL_ID];

        return [
            'result'                      => $result->toArray(),
            'spells'                      => Spell::query()->toBase()->whereBetween('id', $spellIds)->orderBy('id')->get()->map(static fn(object $row) => (array)$row)->keyBy('id')->all(),
            'spell_dungeons'              => $this->rows(SpellDungeon::query()->toBase()->whereBetween('spell_id', $spellIds)->orderBy('spell_id')->orderBy('dungeon_id')->get(['spell_id', 'dungeon_id'])),
            'npc_spells'                  => $this->rows(NpcSpell::query()->toBase()->whereIn('npc_id', self::NPC_IDS)->orderBy('npc_id')->orderBy('spell_id')->get(['npc_id', 'spell_id'])),
            'npcs'                        => $this->rows(Npc::query()->toBase()->whereIn('id', self::NPC_IDS)->orderBy('id')->get(['id', 'name'])),
            'spell_events'                => $this->rows(CombatLogSpellEvent::query()->toBase()->where('combat_log_path', $this->logPath)->orderBy('id')->get(['spell_id', 'event_type', 'property', 'game_version_id'])),
            'npc_events'                  => $this->rows(CombatLogNpcEvent::query()->toBase()->where('combat_log_path', $this->logPath)->orderBy('id')->get(['npc_id', 'event_type', 'model_class', 'model_id', 'game_version_id'])),
            'spell_property_observations' => $this->rows(CombatLogSpellPropertyObservation::query()->toBase()->where('combat_log_path', $this->logPath)->orderBy('spell_id')->orderBy('property')->get(['spell_id', 'property', 'observed_on', 'created_at'])),
        ];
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

    private function createExistingSpell(int $spellId, ?string $category, ?int $duration = null, ?string $mechanic = null, string $dispelType = ''): void
    {
        Spell::create([
            'id'              => $spellId,
            'game_version_id' => 1,
            'category'        => $category,
            'dispel_type'     => $dispelType,
            'mechanic'        => $mechanic,
            'icon_name'       => '',
            'name'            => 'Existing',
            'schools_mask'    => 1,
            'aura'            => false,
            'duration'        => $duration,
        ]);
    }

    private function cleanUpTestData(): void
    {
        $spellIds = [self::FIRST_SPELL_ID, self::LAST_SPELL_ID];
        CombatLogSpellEvent::query()->where('combat_log_path', $this->logPath)->delete();
        CombatLogNpcEvent::query()->where('combat_log_path', $this->logPath)->delete();
        CombatLogSpellPropertyObservation::query()->where('combat_log_path', $this->logPath)->delete();
        CombatLogNpcWorthObservation::query()->where('combat_log_path', $this->logPath)->delete();
        CombatLogPullObservation::query()->where('combat_log_path', $this->logPath)->delete();
        CombatLogWalkGraphContribution::query()->where('combat_log_path', $this->logPath)->delete();
        CombatLogEncounterObservation::query()->where('combat_log_path', $this->logPath)->delete();
        NpcSpell::query()->whereIn('npc_id', self::NPC_IDS)->delete();
        SpellDungeon::query()->whereBetween('spell_id', $spellIds)->delete();
        NpcDungeon::query()->whereIn('npc_id', self::NPC_IDS)->delete();
        Npc::query()->whereIn('id', self::NPC_IDS)->delete();
        Spell::query()->whereBetween('id', $spellIds)->delete();
    }
}
