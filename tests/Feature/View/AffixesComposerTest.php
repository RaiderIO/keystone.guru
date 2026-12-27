<?php

namespace Tests\Feature\View;

use App\Models\Affix;
use App\Models\Dungeon;
use App\Models\DungeonKey;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Expansion;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Support\Str;
use Illuminate\View\View;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

/**
 * The affix picker of the create route form and the route settings offers what DungeonRouteSaveService accepts.
 */
#[Group('ViewComposer')]
#[Group('AffixesComposer')]
final class AffixesComposerTest extends PublicTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsGuest();
    }

    #[Test]
    public function render_givenANewRoute_offersEveryDungeonTheAffixGroupsOfTheSeasonItIsSavedWith(): void
    {
        // Arrange - as DungeonRouteSaveService::resolveSeasonForEdit()
        $seasonService   = app(SeasonServiceInterface::class);
        $expectedSeasons = Dungeon::query()->where('active', true)->get()
            ->mapWithKeys(static fn(Dungeon $dungeon): array => [
                $dungeon->id => ($seasonService->getUpcomingSeasonForDungeon($dungeon) ?? $seasonService->getMostRecentSeasonForDungeon($dungeon))?->id,
            ]);
        $this->assertGreaterThan(5, $expectedSeasons->filter()->unique()->count(), 'Expected dungeons of several seasons');
        $this->assertContains(null, $expectedSeasons, 'Expected a dungeon without a season');

        // Act
        $html = $this->renderAffixes(null);

        // Assert
        $options = $this->getInlineOptions($html);
        $this->assertSame(
            $expectedSeasons->all(),
            $expectedSeasons->map(static fn(?int $seasonId, int $dungeonId): ?int => $options['dungeonSeasonIds'][$dungeonId] ?? null)->all(),
        );

        $region = GameServerRegion::getDefaultRegion();
        foreach (Season::query()->with(['expansion', 'affixGroups'])->whereIn('id', $expectedSeasons->filter()->unique())->get() as $season) {
            $affixGroupIds = $season->getSelectableAffixGroups()->pluck('id')->all();
            $this->assertNotEmpty($affixGroupIds);
            $this->assertSame($affixGroupIds, array_column($options['seasons'][$season->id]['affix_groups'], 'id'));
            $this->assertSame($affixGroupIds, $this->getRowAffixGroupIds($html, $season->id));
            $this->assertSame(
                app(SeasonAffixGroupServiceInterface::class)->getDefaultAffixGroup($season, $region)?->id,
                $options['seasons'][$season->id]['default_affix_group_id'],
            );
        }
    }

    #[Test]
    public function render_givenASeasonWithTeemingAffixGroups_leavesThoseOut(): void
    {
        // Arrange
        $season          = Season::findOrFail(Season::SEASON_BFA_S4);
        $teemingGroupIds = $season->affixGroups->filter->hasAffix(Affix::AFFIX_TEEMING)->pluck('id');
        $this->assertNotEmpty($teemingGroupIds);

        // Act
        $html = $this->renderAffixes(null);

        // Assert
        $rowAffixGroupIds = $this->getRowAffixGroupIds($html, $season->id);
        $this->assertCount($season->affixGroups->count() - $teemingGroupIds->count(), $rowAffixGroupIds);
        $this->assertEmpty($teemingGroupIds->intersect($rowAffixGroupIds));
    }

    #[Test]
    public function render_givenAnExistingRoute_offersOnlyTheAffixGroupsOfItsDungeonsSeason(): void
    {
        // Arrange - a dungeon of an earlier season than the current one
        $dungeon      = Dungeon::query()->where('key', DungeonKey::CITY_OF_THREADS->value)->firstOrFail();
        $dungeonRoute = DungeonRoute::factory()->create(['dungeon_id' => $dungeon->id, 'season_id' => Season::SEASON_TWW_S1]);

        try {
            // Act
            $html = $this->renderAffixes($dungeonRoute);

            // Assert
            $options = $this->getInlineOptions($html);
            $this->assertSame([$dungeon->id => Season::SEASON_TWW_S1], $options['dungeonSeasonIds']);
            $this->assertSame([Season::SEASON_TWW_S1], array_keys($options['seasons']));
            $this->assertCount(
                Season::findOrFail(Season::SEASON_TWW_S1)->getSelectableAffixGroups()->count(),
                $this->getRowAffixGroupIds($html, Season::SEASON_TWW_S1),
            );
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function render_givenADungeonOfTheCurrentSeason_offersTheEnemyPresetsOfThatSeasonsExpansion(): void
    {
        // Arrange - King's Rest was released in Battle for Azeroth, as was Freehold, which is not in the season
        $this->travelTo(Season::findOrFail(Season::SEASON_MIDNIGHT_S2)->start->addMonth());
        $kingsRest = Dungeon::query()->where('key', DungeonKey::KINGS_REST->value)->firstOrFail();
        $freehold  = Dungeon::query()->where('key', DungeonKey::FREEHOLD->value)->firstOrFail();

        // Act
        $html = $this->renderAffixes(null);

        // Assert
        $options = $this->getInlineOptions($html);
        $this->assertSame(Expansion::EXPANSION_MIDNIGHT, $options['presetExpansions'][$kingsRest->id]);
        $this->assertSame(Expansion::EXPANSION_BFA, $options['presetExpansions'][$freehold->id]);
    }

    /**
     * The inline code is pushed to the scripts section, which is emptied as soon as rendering is done.
     */
    private function renderAffixes(?DungeonRoute $dungeonRoute): string
    {
        return (string)view('common.group.affixes', [
            'dungeonroute'    => $dungeonRoute,
            'dungeonSelector' => '#dungeon',
            'defaultSelected' => [],
        ])->render(static fn(View $view, string $contents): string => $contents . $view->getFactory()->getSection('scripts'));
    }

    /** @return array<string, mixed> */
    private function getInlineOptions(string $html): array
    {
        return json_decode(Str::match("/'common\/group\/affixes', (\{.*\})\);/", $html), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<int> */
    private function getRowAffixGroupIds(string $html, int $seasonId): array
    {
        preg_match_all(sprintf('/season-%d\s+"[^>]*data-id="(\d+)"/', $seasonId), $html, $matches);

        return array_map(intval(...), $matches[1]);
    }
}
