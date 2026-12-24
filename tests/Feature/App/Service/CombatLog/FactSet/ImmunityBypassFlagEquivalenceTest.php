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
use App\Models\Npc\NpcDungeon;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellCategory;
use App\Models\Spell\SpellDungeon;
use App\Models\Spell\SpellImmunity;
use App\Repositories\Interfaces\CombatLog\ParsedCombatLogRepositoryInterface;
use App\Service\CombatLog\CombatLogAffixGroupResolver;
use App\Service\CombatLog\CombatLogDataExtractionService;
use App\Service\CombatLog\CombatLogGameVersionResolver;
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
use App\Service\CombatLog\FactSet\FactSetImmunityBypassDataExtractor;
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
use Tests\Tier\Tier;

/**
 * One synthetic combat log, applied once with the facts subprocess flag off (the per-line PHP extractors) and once
 * with it on (the committed Rust facts), each into the same clean state: every row the ImmunityBypass facts touch, and
 * the result's counters, must come out the same.
 */
#[Group('CombatLog')]
#[Group('ImmunityBypassDataExtractor')]
#[Group(Tier::FULL)]
final class ImmunityBypassFlagEquivalenceTest extends PublicTestCase
{
    use CreatesDungeon;

    private const string FIXTURE = 'rust/ingest/tests/fixtures/immunitybypass_windows';

    private const array NPC_IDS = [940_001, 940_002, 940_003, 940_004, 940_005, 940_006, 940_007, 940_011, 940_012, 940_013, 940_014];

    private const int SPELL_ID_FIRST = 940_100;

    private const int SPELL_ID_LAST = 940_399;

    private string $logPath;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['keystoneguru.combat_log_staleness.event_density_gate_enabled' => false]);

        $logPath = tempnam(sys_get_temp_dir(), 'immunitybypass-equivalence-');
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
        // Arrange - the fixture's synthetic dungeons, and three bypassing spells the database already has: one
        // uncategorised, one categorised and one that already carries its bypass
        $dungeonIds = [
            1 => $this->createDungeon(['challenge_mode_id' => 9001, 'map_id' => 9101, 'zone_id' => 9101], withMappingVersion: $withMappingVersion)->id,
            2 => $this->createDungeon(['challenge_mode_id' => 9002, 'map_id' => 9102, 'zone_id' => 9102], withMappingVersion: $withMappingVersion)->id,
        ];
        Carbon::setTestNow('2026-12-15 12:00:00');

        // Act
        $flagOff = $this->extract(false, $dungeonIds);
        $this->cleanUpTestData();
        $flagOn = $this->extract(true, $dungeonIds);

        // Assert - SpellData assigns the existing uncategorised spells; ImmunityBypass alone assigns a spell this
        // file created, and never the categorised one
        $this->assertSame($flagOff, $flagOn);
        $this->assertSame(SpellImmunity::DivineShield->value, $flagOn['spells'][940_101]['bypasses_immunities_mask']);
        $this->assertSame(SpellImmunity::IceBlock->value, $flagOn['spells'][940_103]['bypasses_immunities_mask']);
        $this->assertSame(SpellImmunity::AspectOfTheTurtle->value, $flagOn['spells'][940_105]['bypasses_immunities_mask']);
        $this->assertContains(['npc_id' => 940_001, 'spell_id' => 940_122], $flagOn['npc_spells']);
        $this->assertContains(['npc_id' => 940_011, 'spell_id' => 940_310], $flagOn['npc_spells']);
        $this->assertContains(['npc_id' => 940_013, 'spell_id' => 940_312], $flagOn['npc_spells']);
        $this->assertSame(
            [[940_001, 940_101], [940_001, 940_105], [940_005, 940_101]],
            array_map(static fn(array $row) => [$row['npc_id'], $row['spell_id']], array_values(array_filter($flagOn['npc_spells'], static fn(array $row) => in_array($row['spell_id'], [940_101, 940_103, 940_105], true)))),
        );
        $this->assertContains(['spell_id' => 940_160, 'dungeon_id' => $dungeonIds[2]], $flagOn['spell_dungeons']);
        $this->assertCount(36, array_filter($flagOn['spell_property_observations'], static fn(array $row) => str_starts_with($row['property'], 'bypass_')));
        $spellEvents = array_map(static fn(array $row) => array_diff_key($row, ['game_version_id' => true]), $flagOn['spell_events']);
        $this->assertContains(['spell_id' => 940_101, 'event_type' => 'property_changed', 'property' => SpellProperty::BypassDivineShield->value], $spellEvents);
        $this->assertNotContains(['spell_id' => 940_105, 'event_type' => 'property_changed', 'property' => SpellProperty::BypassAspectOfTheTurtle->value], $spellEvents);
        $this->assertSame(
            ['createdNpcSpells' => 33, 'addedSpellImmunityBypasses' => 34],
            array_intersect_key($flagOn['result'], array_flip(['addedSpellImmunityBypasses', 'createdNpcSpells'])),
        );
        $expectedGameVersionId = $expectedGameVersionKey === null ? null : GameVersion::ALL[$expectedGameVersionKey];
        $bypassEvents          = array_values(array_filter(
            $flagOn['spell_events'],
            static fn(array $row) => SpellProperty::tryFrom((string)$row['property'])?->isImmunityBypass() === true,
        ));
        $this->assertSame(array_fill(0, 34, $expectedGameVersionId), array_column($bypassEvents, 'game_version_id'));
        $this->assertSame(array_fill(0, 33, $expectedGameVersionId), array_column($flagOn['npc_events'], 'game_version_id'));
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
        $this->createExistingSpell(940_101, SpellCategory::Unknown);
        $this->createExistingSpell(940_103, SpellCategory::General);
        $this->createExistingSpell(940_105, SpellCategory::Unknown, SpellImmunity::AspectOfTheTurtle->value);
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
                new SpellCounterDataExtractor($observationBuffer),
                new FactSetImmunityBypassDataExtractor($factSetExtractor, $observationBuffer),
                $factSetExtractor,
            ];
        } else {
            $extractors = [
                new CreateMissingNpcDataExtractor(app(CreateMissingNpcFactsPersister::class), $reference),
                new SpellDataExtractor(app(SpellDataFactsPersister::class), $observationBuffer, $reference),
                new SpellCounterDataExtractor($observationBuffer),
                new ImmunityBypassDataExtractor($observationBuffer, $reference),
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
            'result'                      => $result->toArray(),
            'spells'                      => Spell::query()->toBase()->whereBetween('id', [self::SPELL_ID_FIRST, self::SPELL_ID_LAST])->orderBy('id')->get()->map(static fn(object $row) => (array)$row)->keyBy('id')->all(),
            'spell_dungeons'              => $this->rows(SpellDungeon::query()->toBase()->whereBetween('spell_id', [self::SPELL_ID_FIRST, self::SPELL_ID_LAST])->orderBy('spell_id')->orderBy('dungeon_id')->get(['spell_id', 'dungeon_id'])),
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

    private function createExistingSpell(int $spellId, SpellCategory $category, int $bypassesImmunitiesMask = 0): void
    {
        Spell::create([
            'id'              => $spellId,
            'game_version_id' => 1,
            'category'        => $category->translationKey(),
            'dispel_type'     => '',
            'mechanic'        => '',
            'icon_name'       => '',
            'name'            => 'Existing',
            'schools_mask'    => 32,
            'miss_types_mask' => 0,
            'aura'            => false,
            'debuff'          => false,
            'cast_time'       => 0,
            'duration'        => 0,
            'selectable'      => false,
            'hidden_on_map'   => false,
        ]);
        Spell::query()->whereKey($spellId)->update(['bypasses_immunities_mask' => $bypassesImmunitiesMask]);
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
        SpellDungeon::query()->whereBetween('spell_id', [self::SPELL_ID_FIRST, self::SPELL_ID_LAST])->delete();
        NpcDungeon::query()->whereIn('npc_id', self::NPC_IDS)->delete();
        Npc::query()->whereIn('id', self::NPC_IDS)->delete();
        Spell::query()->whereBetween('id', [self::SPELL_ID_FIRST, self::SPELL_ID_LAST])->delete();
    }
}
