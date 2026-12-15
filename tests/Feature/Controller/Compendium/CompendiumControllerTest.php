<?php

namespace Tests\Feature\Controller\Compendium;

use App\Models\Dungeon;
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

#[Group('Controller')]
#[Group('Compendium')]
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
