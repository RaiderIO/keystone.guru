<?php

namespace Tests\Feature\Controller\Dungeon;

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Models\Season;
use App\Service\RaiderIO\RaiderIOSeasonSlug;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Fixtures\Traits\CreatesSeason;
use Tests\TestCases\PublicTestCase;

#[Group('Controller')]
#[Group('DungeonHeatmap')]
final class DungeonHeatmapControllerSeasonTest extends PublicTestCase
{
    use CreatesDungeon;
    use CreatesSeason;

    private const string ROUTE_VIEW = 'dungeon.heatmap.gameversion.view.floor';

    private const string ROUTE_EMBED = 'dungeon.heatmap.gameversion.embed.floor';

    private Dungeon $dungeon;

    private MappingVersion $olderMappingVersion;

    private MappingVersion $currentMappingVersion;

    private Season $olderSeason;

    private Season $newerSeason;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->dungeon = $this->createDungeon(['active' => true, 'heatmap_enabled' => true], mappingVersionAttributes: [
            'created_at' => now()->subMonths(20)->toDateTimeString(),
        ]);
        $this->olderMappingVersion   = $this->dungeon->getCurrentMappingVersionOrFail();
        $this->currentMappingVersion = MappingVersion::create([
            'game_version_id'       => GameVersion::getDefaultGameVersion()->id,
            'dungeon_id'            => $this->dungeon->id,
            'version'               => 2,
            'enemy_forces_required' => 100,
            'timer_max_seconds'     => 1800,
            'facade_enabled'        => false,
            'mdt_changes_pending'   => false,
        ]);

        $this->olderSeason = $this->createSeason([
            'start'          => now()->subYears(2)->toDateTimeString(),
            'item_level_min' => 111,
            'item_level_max' => 222,
        ], [$this->dungeon->id]);
        $this->newerSeason = $this->createSeason(['start' => now()->subYear()->toDateTimeString()], [$this->dungeon->id]);

        config(['keystoneguru.heatmap.first_season_id' => $this->olderSeason->id]);
    }

    #[Test]
    #[DataProvider('pageRouteProvider')]
    public function page_givenAnEarlierSeason_showsTheMapAndTheBoundsOfThatSeason(string $routeName): void
    {
        // Act
        $response = $this->get($this->pageUrl($routeName, ['season' => RaiderIOSeasonSlug::forSeason($this->olderSeason)]));

        // Assert
        $response->assertOk();
        $response->assertViewHas('season', fn(Season $season): bool => $season->id === $this->olderSeason->id);
        $response->assertViewHas('mappingVersion', fn(MappingVersion $mappingVersion): bool => $mappingVersion->id === $this->olderMappingVersion->id);
        $response->assertViewHas('itemLevelMin', 111);
        $response->assertViewHas('itemLevelMax', 222);
        $response->assertSeeInOrder([
            'id="filter_season"',
            $this->optionHtml($this->newerSeason, false),
            $this->optionHtml($this->olderSeason, true),
        ], false);
    }

    #[Test]
    #[DataProvider('pageRouteProvider')]
    public function page_givenNoSeason_showsTheCurrentMapAndTheLatestSeason(string $routeName): void
    {
        // Act
        $response = $this->get($this->pageUrl($routeName));

        // Assert
        $response->assertOk();
        $response->assertViewHas('season', fn(Season $season): bool => $season->id === $this->newerSeason->id);
        $response->assertViewHas('mappingVersion', fn(MappingVersion $mappingVersion): bool => $mappingVersion->id === $this->currentMappingVersion->id);
    }

    #[Test]
    #[DataProvider('pageRouteProvider')]
    public function page_givenASeasonWithoutTheDungeon_redirectsToThePageWithoutThatSeason(string $routeName): void
    {
        // Arrange
        $otherSeason = $this->createSeason();

        // Act
        $response = $this->from('https://example.com/recap')->get($this->pageUrl($routeName, [
            'season'         => RaiderIOSeasonSlug::forSeason($otherSeason),
            'minMythicLevel' => 12,
        ]));

        // Assert
        $response->assertRedirect($this->pageUrl($routeName, ['minMythicLevel' => 12]));
    }

    #[Test]
    #[DataProvider('unknownSeasonProvider')]
    public function embed_givenAnUnknownSeason_redirectsToTheEmbedWithoutThatSeason(mixed $season): void
    {
        // Act
        $response = $this->from('https://example.com/recap')->get($this->pageUrl(self::ROUTE_EMBED, ['season' => $season]));

        // Assert
        $response->assertRedirect($this->pageUrl(self::ROUTE_EMBED));
    }

    #[Test]
    public function page_givenAnEarlierSeasonThatIsNotOffered_addsItToTheOfferedSeasons(): void
    {
        // Arrange
        config(['keystoneguru.heatmap.first_season_id' => $this->newerSeason->id]);

        // Act
        $response = $this->get($this->pageUrl(self::ROUTE_VIEW, ['season' => RaiderIOSeasonSlug::forSeason($this->olderSeason)]));

        // Assert
        $response->assertOk();
        $response->assertViewHas('heatmapSeasons', fn(Collection $seasons): bool => $seasons->pluck('id')->all() === [$this->newerSeason->id, $this->olderSeason->id]);
    }

    #[Test]
    public function page_givenASingleSeason_hidesTheSeasonSelect(): void
    {
        // Arrange
        config(['keystoneguru.heatmap.first_season_id' => $this->newerSeason->id]);

        // Act
        $response = $this->get($this->pageUrl(self::ROUTE_VIEW));

        // Assert
        $response->assertOk();
        $response->assertSee('id="filter_weekly_affix_groups"', false);
        $response->assertDontSee('id="filter_season"', false);
    }

    #[Test]
    public function viewDungeon_givenASeason_keepsItInTheRedirectToTheFloor(): void
    {
        // Arrange
        $season = RaiderIOSeasonSlug::forSeason($this->olderSeason);

        // Act
        $response = $this->get(route('dungeon.heatmap.gameversion.view', [
            'gameVersion' => GameVersion::getDefaultGameVersion(),
            'dungeon'     => $this->dungeon,
            'season'      => $season,
        ]));

        // Assert
        $response->assertRedirect($this->pageUrl(self::ROUTE_VIEW, ['season' => $season]));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pageRouteProvider(): array
    {
        return [
            'view'  => [self::ROUTE_VIEW],
            'embed' => [self::ROUTE_EMBED],
        ];
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function unknownSeasonProvider(): array
    {
        return [
            'unknown expansion' => ['season-xyz-1'],
            'unknown index'     => ['season-tww-9'],
            'ptr season'        => ['season-mn-2-ptr'],
            'not a season'      => ['bogus'],
            'array'             => [['season-tww-1']],
        ];
    }

    /**
     * @param array<string, mixed> $query
     */
    private function pageUrl(string $routeName, array $query = []): string
    {
        return route($routeName, [
            'gameVersion' => GameVersion::getDefaultGameVersion(),
            'dungeon'     => $this->dungeon,
            'floorIndex'  => 1,
        ] + $query);
    }

    private function optionHtml(Season $season, bool $selected): string
    {
        return sprintf('<option value="%s"%s>%s', RaiderIOSeasonSlug::forSeason($season), $selected ? ' selected="selected"' : '', $season->name_long);
    }
}
