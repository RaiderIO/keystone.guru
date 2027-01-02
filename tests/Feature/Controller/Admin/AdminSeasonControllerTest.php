<?php

namespace Tests\Feature\Controller\Admin;

use App\Models\Affix;
use App\Models\Dungeon;
use App\Models\Expansion;
use App\Models\Laratrust\Role;
use App\Models\Season;
use App\Models\SeasonNpcWorthSetting;
use App\Models\User;
use App\Repositories\Interfaces\SeasonNpcWorthSettingRepositoryInterface;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Controller')]
#[Group('Admin')]
final class AdminSeasonControllerTest extends PublicTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->be(User::findOrFail(1));
    }

    #[Test]
    public function get_asAdmin_returnsOk(): void
    {
        // Arrange

        // Act
        $response = $this->get(route('admin.seasons'));

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function get_asAdmin_ordersSeasonsByIdDescending(): void
    {
        // Arrange
        $ids = Season::query()->orderByDesc('id')->pluck('id')->toArray();

        // Act
        $response = $this->get(route('admin.seasons'));

        // Assert
        $response->assertOk();
        $this->assertSame($ids, $response->viewData('models')->pluck('id')->toArray());
    }

    #[Test]
    public function get_asNonAdmin_returnsForbidden(): void
    {
        // Arrange
        $user = User::factory()->create();
        $user->addRole(Role::query()->where('name', Role::ROLE_USER)->firstOrFail());
        $this->be($user);

        try {
            // Act
            $response = $this->get(route('admin.seasons'));

            // Assert
            $response->assertForbidden();
        } finally {
            $user->delete();
        }
    }

    #[Test]
    public function edit_givenExistingSeason_returnsOk(): void
    {
        // Arrange
        $season = Season::query()->firstOrFail();

        // Act
        $response = $this->get(route('admin.season.edit', $season));

        // Assert
        $response->assertOk();
        $response->assertViewHas('season', fn(Season $viewSeason) => $viewSeason->id === $season->id);
        $response->assertViewHas('selectedDungeonIds', $season->seasonDungeons()->pluck('dungeon_id')->toArray());
    }

    #[Test]
    public function create_givenAllDeclaredSeasonIdsAlreadyUsed_showsNoAvailableIdsWarning(): void
    {
        // Arrange - every Season::SEASON_* constant already has a seeded row in the fixture DB, so
        // this is the only reachable state for the create page today.
        $this->assertEmpty(Season::getAvailableIds(), 'Fixture DB assumption changed - add a covering test for the id-select branch.');

        // Act
        $response = $this->get(route('admin.season.new'));

        // Assert
        $response->assertOk();
        $response->assertSee(__('view_admin.season.edit.no_available_ids'));
    }

    #[Test]
    public function edit_givenSeasonWithNoSeasonalAffix_preselectsNoneOption(): void
    {
        // Arrange
        $season = Season::create([
            'expansion_id'            => Expansion::query()->firstOrFail()->id,
            'seasonal_affix_id'       => null,
            'index'                   => 994,
            'start'                   => '2026-01-01 00:00:00',
            'presets'                 => 0,
            'affix_group_count'       => 4,
            'start_affix_group_index' => 0,
            'key_level_min'           => 2,
            'key_level_max'           => 30,
        ]);

        try {
            // Act
            $response = $this->get(route('admin.season.edit', $season));

            // Assert - a real bug: without this, the browser silently preselects the
            // alphabetically-first seasonal affix instead of leaving the field unset.
            $response->assertOk();
            $response->assertSee('value="-1" selected="selected"', false);
        } finally {
            $season->delete();
        }
    }

    #[Test]
    public function update_givenRealSeasonalAffixId_persistsAndPreselectsIt(): void
    {
        // Arrange
        $expansion = Expansion::query()->firstOrFail();
        $affix     = Affix::whereIn('key', Affix::SEASONAL_AFFIXES)->firstOrFail();
        $season    = Season::create([
            'expansion_id'            => $expansion->id,
            'seasonal_affix_id'       => null,
            'index'                   => 993,
            'start'                   => '2026-01-01 00:00:00',
            'presets'                 => 0,
            'affix_group_count'       => 4,
            'start_affix_group_index' => 0,
            'key_level_min'           => 2,
            'key_level_max'           => 30,
        ]);

        try {
            // Act
            $response = $this->patch(route('admin.season.update', $season), [
                'expansion_id'            => $expansion->id,
                'seasonal_affix_id'       => $affix->affix_id,
                'index'                   => 993,
                'start'                   => '2026-01-01 00:00:00',
                'affix_group_count'       => 4,
                'start_affix_group_index' => 0,
                'key_level_min'           => 2,
                'key_level_max'           => 30,
            ]);

            // Assert
            $response->assertOk();
            $this->assertSame($affix->affix_id, self::freshModel($season)->seasonal_affix_id);
            $response->assertSee(sprintf('value="%d" selected="selected"', $affix->affix_id), false);
        } finally {
            $season->delete();
        }
    }

    #[Test]
    public function edit_givenSeasonWithMultipleDungeons_preselectsAllOfThem(): void
    {
        // Arrange - a regression test for a real bug: the multi-select builder truncated the
        // preselected values down to the first one whenever `multiple` was applied as a plain
        // HTML attribute instead of via the builder's dedicated `multiple()` method.
        $expansion = Expansion::query()->firstOrFail();
        $dungeons  = Dungeon::query()->orderBy('id')->limit(3)->get();
        $season    = Season::create([
            'expansion_id'            => $expansion->id,
            'index'                   => 987,
            'start'                   => '2026-01-01 00:00:00',
            'presets'                 => 0,
            'affix_group_count'       => 4,
            'start_affix_group_index' => 0,
            'key_level_min'           => 2,
            'key_level_max'           => 30,
        ]);
        $season->syncDungeons($dungeons->pluck('id')->toArray());

        try {
            // Act
            $response = $this->get(route('admin.season.edit', $season));

            // Assert - match the option's value AND text together so this can't pass by
            // accidentally matching the unrelated expansion_id/seasonal_affix_id selects, which
            // may share the same numeric id as a dungeon.
            $response->assertOk();
            foreach ($dungeons as $dungeon) {
                $response->assertSee(sprintf('value="%d" selected="selected">%s', $dungeon->id, e(__($dungeon->name))), false);
            }
        } finally {
            $season->syncDungeons([]);
            $season->delete();
        }
    }

    #[Test]
    public function update_givenValidDataWithDungeons_syncsDungeonsAndDefaultsPresetsAndSeasonalAffixId(): void
    {
        // Arrange
        $expansion = Expansion::query()->firstOrFail();
        $dungeons  = Dungeon::query()->limit(2)->get();
        $season    = Season::create([
            'expansion_id'            => $expansion->id,
            'seasonal_affix_id'       => null,
            'index'                   => 999,
            'start'                   => '2026-01-01 00:00:00',
            'presets'                 => 5,
            'affix_group_count'       => 10,
            'start_affix_group_index' => 0,
            'key_level_min'           => 2,
            'key_level_max'           => 30,
        ]);

        try {
            // Act - presets is omitted so the controller must default it back to 0
            $response = $this->patch(route('admin.season.update', $season), [
                'expansion_id'            => $expansion->id,
                'seasonal_affix_id'       => -1,
                'index'                   => 999,
                'start'                   => '2026-01-01 00:00:00',
                'affix_group_count'       => 10,
                'start_affix_group_index' => 0,
                'key_level_min'           => 2,
                'key_level_max'           => 30,
                'dungeon_ids'             => $dungeons->pluck('id')->toArray(),
            ]);

            // Assert
            $response->assertOk();
            $season->refresh();
            $this->assertSame(0, $season->presets);
            $this->assertNull($season->seasonal_affix_id, '-1 (the "none selected" option) must be normalized to null');
            $this->assertEqualsCanonicalizing(
                $dungeons->pluck('id')->toArray(),
                $season->seasonDungeons()->pluck('dungeon_id')->toArray(),
            );
        } finally {
            $season->syncDungeons([]);
            $season->delete();
        }
    }

    #[Test]
    public function savenew_givenStartAffixGroupIndexNotLessThanCount_returnsValidationError(): void
    {
        // Arrange
        $expansion = Expansion::query()->firstOrFail();

        // Act
        $response = $this->post(route('admin.season.savenew'), [
            'expansion_id'            => $expansion->id,
            'seasonal_affix_id'       => -1,
            'index'                   => 998,
            'start'                   => '2026-01-01 00:00:00',
            'affix_group_count'       => 4,
            'start_affix_group_index' => 4,
            'key_level_min'           => 2,
            'key_level_max'           => 30,
        ]);

        // Assert
        $response->assertSessionHasErrors('start_affix_group_index');
        $this->assertFalse(Season::query()->where('index', 998)->exists());
    }

    #[Test]
    public function savenew_givenNoId_returnsValidationError(): void
    {
        // Arrange
        $expansion = Expansion::query()->firstOrFail();

        // Act
        $response = $this->post(route('admin.season.savenew'), [
            'expansion_id'            => $expansion->id,
            'seasonal_affix_id'       => -1,
            'index'                   => 996,
            'start'                   => '2026-01-01 00:00:00',
            'affix_group_count'       => 4,
            'start_affix_group_index' => 0,
            'key_level_min'           => 2,
            'key_level_max'           => 30,
        ]);

        // Assert
        $response->assertSessionHasErrors('id');
        $this->assertFalse(Season::query()->where('index', 996)->exists());
    }

    #[Test]
    public function savenew_givenIdNotDeclaredAsSeasonConstant_returnsValidationError(): void
    {
        // Arrange
        $expansion = Expansion::query()->firstOrFail();

        // Act
        $response = $this->post(route('admin.season.savenew'), [
            'id'                      => 90000,
            'expansion_id'            => $expansion->id,
            'seasonal_affix_id'       => -1,
            'index'                   => 995,
            'start'                   => '2026-01-01 00:00:00',
            'affix_group_count'       => 4,
            'start_affix_group_index' => 0,
            'key_level_min'           => 2,
            'key_level_max'           => 30,
        ]);

        // Assert
        $response->assertSessionHasErrors('id');
        $this->assertFalse(Season::query()->where('index', 995)->exists());
    }

    #[Test]
    public function savenew_givenIdAlreadyTaken_returnsValidationError(): void
    {
        // Arrange
        $expansion     = Expansion::query()->firstOrFail();
        $alreadyUsedId = Season::query()->value('id');

        // Act
        $response = $this->post(route('admin.season.savenew'), [
            'id'                      => $alreadyUsedId,
            'expansion_id'            => $expansion->id,
            'seasonal_affix_id'       => -1,
            'index'                   => 992,
            'start'                   => '2026-01-01 00:00:00',
            'affix_group_count'       => 4,
            'start_affix_group_index' => 0,
            'key_level_min'           => 2,
            'key_level_max'           => 30,
        ]);

        // Assert
        $response->assertSessionHasErrors('id');
        $this->assertFalse(Season::query()->where('index', 992)->exists());
    }

    #[Test]
    public function savenew_givenAvailableDeclaredId_persistsThatExactIdRatherThanAnAutoIncrementedOne(): void
    {
        // Arrange - the fixture DB has every Season::SEASON_* constant already seeded (see
        // create_givenAllDeclaredSeasonIdsAlreadyUsed_showsNoAvailableIdsWarning), so there is
        // never a "naturally" free id to post. Free one up for the duration of this test only,
        // inside a DB transaction that is always rolled back, instead of permanently mutating the
        // shared season fixtures. This is the regression test for SeasonController::store()'s
        // explicit `$season->id = $id` assignment: it must persist the requested constant, not
        // whatever id MySQL's AUTO_INCREMENT would hand out.
        $expansion = Expansion::query()->firstOrFail();
        $freedId   = Season::query()->max('id');

        DB::beginTransaction();

        try {
            Season::query()->where('id', $freedId)->delete();

            // Act
            $response = $this->post(route('admin.season.savenew'), [
                'id'                      => $freedId,
                'expansion_id'            => $expansion->id,
                'seasonal_affix_id'       => -1,
                'index'                   => 989,
                'start'                   => '2026-01-01 00:00:00',
                'affix_group_count'       => 4,
                'start_affix_group_index' => 0,
                'key_level_min'           => 2,
                'key_level_max'           => 30,
            ]);

            // Assert
            $response->assertRedirect();
            $season = Season::query()->where('index', 989)->firstOrFail();
            $this->assertSame($freedId, $season->id);
        } finally {
            DB::rollBack();
        }
    }

    #[Test]
    public function update_givenActiveOmitted_persistsAsFalse(): void
    {
        // Arrange - checkboxes don't submit when unchecked, so 'active' is simply absent from the payload
        $expansion = Expansion::query()->firstOrFail();
        $season    = Season::create([
            'expansion_id'            => $expansion->id,
            'index'                   => 991,
            'start'                   => '2026-01-01 00:00:00',
            'active'                  => true,
            'presets'                 => 0,
            'affix_group_count'       => 4,
            'start_affix_group_index' => 0,
            'key_level_min'           => 2,
            'key_level_max'           => 30,
        ]);

        try {
            // Act
            $response = $this->patch(route('admin.season.update', $season), [
                'expansion_id'            => $expansion->id,
                'seasonal_affix_id'       => -1,
                'index'                   => 991,
                'start'                   => '2026-01-01 00:00:00',
                'affix_group_count'       => 4,
                'start_affix_group_index' => 0,
                'key_level_min'           => 2,
                'key_level_max'           => 30,
            ]);

            // Assert
            $response->assertOk();
            $this->assertFalse(self::freshModel($season)->active);
        } finally {
            $season->delete();
        }
    }

    #[Test]
    public function update_givenActiveChecked_persistsAsTrue(): void
    {
        // Arrange
        $expansion = Expansion::query()->firstOrFail();
        $season    = Season::create([
            'expansion_id'            => $expansion->id,
            'index'                   => 990,
            'start'                   => '2026-01-01 00:00:00',
            'active'                  => false,
            'presets'                 => 0,
            'affix_group_count'       => 4,
            'start_affix_group_index' => 0,
            'key_level_min'           => 2,
            'key_level_max'           => 30,
        ]);

        try {
            // Act
            $response = $this->patch(route('admin.season.update', $season), [
                'expansion_id'            => $expansion->id,
                'seasonal_affix_id'       => -1,
                'index'                   => 990,
                'start'                   => '2026-01-01 00:00:00',
                'active'                  => 1,
                'affix_group_count'       => 4,
                'start_affix_group_index' => 0,
                'key_level_min'           => 2,
                'key_level_max'           => 30,
            ]);

            // Assert
            $response->assertOk();
            $this->assertTrue(self::freshModel($season)->active);
        } finally {
            $season->delete();
        }
    }

    #[Test]
    public function update_givenNpcWorthKeyLevelBrackets_persistsThemSortedAndUniqueAndShowsThem(): void
    {
        // Arrange
        $season = $this->createSeasonForBrackets(989, null);

        try {
            // Act
            $response = $this->patch(route('admin.season.update', $season), $this->getBracketsPayload($season, ' 17, 2,10 ,10'));

            // Assert
            $response->assertOk();
            $this->assertSame([2, 10, 17], app(SeasonNpcWorthSettingRepositoryInterface::class)->getKeyLevelBrackets($season->id));
            $response->assertSee('value="2, 10, 17"', false);
        } finally {
            SeasonNpcWorthSetting::query()->where('season_id', $season->id)->delete();
            $season->delete();
        }
    }

    #[Test]
    public function update_givenEmptyNpcWorthKeyLevelBrackets_fallsBackToTheDefault(): void
    {
        // Arrange
        $season = $this->createSeasonForBrackets(988, [2, 5]);

        try {
            // Act
            $response = $this->patch(route('admin.season.update', $season), $this->getBracketsPayload($season, ''));

            // Assert
            $response->assertOk();
            $this->assertNull(app(SeasonNpcWorthSettingRepositoryInterface::class)->getKeyLevelBrackets($season->id));
        } finally {
            SeasonNpcWorthSetting::query()->where('season_id', $season->id)->delete();
            $season->delete();
        }
    }

    #[Test]
    public function update_givenMalformedNpcWorthKeyLevelBrackets_returnsValidationErrorAndKeepsThem(): void
    {
        // Arrange
        $season = $this->createSeasonForBrackets(987, [2, 5]);

        try {
            // Act
            $response = $this->patch(route('admin.season.update', $season), $this->getBracketsPayload($season, '2, ten'));

            // Assert
            $response->assertSessionHasErrors('npc_worth_key_level_brackets');
            $this->assertSame([2, 5], app(SeasonNpcWorthSettingRepositoryInterface::class)->getKeyLevelBrackets($season->id));
        } finally {
            SeasonNpcWorthSetting::query()->where('season_id', $season->id)->delete();
            $season->delete();
        }
    }

    #[Test]
    public function update_givenNewDungeonSet_replacesSeasonDungeons(): void
    {
        // Arrange
        $expansion = Expansion::query()->firstOrFail();
        $dungeons  = Dungeon::query()->limit(3)->get();

        $season = Season::create([
            'expansion_id'            => $expansion->id,
            'index'                   => 997,
            'start'                   => '2026-01-01 00:00:00',
            'presets'                 => 0,
            'affix_group_count'       => 4,
            'start_affix_group_index' => 0,
            'key_level_min'           => 2,
            'key_level_max'           => 30,
        ]);
        $season->syncDungeons([$dungeons->firstOrFail()->id]);

        try {
            $newDungeonIds = $dungeons->skip(1)->pluck('id')->toArray();

            // Act
            $response = $this->patch(route('admin.season.update', $season), [
                'expansion_id'            => $expansion->id,
                'seasonal_affix_id'       => -1,
                'index'                   => 997,
                'start'                   => '2026-01-01 00:00:00',
                'affix_group_count'       => 4,
                'start_affix_group_index' => 0,
                'key_level_min'           => 2,
                'key_level_max'           => 30,
                'dungeon_ids'             => $newDungeonIds,
            ]);

            // Assert
            $response->assertOk();
            $this->assertEqualsCanonicalizing(
                $newDungeonIds,
                $season->seasonDungeons()->pluck('dungeon_id')->toArray(),
            );
        } finally {
            $season->syncDungeons([]);
            $season->delete();
        }
    }

    /**
     * @param list<int>|null $brackets
     */
    private function createSeasonForBrackets(int $index, ?array $brackets): Season
    {
        $season = Season::create([
            'expansion_id'            => Expansion::query()->firstOrFail()->id,
            'index'                   => $index,
            'start'                   => '2026-01-01 00:00:00',
            'active'                  => false,
            'presets'                 => 0,
            'affix_group_count'       => 4,
            'start_affix_group_index' => 0,
            'key_level_min'           => 2,
            'key_level_max'           => 30,
        ]);
        app(SeasonNpcWorthSettingRepositoryInterface::class)->setKeyLevelBrackets($season->id, $brackets);

        return $season;
    }

    /**
     * @return array<string, mixed>
     */
    private function getBracketsPayload(Season $season, string $brackets): array
    {
        return [
            'expansion_id'                 => $season->expansion_id,
            'seasonal_affix_id'            => -1,
            'index'                        => $season->index,
            'start'                        => '2026-01-01 00:00:00',
            'affix_group_count'            => 4,
            'start_affix_group_index'      => 0,
            'key_level_min'                => 2,
            'key_level_max'                => 30,
            'npc_worth_key_level_brackets' => $brackets,
        ];
    }
}
