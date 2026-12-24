<?php

namespace Tests\Feature\Controller\Compendium;

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Spell\SpellTuningBuild;
use App\Models\User;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\GeneratesRetailCompendiumUrls;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('Compendium')]
#[Group(Tier::FULL)]
final class CompendiumControllerTest extends PublicTestCase
{
    use GeneratesRetailCompendiumUrls;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::findOrFail(1));
    }

    #[Test]
    public function index_givenAdmin_returnsOk(): void
    {
        // Act
        $response = $this->get(route('compendium.index'));

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function index_givenAdmin_displaysSectionLinksAndRaiderIoCta(): void
    {
        // Act
        $response = $this->get(route('compendium.index'));

        // Assert
        $response->assertOk();
        $contextDungeon = Dungeon::getUserOrDefaultDungeon(User::findOrFail(1));
        $response->assertSee(route('npc.compendium.index.dungeon', ['dungeon' => $contextDungeon]));
        $response->assertSee(route('spell.compendium.index.dungeon', ['dungeon' => $contextDungeon]));
        $response->assertSee(route('compendium.activity.index'));
        $response->assertSee(route('compendium.class.index'));
        $response->assertSee('https://raider.io/addon');
    }

    #[Test]
    public function index_givenBuildWithoutChanges_countsItAsComparedBuild(): void
    {
        // Arrange
        $build = SpellTuningBuild::factory()->create(['to_build' => '0.0.0.00096', 'to_build_number' => 96]);
        Cache::forget('compendium.index.stats');

        try {
            // Act
            $response = $this->get(route('compendium.index'));

            // Assert
            $response->assertOk();
            $response->assertSeeText(sprintf('%s %s', number_format(SpellTuningBuild::query()->count()), __('view_compendium.index.cards.tuning.count_suffix')));
        } finally {
            $build->delete();
            Cache::forget('compendium.index.stats');
        }
    }

    #[Test]
    #[DataProvider('redirectToRetail_givenUrlWithoutGameVersion_dataProvider')]
    public function redirectToRetail_givenUrlWithoutGameVersion_redirectsPermanentlyToRetail(string $legacyPath, string $expectedPath): void
    {
        // Act
        $response = $this->get($legacyPath);

        // Assert
        $response->assertStatus(301);
        $response->assertRedirect(url($expectedPath));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function redirectToRetail_givenUrlWithoutGameVersion_dataProvider(): array
    {
        return [
            'overview'          => ['/compendium', '/compendium/retail'],
            'npc page'          => ['/compendium/npc/123-some-npc', '/compendium/retail/npc/123-some-npc'],
            'spell page'        => ['/compendium/spell/456-some-spell', '/compendium/retail/spell/456-some-spell'],
            'dungeon activity'  => ['/compendium/dungeon/arcway/activity/2026-01-02', '/compendium/retail/dungeon/arcway/activity/2026-01-02'],
            'with query string' => ['/compendium/tuning?page=2&sort=name', '/compendium/retail/tuning?page=2&sort=name'],
        ];
    }

    #[Test]
    #[DataProvider('redirectToRetail_givenPathStartingWithAGameVersionKey_dataProvider')]
    public function redirectToRetail_givenPathStartingWithAGameVersionKey_returnsNotFound(string $path): void
    {
        // Act
        $response = $this->get($path);

        // Assert
        $response->assertNotFound();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function redirectToRetail_givenPathStartingWithAGameVersionKey_dataProvider(): array
    {
        return [
            'unknown subpath of a versioned url' => ['/compendium/retail/nonsense'],
            'upper case game version key'        => ['/compendium/RETAIL/npc'],
            'mixed case game version key only'   => ['/compendium/Classic'],
        ];
    }

    #[Test]
    #[DataProvider('dungeonPage_givenDungeonTheGameVersionDoesNotShow_dataProvider')]
    public function dungeonPage_givenDungeonTheGameVersionDoesNotShow_returnsNotFound(string $retailDungeonPath, string $classicDungeonPath): void
    {
        // Act
        $retailDungeonResponse  = $this->get($retailDungeonPath);
        $classicDungeonResponse = $this->get($classicDungeonPath);

        // Assert
        $retailDungeonResponse->assertOk();
        $classicDungeonResponse->assertNotFound();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function dungeonPage_givenDungeonTheGameVersionDoesNotShow_dataProvider(): array
    {
        $paths = static fn(string $suffix): array => [
            sprintf('/compendium/retail/dungeon/arcway/%s', $suffix),
            sprintf('/compendium/retail/dungeon/blackfathom-deeps/%s', $suffix),
        ];

        return [
            'npc'          => $paths('npc'),
            'spell'        => $paths('spell'),
            'tuning'       => $paths('tuning'),
            'class'        => $paths('class/warrior'),
            'activity day' => $paths('activity/2026-01-02'),
        ];
    }

    #[Test]
    public function index_givenVisitorOnAnotherGameVersion_linksToTheUrlsGameVersion(): void
    {
        // Arrange
        $user = User::factory()->create(['game_version_id' => GameVersion::ALL[GameVersion::GAME_VERSION_CLASSIC_ERA]]);

        try {
            // Act
            $response = $this->actingAs($user)->get('/compendium/retail');

            // Assert
            $response->assertOk();
            $response->assertSee(__('view_common.layout.header.npc_compendium_description'), false);
            $response->assertSee(url('/compendium/retail/class'), false);
            $response->assertSee(url('/compendium/retail/tuning'), false);
            $response->assertDontSee(url('/compendium/classic'), false);
        } finally {
            $user->delete();
        }
    }

    #[Test]
    #[DataProvider('landingPage_givenContextDungeon_dataProvider')]
    public function landingPage_givenContextDungeonOfAnotherGameVersion_linksToADungeonOfTheUrlsGameVersion(string $path, string $linkSuffix): void
    {
        // Arrange
        $classicDungeon = Dungeon::query()->where('slug', 'blackfathom-deeps')->firstOrFail();
        $retailDungeon  = Dungeon::query()->where('slug', 'arcway')->firstOrFail();
        $classicUser    = User::factory()->create([
            'game_version_id' => GameVersion::ALL[GameVersion::GAME_VERSION_CLASSIC_ERA],
            'dungeon_id'      => $classicDungeon->id,
        ]);
        $retailUser = User::factory()->create([
            'game_version_id' => GameVersion::ALL[GameVersion::GAME_VERSION_RETAIL],
            'dungeon_id'      => $retailDungeon->id,
        ]);

        try {
            // Act
            $classicUserResponse = $this->actingAs($classicUser)->get($path);
            $retailUserResponse  = $this->actingAs($retailUser)->get($path);

            // Assert
            $classicUserResponse->assertOk();
            $classicUserResponse->assertSee(url('/compendium/retail/dungeon/'), false);
            $classicUserResponse->assertDontSee(url(sprintf('/compendium/retail/dungeon/%s/', $classicDungeon->slug)), false);
            $retailUserResponse->assertSee(url(sprintf('/compendium/retail/dungeon/%s/%s', $retailDungeon->slug, $linkSuffix)), false);
        } finally {
            $classicUser->delete();
            $retailUser->delete();
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function landingPage_givenContextDungeon_dataProvider(): array
    {
        return [
            'overview npc card'   => ['/compendium/retail', 'npc'],
            'overview spell card' => ['/compendium/retail', 'spell'],
            'class index tile'    => ['/compendium/retail/class', 'class/'],
        ];
    }

    #[Test]
    public function routes_givenEveryCompendiumRoute_carryAGameVersion(): void
    {
        // Arrange
        $compendiumRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(static fn(RoutingRoute $route) => str_contains($route->uri(), 'compendium') && $route->getName() !== 'compendium.legacy');

        // Act
        $withoutGameVersion = $compendiumRoutes
            ->reject(static fn(RoutingRoute $route) => in_array('gameVersion', $route->parameterNames(), true))
            ->map(static fn(RoutingRoute $route) => $route->uri())
            ->values()
            ->all();

        // Assert
        $this->assertNotEmpty($compendiumRoutes);
        $this->assertSame([], $withoutGameVersion);
    }
}
