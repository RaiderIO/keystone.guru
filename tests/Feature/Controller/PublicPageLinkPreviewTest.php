<?php

namespace Tests\Feature\Controller;

use App\Features\CreatorProfiles;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteCollection;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\PublishedState;
use App\Models\Season;
use App\Models\User;
use App\Service\Season\SeasonServiceInterface;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ReadsHeadTags;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group(Tier::FULL)]
final class PublicPageLinkPreviewTest extends PublicTestCase
{
    use ReadsHeadTags;

    #[Test]
    #[DataProvider('dungeonPageProvider')]
    public function page_givenDungeon_returnsTitleAndDescriptionOfThatPageAndDungeon(string $routeName, string $expectedTitle): void
    {
        // Arrange
        $dungeon     = $this->getCurrentSeason()->dungeons()->firstOrFail();
        $dungeonName = __($dungeon->name);

        // Act
        $response = $this->followingRedirects()->get(route($routeName, [
            'gameVersion' => GameVersion::GAME_VERSION_RETAIL,
            'dungeon'     => $dungeon,
        ]));

        // Assert
        $response->assertOk();
        $html = (string)$response->getContent();
        $this->assertStringContainsString(sprintf('<title>%s - ', e(sprintf($expectedTitle, $dungeonName))), $html);
        $this->assertStringContainsString($dungeonName, (string)$this->readHeadTag($html, 'description'));
        $this->assertSame($dungeon->getLinkPreviewImageUrl(), $this->readHeadTag($html, 'og:image'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function dungeonPageProvider(): array
    {
        return [
            'explore' => ['dungeon.explore.gameversion.view', 'Explore %s'],
            'heatmap' => ['dungeon.heatmap.gameversion.view', 'Heatmap of %s'],
            'search'  => ['dungeon.dungeonroute.search.gameversion.dungeon', 'Search routes for %s'],
            'routes'  => ['dungeonroutes.discoverdungeon', '%s routes'],
        ];
    }

    #[Test]
    #[DataProvider('seasonPageProvider')]
    public function page_givenSeason_returnsTitleAndDescriptionThatNameItsExpansion(string $routeName, string $expectedTitle): void
    {
        // Arrange
        $season = $this->getCurrentSeason();

        // Act
        $response = $this->get(route($routeName, ['expansion' => $season->expansion, 'season' => $season->index]));

        // Assert
        $response->assertOk();
        $html = (string)$response->getContent();
        $this->assertStringContainsString(sprintf('<title>%s - ', e(sprintf($expectedTitle, $season->name_long))), $html);
        $this->assertStringContainsString($season->name_long, (string)$this->readHeadTag($html, 'description'));
        $this->assertStringContainsString(__($season->expansion->name), $season->name_long);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function seasonPageProvider(): array
    {
        return [
            'season'         => ['dungeonroutes.expansion.season', '%s routes'],
            'season popular' => ['dungeonroutes.expansion.season.popular', 'Popular %s routes'],
            'season new'     => ['dungeonroutes.expansion.season.new', 'New %s routes'],
        ];
    }

    #[Test]
    public function routeLinkPreview_givenDescriptionWithHtml_returnsItAsText(): void
    {
        // Arrange - stored the way a route's description is, as sanitized HTML
        $dungeonRoute = $this->makeRoute(['description' => 'Skip &amp; lust on <b>pull 3</b>.<br>Use "shroud" if hp &lt; 5.']);

        // Act
        $html = $this->renderRouteLinkPreview($dungeonRoute);

        // Assert
        $this->assertSame(
            sprintf('Route for %s by Tester. Skip & lust on pull 3. Use "shroud" if hp < 5.', __($dungeonRoute->dungeon->name)),
            $this->readHeadTag($html, 'description'),
        );
        $this->assertStringNotContainsString('<b>', $html);
    }

    #[Test]
    public function routeLinkPreview_givenLongDescription_returnsAtMostThreeHundredCharactersOfIt(): void
    {
        // Arrange
        $dungeonRoute = $this->makeRoute(['description' => str_repeat('pull ', 200)]);

        // Act
        $description = $this->readHeadTag($this->renderRouteLinkPreview($dungeonRoute), 'description');

        // Assert
        $this->assertStringEndsWith('pull...', (string)$description);
        $this->assertLessThanOrEqual(303, mb_strlen((string)$description));
    }

    #[Test]
    public function routeLinkPreview_givenLongDescriptionWithALessThanSign_keepsTheTextBehindIt(): void
    {
        // Arrange
        $dungeonRoute = $this->makeRoute(['description' => sprintf('Lust at boss &lt;20%% health. %s', str_repeat('pull ', 200))]);

        // Act
        $description = $this->readHeadTag($this->renderRouteLinkPreview($dungeonRoute), 'description');

        // Assert
        $this->assertStringContainsString('Lust at boss <20% health. pull pull', (string)$description);
    }

    #[Test]
    public function routeLinkPreview_givenTemporaryRoute_returnsNoAuthor(): void
    {
        // Arrange
        $dungeonRoute = $this->makeRoute(['description' => '', 'expires_at' => now()->addHour()]);

        // Act
        $description = (string)$this->readHeadTag($this->renderRouteLinkPreview($dungeonRoute), 'description');

        // Assert
        $this->assertStringStartsWith(sprintf('Temporary route for %s. ', __($dungeonRoute->dungeon->name)), $description);
        $this->assertStringNotContainsString('Tester', $description);
    }

    #[Test]
    public function creators_givenDungeonFilter_returnsTitleAndDescriptionOfThatDungeon(): void
    {
        // Arrange
        $dungeon = $this->getCurrentSeason()->dungeons()->firstOrFail();
        $user    = null;

        try {
            $user = $this->createEarlyAccessUser();

            // Act
            $response = $this->actingAs($user)->get(route('creators.index', ['dungeon' => $dungeon->slug]));

            // Assert
            $response->assertOk();
            $html = (string)$response->getContent();
            $this->assertStringContainsString(sprintf('<title>Route creators for %s - ', e(__($dungeon->name))), $html);
            $this->assertStringContainsString(__($dungeon->name), (string)$this->readHeadTag($html, 'description'));
        } finally {
            $this->deleteEarlyAccessUser($user);
        }
    }

    #[Test]
    public function collection_givenDescription_returnsItInTheLinkPreview(): void
    {
        // Arrange
        $user       = null;
        $collection = null;

        try {
            $user       = $this->createEarlyAccessUser();
            $collection = DungeonRouteCollection::factory()->create([
                'user_id'            => $user->id,
                'description'        => 'For "new" players & friends',
                'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            ]);

            // Act
            $response = $this->actingAs($user)->get(route('collection.view', $collection));

            // Assert
            $response->assertOk();
            $this->assertSame(
                sprintf('A collection by %s without routes yet. For "new" players & friends', $user->name),
                $this->readHeadTag((string)$response->getContent(), 'description'),
            );
        } finally {
            $collection?->delete();
            $this->deleteEarlyAccessUser($user);
        }
    }

    private function getCurrentSeason(): Season
    {
        $season = app(SeasonServiceInterface::class)->getCurrentSeason(GameServerRegion::getDefaultRegion());
        $this->assertNotNull($season);

        return $season;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function makeRoute(array $attributes): DungeonRoute
    {
        $dungeonRoute = new DungeonRoute()->forceFill($attributes + ['title' => 'A route', 'expires_at' => null]);
        $dungeonRoute->setRelation('dungeon', Dungeon::query()->active()->firstOrFail());
        $dungeonRoute->setRelation('author', new User()->forceFill(['name' => 'Tester']));

        return $dungeonRoute;
    }

    private function renderRouteLinkPreview(DungeonRoute $dungeonRoute): string
    {
        return view('dungeonroute.sections.linkpreview', ['dungeonroute' => $dungeonRoute])->render();
    }

    private function createEarlyAccessUser(): User
    {
        $user = User::factory()->create();
        Feature::for($user)->activate(CreatorProfiles::class);

        return $user;
    }

    private function deleteEarlyAccessUser(?User $user): void
    {
        if ($user !== null) {
            Feature::for($user)->forget(CreatorProfiles::class);
            $user->delete();
        }
    }
}
