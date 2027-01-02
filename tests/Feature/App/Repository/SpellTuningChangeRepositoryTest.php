<?php

namespace Tests\Feature\App\Repository;

use App\Models\GameVersion\GameVersion;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellDungeon;
use App\Models\Spell\SpellTuningChange;
use App\Repositories\Interfaces\Spell\SpellTuningChangeRepositoryInterface;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('SpellTuning')]
#[Group(Tier::FULL)]
final class SpellTuningChangeRepositoryTest extends PublicTestCase
{
    use CreatesDungeon;

    private const string OLD_BUILD = '0.0.0.00011';

    private const string MID_BUILD = '0.0.0.00012';

    private const string NEW_BUILD = '0.0.0.00013';

    private SpellTuningChangeRepositoryInterface $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = app(SpellTuningChangeRepositoryInterface::class);
    }

    #[Test]
    public function getForSpell_givenChangesAcrossBuilds_returnsNewestBuildFirst(): void
    {
        // Arrange
        /** @var Collection<int, SpellTuningChange> $created */
        $created = new Collection();

        try {
            $created->push(SpellTuningChange::factory()->create(['from_build' => self::OLD_BUILD, 'to_build' => self::MID_BUILD, 'to_build_number' => 12, 'value_index' => 1]));
            $created->push(SpellTuningChange::factory()->create(['from_build' => self::OLD_BUILD, 'to_build' => self::MID_BUILD, 'to_build_number' => 12, 'value_index' => 0]));
            $created->push(SpellTuningChange::factory()->create(['from_build' => self::MID_BUILD, 'to_build' => self::NEW_BUILD, 'to_build_number' => 13, 'value_index' => 0]));
            $spellId = $created->firstOrFail()->spell_id;

            // Act
            $changes = $this->repository->getForSpell($spellId)->filter(
                static fn(SpellTuningChange $change): bool => $created->contains('id', $change->id),
            )->values();

            // Assert
            $this->assertCount(3, $changes);
            $this->assertSame([self::NEW_BUILD, self::MID_BUILD, self::MID_BUILD], $changes->pluck('to_build')->all());
            $this->assertSame([0, 0, 1], $changes->pluck('value_index')->all());
        } finally {
            $created->each(static fn(SpellTuningChange $change) => $change->delete());
        }
    }

    #[Test]
    public function getForBuild_givenDungeon_returnsOnlySpellsOfThatDungeon(): void
    {
        // Arrange
        $created      = new Collection();
        $spellDungeon = null;

        try {
            [$spellIn, $spellOut] = Spell::query()->where('hidden_on_map', false)->orderBy('id')->limit(2)->get()->all();
            $gameVersionId        = $spellIn->game_version_id;
            $dungeon              = $this->createDungeon(['active' => true]);

            $spellDungeon = SpellDungeon::query()->create(['spell_id' => $spellIn->id, 'dungeon_id' => $dungeon->id]);

            $created->push(SpellTuningChange::factory()->create(['spell_id' => $spellIn->id, 'game_version_id' => $gameVersionId, 'to_build' => self::NEW_BUILD, 'to_build_number' => 13, 'delta' => 0.1]));
            $created->push(SpellTuningChange::factory()->create(['spell_id' => $spellOut->id, 'game_version_id' => $gameVersionId, 'to_build' => self::NEW_BUILD, 'to_build_number' => 13, 'delta' => 0.5]));

            // Act
            $scoped = $this->repository->getForBuild($gameVersionId, self::NEW_BUILD, $dungeon);
            $all    = $this->repository->getForBuild($gameVersionId, self::NEW_BUILD, null);

            // Assert
            $this->assertSame([$spellIn->id], $scoped->pluck('spell_id')->all());
            $this->assertTrue($scoped->firstOrFail()->relationLoaded('spell'));
            // Unscoped: biggest swing first
            $this->assertSame([$spellOut->id, $spellIn->id], $all->pluck('spell_id')->all());
        } finally {
            $created->each(static fn(SpellTuningChange $change) => $change->delete());
            $spellDungeon?->delete();
        }
    }

    #[Test]
    public function replaceForBuild_givenExistingRows_replacesOnlyThatBuild(): void
    {
        // Arrange
        /** @var Collection<int, SpellTuningChange> $created */
        $created = new Collection();

        try {
            $other = SpellTuningChange::factory()->create(['to_build' => self::MID_BUILD, 'to_build_number' => 12]);
            $created->push($other);
            $stale              = SpellTuningChange::factory()->create(['to_build' => self::NEW_BUILD, 'to_build_number' => 13]);
            $row                = $stale->only(['game_version_id', 'spell_id', 'from_build', 'to_build', 'to_build_number', 'value_index', 'old_coefficient', 'new_coefficient', 'old_text', 'new_text', 'delta']);
            $row['change_type'] = $stale->change_type->value;
            $this->assertNotNull($stale->kind);
            $row['kind']     = $stale->kind->value;
            $row['new_text'] = 'replaced';

            // Act
            $inserted = $this->repository->replaceForBuild($stale->game_version_id, self::NEW_BUILD, [$row, $row]);

            // Assert
            $this->assertSame(2, $inserted);
            $remaining = SpellTuningChange::query()->where('to_build', self::NEW_BUILD)->get();
            $this->assertCount(2, $remaining);
            $this->assertSame(['replaced', 'replaced'], $remaining->pluck('new_text')->all());
            $this->assertNotNull(SpellTuningChange::query()->find($other->id), 'Rows of other builds must survive');
            $created->push(...$remaining->all());
        } finally {
            $created->each(static fn(SpellTuningChange $change) => $change->delete());
        }
    }

    #[Test]
    public function replaceForBuild_givenSameBuildOnAnotherGameVersion_leavesItsRowsAlone(): void
    {
        // Arrange
        /** @var Collection<int, SpellTuningChange> $created */
        $created = new Collection();

        try {
            $stale = SpellTuningChange::factory()->create(['to_build' => self::NEW_BUILD, 'to_build_number' => 13]);
            $created->push($stale);
            $otherGameVersionId = GameVersion::query()->whereKeyNot($stale->game_version_id)->orderBy('id')->firstOrFail()->id;
            $otherGameVersion   = SpellTuningChange::factory()->create([
                'game_version_id' => $otherGameVersionId,
                'to_build'        => self::NEW_BUILD,
                'to_build_number' => 13,
            ]);
            $created->push($otherGameVersion);
            $row                = $stale->only(['game_version_id', 'spell_id', 'from_build', 'to_build', 'to_build_number', 'value_index', 'old_coefficient', 'new_coefficient', 'old_text', 'new_text', 'delta']);
            $row['change_type'] = $stale->change_type->value;
            $this->assertNotNull($stale->kind);
            $row['kind']     = $stale->kind->value;
            $row['new_text'] = 'replaced';

            // Act
            $this->repository->replaceForBuild($stale->game_version_id, self::NEW_BUILD, [$row]);

            // Assert
            $created->push(...SpellTuningChange::query()->where('to_build', self::NEW_BUILD)->whereKeyNot([$stale->id, $otherGameVersion->id])->get()->all());
            $this->assertNull(SpellTuningChange::query()->find($stale->id));
            $this->assertNotNull(SpellTuningChange::query()->find($otherGameVersion->id), 'Rows of the same build on another game version must survive');
        } finally {
            $created->each(static fn(SpellTuningChange $change) => $change->delete());
        }
    }

    #[Test]
    public function getAllForMappingExport_givenUnorderedChanges_returnsThemByBuildNumberThenSpellThenValueThenId(): void
    {
        // Arrange
        /** @var Collection<int, SpellTuningChange> $created */
        $created                      = new Collection();
        [$firstSpellId, $lastSpellId] = Spell::query()->orderBy('id')->limit(2)->pluck('id')->all();

        try {
            foreach ([
                'last'   => ['to_build_number' => 13, 'spell_id' => $firstSpellId, 'value_index' => 0],
                'fourth' => ['to_build_number' => 12, 'spell_id' => $lastSpellId, 'value_index' => 0],
                'third'  => ['to_build_number' => 12, 'spell_id' => $firstSpellId, 'value_index' => 1],
                'first'  => ['to_build_number' => 12, 'spell_id' => $firstSpellId, 'value_index' => 0],
                'second' => ['to_build_number' => 12, 'spell_id' => $firstSpellId, 'value_index' => 0],
            ] as $name => $attributes) {
                $created->push(SpellTuningChange::factory()->create([...$attributes, 'to_build' => self::NEW_BUILD, 'new_text' => $name]));
            }

            // Act
            $names = $this->repository->getAllForMappingExport()->where('to_build', self::NEW_BUILD)->pluck('new_text')->all();

            // Assert
            $this->assertSame(['first', 'second', 'third', 'fourth', 'last'], $names);
        } finally {
            $created->each(static fn(SpellTuningChange $change) => $change->delete());
        }
    }
}
