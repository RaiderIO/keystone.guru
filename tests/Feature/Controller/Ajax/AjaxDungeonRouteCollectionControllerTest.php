<?php

namespace Tests\Feature\Controller\Ajax;

use App\Features\CreatorProfiles;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteCollection;
use App\Models\DungeonRoute\DungeonRouteCollectionRoute;
use App\Models\GameVersion\GameVersion;
use App\Models\Laratrust\Role;
use App\Models\Mapping\MappingVersion;
use App\Models\PublishedState;
use App\Models\Season;
use App\Models\User;
use App\Repositories\Database\DungeonRoute\DungeonRouteCollectionRouteRepository;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteCollectionRouteRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use PDOException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesSeason;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The endpoints the collection edit page saves its routes through: add, remove and reorder, each immediately.
 */
#[Group('Controller')]
#[Group('DungeonRouteCollection')]
#[Group(Tier::FULL)]
final class AjaxDungeonRouteCollectionControllerTest extends PublicTestCase
{
    use CreatesSeason;

    /** @var array<int, User> */
    private array $createdUsers = [];

    /** @var array<int, DungeonRoute> */
    private array $createdDungeonRoutes = [];

    /** @var array<int, DungeonRouteCollection> */
    private array $createdDungeonRouteCollections = [];

    protected function setUp(): void
    {
        parent::setUp();

        Feature::for(null)->activate(CreatorProfiles::class);

        $this->beforeApplicationDestroyed(function (): void {
            foreach ($this->createdDungeonRouteCollections as $dungeonRouteCollection) {
                $dungeonRouteCollection->delete();
            }

            foreach ($this->createdDungeonRoutes as $dungeonRoute) {
                $dungeonRoute->delete();
            }

            foreach ($this->createdUsers as $user) {
                Feature::for($user)->forget(CreatorProfiles::class);
                $user->delete();
            }

            Feature::for(null)->forget(CreatorProfiles::class);
        });
    }

    #[Test]
    public function storeRoutes_givenAGuest_returnsUnauthorized(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $dungeonRoute           = $this->createRoute($owner, $this->retailMappingVersion());
        $dungeonRouteCollection = $this->createFreeFormCollection($owner);

        // Act
        $response = $this->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$dungeonRoute]);

        // Assert
        $response->assertUnauthorized();
        $this->assertSame([], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function storeRoutes_givenAUserWhoDoesNotOwnTheCollection_returnsForbidden(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $otherUser              = $this->createUser();
        $dungeonRoute           = $this->createRoute($owner, $this->retailMappingVersion());
        $dungeonRouteCollection = $this->createFreeFormCollection($owner);

        // Act
        $response = $this->actingAs($otherUser)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$dungeonRoute]);

        // Assert
        $response->assertForbidden();
        $this->assertSame([], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function storeRoutes_givenAUserWhoDoesNotOwnTheCollectionAndAnInvalidPayload_returnsForbiddenBeforeValidating(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $otherUser              = $this->createUser();
        $dungeonRouteCollection = $this->createFreeFormCollection($owner);

        // Act
        $response = $this->actingAs($otherUser)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), []);

        // Assert
        $response->assertForbidden();
        $response->assertJsonMissingPath('errors');
    }

    #[Test]
    public function storeRoutes_givenTheFeatureIsInactive_returnsNotFound(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $dungeonRoute           = $this->createRoute($owner, $this->retailMappingVersion());
        $dungeonRouteCollection = $this->createFreeFormCollection($owner);
        Feature::for($owner)->deactivate(CreatorProfiles::class);

        // Act
        $response = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$dungeonRoute]);

        // Assert
        $response->assertNotFound();
        $this->assertSame([], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function storeRoutes_givenOwnRoutesOfTheGameVersion_appendsThemInPostedOrder(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $mappingVersions        = $this->retailMappingVersions()->take(2)->values();
        $existing               = $this->createRoute($owner, self::itemAt($mappingVersions, 0));
        $alpha                  = $this->createRoute($owner, self::itemAt($mappingVersions, 0));
        $bravo                  = $this->createRoute($owner, self::itemAt($mappingVersions, 1));
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, [$existing]);

        // Act
        $response = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$bravo, $alpha]);

        // Assert
        $response->assertOk();
        $this->assertSame([$existing->id, $bravo->id, $alpha->id], $this->dungeonRouteIds($dungeonRouteCollection));
        $response->assertJsonPath('dungeon_routes.0.public_key', $bravo->public_key);
        $response->assertJsonPath('dungeon_routes.0.id', $bravo->id);
        $response->assertJsonPath('dungeon_routes.0.title', $bravo->title);
        $response->assertJsonPath('dungeon_routes.0.dungeon_id', $bravo->dungeon_id);
        // The page fills the route's new row from this, so it reads like the rows the server rendered
        $response->assertJsonPath('dungeon_routes.0.enemy_forces', $bravo->enemy_forces);
        self::assertNotNull($bravo->mappingVersion);
        $response->assertJsonPath('dungeon_routes.0.enemy_forces_required', $bravo->mappingVersion->enemy_forces_required);
        $response->assertJsonPath('dungeon_routes.1.public_key', $alpha->public_key);
    }

    #[Test]
    public function storeRoutes_givenADungeonAtItsLimit_rejectsAnotherRouteOfIt(): void
    {
        // Arrange
        $owner          = $this->createUser();
        $mappingVersion = $this->retailMappingVersion();
        $members        = collect(range(1, DungeonRouteCollection::MAX_ROUTES_PER_DUNGEON))
            ->map(fn(): DungeonRoute => $this->createRoute($owner, $mappingVersion))
            ->all();
        $oneTooMany             = $this->createRoute($owner, $mappingVersion);
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, $members);

        // Act
        $response = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$oneTooMany]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['dungeon_routes.0' => __('validation.custom.collection_dungeon_routes.max_dungeon', [
            'max'     => DungeonRouteCollection::MAX_ROUTES_PER_DUNGEON,
            'dungeon' => __($mappingVersion->load('dungeon')->dungeon->name),
        ])]);
        $this->assertSame(collect($members)->pluck('id')->all(), $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function storeRoutes_givenMoreNewRoutesOfADungeonThanFit_rejectsOnlyTheOnesPastTheLimit(): void
    {
        // Arrange
        $owner           = $this->createUser();
        $mappingVersions = $this->retailMappingVersions();
        // One place left for the first dungeon
        $members = collect(range(1, DungeonRouteCollection::MAX_ROUTES_PER_DUNGEON - 1))
            ->map(fn(): DungeonRoute => $this->createRoute($owner, self::itemAt($mappingVersions, 0)))
            ->all();
        $fits                   = $this->createRoute($owner, self::itemAt($mappingVersions, 0));
        $otherDungeon           = $this->createRoute($owner, self::itemAt($mappingVersions, 1));
        $doesNotFit             = $this->createRoute($owner, self::itemAt($mappingVersions, 0));
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, $members);

        // Act
        $response = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$fits, $otherDungeon, $doesNotFit]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['dungeon_routes.2']);
        $response->assertJsonMissingValidationErrors(['dungeon_routes.0', 'dungeon_routes.1']);
        $this->assertSame(collect($members)->pluck('id')->all(), $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function storeRoutes_givenACollectionAlreadyPastADungeonsLimit_stillAddsRoutesOfOtherDungeons(): void
    {
        // Arrange
        $owner           = $this->createUser();
        $mappingVersions = $this->retailMappingVersions();
        $members         = collect(range(1, DungeonRouteCollection::MAX_ROUTES_PER_DUNGEON + 1))
            ->map(fn(): DungeonRoute => $this->createRoute($owner, self::itemAt($mappingVersions, 0)))
            ->all();
        $otherDungeon           = $this->createRoute($owner, self::itemAt($mappingVersions, 1));
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, $members);

        // Act
        $response = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$otherDungeon]);

        // Assert
        $response->assertOk();
        $this->assertSame([...collect($members)->pluck('id')->all(), $otherDungeon->id], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function storeRoutes_givenAnAdminOnSomeoneElsesCollection_addsTheOwnersRoute(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $admin                  = User::findOrFail(1);
        $dungeonRoute           = $this->createRoute($owner, $this->retailMappingVersion());
        $dungeonRouteCollection = $this->createFreeFormCollection($owner);
        $this->assertTrue($admin->hasRole(Role::ROLE_ADMIN), 'User id=1 must be admin (seed the DB).');
        Feature::for($admin)->activate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($admin)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$dungeonRoute]);

            // Assert
            $response->assertOk();
            $this->assertSame([$dungeonRoute->id], $this->dungeonRouteIds($dungeonRouteCollection));
        } finally {
            Feature::for($admin)->forget(CreatorProfiles::class);
        }
    }

    #[Test]
    public function storeRoutes_givenARouteOfAnotherUser_failsValidation(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $otherUser              = $this->createUser();
        $dungeonRoute           = $this->createRoute($otherUser, $this->retailMappingVersion());
        $dungeonRouteCollection = $this->createFreeFormCollection($owner);

        // Act
        $response = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$dungeonRoute]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['dungeon_routes.0' => __('validation.custom.collection_dungeon_routes.exists')]);
        $this->assertSame([], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function storeRoutes_givenASandboxRoute_failsValidation(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $dungeonRoute           = $this->createRoute($owner, $this->retailMappingVersion(), null, ['expires_at' => now()->addHour()]);
        $dungeonRouteCollection = $this->createFreeFormCollection($owner);

        // Act
        $response = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$dungeonRoute]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('dungeon_routes.0');
        $this->assertSame([], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function storeRoutes_givenARouteOfAnotherGameVersion_failsValidation(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $dungeonRoute           = $this->createRoute($owner, $this->nonRetailMappingVersion());
        $dungeonRouteCollection = $this->createFreeFormCollection($owner);

        // Act
        $response = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$dungeonRoute]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['dungeon_routes.0' => __('validation.custom.collection_dungeon_routes.game_version')]);
        $this->assertSame([], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function storeRoutes_givenARouteWithoutAMappingVersion_failsValidation(): void
    {
        // Arrange
        $owner        = $this->createUser();
        $dungeonRoute = $this->createRoute($owner, $this->retailMappingVersion());
        DungeonRoute::query()->whereKey($dungeonRoute->id)->update(['mapping_version_id' => null]);
        $dungeonRouteCollection = $this->createFreeFormCollection($owner);

        // Act
        $response = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$dungeonRoute]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['dungeon_routes.0' => __('validation.custom.collection_dungeon_routes.game_version')]);
    }

    #[Test]
    public function storeRoutes_givenARouteOfTheSeasonForASeasonSet_addsIt(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $season                 = $this->createRetailSeason();
        $dungeonRoute           = $this->createRoute($owner, $this->retailMappingVersion(), $season);
        $dungeonRouteCollection = $this->createSeasonSet($owner, $season);

        // Act
        $response = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$dungeonRoute]);

        // Assert
        $response->assertOk();
        $this->assertSame([$dungeonRoute->id], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function storeRoutes_givenARouteOfAnotherSeasonForASeasonSet_failsValidation(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $season                 = $this->createRetailSeason();
        $otherSeason            = $this->createRetailSeason();
        $dungeonRoute           = $this->createRoute($owner, $this->retailMappingVersion(), $otherSeason);
        $dungeonRouteCollection = $this->createSeasonSet($owner, $season);

        // Act
        $response = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$dungeonRoute]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['dungeon_routes.0' => __('validation.custom.collection_dungeon_routes.season')]);
        $this->assertSame([], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function storeRoutes_givenARouteAlreadyInTheCollection_isANoOpSuccess(): void
    {
        // Arrange - the endpoint is idempotent by intent
        $owner                  = $this->createUser();
        $dungeonRoute           = $this->createRoute($owner, $this->retailMappingVersion());
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, [$dungeonRoute]);

        // Act
        $response = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$dungeonRoute]);

        // Assert
        $response->assertOk();
        $response->assertJsonCount(0, 'dungeon_routes');
        $this->assertSame([$dungeonRoute->id], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function storeRoutes_givenARouteAlreadyInTheCollectionAndTheCollectionIsFull_isANoOpSuccess(): void
    {
        // Arrange - re-adding a member must not count against the cap it is already occupying
        $owner          = $this->createUser();
        $mappingVersion = $this->retailMappingVersion();
        $members        = collect(range(1, DungeonRouteCollection::MAX_ROUTES))
            ->map(fn(): DungeonRoute => $this->createRoute($owner, $mappingVersion))
            ->all();
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, $members);

        // Act
        $response = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$members[0]]);

        // Assert
        $response->assertOk();
        $response->assertJsonCount(0, 'dungeon_routes');
        $this->assertCount(DungeonRouteCollection::MAX_ROUTES, $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function storeRoutes_givenAConcurrentRequestAddedTheOnlyPostedRouteAfterValidation_isANoOpSuccess(): void
    {
        // Arrange - the route is not yet a member when the Form Request validates, so it only becomes one after
        // the transaction begins; the membership recheck under the lock must still make this a no-op success
        $owner                  = $this->createUser();
        $dungeonRoute           = $this->createRoute($owner, $this->retailMappingVersion());
        $dungeonRouteCollection = $this->createFreeFormCollection($owner);

        $concurrentAddDone = false;
        Event::listen(TransactionBeginning::class, static function () use (&$concurrentAddDone, $dungeonRouteCollection, $dungeonRoute): void {
            if ($concurrentAddDone) {
                return;
            }

            $concurrentAddDone = true;
            DungeonRouteCollectionRoute::create([
                'dungeon_route_collection_id' => $dungeonRouteCollection->id,
                'dungeon_route_id'            => $dungeonRoute->id,
                'order'                       => 0,
            ]);
        });

        // Act
        $response = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$dungeonRoute]);

        // Assert
        $response->assertOk();
        $response->assertJsonCount(0, 'dungeon_routes');
        $this->assertSame([$dungeonRoute->id], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function storeRoutes_givenTheInsertHitsTheUniqueConstraintOnce_retriesAndStoresTheRest(): void
    {
        // Arrange - alpha is already a member and gets filtered before the insert loop on both attempts; the
        // repository throws only on the loop's first call, forcing bravo's insert through the retry
        $owner                  = $this->createUser();
        $alpha                  = $this->createRoute($owner, $this->retailMappingVersion());
        $bravo                  = $this->createRoute($owner, $this->retailMappingVersion());
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, [$alpha]);

        $fakeRepository = new class extends DungeonRouteCollectionRouteRepository {
            public int $callCount = 0;

            public function create(array $attributes): Model
            {
                $this->callCount++;

                if ($this->callCount === 1) {
                    throw new UniqueConstraintViolationException(
                        'mysql',
                        'insert into `dungeon_route_collection_routes` ...',
                        [],
                        new PDOException('SQLSTATE[23000]: Integrity constraint violation'),
                    );
                }

                return parent::create($attributes);
            }
        };
        $this->app->instance(DungeonRouteCollectionRouteRepositoryInterface::class, $fakeRepository);

        try {
            // Act
            $response = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$alpha, $bravo]);

            // Assert
            $response->assertOk();
            $response->assertJsonCount(1, 'dungeon_routes');
            $response->assertJsonPath('dungeon_routes.0.public_key', $bravo->public_key);
            $this->assertSame([$alpha->id, $bravo->id], $this->dungeonRouteIds($dungeonRouteCollection));
            $this->assertSame(2, $fakeRepository->callCount);
        } finally {
            $this->app->forgetInstance(DungeonRouteCollectionRouteRepositoryInterface::class);
        }
    }

    #[Test]
    public function storeRoutes_givenAConcurrentRequestAddedOneOfTheRoutesAfterValidation_addsOnlyTheOther(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $alpha                  = $this->createRoute($owner, $this->retailMappingVersion());
        $bravo                  = $this->createRoute($owner, $this->retailMappingVersion());
        $dungeonRouteCollection = $this->createFreeFormCollection($owner);

        // The transaction begins once validation has passed, which is where a concurrent add slips in
        $concurrentAddDone = false;
        Event::listen(TransactionBeginning::class, static function () use (&$concurrentAddDone, $dungeonRouteCollection, $alpha): void {
            if ($concurrentAddDone) {
                return;
            }

            $concurrentAddDone = true;
            DungeonRouteCollectionRoute::create([
                'dungeon_route_collection_id' => $dungeonRouteCollection->id,
                'dungeon_route_id'            => $alpha->id,
                'order'                       => 0,
            ]);
        });

        // Act
        $response = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$alpha, $bravo]);

        // Assert
        $response->assertOk();
        $this->assertSame([$alpha->id, $bravo->id], $this->dungeonRouteIds($dungeonRouteCollection));
        $response->assertJsonCount(1, 'dungeon_routes');
        $response->assertJsonPath('dungeon_routes.0.public_key', $bravo->public_key);
    }

    #[Test]
    public function storeRoutes_givenAConcurrentRequestFilledTheLastPlaceAfterValidation_failsValidationAndAddsNone(): void
    {
        // Arrange - one place left when the Form Request validates; a concurrent add takes it before the lock
        $owner = $this->createUser();
        // Spread over the dungeons, so no dungeon goes past its own cap first
        $mappingVersions = $this->retailMappingVersions();
        $dungeonRoutes   = collect(range(0, DungeonRouteCollection::MAX_ROUTES))
            ->map(fn(int $index): DungeonRoute => $this->createRoute($owner, self::itemAt($mappingVersions, $index % $mappingVersions->count())));
        $members                = $dungeonRoutes->slice(0, DungeonRouteCollection::MAX_ROUTES - 1)->values();
        $concurrent             = self::itemAt($dungeonRoutes, DungeonRouteCollection::MAX_ROUTES - 1);
        $posted                 = self::itemAt($dungeonRoutes, DungeonRouteCollection::MAX_ROUTES);
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, $members->all());
        $this->addOnceTheTransactionBegins($dungeonRouteCollection, $concurrent);

        // Act
        $response = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$posted]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['dungeon_routes' => __('validation.custom.collection_dungeon_routes.max', ['max' => DungeonRouteCollection::MAX_ROUTES])]);
        // The stand-in concurrent add ran inside the request's transaction, so the rollback takes it along
        $this->assertSame($members->pluck('id')->all(), $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function storeRoutes_givenAConcurrentRequestFilledADungeonAfterValidation_failsValidationAndAddsNone(): void
    {
        // Arrange - the dungeon has one place left when the Form Request validates; a concurrent add takes it before the lock
        $owner          = $this->createUser();
        $mappingVersion = $this->retailMappingVersion();
        $members        = collect(range(1, DungeonRouteCollection::MAX_ROUTES_PER_DUNGEON - 1))
            ->map(fn(): DungeonRoute => $this->createRoute($owner, $mappingVersion))
            ->all();
        $concurrent             = $this->createRoute($owner, $mappingVersion);
        $posted                 = $this->createRoute($owner, $mappingVersion);
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, $members);
        $this->addOnceTheTransactionBegins($dungeonRouteCollection, $concurrent);

        // Act
        $response = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$posted]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['dungeon_routes' => __('validation.custom.collection_dungeon_routes.max_dungeon', [
            'max'     => DungeonRouteCollection::MAX_ROUTES_PER_DUNGEON,
            'dungeon' => __($mappingVersion->load('dungeon')->dungeon->name),
        ])]);
        // The stand-in concurrent add ran inside the request's transaction, so the rollback takes it along
        $this->assertSame(collect($members)->pluck('id')->all(), $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function storeRoutes_givenTheSameRouteTwice_failsValidation(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $dungeonRoute           = $this->createRoute($owner, $this->retailMappingVersion());
        $dungeonRouteCollection = $this->createFreeFormCollection($owner);

        // Act
        $response = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$dungeonRoute, $dungeonRoute]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['dungeon_routes.0' => __('validation.custom.collection_dungeon_routes.distinct')]);
        $this->assertSame([], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function storeRoutes_givenNoRoutes_failsValidation(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $dungeonRouteCollection = $this->createFreeFormCollection($owner);

        // Act
        $response = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), []);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['dungeon_routes' => __('validation.custom.collection_dungeon_routes.required')]);
    }

    #[Test]
    public function storeRoutes_givenMoreRoutesThanFit_failsValidationAndAddsNone(): void
    {
        // Arrange - one place left, two routes posted
        $owner          = $this->createUser();
        $mappingVersion = $this->retailMappingVersion();
        $members        = collect(range(1, DungeonRouteCollection::MAX_ROUTES - 1))
            ->map(fn(): DungeonRoute => $this->createRoute($owner, $mappingVersion))
            ->all();
        $alpha                  = $this->createRoute($owner, $mappingVersion);
        $bravo                  = $this->createRoute($owner, $mappingVersion);
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, $members);

        // Act
        $response = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$alpha, $bravo]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['dungeon_routes' => __('validation.custom.collection_dungeon_routes.max', ['max' => DungeonRouteCollection::MAX_ROUTES])]);
        $this->assertCount(DungeonRouteCollection::MAX_ROUTES - 1, $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function storeRoutes_givenExactlyTheLastPlace_addsTheRoute(): void
    {
        // Arrange
        $owner = $this->createUser();
        // Spread over the dungeons, so no dungeon goes past its own cap first
        $mappingVersions = $this->retailMappingVersions();
        $dungeonRoutes   = collect(range(0, DungeonRouteCollection::MAX_ROUTES - 1))
            ->map(fn(int $index): DungeonRoute => $this->createRoute($owner, self::itemAt($mappingVersions, $index % $mappingVersions->count())));
        $members = $dungeonRoutes->slice(0, -1)->all();
        $last    = $dungeonRoutes->last();
        self::assertNotNull($last);
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, $members);

        // Act
        $response = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$last]);

        // Assert
        $response->assertOk();
        $this->assertCount(DungeonRouteCollection::MAX_ROUTES, $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function storeRoutes_givenFourRoutesOfEachOfEightDungeons_addsAllThirtyTwo(): void
    {
        // Arrange
        $owner           = $this->createUser();
        $mappingVersions = $this->retailMappingVersions()->take(8);
        $this->assertCount(8, $mappingVersions, 'Needs 8 retail dungeons with a challenge mode (seed the DB).');
        $dungeonRoutes = $mappingVersions
            ->flatMap(fn(MappingVersion $mappingVersion): array => array_map(
                fn(): DungeonRoute => $this->createRoute($owner, $mappingVersion),
                range(1, 4),
            ))
            ->all();
        $dungeonRouteCollection = $this->createFreeFormCollection($owner);

        // Act
        $response = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), $dungeonRoutes);

        // Assert
        $response->assertOk();
        $this->assertCount(32, $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function deleteRoutes_givenAGuest_returnsUnauthorized(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $dungeonRoute           = $this->createRoute($owner, $this->retailMappingVersion());
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, [$dungeonRoute]);

        // Act
        $response = $this->ajax('deleteJson', $this->deleteUrl($dungeonRouteCollection), [$dungeonRoute]);

        // Assert
        $response->assertUnauthorized();
        $this->assertSame([$dungeonRoute->id], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function deleteRoutes_givenAUserWhoDoesNotOwnTheCollection_returnsForbidden(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $otherUser              = $this->createUser();
        $dungeonRoute           = $this->createRoute($owner, $this->retailMappingVersion());
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, [$dungeonRoute]);

        // Act
        $response = $this->actingAs($otherUser)->ajax('deleteJson', $this->deleteUrl($dungeonRouteCollection), [$dungeonRoute]);

        // Assert
        $response->assertForbidden();
        $this->assertSame([$dungeonRoute->id], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function deleteRoutes_givenAMember_removesItAndKeepsTheOrderOfTheOthers(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $mappingVersion         = $this->retailMappingVersion();
        $alpha                  = $this->createRoute($owner, $mappingVersion);
        $bravo                  = $this->createRoute($owner, $mappingVersion);
        $charlie                = $this->createRoute($owner, $mappingVersion);
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, [$charlie, $alpha, $bravo]);

        // Act
        $response = $this->actingAs($owner)->ajax('deleteJson', $this->deleteUrl($dungeonRouteCollection), [$alpha]);

        // Assert
        $response->assertOk();
        $response->assertJsonPath('dungeon_routes', [$alpha->public_key]);
        $this->assertSame([$charlie->id, $bravo->id], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function deleteRoutes_givenAMemberOfAnotherGameVersion_removesIt(): void
    {
        // Arrange - a legacy mixed collection can only lose its foreign routes
        $owner                  = $this->createUser();
        $foreign                = $this->createRoute($owner, $this->nonRetailMappingVersion());
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, [$foreign]);

        // Act
        $response = $this->actingAs($owner)->ajax('deleteJson', $this->deleteUrl($dungeonRouteCollection), [$foreign]);

        // Assert
        $response->assertOk();
        $this->assertSame([], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function deleteRoutes_givenARouteNotInTheCollection_failsValidation(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $existing               = $this->createRoute($owner, $this->retailMappingVersion());
        $notAMember             = $this->createRoute($owner, $this->retailMappingVersion());
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, [$existing]);

        // Act
        $response = $this->actingAs($owner)->ajax('deleteJson', $this->deleteUrl($dungeonRouteCollection), [$notAMember]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['dungeon_routes.0' => __('validation.custom.collection_dungeon_routes.not_in')]);
        $this->assertSame([$existing->id], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function deleteRoutes_givenTheRoutesJustAdded_undoesTheAdd(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $mappingVersion         = $this->retailMappingVersion();
        $existing               = $this->createRoute($owner, $mappingVersion);
        $alpha                  = $this->createRoute($owner, $mappingVersion);
        $bravo                  = $this->createRoute($owner, self::itemAt($this->retailMappingVersions(), 1));
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, [$existing]);
        $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$alpha, $bravo])->assertOk();

        // Act
        $response = $this->actingAs($owner)->ajax('deleteJson', $this->deleteUrl($dungeonRouteCollection), [$alpha, $bravo]);

        // Assert
        $response->assertOk();
        $this->assertSame([$existing->id], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function storeRoutes_givenARouteJustRemoved_addsItBackSoItsPlaceCanBeRestored(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $mappingVersion         = $this->retailMappingVersion();
        $alpha                  = $this->createRoute($owner, $mappingVersion);
        $bravo                  = $this->createRoute($owner, $mappingVersion);
        $charlie                = $this->createRoute($owner, self::itemAt($this->retailMappingVersions(), 1));
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, [$alpha, $bravo, $charlie]);
        $this->actingAs($owner)->ajax('deleteJson', $this->deleteUrl($dungeonRouteCollection), [$alpha])->assertOk();

        // Act - undo re-adds the route, which lands at the end, then restores the previous order
        $storeResponse = $this->actingAs($owner)->ajax('postJson', $this->storeUrl($dungeonRouteCollection), [$alpha]);
        $orderResponse = $this->actingAs($owner)->ajax('putJson', $this->orderUrl($dungeonRouteCollection), [$alpha, $bravo, $charlie]);

        // Assert
        $storeResponse->assertOk();
        $orderResponse->assertOk();
        $this->assertSame([$alpha->id, $bravo->id, $charlie->id], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function updateRoutesOrder_givenAGuest_returnsUnauthorized(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $alpha                  = $this->createRoute($owner, $this->retailMappingVersion());
        $bravo                  = $this->createRoute($owner, $this->retailMappingVersion());
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, [$alpha, $bravo]);

        // Act
        $response = $this->ajax('putJson', $this->orderUrl($dungeonRouteCollection), [$bravo, $alpha]);

        // Assert
        $response->assertUnauthorized();
        $this->assertSame([$alpha->id, $bravo->id], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function updateRoutesOrder_givenAUserWhoDoesNotOwnTheCollection_returnsForbidden(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $otherUser              = $this->createUser();
        $alpha                  = $this->createRoute($owner, $this->retailMappingVersion());
        $bravo                  = $this->createRoute($owner, $this->retailMappingVersion());
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, [$alpha, $bravo]);

        // Act
        $response = $this->actingAs($otherUser)->ajax('putJson', $this->orderUrl($dungeonRouteCollection), [$bravo, $alpha]);

        // Assert
        $response->assertForbidden();
        $this->assertSame([$alpha->id, $bravo->id], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function updateRoutesOrder_givenEveryMemberInANewOrder_storesIt(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $mappingVersion         = $this->retailMappingVersion();
        $alpha                  = $this->createRoute($owner, $mappingVersion);
        $bravo                  = $this->createRoute($owner, $mappingVersion);
        $charlie                = $this->createRoute($owner, $mappingVersion);
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, [$alpha, $bravo, $charlie]);

        // Act
        $response = $this->actingAs($owner)->ajax('putJson', $this->orderUrl($dungeonRouteCollection), [$charlie, $alpha, $bravo]);

        // Assert
        $response->assertOk();
        $this->assertSame([$charlie->id, $alpha->id, $bravo->id], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function updateRoutesOrder_givenAnOwnRouteThatIsNotInTheCollection_failsValidation(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $mappingVersion         = $this->retailMappingVersion();
        $alpha                  = $this->createRoute($owner, $mappingVersion);
        $bravo                  = $this->createRoute($owner, $mappingVersion);
        $notAMember             = $this->createRoute($owner, $mappingVersion);
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, [$alpha, $bravo]);

        // Act
        $response = $this->actingAs($owner)->ajax('putJson', $this->orderUrl($dungeonRouteCollection), [$bravo, $alpha, $notAMember]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['dungeon_routes.2' => __('validation.custom.collection_dungeon_routes.not_in')]);
        $this->assertSame([$alpha->id, $bravo->id], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function updateRoutesOrder_givenARouteOfAnotherUser_failsValidation(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $otherUser              = $this->createUser();
        $alpha                  = $this->createRoute($owner, $this->retailMappingVersion());
        $foreign                = $this->createRoute($otherUser, $this->retailMappingVersion());
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, [$alpha]);

        // Act
        $response = $this->actingAs($owner)->ajax('putJson', $this->orderUrl($dungeonRouteCollection), [$foreign, $alpha]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['dungeon_routes.0' => __('validation.custom.collection_dungeon_routes.exists')]);
        $this->assertSame([$alpha->id], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function updateRoutesOrder_givenAMissingMember_failsValidation(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $mappingVersion         = $this->retailMappingVersion();
        $alpha                  = $this->createRoute($owner, $mappingVersion);
        $bravo                  = $this->createRoute($owner, $mappingVersion);
        $charlie                = $this->createRoute($owner, $mappingVersion);
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, [$alpha, $bravo, $charlie]);

        // Act
        $response = $this->actingAs($owner)->ajax('putJson', $this->orderUrl($dungeonRouteCollection), [$charlie, $alpha]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['dungeon_routes' => __('validation.custom.collection_dungeon_routes.missing')]);
        $this->assertSame([$alpha->id, $bravo->id, $charlie->id], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    #[Test]
    public function updateRoutesOrder_givenADuplicate_failsValidation(): void
    {
        // Arrange
        $owner                  = $this->createUser();
        $alpha                  = $this->createRoute($owner, $this->retailMappingVersion());
        $bravo                  = $this->createRoute($owner, $this->retailMappingVersion());
        $dungeonRouteCollection = $this->createFreeFormCollection($owner, [$alpha, $bravo]);

        // Act
        $response = $this->actingAs($owner)->ajax('putJson', $this->orderUrl($dungeonRouteCollection), [$bravo, $alpha, $alpha]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['dungeon_routes.1' => __('validation.custom.collection_dungeon_routes.distinct')]);
        $this->assertSame([$alpha->id, $bravo->id], $this->dungeonRouteIds($dungeonRouteCollection));
    }

    /**
     * @param  array<int, DungeonRoute>   $dungeonRoutes
     * @return TestResponse<JsonResponse>
     */
    private function ajax(string $method, string $url, array $dungeonRoutes): TestResponse
    {
        return $this->withHeader('X-Requested-With', 'XMLHttpRequest')->{$method}($url, [
            'dungeon_routes' => array_map(static fn(DungeonRoute $dungeonRoute): string => $dungeonRoute->public_key, $dungeonRoutes),
        ]);
    }

    /**
     * Stands in for a concurrent request that adds a route after the Form Request validated, but before the lock.
     */
    private function addOnceTheTransactionBegins(DungeonRouteCollection $dungeonRouteCollection, DungeonRoute $dungeonRoute): void
    {
        $concurrentAddDone = false;
        Event::listen(TransactionBeginning::class, static function () use (&$concurrentAddDone, $dungeonRouteCollection, $dungeonRoute): void {
            if ($concurrentAddDone) {
                return;
            }

            $concurrentAddDone = true;
            DungeonRouteCollectionRoute::create([
                'dungeon_route_collection_id' => $dungeonRouteCollection->id,
                'dungeon_route_id'            => $dungeonRoute->id,
                'order'                       => 1000,
            ]);
        });
    }

    private function createUser(): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::ROLE_USER);
        Feature::for($user)->activate(CreatorProfiles::class);
        $this->createdUsers[] = $user;

        return $user;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createRoute(User $author, MappingVersion $mappingVersion, ?Season $season = null, array $attributes = []): DungeonRoute
    {
        $dungeonRoute = DungeonRoute::factory()->create(array_merge([
            'author_id'          => $author->id,
            'dungeon_id'         => $mappingVersion->dungeon_id,
            'mapping_version_id' => $mappingVersion->id,
            'season_id'          => $season?->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
        ], $attributes));
        $this->createdDungeonRoutes[] = $dungeonRoute;

        return $dungeonRoute;
    }

    /**
     * @param array<int, DungeonRoute> $dungeonRoutes In collection order.
     */
    private function createFreeFormCollection(User $owner, array $dungeonRoutes = []): DungeonRouteCollection
    {
        return $this->createCollection(
            DungeonRouteCollection::factory()->freeForm($this->retail())->create(['user_id' => $owner->id]),
            $dungeonRoutes,
        );
    }

    private function createSeasonSet(User $owner, Season $season): DungeonRouteCollection
    {
        return $this->createCollection(
            DungeonRouteCollection::factory()->seasonSet($season)->create(['user_id' => $owner->id]),
            [],
        );
    }

    /**
     * @param array<int, DungeonRoute> $dungeonRoutes
     */
    private function createCollection(DungeonRouteCollection $dungeonRouteCollection, array $dungeonRoutes): DungeonRouteCollection
    {
        $this->createdDungeonRouteCollections[] = $dungeonRouteCollection;

        foreach ($dungeonRoutes as $order => $dungeonRoute) {
            DungeonRouteCollectionRoute::create([
                'dungeon_route_collection_id' => $dungeonRouteCollection->id,
                'dungeon_route_id'            => $dungeonRoute->id,
                'order'                       => $order,
            ]);
        }

        return $dungeonRouteCollection;
    }

    /**
     * @return array<int, int> Route ids in collection order.
     */
    private function dungeonRouteIds(DungeonRouteCollection $dungeonRouteCollection): array
    {
        return DungeonRouteCollectionRoute::query()
            ->where('dungeon_route_collection_id', $dungeonRouteCollection->id)
            ->orderBy('order')
            ->pluck('dungeon_route_id')
            ->all();
    }

    private function retail(): GameVersion
    {
        return GameVersion::query()->findOrFail(GameVersion::ALL[GameVersion::GAME_VERSION_RETAIL]);
    }

    private function createRetailSeason(): Season
    {
        return $this->createSeason(['expansion_id' => $this->retail()->expansion_id], [$this->retailMappingVersion()->dungeon_id]);
    }

    private function retailMappingVersion(): MappingVersion
    {
        return $this->retailMappingVersions()->firstOrFail();
    }

    /**
     * Retail mapping versions of distinct challenge mode dungeons, newest first.
     *
     * @return Collection<int, MappingVersion>
     */
    private function retailMappingVersions(): Collection
    {
        return MappingVersion::query()
            ->where('game_version_id', $this->retail()->id)
            ->whereHas('dungeon', static fn(Builder $query) => $query->whereNotNull('challenge_mode_id'))
            ->orderByDesc('id')
            ->get()
            ->unique('dungeon_id')
            ->values();
    }

    private function nonRetailMappingVersion(): MappingVersion
    {
        return MappingVersion::query()
            ->where('game_version_id', '!=', $this->retail()->id)
            ->orderByDesc('id')
            ->firstOrFail();
    }

    private function storeUrl(DungeonRouteCollection $dungeonRouteCollection): string
    {
        return route('ajax.collection.routes.store', ['dungeonRouteCollection' => $dungeonRouteCollection]);
    }

    private function deleteUrl(DungeonRouteCollection $dungeonRouteCollection): string
    {
        return route('ajax.collection.routes.delete', ['dungeonRouteCollection' => $dungeonRouteCollection]);
    }

    private function orderUrl(DungeonRouteCollection $dungeonRouteCollection): string
    {
        return route('ajax.collection.routes.order', ['dungeonRouteCollection' => $dungeonRouteCollection]);
    }
}
