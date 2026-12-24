<?php

namespace Tests\Feature\Mapping;

use App\Models\CharacterClassSpecialization;
use App\Models\Npc\Npc;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellCooldownSource;
use App\Models\Spell\SpellSpecialization;
use App\Models\Spell\SpellTuningBuild;
use App\Models\Spell\SpellTuningChange;
use App\SeederHelpers\RelationImport\Mapping\SpellRelationMapping;
use App\Service\Mapping\MappingExportServiceInterface;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesSpell;
use Tests\TestCase;
use Tests\Tier\Tier;

#[Group('Mapping')]
#[Group(Tier::FULL)]
class MappingExportServiceTest extends TestCase
{
    use CreatesSpell;

    /** @var array<int, array<string, mixed>>|null */
    private static ?array $seededSpells = null;

    /** @var array<int, array<string, mixed>>|null */
    private static ?array $seededNpcs = null;

    #[\Override]
    public static function tearDownAfterClass(): void
    {
        self::$seededSpells = null;
        self::$seededNpcs   = null;

        parent::tearDownAfterClass();
    }

    /**
     * Spell has computed accessors in $appends (icon_url, wowhead_url, wowhead_tooltip_data) that are not
     * columns. They must never reach spells.json - the seeder cannot load them back, and every one of them
     * that leaks rewrites all ~8000 spell entries on the next `mapping:save`.
     */
    #[Test]
    public function serializeSpells_givenSeededSpells_returnsNoAppendedAccessors(): void
    {
        // Arrange
        $appends = new Spell()->getAppends();

        Assert::assertNotEmpty($appends, 'Spell has no appended accessors - this test no longer guards anything');

        // Act
        $serializedSpells = $this->serializeSeededSpells();
        $leaked           = $this->findLeakedProperties($serializedSpells, $appends);

        // Assert
        Assert::assertEmpty($leaked, sprintf('Appended accessors leaked into exported spells: %s', $this->describeLeaks($leaked)));
    }

    #[Test]
    public function serializeSpells_givenOneSpellAnAdminChoseFor_returnsTheChoiceOnThatSpellOnly(): void
    {
        // Arrange
        $chosenSpell = $this->createSpell(['visibility_set_by_admin_at' => now()]);
        $otherSpell  = $this->createSpell();

        // Act
        $serializedSpells = collect(app(MappingExportServiceInterface::class)->serializeSpells())->keyBy('id');

        // Assert
        Assert::assertArrayHasKey('visibility_set_by_admin_at', $serializedSpells->get($chosenSpell->id) ?? []);
        Assert::assertArrayNotHasKey('visibility_set_by_admin_at', $serializedSpells->get($otherSpell->id) ?? ['visibility_set_by_admin_at' => null]);
    }

    /**
     * Combat-log-derived behavior is re-applied per environment from the combatlog pipeline and must not
     * round-trip through the git seeders.
     */
    #[Test]
    public function serializeSpells_givenSeededSpells_returnsNoCombatLogDerivedProperties(): void
    {
        // Arrange
        $combatLogDerived = ['aura', 'debuff', 'miss_types_mask', 'counters_mask', 'bypasses_immunities_mask'];

        // Act
        $serializedSpells = $this->serializeSeededSpells();
        $leaked           = $this->findLeakedProperties($serializedSpells, $combatLogDerived);

        // Assert
        Assert::assertEmpty($leaked, sprintf('Combat-log-derived properties leaked into exported spells: %s', $this->describeLeaks($leaked)));
    }

    /**
     * The other half of the contract the test above guards. A column kept out of spells.json has no value
     * to load back, so unless SpellRelationMapping preserves it, DungeonDataSeeder's temp-table swap
     * replaces it with the column default - and every deploy runs `db:seed`. That is how `counters_mask`
     * and `bypasses_immunities_mask` were wiped on every staging deploy for ten days (#4033): they were
     * added to the export's hidden list and missed from the preserved list.
     *
     * Asserted against the live schema rather than a hand-written list, so a sixth combat-log-derived
     * column fails here the moment it is added rather than on the next deploy.
     */
    #[Test]
    public function getPreservedColumns_givenColumnsMissingFromTheExport_preservesEveryOneOfThem(): void
    {
        // Arrange
        $columns = Schema::getColumnListing(new Spell()->getTable());

        Assert::assertNotEmpty($columns, 'The spells table reports no columns - this test no longer guards anything');

        // Act
        $serializedSpells = $this->serializeSeededSpells();

        Assert::assertNotEmpty($serializedSpells, 'No spells were exported - this test no longer guards anything');

        $firstSpell = reset($serializedSpells);
        $exported   = array_keys($firstSpell);
        $omitted    = array_values(array_diff($columns, $exported));
        $mapping    = new SpellRelationMapping();
        $preserved  = [...$mapping->getPreservedColumns(), ...array_keys($mapping->getPreservedChoices()), ...array_merge(...array_values($mapping->getPreservedChoices()))];

        // Assert
        Assert::assertEmpty(
            array_diff($omitted, $preserved),
            sprintf(
                'Columns are omitted from spells.json but not preserved across a re-seed, so `db:seed` will reset them to their default: %s',
                implode(', ', array_diff($omitted, $preserved)),
            ),
        );
    }

    /**
     * A preserved column that does not exist fails the seeder's `UPDATE ... SET t.<col> = orig.<col>`
     * with a SQL error mid-seed, which is a deploy outage rather than a silent data loss - but it is
     * just as avoidable, and a typo is the likely cause.
     */
    #[Test]
    public function getPreservedColumns_givenTheSpellsSchema_namesOnlyRealColumns(): void
    {
        // Arrange
        $columns = Schema::getColumnListing(new Spell()->getTable());

        // Act
        $preserved = new SpellRelationMapping()->getPreservedColumns();

        // Assert
        Assert::assertEmpty(
            array_diff($preserved, $columns),
            sprintf('Preserved columns do not exist on the spells table: %s', implode(', ', array_diff($preserved, $columns))),
        );
    }

    /**
     * npcs.game_version_id decides which Wowhead database an NPC links to (#3987). NpcRelationMapping
     * preserves nothing, so a column missing from npcs.json is reset to its default - retail - by the
     * temp-table swap on the next `db:seed`, silently sending every Classic NPC back to retail Wowhead.
     */
    #[Test]
    public function serializeNpcs_givenSeededNpcs_returnsEveryNpcsTableColumn(): void
    {
        // Arrange
        $columns = Schema::getColumnListing(new Npc()->getTable());

        Assert::assertContains('game_version_id', $columns, 'The npcs table has no game_version_id column');

        // Act
        $serializedNpcs = $this->serializeSeededNpcs();

        Assert::assertNotEmpty($serializedNpcs, 'No NPCs were exported - this test no longer guards anything');

        $firstNpc = reset($serializedNpcs);
        $exported = array_keys($firstNpc);

        // Assert
        Assert::assertEmpty(
            array_diff($columns, $exported),
            sprintf(
                'Columns are omitted from npcs.json, so `db:seed` will reset them to their default: %s',
                implode(', ', array_diff($columns, $exported)),
            ),
        );
    }

    /**
     * wowhead_url is a computed accessor, and since #3987 its value depends on the mapping version being
     * viewed - freezing one guess per NPC into npcs.json is exactly what this PR stopped doing.
     */
    #[Test]
    public function serializeNpcs_givenSeededNpcs_omitsTheComputedWowheadUrl(): void
    {
        // Arrange - the seeded NPCs

        // Act
        $serializedNpcs = $this->serializeSeededNpcs();

        // Assert
        Assert::assertNotEmpty($serializedNpcs, 'No NPCs were exported - this test no longer guards anything');
        $firstNpc = reset($serializedNpcs);
        Assert::assertArrayNotHasKey('wowhead_url', $firstNpc);
    }

    /**
     * The id is assigned by whichever environment loads the file, and enum casts must land as their raw
     * strings - an object in the export would not survive json_encode/seeder insert unchanged.
     */
    /**
     * The cooldown columns and the specializations come from the game client, so they travel to every environment
     * through spells.json; each specialization row only names its specialization, in a stable order.
     */
    #[Test]
    public function serializeSpells_givenSpellWithCooldownAndSpecializations_exportsThemWithoutIds(): void
    {
        // Arrange
        /** @var MappingExportServiceInterface $mappingExportService */
        $mappingExportService = app(MappingExportServiceInterface::class);
        $specializationIds    = CharacterClassSpecialization::query()->orderBy('id')->limit(2)->pluck('id')->map(static fn($id) => (int)$id)->all();
        $spell                = $this->createSpell(['cooldown_ms' => 90000, 'charges' => 2, 'charge_cooldown_ms' => 45000, 'cooldown_source' => SpellCooldownSource::Db2]);

        try {
            // Inserted out of order, so only the export's own ordering can line them up
            SpellSpecialization::factory()->create(['spell_id' => $spell->id, 'character_class_specialization_id' => $specializationIds[1]]);
            SpellSpecialization::factory()->create(['spell_id' => $spell->id, 'character_class_specialization_id' => $specializationIds[0]]);

            // Act
            $exported = collect($mappingExportService->serializeSpells())->firstWhere('id', $spell->id);

            // Assert
            Assert::assertNotNull($exported, 'The created spell was not exported');
            Assert::assertSame(
                ['cooldown_ms' => 90000, 'charges' => 2, 'charge_cooldown_ms' => 45000, 'cooldown_source' => SpellCooldownSource::Db2->value],
                array_intersect_key($exported, array_flip(['cooldown_ms', 'charges', 'charge_cooldown_ms', 'cooldown_source'])),
            );
            Assert::assertSame([
                ['character_class_specialization_id' => $specializationIds[0]],
                ['character_class_specialization_id' => $specializationIds[1]],
            ], $exported['spell_specializations']);
        } finally {
            SpellSpecialization::query()->where('spell_id', $spell->id)->delete();
        }
    }

    #[Test]
    public function serializeSpellTuningBuilds_givenRows_returnsNoIdAndMysqlDateTime(): void
    {
        // Arrange
        /** @var MappingExportServiceInterface $mappingExportService */
        $mappingExportService = app(MappingExportServiceInterface::class);
        $build                = SpellTuningBuild::factory()->create(['to_build' => '0.0.0.00097', 'to_build_number' => 97, 'to_build_released_at' => '2001-02-03 04:05:06']);

        try {
            // Act
            $exported = collect($mappingExportService->serializeSpellTuningBuilds())->firstWhere('to_build', '0.0.0.00097');

            // Assert
            Assert::assertNotNull($exported, 'The created build was not exported');
            Assert::assertSame([
                'game_version_id'      => $build->game_version_id,
                'from_build'           => $build->from_build,
                'to_build'             => '0.0.0.00097',
                'to_build_number'      => 97,
                'to_build_released_at' => '2001-02-03 04:05:06',
            ], $exported);
        } finally {
            $build->delete();
        }
    }

    #[Test]
    public function serializeSpellTuningChanges_givenRows_returnsNoIdAndOnlyScalars(): void
    {
        // Arrange
        /** @var MappingExportServiceInterface $mappingExportService */
        $mappingExportService = app(MappingExportServiceInterface::class);
        $change               = SpellTuningChange::factory()->create(['to_build' => '0.0.0.00099', 'to_build_number' => 99]);

        try {
            // Act
            $serialized = $mappingExportService->serializeSpellTuningChanges();
            $exported   = collect($serialized)->firstWhere('to_build', '0.0.0.00099');

            // Assert
            Assert::assertNotNull($exported, 'The created change was not exported');
            Assert::assertArrayNotHasKey('id', $exported);
            Assert::assertSame('value_changed', $exported['change_type']);
            Assert::assertSame('damage', $exported['kind']);
            foreach ($exported as $column => $value) {
                Assert::assertTrue(is_scalar($value) || $value === null, sprintf('Column %s did not serialize to a scalar', $column));
            }
        } finally {
            $change->delete();
        }
    }

    /**
     * The seeder inserts the exported value as-is, so it must be a datetime MySQL accepts - not the ISO 8601
     * string a datetime cast serializes to by default.
     */
    #[Test]
    public function serializeSpellTuningChanges_givenReleasedAt_returnsItAsMysqlDateTime(): void
    {
        // Arrange
        /** @var MappingExportServiceInterface $mappingExportService */
        $mappingExportService = app(MappingExportServiceInterface::class);
        $change               = SpellTuningChange::factory()->create(['to_build' => '0.0.0.00098', 'to_build_number' => 98, 'to_build_released_at' => '2001-02-03 04:05:06']);

        try {
            // Act
            $exported = collect($mappingExportService->serializeSpellTuningChanges())->firstWhere('to_build', '0.0.0.00098');

            // Assert
            Assert::assertNotNull($exported, 'The created change was not exported');
            Assert::assertSame('2001-02-03 04:05:06', $exported['to_build_released_at']);
        } finally {
            $change->delete();
        }
    }

    /**
     * An export of the whole table takes seconds, so the tests that only read the seeded rows share one.
     *
     * @return array<int, array<string, mixed>>
     */
    private function serializeSeededSpells(): array
    {
        return self::$seededSpells ??= app(MappingExportServiceInterface::class)->serializeSpells();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function serializeSeededNpcs(): array
    {
        return self::$seededNpcs ??= app(MappingExportServiceInterface::class)->serializeNpcs();
    }

    /**
     * Every spell carries the same shape, so the first handful of offenders identifies the problem; the
     * total is reported so a truncated list is never mistaken for the full extent of the leak.
     *
     * @param array<int, string> $leaked
     */
    private function describeLeaks(array $leaked): string
    {
        return sprintf('%d occurrence(s), first: %s', count($leaked), implode(', ', array_slice($leaked, 0, 10)));
    }

    /**
     * @param  array<int, array<string, mixed>> $serializedSpells
     * @param  array<int, string>               $forbiddenProperties
     * @return array<int, string>               `<property> (spell <id>)` for each forbidden property found
     */
    private function findLeakedProperties(array $serializedSpells, array $forbiddenProperties): array
    {
        Assert::assertNotEmpty($serializedSpells, 'No spells were exported - the test database is not seeded');

        $leaked = [];
        foreach ($serializedSpells as $serializedSpell) {
            foreach ($forbiddenProperties as $forbiddenProperty) {
                if (array_key_exists($forbiddenProperty, $serializedSpell)) {
                    $leaked[] = sprintf('%s (spell %d)', $forbiddenProperty, $serializedSpell['id']);
                }
            }
        }

        return $leaked;
    }
}
