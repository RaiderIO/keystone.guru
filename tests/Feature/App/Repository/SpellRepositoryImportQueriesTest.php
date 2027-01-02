<?php

namespace Tests\Feature\App\Repository;

use App\Models\Spell\Spell;
use App\Models\Spell\SpellCooldownSource;
use App\Models\Spell\SpellDungeon;
use App\Models\Spell\SpellEffect;
use App\Repositories\Interfaces\Spell\SpellDungeonRepositoryInterface;
use App\Repositories\Interfaces\Spell\SpellEffectRepositoryInterface;
use App\Repositories\Interfaces\SpellRepositoryInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\App\Repository\CombatLog\RollsBackBothDatabases;
use Tests\Fixtures\Traits\CreatesSpell;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Repository')]
#[Group('Spell')]
#[Group(Tier::FULL)]
final class SpellRepositoryImportQueriesTest extends PublicTestCase
{
    use CreatesSpell;
    use RollsBackBothDatabases;

    private const int GAME_VERSION_ID       = 6588001;
    private const int OTHER_GAME_VERSION_ID = 6588002;
    private const int DUNGEON_ID            = 6588011;
    private const int OTHER_DUNGEON_ID      = 6588012;

    /**
     * @param array<int, string> $columns
     */
    #[Test]
    #[DataProvider('getForImportProvider')]
    public function getForImport_givenSpellsOfTwoGameVersions_returnsThoseOfTheGivenOneWithOnlyTheirColumns(string $method, array $columns): void
    {
        // Arrange
        $first  = $this->createSpell(['game_version_id' => self::GAME_VERSION_ID]);
        $second = $this->createSpell(['game_version_id' => self::GAME_VERSION_ID]);
        $this->createSpell(['game_version_id' => self::OTHER_GAME_VERSION_ID]);

        // Act
        /** @var Collection<int, Spell> $spells */
        $spells = app(SpellRepositoryInterface::class)->{$method}(self::GAME_VERSION_ID);

        // Assert
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $spells->pluck('id')->all());
        $this->assertEqualsCanonicalizing($columns, array_keys($spells->firstOrFail()->getAttributes()));
    }

    /**
     * @return array<string, array{string, array<int, string>}>
     */
    public static function getForImportProvider(): array
    {
        return [
            'descriptions'    => ['getForDescriptionImport', ['id', 'description_template', 'description_format', 'description_values', 'damage_multiplier', 'healing_multiplier']],
            'cooldowns'       => ['getForCooldownImport', ['id', 'category', 'cooldown_ms', 'charges', 'charge_cooldown_ms', 'cooldown_source']],
            'tuning snapshot' => ['getForTuningSnapshot', ['id', 'game_version_id', 'description_format', 'description_values', 'icon_name', 'dispel_type']],
        ];
    }

    #[Test]
    public function updateDescription_givenASpell_changesOnlyThatSpell(): void
    {
        // Arrange
        $original = ['description_template' => 'old', 'description_format' => 'old format', 'description_values' => [['old' => 1]]];
        $spell    = $this->createSpell($original);
        $other    = $this->createSpell($original);

        // Act
        app(SpellRepositoryInterface::class)->updateDescription($spell->id, 'new', 'new format', [['new' => 2]]);

        // Assert
        $spell->refresh();
        $other->refresh();
        $this->assertSame(
            ['new', 'new format', [['new' => 2]]],
            [$spell->description_template, $spell->description_format, $spell->description_values],
        );
        $this->assertSame(
            ['old', 'old format', [['old' => 1]]],
            [$other->description_template, $other->description_format, $other->description_values],
        );
    }

    #[Test]
    public function updateDescription_givenNoDescription_storesNullInEveryColumn(): void
    {
        // Arrange
        $spell = $this->createSpell(['description_template' => 'old', 'description_format' => 'old format', 'description_values' => [['old' => 1]]]);

        // Act
        app(SpellRepositoryInterface::class)->updateDescription($spell->id, null, null, null);

        // Assert
        $row = Spell::query()->whereKey($spell->id)->toBase()->sole(['description_template', 'description_format', 'description_values']);
        $this->assertSame(['description_template' => null, 'description_format' => null, 'description_values' => null], (array)$row);
    }

    #[Test]
    public function flagPvpTalents_givenSpells_flagsOnlyThoseOfTheGameVersion(): void
    {
        // Arrange
        $talent         = $this->createSpell(['game_version_id' => self::GAME_VERSION_ID, 'is_pvp_talent' => false]);
        $alreadyFlagged = $this->createSpell(['game_version_id' => self::GAME_VERSION_ID, 'is_pvp_talent' => true]);
        $notGiven       = $this->createSpell(['game_version_id' => self::GAME_VERSION_ID, 'is_pvp_talent' => false]);
        $otherVersion   = $this->createSpell(['game_version_id' => self::OTHER_GAME_VERSION_ID, 'is_pvp_talent' => false]);

        // Act
        $flagged = app(SpellRepositoryInterface::class)->flagPvpTalents(
            self::GAME_VERSION_ID,
            [$talent->id, $alreadyFlagged->id, $otherVersion->id],
        );

        // Assert
        $this->assertSame(1, $flagged);
        $this->assertPvpTalents([
            $talent->id         => true,
            $alreadyFlagged->id => true,
            $notGiven->id       => false,
            $otherVersion->id   => false,
        ]);
    }

    #[Test]
    public function flagPvpTalents_givenNoSpells_flagsNothing(): void
    {
        // Arrange
        $spell = $this->createSpell(['game_version_id' => self::GAME_VERSION_ID, 'is_pvp_talent' => false]);

        // Act
        $flagged = app(SpellRepositoryInterface::class)->flagPvpTalents(self::GAME_VERSION_ID, []);

        // Assert
        $this->assertSame(0, $flagged);
        $this->assertPvpTalents([$spell->id => false]);
    }

    #[Test]
    public function unflagPvpTalentsExcept_givenSpells_unflagsOnlyTheOthersOfTheGameVersion(): void
    {
        // Arrange
        $given        = $this->createSpell(['game_version_id' => self::GAME_VERSION_ID, 'is_pvp_talent' => true]);
        $removed      = $this->createSpell(['game_version_id' => self::GAME_VERSION_ID, 'is_pvp_talent' => true]);
        $neverFlagged = $this->createSpell(['game_version_id' => self::GAME_VERSION_ID, 'is_pvp_talent' => false]);
        $otherVersion = $this->createSpell(['game_version_id' => self::OTHER_GAME_VERSION_ID, 'is_pvp_talent' => true]);

        // Act
        $unflagged = app(SpellRepositoryInterface::class)->unflagPvpTalentsExcept(self::GAME_VERSION_ID, [$given->id]);

        // Assert
        $this->assertSame(1, $unflagged);
        $this->assertPvpTalents([
            $given->id        => true,
            $removed->id      => false,
            $neverFlagged->id => false,
            $otherVersion->id => true,
        ]);
    }

    #[Test]
    public function unflagPvpTalentsExcept_givenNoSpells_unflagsNothing(): void
    {
        // Arrange
        $spell = $this->createSpell(['game_version_id' => self::GAME_VERSION_ID, 'is_pvp_talent' => true]);

        // Act
        $unflagged = app(SpellRepositoryInterface::class)->unflagPvpTalentsExcept(self::GAME_VERSION_ID, []);

        // Assert
        $this->assertSame(0, $unflagged);
        $this->assertPvpTalents([$spell->id => true]);
    }

    #[Test]
    public function updateCooldown_givenASpell_changesOnlyThatSpell(): void
    {
        // Arrange
        $original = ['cooldown_ms' => 1000, 'charges' => 1, 'charge_cooldown_ms' => 500, 'cooldown_source' => SpellCooldownSource::Db2];
        $spell    = $this->createSpell($original);
        $other    = $this->createSpell($original);

        // Act
        app(SpellRepositoryInterface::class)->updateCooldown($spell->id, 90000, 2, null, SpellCooldownSource::Wowhead);

        // Assert
        $columns = ['cooldown_ms', 'charges', 'charge_cooldown_ms', 'cooldown_source'];
        $this->assertSame(
            ['cooldown_ms' => 90000, 'charges' => 2, 'charge_cooldown_ms' => null, 'cooldown_source' => SpellCooldownSource::Wowhead->value],
            (array)Spell::query()->whereKey($spell->id)->toBase()->sole($columns),
        );
        $this->assertSame(
            ['cooldown_ms' => 1000, 'charges' => 1, 'charge_cooldown_ms' => 500, 'cooldown_source' => SpellCooldownSource::Db2->value],
            (array)Spell::query()->whereKey($other->id)->toBase()->sole($columns),
        );
    }

    #[Test]
    public function getNamesById_givenSpellIds_returnsTheNamesOfThoseSpellsById(): void
    {
        // Arrange
        $first  = $this->createSpell(['name' => 'spells.first']);
        $second = $this->createSpell(['name' => 'spells.second']);
        $this->createSpell(['name' => 'spells.other']);

        // Act
        $names = app(SpellRepositoryInterface::class)->getNamesById(collect([$first->id, $second->id]));

        // Assert
        $this->assertEquals([$first->id => 'spells.first', $second->id => 'spells.second'], $names->all());
    }

    #[Test]
    public function findOrFailWithGameVersion_givenASpell_returnsItWithItsGameVersionLoaded(): void
    {
        // Arrange
        $spell = $this->createSpell();
        $this->createSpell();

        // Act
        $found = app(SpellRepositoryInterface::class)->findOrFailWithGameVersion($spell->id);

        // Assert
        $this->assertSame($spell->id, $found->id);
        $this->assertTrue($found->relationLoaded('gameVersion'));
    }

    #[Test]
    public function findOrFailWithGameVersion_givenAnUnknownId_throws(): void
    {
        // Arrange
        $unknownId = $this->createSpell()->id + 1;

        // Assert
        $this->expectException(ModelNotFoundException::class);

        // Act
        app(SpellRepositoryInterface::class)->findOrFailWithGameVersion($unknownId);
    }

    #[Test]
    public function getNotFetchedAfter_givenAMoment_returnsTheSpellsNeverFetchedOrFetchedUpToThen(): void
    {
        // Arrange
        $moment = Carbon::parse('2020-01-08 12:00:00');
        $never  = $this->createSpell(['fetched_data_at' => null]);
        $before = $this->createSpell(['fetched_data_at' => $moment->copy()->subSecond()]);
        $at     = $this->createSpell(['fetched_data_at' => $moment]);
        $after  = $this->createSpell(['fetched_data_at' => $moment->copy()->addSecond()]);

        // Act
        $spells = app(SpellRepositoryInterface::class)->getNotFetchedAfter($moment)->keyBy('id');

        // Assert
        $this->assertEqualsCanonicalizing(
            [$never->id, $before->id, $at->id],
            $spells->keys()->intersect([$never->id, $before->id, $at->id, $after->id])->values()->all(),
        );
        $this->assertTrue($spells->get($never->id)?->relationLoaded('gameVersion'));
    }

    #[Test]
    public function chunkAll_givenAChunkSize_passesEverySpellOnceInChunksOfThatSize(): void
    {
        // Arrange
        $this->createSpell();
        $spellIds = Spell::query()->orderBy('id')->pluck('id');
        $seen     = [];
        $sizes    = [];

        // Act
        app(SpellRepositoryInterface::class)->chunkAll(1500, function (Collection $spells) use (&$seen, &$sizes): void {
            $sizes[] = $spells->count();
            array_push($seen, ...$spells->pluck('id')->all());
        });

        // Assert
        $this->assertSame($spellIds->all(), $seen);
        $this->assertSame($spellIds->chunk(1500)->map->count()->values()->all(), $sizes);
    }

    #[Test]
    public function firstOrCreateLink_givenAnExistingAndANewLink_createsOnlyTheNewOne(): void
    {
        // Arrange
        $spell      = $this->createSpell();
        $existing   = SpellDungeon::create(['spell_id' => $spell->id, 'dungeon_id' => self::DUNGEON_ID]);
        $repository = app(SpellDungeonRepositoryInterface::class);

        // Act
        $found   = $repository->firstOrCreateLink($spell->id, self::DUNGEON_ID);
        $created = $repository->firstOrCreateLink($spell->id, self::OTHER_DUNGEON_ID);

        // Assert
        $this->assertSame($existing->id, $found->id);
        $this->assertTrue($created->wasRecentlyCreated);
        $this->assertSame(
            [self::DUNGEON_ID, self::OTHER_DUNGEON_ID],
            SpellDungeon::query()->where('spell_id', $spell->id)->orderBy('dungeon_id')->pluck('dungeon_id')->all(),
        );
    }

    #[Test]
    public function upsertBySpellIdAndEffectIndex_givenAnExistingAndANewEffect_overwritesTheOneAndInsertsTheOther(): void
    {
        // Arrange
        $spell = $this->createSpell();
        $other = $this->createSpell();
        SpellEffect::create($this->effectRow($spell->id, 0, 10.0));
        SpellEffect::create($this->effectRow($other->id, 0, 10.0));

        // Act
        app(SpellEffectRepositoryInterface::class)->upsertBySpellIdAndEffectIndex([
            $this->effectRow($spell->id, 0, 20.0),
            $this->effectRow($spell->id, 1, 30.0),
        ]);

        // Assert
        $this->assertEquals([0 => 20.0, 1 => 30.0], $this->basePointsByIndex($spell->id));
        $this->assertEquals([0 => 10.0], $this->basePointsByIndex($other->id));
    }

    #[Test]
    public function deleteBySpellIdExceptEffectIndexes_givenIndexes_deletesOnlyTheOtherEffectsOfTheSpell(): void
    {
        // Arrange
        $spell = $this->createSpell();
        $other = $this->createSpell();
        foreach ([0, 1, 2] as $effectIndex) {
            SpellEffect::create($this->effectRow($spell->id, $effectIndex, 10.0));
            SpellEffect::create($this->effectRow($other->id, $effectIndex, 10.0));
        }

        // Act
        $deleted = app(SpellEffectRepositoryInterface::class)->deleteBySpellIdExceptEffectIndexes($spell->id, [0, 2]);

        // Assert
        $this->assertSame(1, $deleted);
        $this->assertSame([0, 2], array_keys($this->basePointsByIndex($spell->id)));
        $this->assertSame([0, 1, 2], array_keys($this->basePointsByIndex($other->id)));
    }

    #[Test]
    public function deleteBySpellIdExceptEffectIndexes_givenNoIndexes_deletesNothing(): void
    {
        // Arrange
        $spell = $this->createSpell();
        SpellEffect::create($this->effectRow($spell->id, 0, 10.0));

        // Act
        $deleted = app(SpellEffectRepositoryInterface::class)->deleteBySpellIdExceptEffectIndexes($spell->id, []);

        // Assert
        $this->assertSame(0, $deleted);
        $this->assertSame([0], array_keys($this->basePointsByIndex($spell->id)));
    }

    /**
     * @param array<int, bool> $expected Whether each spell is flagged, keyed by spell id
     */
    private function assertPvpTalents(array $expected): void
    {
        $this->assertEquals(
            $expected,
            Spell::query()->whereKey(array_keys($expected))->get(['id', 'is_pvp_talent'])
                ->mapWithKeys(static fn(Spell $spell): array => [$spell->id => (bool)$spell->is_pvp_talent])
                ->all(),
        );
    }

    /**
     * @return array<string, int|float>
     */
    private function effectRow(int $spellId, int $effectIndex, float $basePoints): array
    {
        return [
            'spell_id'      => $spellId,
            'effect_index'  => $effectIndex,
            'effect_type'   => 2,
            'aura_type'     => 0,
            'base_points'   => $basePoints,
            'variance'      => 0.0,
            'period_ms'     => 0,
            'chain_targets' => 0,
        ];
    }

    /**
     * @return array<int, float>
     */
    private function basePointsByIndex(int $spellId): array
    {
        return SpellEffect::query()->where('spell_id', $spellId)->orderBy('effect_index')->pluck('base_points', 'effect_index')->all();
    }
}
