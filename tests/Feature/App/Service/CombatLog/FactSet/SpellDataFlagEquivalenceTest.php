<?php

namespace Tests\Feature\App\Service\CombatLog\FactSet;

use App\Models\CombatLog\CombatLogEncounterObservation;
use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogNpcWorthObservation;
use App\Models\CombatLog\CombatLogPullObservation;
use App\Models\CombatLog\CombatLogSpellEvent;
use App\Models\CombatLog\CombatLogSpellPropertyObservation;
use App\Models\CombatLog\CombatLogWalkGraphContribution;
use App\Models\GameVersion\GameVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcDungeon;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellCategory;
use App\Models\Spell\SpellDungeon;
use App\Repositories\Interfaces\CombatLog\ParsedCombatLogRepositoryInterface;
use App\Repositories\Swoole\SpellRepositorySwoole;
use App\Service\CombatLog\CombatLogAffixGroupResolver;
use App\Service\CombatLog\CombatLogDataExtractionService;
use App\Service\CombatLog\CombatLogServiceInterface;
use App\Service\CombatLog\DataExtractors\CreateMissingNpcDataExtractor;
use App\Service\CombatLog\DataExtractors\DataExtractorInterface;
use App\Service\CombatLog\DataExtractors\FixedDataExtractorFactory;
use App\Service\CombatLog\DataExtractors\ImmunityBypassDataExtractor;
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
use App\Service\CombatLog\FactSet\FactSetSpellDataDataExtractor;
use App\Service\CombatLog\FactSet\FactSetSubprocessDataExtractor;
use App\Service\CombatLog\FactSet\Logging\FactSetSubprocessDataExtractorLoggingInterface;
use App\Service\CombatLog\FactSet\SpellDataFactsPersister;
use App\Service\CombatLog\Logging\CombatLogDataExtractionServiceLoggingInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;

/**
 * One synthetic combat log, applied once with the facts subprocess flag off (the per-line PHP extractors) and once
 * with it on (the committed Rust facts), each into the same clean state: every row the SpellData facts touch, and
 * the result's counters, must come out the same.
 */
#[Group('CombatLog')]
#[Group('SpellDataExtractor')]
final class SpellDataFlagEquivalenceTest extends PublicTestCase
{
    use CreatesDungeon;

    private const string FIXTURE = 'rust/ingest/tests/fixtures/spelldata_npc_spells';

    private const array NPC_IDS = [920_001, 920_002, 920_003, 920_004, 920_005];

    private const array SPELL_IDS = [600_001, 930_001, 930_002, 930_003, 930_004, 930_005, 930_006, 930_007, 930_008, 930_009, 930_010, 930_011, 930_012, 930_013, 930_014, 930_015, 930_016];

    private string $logPath;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['keystoneguru.combat_log_staleness.event_density_gate_enabled' => false]);

        $logPath = tempnam(sys_get_temp_dir(), 'spelldata-equivalence-');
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
        // Arrange - the fixture's synthetic dungeons, and three spells the database already has: two uncategorised, one
        // of them without a school, so the repair and both assignments run, and one an NPC casts that has a category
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
        $this->assertSame(SpellCategory::General->translationKey(), $flagOn['spells'][930_012]['category']);
        $this->assertSame([[920_001, 930_001], [920_001, 930_004]], array_map(static fn(array $row) => [$row['npc_id'], $row['spell_id']], $flagOn['npc_spells']));
        $this->assertSame([[930_001, $dungeonIds[1]], [930_001, $dungeonIds[2]], [930_004, $dungeonIds[1]]], array_map(static fn(array $row) => [$row['spell_id'], $row['dungeon_id']], $flagOn['spell_dungeons']));
        $this->assertCount(8, $flagOn['spells']);
        $this->assertSame(1, $flagOn['spells'][930_004]['schools_mask']);
        $this->assertCount(16, $flagOn['spell_property_observations']);
        $this->assertSame([920_001, 920_005], array_column($flagOn['npcs'], 'id'));
        $this->assertSame(
            ['createdNpcs' => 2, 'createdNpcSpells' => 2, 'createdSpells' => 5, 'createdSpellDungeon' => 3, 'updatedSpells' => 18],
            array_intersect_key($flagOn['result'], array_flip(['createdNpcs', 'createdNpcSpells', 'createdSpells', 'createdSpellDungeon', 'updatedSpells'])),
        );
        $expectedGameVersionId = $expectedGameVersionKey === null ? null : GameVersion::ALL[$expectedGameVersionKey];
        $this->assertSame(
            [
                'npc_events'   => array_fill(0, 2, $expectedGameVersionId),
                'spell_events' => array_fill(0, 23, $expectedGameVersionId),
            ],
            [
                'npc_events'   => array_column($flagOn['npc_events'], 'game_version_id'),
                'spell_events' => array_column($flagOn['spell_events'], 'game_version_id'),
            ],
        );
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
        $this->createExistingSpell(930_001, 32);
        $this->createExistingSpell(930_004, 0);
        $this->createExistingSpell(930_012, 32, SpellCategory::General);
        $reference         = FactSetReference::fromJson((string)file_get_contents(base_path(sprintf('%s/reference.json', dirname(self::FIXTURE)))));
        $observationBuffer = new SpellPropertyObservationBuffer();
        if ($factsSubprocess) {
            $factSetExtractor = new FactSetSubprocessDataExtractor(
                $this->createCommittedFactsProcess($dungeonIds),
                new FactSetReferenceFactory(),
                app(FactSetApplier::class),
                app(CombatLogAffixGroupResolver::class),
                app(CombatLogServiceInterface::class),
                $this->createStubPublic(FactSetSubprocessDataExtractorLoggingInterface::class),
            );
            $extractors = [
                new FactSetCreateMissingNpcDataExtractor($factSetExtractor),
                new FactSetSpellDataDataExtractor($factSetExtractor, $observationBuffer),
                new SpellCounterDataExtractor(new SpellRepositorySwoole(), $observationBuffer),
                new ImmunityBypassDataExtractor($observationBuffer),
                $factSetExtractor,
            ];
        } else {
            $extractors = [
                new CreateMissingNpcDataExtractor(app(CreateMissingNpcFactsPersister::class), $reference),
                new SpellDataExtractor(app(SpellDataFactsPersister::class), $observationBuffer, $reference),
                new SpellCounterDataExtractor(new SpellRepositorySwoole(), $observationBuffer),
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
        )->extractData($this->logPath, true);

        $this->assertNotNull($result);

        return [
            'result'                      => $result->toArray(),
            'spells'                      => Spell::query()->toBase()->whereIn('id', self::SPELL_IDS)->orderBy('id')->get()->map(static fn(object $row) => (array)$row)->keyBy('id')->all(),
            'spell_dungeons'              => $this->rows(SpellDungeon::query()->toBase()->whereIn('spell_id', self::SPELL_IDS)->orderBy('spell_id')->orderBy('dungeon_id')->get(['spell_id', 'dungeon_id'])),
            'npc_spells'                  => $this->rows(NpcSpell::query()->toBase()->whereIn('npc_id', self::NPC_IDS)->orderBy('npc_id')->orderBy('spell_id')->get(['npc_id', 'spell_id'])),
            'npcs'                        => $this->rows(Npc::query()->toBase()->whereIn('id', self::NPC_IDS)->orderBy('id')->get(['id', 'name', 'classification_id', 'npc_type_id', 'npc_class_id', 'aggressiveness', 'dangerous', 'truesight'])),
            'npc_dungeons'                => $this->rows(NpcDungeon::query()->toBase()->whereIn('npc_id', self::NPC_IDS)->orderBy('npc_id')->get(['npc_id', 'dungeon_id'])),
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
                $facts = json_decode((string)file_get_contents($this->factsPath), true, 512, JSON_THROW_ON_ERROR);
                $this->assertIsArrayOrFail($facts);

                return FactSet::fromJson(json_encode($this->withDungeonIds($facts), JSON_THROW_ON_ERROR));
            }

            /**
             * @param  array<mixed> $value
             * @return array<mixed>
             */
            private function withDungeonIds(array $value): array
            {
                foreach ($value as $key => $item) {
                    if ($key === 'dungeon_id' && is_int($item)) {
                        $value[$key] = $this->dungeonIds[$item];
                    } elseif (is_array($item)) {
                        $value[$key] = $this->withDungeonIds($item);
                    }
                }

                return $value;
            }

            /**
             * @phpstan-assert array<mixed> $value
             */
            private function assertIsArrayOrFail(mixed $value): void
            {
                if (!is_array($value)) {
                    throw new \UnexpectedValueException('The committed facts are not an object');
                }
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

    private function createExistingSpell(int $spellId, int $schoolsMask, SpellCategory $category = SpellCategory::Unknown): void
    {
        Spell::create([
            'id'              => $spellId,
            'game_version_id' => 1,
            'category'        => $category->translationKey(),
            'dispel_type'     => '',
            'mechanic'        => '',
            'icon_name'       => '',
            'name'            => 'Existing',
            'schools_mask'    => $schoolsMask,
            'miss_types_mask' => 0,
            'aura'            => false,
            'debuff'          => false,
            'cast_time'       => 0,
            'duration'        => 0,
            'selectable'      => false,
            'hidden_on_map'   => false,
        ]);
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
        NpcSpell::query()->whereIn('npc_id', self::NPC_IDS)->delete();
        SpellDungeon::query()->whereIn('spell_id', self::SPELL_IDS)->delete();
        NpcDungeon::query()->whereIn('npc_id', self::NPC_IDS)->delete();
        Npc::query()->whereIn('id', self::NPC_IDS)->delete();
        Spell::query()->whereIn('id', self::SPELL_IDS)->delete();
    }
}
