<?php

namespace Tests\Feature\Controller\Team;

use App\Features\CreatorProfiles;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteCollection;
use App\Models\DungeonRoute\DungeonRouteCollectionRoute;
use App\Models\GameServerRegion;
use App\Models\Laratrust\Role;
use App\Models\PublishedState;
use App\Models\Season;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\User;
use App\Service\Season\SeasonServiceInterface;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesTeam;
use Tests\TestCases\PublicTestCase;

/**
 * The collections published to a team, on the Routes tab of its page.
 */
#[Group('Controller')]
#[Group('Team')]
#[Group('DungeonRouteCollection')]
final class TeamCollectionsTest extends PublicTestCase
{
    use CreatesTeam;

    private const string TILE = '#routes #team_collections .collection_card';

    private Team $team;

    private Team $otherTeam;

    private Dungeon $dungeon;

    private User $author;

    /** @var array<int, DungeonRouteCollection> */
    private array $dungeonRouteCollections = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $season = app(SeasonServiceInterface::class)->getCurrentSeason(GameServerRegion::getDefaultRegion());
        self::assertInstanceOf(Season::class, $season);

        $this->dungeon   = $season->dungeons()->where('active', true)->firstOrFail();
        $this->team      = $this->createTeam();
        $this->otherTeam = $this->createTeam();
        $this->author    = $this->createTeamUser($this->team, TeamUserRole::Collaborator);
        $this->otherTeam->addMember($this->author, TeamUserRole::Admin);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            foreach ($this->dungeonRouteCollections as $dungeonRouteCollection) {
                $dungeonRouteCollection->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function edit_givenCollections_returnsOnlyThosePublishedToThisTeam(): void
    {
        // Arrange
        $this->createCollection('For this team', $this->team);
        $this->createCollection('For another team', $this->otherTeam);
        $this->createCollection('Taken back', $this->team, PublishedState::UNPUBLISHED);
        $this->createCollection('For the world', $this->team, PublishedState::WORLD);
        $member = $this->createViewer(TeamUserRole::Member);

        // Act
        $page = $this->getPage($member);

        // Assert
        $this->assertSame(['For this team'], $this->texts($page, self::TILE . ' .collection_card_name'));
        $this->assertSame([sprintf('by %s', $this->author->name)], $this->texts($page, self::TILE . ' .collection_card_author'));
        $this->assertStringNotContainsString('For another team', (string)$page->documentElement?->textContent);
        $this->assertStringNotContainsString('Taken back', (string)$page->documentElement?->textContent);
    }

    #[Test]
    public function edit_givenAuthorWhoLeftTheTeam_returnsOnlyTheCollectionsOfMembers(): void
    {
        // Arrange
        $formerMember = $this->createTeamUser($this->team, TeamUserRole::Member);
        $this->createCollection('By a member', $this->team);
        $this->createCollection('By a former member', $this->team, author: $formerMember);
        $member     = $this->createViewer(TeamUserRole::Member);
        $whileInIt  = $this->getPage($member);
        $collection = DungeonRouteCollection::query()->where('user_id', $formerMember->id)->firstOrFail();

        // Act
        $removed   = Team::query()->findOrFail($this->team->id)->removeMember($formerMember);
        $afterward = $this->getPage($member);

        // Assert
        $this->assertTrue($removed);
        $this->assertEqualsCanonicalizing(['By a member', 'By a former member'], $this->texts($whileInIt, self::TILE . ' .collection_card_name'));
        $this->assertSame(['By a member'], $this->texts($afterward, self::TILE . ' .collection_card_name'));
        $collection->refresh();
        $this->assertSame($this->team->id, $collection->team_id);
        $this->assertSame(PublishedState::ALL[PublishedState::TEAM], $collection->published_state_id);
    }

    #[Test]
    public function edit_givenRoutesTheViewerMayNotOpen_countsOnlyTheOthers(): void
    {
        // Arrange
        $this->createCollection('Mixed', $this->team, PublishedState::TEAM, [
            $this->createRoute($this->team),
            $this->createRoute($this->otherTeam, PublishedState::WORLD_WITH_LINK),
            $this->createRoute($this->team, PublishedState::UNPUBLISHED),
            $this->createRoute($this->otherTeam),
        ]);

        // Act
        $forMember = $this->getPage($this->createViewer(TeamUserRole::Member));
        Feature::for($this->author)->activate(CreatorProfiles::class);
        $forAuthor = $this->getPage($this->author);

        // Assert
        $this->assertSame(['2 routes'], $this->texts($forMember, self::TILE . ' .collection_card_count'));
        $this->assertSame(['4 routes'], $this->texts($forAuthor, self::TILE . ' .collection_card_count'));
    }

    #[Test]
    public function edit_givenNoCollectionsOrNoFeature_returnsNoSection(): void
    {
        // Arrange
        $member = $this->createViewer(TeamUserRole::Member);

        // Act
        $withoutCollections = $this->getPage($member);
        $this->createCollection('For this team', $this->team);
        $withCollection = $this->getPage($member);
        Feature::for($member)->deactivate(CreatorProfiles::class);
        $withoutFeature = $this->getPage($member);

        // Assert
        $this->assertNull($withoutCollections->querySelector('#team_collections'));
        $this->assertNotNull($withCollection->querySelector('#team_collections'));
        $this->assertNull($withoutFeature->querySelector('#team_collections'));
        $this->assertStringNotContainsString('For this team', (string)$withoutFeature->documentElement?->textContent);
    }

    #[Test]
    public function edit_givenMoreCollectionsAndRoutes_returnsThemWithTheSameNumberOfQueries(): void
    {
        // Arrange
        $member      = $this->createViewer(TeamUserRole::Member);
        $mixOfRoutes = fn(): array => [
            $this->createRoute($this->team),
            $this->createRoute($this->otherTeam),
            $this->createRoute($this->team, PublishedState::UNPUBLISHED),
            $this->createRoute($this->team, PublishedState::WORLD),
        ];
        $this->createCollection('First', $this->team, PublishedState::TEAM, $mixOfRoutes());
        $this->getPage($member);
        $queryCount = $this->countQueries($member, 1);
        foreach (['Second', 'Third', 'Fourth'] as $name) {
            $this->createCollection($name, $this->team, PublishedState::TEAM, [...$mixOfRoutes(), ...$mixOfRoutes()]);
        }

        // Act
        $moreQueryCount = $this->countQueries($member, 4);

        // Assert
        $this->assertGreaterThan(0, $queryCount);
        $this->assertSame($queryCount, $moreQueryCount);
    }

    #[Test]
    public function mayUserView_givenTheTeamsOfTheUser_returnsTheSameAsWithoutThem(): void
    {
        // Arrange
        $member       = $this->createViewer(TeamUserRole::Member);
        $collaborator = $this->createViewer(TeamUserRole::Collaborator);
        $outsider     = $this->createViewer(null);
        $admin        = $this->createViewer(null);
        $admin->addRole(Role::ROLE_ADMIN);
        $viewers = [
            'member'       => [$member, [$this->team->id]],
            'collaborator' => [$collaborator, [$this->team->id]],
            'outsider'     => [$outsider, []],
            'author'       => [$this->author, [$this->team->id, $this->otherTeam->id]],
            'site admin'   => [$admin, []],
            'guest'        => [null, []],
        ];
        $expected = [
            PublishedState::TEAM            => ['member', 'collaborator', 'author', 'site admin'],
            PublishedState::UNPUBLISHED     => ['author', 'site admin'],
            PublishedState::WORLD_WITH_LINK => array_keys($viewers),
            PublishedState::WORLD           => array_keys($viewers),
        ];

        foreach ($expected as $publishedState => $expectedViewers) {
            $dungeonRoute = $this->createRoute($this->team, $publishedState);

            // Act
            $withTeams    = array_keys(array_filter($viewers, static fn(array $viewer): bool => $dungeonRoute->mayUserView($viewer[0], $viewer[1])));
            $withoutTeams = array_keys(array_filter($viewers, static fn(array $viewer): bool => $dungeonRoute->mayUserView($viewer[0])));

            // Assert
            $this->assertSame($expectedViewers, $withTeams, $publishedState);
            $this->assertSame($expectedViewers, $withoutTeams, $publishedState);
        }
    }

    #[Test]
    public function mayUserView_givenTemporaryRouteOfATeam_returnsTrueForEverybody(): void
    {
        // Arrange
        $outsider       = $this->createViewer(null);
        $temporaryRoute = $this->createRoute($this->team, expiresAt: Carbon::now()->addHour());
        $keptRoute      = $this->createRoute($this->team);

        // Act
        $temporary = [$temporaryRoute->mayUserView($outsider, []), $temporaryRoute->mayUserView($outsider), $temporaryRoute->mayUserView(null, []), $temporaryRoute->mayUserView(null)];
        $kept      = [$keptRoute->mayUserView($outsider, []), $keptRoute->mayUserView($outsider), $keptRoute->mayUserView(null, []), $keptRoute->mayUserView(null)];

        // Assert
        $this->assertSame([true, true, true, true], $temporary);
        $this->assertSame([false, false, false, false], $kept);
    }

    private function createViewer(?TeamUserRole $role): User
    {
        $user = $this->createTeamUser($this->team, $role);
        Feature::for($user)->activate(CreatorProfiles::class);

        return $user;
    }

    private function createRoute(Team $team, string $publishedState = PublishedState::TEAM, ?Carbon $expiresAt = null): DungeonRoute
    {
        return $this->createTeamDungeonRoute($team, $this->dungeon->id, [
            'author_id'          => $this->author->id,
            'published_state_id' => PublishedState::ALL[$publishedState],
            'expires_at'         => $expiresAt,
        ]);
    }

    /**
     * @param array<int, DungeonRoute> $dungeonRoutes
     */
    private function createCollection(string $name, Team $team, string $publishedState = PublishedState::TEAM, array $dungeonRoutes = [], ?User $author = null): void
    {
        $dungeonRouteCollection = $this->dungeonRouteCollections[] = DungeonRouteCollection::factory()->create([
            'user_id'            => ($author ?? $this->author)->id,
            'team_id'            => $team->id,
            'published_state_id' => PublishedState::ALL[$publishedState],
            'name'               => $name,
        ]);
        foreach ($dungeonRoutes as $order => $dungeonRoute) {
            DungeonRouteCollectionRoute::create([
                'dungeon_route_collection_id' => $dungeonRouteCollection->id,
                'dungeon_route_id'            => $dungeonRoute->id,
                'order'                       => $order,
            ]);
        }
    }

    private function countQueries(User $user, int $expectedTileCount): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $page       = $this->getPage($user);
            $queryCount = count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
        $this->assertCount($expectedTileCount, $page->querySelectorAll(self::TILE));

        return $queryCount;
    }

    private function getPage(User $user): HTMLDocument
    {
        $response = $this->actingAs(User::query()->findOrFail($user->id))->get(route('team.edit', ['team' => $this->team]));
        $response->assertOk();

        return HTMLDocument::createFromString((string)$response->getContent(), LIBXML_NOERROR);
    }

    /**
     * @return list<string>
     */
    private function texts(HTMLDocument $page, string $selector): array
    {
        return array_map(
            static fn(Element $element): string => trim((string)preg_replace('/\s+/u', ' ', (string)$element->textContent)),
            array_values(iterator_to_array($page->querySelectorAll($selector))),
        );
    }
}
