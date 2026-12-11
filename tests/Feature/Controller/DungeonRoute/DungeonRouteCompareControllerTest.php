<?php

namespace Tests\Feature\Controller\DungeonRoute;

use App\Features\DungeonRouteCompare;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Floor\Floor;
use App\Models\Laratrust\Role;
use App\Models\Mapping\MappingVersion;
use App\Models\PublishedState;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;

#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group('DungeonRouteCompare')]
final class DungeonRouteCompareControllerTest extends PublicTestCase
{
    use ProvidesDungeon;

    /** @var list<DungeonRoute> */
    private array $createdDungeonRoutes = [];

    /** @var list<User> */
    private array $createdUsers = [];

    protected function setUp(): void
    {
        parent::setUp();

        Feature::define(DungeonRouteCompare::class, true);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdDungeonRoutes as $dungeonRoute) {
            $dungeonRoute->delete();
        }
        $this->createdDungeonRoutes = [];

        foreach ($this->createdUsers as $user) {
            $user->delete();
        }
        $this->createdUsers = [];

        parent::tearDown();
    }

    #[Test]
    public function viewFloor_givenDungeonRouteCompareInactive_returnsNotFound(): void
    {
        // Arrange
        Feature::define(DungeonRouteCompare::class, false);
        [$dungeon, $mappingVersion] = $this->findCompareDungeon();
        $routeA                     = $this->createRoute($dungeon, $mappingVersion);
        $routeB                     = $this->createRoute($dungeon, $mappingVersion);

        // Act
        $response = $this->get($this->compareFloorUrl($dungeon, $mappingVersion, [$routeA, $routeB]));

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function viewFloor_givenTwoRoutes_returnsTheCompareViewWithTheRoutesInUrlOrder(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findCompareDungeon();
        $routeA                     = $this->createRoute($dungeon, $mappingVersion);
        $routeB                     = $this->createRoute($dungeon, $mappingVersion);

        // Act
        $response = $this->get($this->compareFloorUrl($dungeon, $mappingVersion, [$routeB, $routeA]));

        // Assert
        $response->assertOk();
        $response->assertViewIs('dungeonroute.compare');
        $response->assertViewHas('dungeonRoutes', static fn(Collection $dungeonRoutes) => $dungeonRoutes->pluck('public_key')->all() === [
            $routeB->public_key,
            $routeA->public_key,
        ]);
        $response->assertSee('"type":"dungeonRouteCompare"', false);
        $response->assertSee('id="route_legend"', false);
    }

    #[Test]
    public function view_givenTwoRoutes_redirectsToTheDefaultFloorKeepingTheQuery(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findCompareDungeon();
        $routeA                     = $this->createRoute($dungeon, $mappingVersion);
        $routeB                     = $this->createRoute($dungeon, $mappingVersion);

        // Act
        $response = $this->get(route('dungeonroute.compare', [
            'dungeon'   => $dungeon,
            'routeKeys' => sprintf('%s,%s', $routeA->public_key, $routeB->public_key),
            'hidden'    => $routeB->public_key,
        ]));

        // Assert
        $response->assertRedirect(route('dungeonroute.compare.floor', [
            'dungeon'    => $dungeon,
            'routeKeys'  => sprintf('%s,%s', $routeA->public_key, $routeB->public_key),
            'floorIndex' => $this->getDefaultFloor($dungeon, $mappingVersion)->index,
            'hidden'     => $routeB->public_key,
        ]));
    }

    #[Test]
    public function viewFloor_givenHiddenRouteKeys_passesOnlyTheHiddenRoutesThatAreInTheUrl(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findCompareDungeon();
        $routeA                     = $this->createRoute($dungeon, $mappingVersion);
        $routeB                     = $this->createRoute($dungeon, $mappingVersion);

        // Act
        $response = $this->get($this->compareFloorUrl($dungeon, $mappingVersion, [$routeA, $routeB], [
            'hidden' => sprintf('notaroute,%s', $routeB->public_key),
        ]));

        // Assert
        $response->assertOk();
        $response->assertViewHas('hiddenRouteKeys', [$routeB->public_key]);
        $response->assertSee(sprintf('"hiddenPublicKeys":["%s"]', $routeB->public_key), false);
    }

    #[Test]
    public function viewFloor_givenOneRouteKey_returnsTheInvalidComparePage(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findCompareDungeon();
        $routeA                     = $this->createRoute($dungeon, $mappingVersion);

        // Act
        $response = $this->get($this->compareFloorUrl($dungeon, $mappingVersion, [$routeA]));

        // Assert
        $response->assertUnprocessable();
        $response->assertViewIs('dungeonroute.compareinvalid');
        $response->assertViewHas('messages', [__('validation.custom.dungeon_route_compare.too_few_routes')]);
    }

    #[Test]
    public function viewFloor_givenTheSameRouteKeyTwice_returnsTheInvalidComparePageNamingTheSecond(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findCompareDungeon();
        $routeA                     = $this->createRoute($dungeon, $mappingVersion);
        $routeB                     = $this->createRoute($dungeon, $mappingVersion);

        // Act
        $response = $this->get($this->compareFloorUrl($dungeon, $mappingVersion, [$routeA, $routeB, $routeA]));

        // Assert
        $response->assertUnprocessable();
        $response->assertViewHas('messages', [__('validation.custom.dungeon_route_compare.duplicate_route', ['position' => 3])]);
    }

    #[Test]
    public function viewFloor_givenAnUnknownRouteKey_returnsTheInvalidComparePageNamingIt(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findCompareDungeon();
        $routeA                     = $this->createRoute($dungeon, $mappingVersion);
        $routeB                     = $this->createRoute($dungeon, $mappingVersion);
        $unknownKey                 = sprintf('x%s', Str::random(6));

        // Act
        $response = $this->get(route('dungeonroute.compare.floor', [
            'dungeon'    => $dungeon,
            'routeKeys'  => implode(',', [$routeA->public_key, $routeB->public_key, $unknownKey]),
            'floorIndex' => $this->getDefaultFloor($dungeon, $mappingVersion)->index,
        ]));

        // Assert
        $response->assertUnprocessable();
        $response->assertViewHas('messages', [__('validation.custom.dungeon_route_compare.route_not_found', ['position' => 3])]);
    }

    #[Test]
    public function viewFloor_givenMoreRoutesThanTheMaximum_returnsTheInvalidComparePage(): void
    {
        // Arrange
        config()->set('keystoneguru.dungeon_route_compare.max_routes', 2);
        [$dungeon, $mappingVersion] = $this->findCompareDungeon();
        $routeA                     = $this->createRoute($dungeon, $mappingVersion);
        $routeB                     = $this->createRoute($dungeon, $mappingVersion);
        $routeC                     = $this->createRoute($dungeon, $mappingVersion);

        // Act
        $response = $this->get($this->compareFloorUrl($dungeon, $mappingVersion, [$routeA, $routeB, $routeC]));

        // Assert
        $response->assertUnprocessable();
        $response->assertViewHas('messages', [__('validation.custom.dungeon_route_compare.too_many_routes', ['max' => 2])]);
    }

    #[Test]
    public function viewFloor_givenARouteOfAnotherDungeon_returnsTheInvalidComparePageNamingIt(): void
    {
        // Arrange
        [$dungeon, $mappingVersion]           = $this->findCompareDungeon();
        [$otherDungeon, $otherMappingVersion] = $this->findCompareDungeon(
            static fn(Builder $query) => $query->where('id', '!=', $dungeon->id),
        );
        $routeA = $this->createRoute($dungeon, $mappingVersion);
        $routeB = $this->createRoute($otherDungeon, $otherMappingVersion);

        // Act
        $response = $this->get($this->compareFloorUrl($dungeon, $mappingVersion, [$routeA, $routeB]));

        // Assert
        $response->assertUnprocessable();
        $response->assertViewHas('messages', [__('validation.custom.dungeon_route_compare.other_dungeon', [
            'position' => 2,
            'dungeon'  => __($dungeon->name),
        ])]);
    }

    #[Test]
    public function viewFloor_givenARouteOfAnotherMappingVersion_returnsTheInvalidComparePageNamingIt(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findCompareDungeon(
            static fn(Builder $query) => $query->has('mappingVersions', '>=', 2),
        );
        /** @var MappingVersion $otherMappingVersion */
        $otherMappingVersion = MappingVersion::query()
            ->where('dungeon_id', $dungeon->id)
            ->where('id', '!=', $mappingVersion->id)
            ->firstOrFail();
        $routeA = $this->createRoute($dungeon, $mappingVersion);
        $routeB = $this->createRoute($dungeon, $mappingVersion);
        $routeC = $this->createRoute($dungeon, $otherMappingVersion);

        // Act
        $response = $this->get($this->compareFloorUrl($dungeon, $mappingVersion, [$routeA, $routeB, $routeC]));

        // Assert
        $response->assertUnprocessable();
        $response->assertSee(__('view_dungeonroute.compareinvalid.title'));
        $response->assertViewHas('messages', [__('validation.custom.dungeon_route_compare.other_mapping_version', ['position' => 3])]);
    }

    #[Test]
    public function viewFloor_givenARouteTheViewerMayNotViewOfAnotherDungeon_returnsForbidden(): void
    {
        // Arrange
        [$dungeon, $mappingVersion]           = $this->findCompareDungeon();
        [$otherDungeon, $otherMappingVersion] = $this->findCompareDungeon(
            static fn(Builder $query) => $query->where('id', '!=', $dungeon->id),
        );
        $author       = $this->createUser();
        $viewer       = $this->createUser();
        $publicRoute  = $this->createRoute($dungeon, $mappingVersion, $author);
        $privateRoute = $this->createRoute($otherDungeon, $otherMappingVersion, $author, PublishedState::UNPUBLISHED);

        // Act
        $response = $this->actingAs($viewer)->get($this->compareFloorUrl($dungeon, $mappingVersion, [$publicRoute, $privateRoute]));

        // Assert
        $response->assertForbidden();
    }

    #[Test]
    public function viewFloor_givenARouteTheViewerMayNotView_returnsForbiddenWithoutItsTitle(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findCompareDungeon();
        $author                     = $this->createUser();
        $viewer                     = $this->createUser();
        $publicRoute                = $this->createRoute($dungeon, $mappingVersion, $author);
        $privateRoute               = $this->createRoute($dungeon, $mappingVersion, $author, PublishedState::UNPUBLISHED);

        // Act
        $response = $this->actingAs($viewer)->get($this->compareFloorUrl($dungeon, $mappingVersion, [$publicRoute, $privateRoute]));

        // Assert
        $response->assertForbidden();
        $this->assertStringNotContainsString($privateRoute->title, (string)$response->getContent());
        $this->assertStringNotContainsString($privateRoute->getTitleSlug(), (string)$response->getContent());
    }

    #[Test]
    public function viewFloor_givenAnUnpublishedRouteOfTheViewer_returnsOk(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findCompareDungeon();
        $author                     = $this->createUser();
        $publicRoute                = $this->createRoute($dungeon, $mappingVersion);
        $ownRoute                   = $this->createRoute($dungeon, $mappingVersion, $author, PublishedState::UNPUBLISHED);

        // Act
        $response = $this->actingAs($author)->get($this->compareFloorUrl($dungeon, $mappingVersion, [$publicRoute, $ownRoute]));

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function viewFloor_givenTwoRoutes_countsNoPageViewForThem(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findCompareDungeon();
        $routeA                     = $this->createRoute($dungeon, $mappingVersion);
        $routeB                     = $this->createRoute($dungeon, $mappingVersion);

        // Act
        $response = $this->get($this->compareFloorUrl($dungeon, $mappingVersion, [$routeA, $routeB]));

        // Assert
        $response->assertOk();
        $this->assertSame(0, DungeonRoute::query()->whereKey($routeA->id)->value('views'));
        $this->assertSame(0, DungeonRoute::query()->whereKey($routeB->id)->value('views'));
    }

    /**
     * @return array{Dungeon, MappingVersion}
     */
    private function findCompareDungeon(?\Closure $constraint = null): array
    {
        return $this->findDungeon(facadeEnabled: false, requireDefaultFloor: true, constraint: $constraint);
    }

    private function createRoute(
        Dungeon        $dungeon,
        MappingVersion $mappingVersion,
        ?User          $author = null,
        string         $publishedState = PublishedState::WORLD,
    ): DungeonRoute {
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'author_id'          => $author->id ?? 1,
            'title'              => sprintf('Compared route %s', Str::random(12)),
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[$publishedState],
        ]);

        $this->createdDungeonRoutes[] = $dungeonRoute;

        return $dungeonRoute;
    }

    private function createUser(): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::ROLE_USER);
        $user->legal_agreed = true;
        $user->save();

        $this->createdUsers[] = $user;

        return $user;
    }

    private function getDefaultFloor(Dungeon $dungeon, MappingVersion $mappingVersion): Floor
    {
        /** @var Floor */
        return Floor::query()->where('dungeon_id', $dungeon->id)->defaultOrFacade($mappingVersion)->firstOrFail();
    }

    /**
     * @param list<DungeonRoute>    $dungeonRoutes
     * @param array<string, string> $query
     */
    private function compareFloorUrl(Dungeon $dungeon, MappingVersion $mappingVersion, array $dungeonRoutes, array $query = []): string
    {
        return route('dungeonroute.compare.floor', array_merge([
            'dungeon'    => $dungeon,
            'routeKeys'  => implode(',', array_map(static fn(DungeonRoute $dungeonRoute) => $dungeonRoute->public_key, $dungeonRoutes)),
            'floorIndex' => $this->getDefaultFloor($dungeon, $mappingVersion)->index,
        ], $query));
    }
}
