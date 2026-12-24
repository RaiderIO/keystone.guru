<?php

namespace Tests\Feature\Controller;

use App\Features\CreatorProfiles;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteCollection;
use App\Models\Laratrust\Role;
use App\Models\PublishedState;
use App\Models\User;
use App\Models\UserPinnedDungeonRoute;
use App\Models\UserPinnedDungeonRouteCollection;
use App\Models\UserSocialLink;
use App\Models\UserSocialLinkPlatform;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group(Tier::FULL)]
final class ProfileCreatorProfileTest extends PublicTestCase
{
    #[Test]
    public function view_givenFeatureInactive_doesNotRenderThePodium(): void
    {
        // Arrange
        $creator = User::factory()->create(['bio' => 'I make routes']);
        Feature::for($creator)->deactivate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($creator)->get(route('profile.view', ['user' => $creator]));

            // Assert
            $response->assertOk();
            $response->assertViewHas('creatorProfileActive', false);
            $response->assertDontSee('I make routes');
        } finally {
            Feature::for($creator)->forget(CreatorProfiles::class);
            $creator->delete();
        }
    }

    #[Test]
    public function view_givenFeatureActive_rendersBioAndSocialLinks(): void
    {
        // Arrange
        $creator = User::factory()->create(['bio' => 'I make pug friendly routes']);
        Feature::for($creator)->activate(CreatorProfiles::class);

        $socialLink           = new UserSocialLink();
        $socialLink->user_id  = $creator->id;
        $socialLink->platform = UserSocialLinkPlatform::Twitch->value;
        $socialLink->url      = 'https://twitch.tv/someone';
        $socialLink->save();

        try {
            // Act
            $response = $this->actingAs($creator)->get(route('profile.view', ['user' => $creator]));

            // Assert
            $response->assertOk();
            $response->assertViewHas('creatorProfileActive', true);
            $response->assertSee('I make pug friendly routes');
            $response->assertSee('https://twitch.tv/someone', false);
        } finally {
            $socialLink->delete();
            Feature::for($creator)->forget(CreatorProfiles::class);
            $creator->delete();
        }
    }

    #[Test]
    public function view_givenFeatureActive_showsTheCreatorsRouteStats(): void
    {
        // Arrange - one world-published route, and an unlisted one that must not be counted
        $creator = User::factory()->create();
        Feature::for($creator)->activate(CreatorProfiles::class);
        $routes = collect([
            DungeonRoute::factory()->create([
                'author_id'          => $creator->id,
                'expires_at'         => null,
                'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
                'published_at'       => now()->subDays(3),
            ]),
            DungeonRoute::factory()->create([
                'author_id'          => $creator->id,
                'expires_at'         => null,
                'published_state_id' => PublishedState::ALL[PublishedState::WORLD_WITH_LINK],
            ]),
        ]);

        try {
            // Act
            $response = $this->actingAs($creator)->get(route('profile.view', ['user' => $creator]));

            // Assert
            $response->assertOk();
            $this->assertSame(1, $response->viewData('creatorStats')->publishedRouteCount);
            $response->assertSee(e(trans_choice('view_creator.stats.route_count_total', 1, ['count' => 1])), false);
            $response->assertSee(e(__('view_creator.stats.last_published', ['time' => now()->subDays(3)->diffForHumans()])), false);
        } finally {
            $routes->each(static fn(DungeonRoute $dungeonRoute) => $dungeonRoute->delete());
            Feature::for($creator)->forget(CreatorProfiles::class);
            $creator->delete();
        }
    }

    /**
     * Pinning records intent only - the viewer's own visibility rules still decide what is shown.
     * If this regresses, pinning becomes a way to publish a private route by accident.
     */
    #[Test]
    public function view_givenAPinnedUnpublishedRoute_hidesItFromOtherViewers(): void
    {
        // Arrange
        $creator = User::factory()->create();
        $viewer  = User::factory()->create();

        $unpublishedRoute = DungeonRoute::factory()->create([
            'author_id'          => $creator->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
            'title'              => 'Secret unpublished route',
        ]);

        $pin                   = new UserPinnedDungeonRoute();
        $pin->user_id          = $creator->id;
        $pin->dungeon_route_id = $unpublishedRoute->id;
        $pin->order            = 0;
        $pin->save();

        Feature::for($viewer)->activate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($viewer)->get(route('profile.view', ['user' => $creator]));

            // Assert
            $response->assertOk();
            $response->assertViewHas('pinnedDungeonRoutes', static fn($routes): bool => $routes->isEmpty());
            $response->assertDontSee('Secret unpublished route');
        } finally {
            Feature::for($viewer)->forget(CreatorProfiles::class);
            $pin->delete();
            $unpublishedRoute->delete();
            $viewer->delete();
            $creator->delete();
        }
    }

    #[Test]
    public function view_givenAPinnedPublishedRoute_showsItToOtherViewers(): void
    {
        // Arrange
        $creator = User::factory()->create();
        $viewer  = User::factory()->create();

        $publishedRoute = DungeonRoute::factory()->create([
            'author_id'          => $creator->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
        ]);

        $pin                   = new UserPinnedDungeonRoute();
        $pin->user_id          = $creator->id;
        $pin->dungeon_route_id = $publishedRoute->id;
        $pin->order            = 0;
        $pin->save();

        Feature::for($viewer)->activate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($viewer)->get(route('profile.view', ['user' => $creator]));

            // Assert
            $response->assertOk();
            $response->assertViewHas('pinnedDungeonRoutes', static fn($routes): bool => $routes->count() === 1);
        } finally {
            Feature::for($viewer)->forget(CreatorProfiles::class);
            $pin->delete();
            $publishedRoute->delete();
            $viewer->delete();
            $creator->delete();
        }
    }

    #[Test]
    public function view_givenAPinnedRoute_titlesItsCardOneLevelBelowThePinnedRoutesHeading(): void
    {
        // Arrange
        $creator = User::factory()->create();
        $viewer  = User::factory()->create();

        $publishedRoute = DungeonRoute::factory()->create([
            'author_id'          => $creator->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
        ]);

        $pin                   = new UserPinnedDungeonRoute();
        $pin->user_id          = $creator->id;
        $pin->dungeon_route_id = $publishedRoute->id;
        $pin->order            = 0;
        $pin->save();

        Feature::for($viewer)->activate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($viewer)->get(route('profile.view', ['user' => $creator]));

            // Assert
            $response->assertOk();
            $content = (string)$response->getContent();
            $this->assertMatchesRegularExpression(
                sprintf('/<h2 class="h4 mb-3">\s*%s\s*<\/h2>/', preg_quote(__('view_profile.view.pinned_routes'), '/')),
                $content,
            );
            $this->assertSame(1, preg_match_all('/<h(\d) class="[^"]*\btitle">/', $content, $titleHeadings));
            $this->assertSame(['3'], $titleHeadings[1]);
        } finally {
            Feature::for($viewer)->forget(CreatorProfiles::class);
            $pin->delete();
            $publishedRoute->delete();
            $viewer->delete();
            $creator->delete();
        }
    }

    /**
     * Same rule as the pinned routes: pinning a collection nobody may see must not share it.
     */
    #[Test]
    public function view_givenAPinnedUnpublishedCollection_hidesItFromOtherViewers(): void
    {
        // Arrange
        $creator = User::factory()->create();
        $viewer  = User::factory()->create();

        $unpublishedCollection = DungeonRouteCollection::factory()->create([
            'user_id'            => $creator->id,
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
            'name'               => 'Secret unpublished collection',
        ]);

        $pin                              = new UserPinnedDungeonRouteCollection();
        $pin->user_id                     = $creator->id;
        $pin->dungeon_route_collection_id = $unpublishedCollection->id;
        $pin->order                       = 0;
        $pin->save();

        Feature::for($viewer)->activate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($viewer)->get(route('profile.view', ['user' => $creator]));

            // Assert
            $response->assertOk();
            $response->assertViewHas(
                'pinnedDungeonRouteCollections',
                static fn($collections): bool => $collections->isEmpty(),
            );
            $response->assertDontSee('Secret unpublished collection');
        } finally {
            Feature::for($viewer)->forget(CreatorProfiles::class);
            $pin->delete();
            $unpublishedCollection->delete();
            $viewer->delete();
            $creator->delete();
        }
    }

    #[Test]
    public function view_givenAPinnedCollectionWithAnUnpublishedRoute_countsOnlyTheRoutesTheViewerMaySee(): void
    {
        // Arrange
        $creator = User::factory()->create();
        $viewer  = User::factory()->create();

        $collection = DungeonRouteCollection::factory()->create([
            'user_id'            => $creator->id,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            'name'               => 'ZzTestTileCollection',
        ]);

        $publishedRoute = DungeonRoute::factory()->create([
            'author_id'          => $creator->id,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            'expires_at'         => null,
        ]);
        $unpublishedRoute = DungeonRoute::factory()->create([
            'author_id'          => $creator->id,
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
            'expires_at'         => null,
        ]);
        $collection->dungeonRoutes()->attach($publishedRoute->id, ['order' => 0]);
        $collection->dungeonRoutes()->attach($unpublishedRoute->id, ['order' => 1]);

        $pin                              = new UserPinnedDungeonRouteCollection();
        $pin->user_id                     = $creator->id;
        $pin->dungeon_route_collection_id = $collection->id;
        $pin->order                       = 0;
        $pin->save();

        Feature::for($viewer)->activate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($viewer)->get(route('profile.view', ['user' => $creator]));

            // Assert
            $response->assertOk();
            $response->assertViewHas(
                'pinnedDungeonRouteCollectionDungeonRoutes',
                static fn($dungeonRoutesPerCollection): bool => $dungeonRoutesPerCollection->get($collection->id)->pluck('id')->all() === [$publishedRoute->id],
            );
            $response->assertViewHas(
                'pinnedDungeonRouteCollections',
                static fn($pinnedDungeonRouteCollections): bool => $pinnedDungeonRouteCollections->first()->relationLoaded('team') &&
                    $pinnedDungeonRouteCollections->first()->dungeonRoutes->every(
                        static fn(DungeonRoute $dungeonRoute): bool => $dungeonRoute->relationLoaded('thumbnails') && $dungeonRoute->relationLoaded('team'),
                    ),
            );
            $response->assertSeeText(trans_choice('view_collection.view.route_count', 1, ['count' => 1]));
            $response->assertDontSeeText(trans_choice('view_collection.view.route_count', 2, ['count' => 2]));
        } finally {
            Feature::for($viewer)->forget(CreatorProfiles::class);
            $pin->delete();
            $collection->delete();
            $publishedRoute->delete();
            $unpublishedRoute->delete();
            $viewer->delete();
            $creator->delete();
        }
    }

    #[Test]
    public function view_givenAPinnedPublishedCollection_showsItToOtherViewers(): void
    {
        // Arrange
        $creator = User::factory()->create();
        $viewer  = User::factory()->create();

        $publishedCollection = DungeonRouteCollection::factory()->create([
            'user_id'            => $creator->id,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            'name'               => 'ZzTestPinnedCollection',
        ]);

        $pin                              = new UserPinnedDungeonRouteCollection();
        $pin->user_id                     = $creator->id;
        $pin->dungeon_route_collection_id = $publishedCollection->id;
        $pin->order                       = 0;
        $pin->save();

        Feature::for($viewer)->activate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($viewer)->get(route('profile.view', ['user' => $creator]));

            // Assert
            $response->assertOk();
            $response->assertViewHas(
                'pinnedDungeonRouteCollections',
                static fn($collections): bool => $collections->count() === 1,
            );
            $response->assertSee('ZzTestPinnedCollection');
        } finally {
            Feature::for($viewer)->forget(CreatorProfiles::class);
            $pin->delete();
            $publishedCollection->delete();
            $viewer->delete();
            $creator->delete();
        }
    }

    #[Test]
    public function updateCreatorProfile_givenPinnedCollections_persistsThem(): void
    {
        // Arrange
        $creator    = $this->createCreator();
        $collection = DungeonRouteCollection::factory()->create(['user_id' => $creator->id]);

        Feature::for($creator)->activate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($creator)->patch(route('profile.creator.update'), [
                'pinned_dungeon_route_collections' => [$collection->id],
            ]);

            // Assert
            $response->assertSessionHasNoErrors();
            $this->assertSame(
                [$collection->id],
                UserPinnedDungeonRouteCollection::where('user_id', $creator->id)
                    ->pluck('dungeon_route_collection_id')
                    ->all(),
            );
        } finally {
            Feature::for($creator)->forget(CreatorProfiles::class);
            UserPinnedDungeonRouteCollection::where('user_id', $creator->id)->delete();
            $collection->delete();
            $creator->delete();
        }
    }

    /**
     * Pinning somebody else's collection would surface it from a profile that does not own it.
     */
    #[Test]
    public function updateCreatorProfile_givenAFailedValidation_keepsTheSubmittedPins(): void
    {
        // Arrange
        $creator = $this->createCreator();
        Feature::for($creator)->activate(CreatorProfiles::class);

        $storedCollection    = DungeonRouteCollection::factory()->create(['user_id' => $creator->id]);
        $submittedCollection = DungeonRouteCollection::factory()->create(['user_id' => $creator->id]);

        $storedRoute    = DungeonRoute::factory()->create(['author_id' => $creator->id, 'expires_at' => null]);
        $submittedRoute = DungeonRoute::factory()->create(['author_id' => $creator->id, 'expires_at' => null]);

        $collectionPin                              = new UserPinnedDungeonRouteCollection();
        $collectionPin->user_id                     = $creator->id;
        $collectionPin->dungeon_route_collection_id = $storedCollection->id;
        $collectionPin->order                       = 0;
        $collectionPin->save();

        $routePin                   = new UserPinnedDungeonRoute();
        $routePin->user_id          = $creator->id;
        $routePin->dungeon_route_id = $storedRoute->id;
        $routePin->order            = 0;
        $routePin->save();

        try {
            // Act
            $response = $this->actingAs($creator)
                ->from(route('profile.edit'))
                ->followingRedirects()
                ->patch(route('profile.creator.update'), [
                    'social_links' => [
                        UserSocialLinkPlatform::Twitch->value => 'https://evil.example.com/someone',
                    ],
                    'pinned_dungeon_routes'            => [$submittedRoute->id],
                    'pinned_dungeon_route_collections' => [$submittedCollection->id],
                ]);

            // Assert
            $response->assertOk();
            $content = (string)$response->getContent();

            // The submitted pins stay listed after a failed validation, and the ones the user
            // just removed do not come back
            $this->assertSame([$submittedRoute->id], $this->listedIds($content, 'pinned_dungeon_routes'));
            $this->assertStringContainsString(sprintf('"existingPublicKeys":["%s"]', $submittedRoute->public_key), $content);
            $this->assertSame([$submittedCollection->id], $this->listedIds($content, 'pinned_dungeon_route_collections'));
        } finally {
            $collectionPin->delete();
            $routePin->delete();
            Feature::for($creator)->forget(CreatorProfiles::class);
            $submittedCollection->delete();
            $storedCollection->delete();
            $submittedRoute->delete();
            $storedRoute->delete();
            $creator->delete();
        }
    }

    #[Test]
    public function edit_givenPinsStoredInNonAlphabeticalOrder_listsThemInStoredOrder(): void
    {
        // Arrange
        $creator = $this->createCreator();
        Feature::for($creator)->activate(CreatorProfiles::class);

        $alphaRoute = DungeonRoute::factory()->create(['author_id' => $creator->id, 'expires_at' => null, 'title' => 'ZzTestAlpha']);
        $bravoRoute = DungeonRoute::factory()->create(['author_id' => $creator->id, 'expires_at' => null, 'title' => 'ZzTestBravo']);

        $alphaCollection = DungeonRouteCollection::factory()->create(['user_id' => $creator->id, 'name' => 'ZzTestAlpha']);
        $bravoCollection = DungeonRouteCollection::factory()->create(['user_id' => $creator->id, 'name' => 'ZzTestBravo']);

        foreach ([$bravoRoute, $alphaRoute] as $order => $dungeonRoute) {
            $routePin                   = new UserPinnedDungeonRoute();
            $routePin->user_id          = $creator->id;
            $routePin->dungeon_route_id = $dungeonRoute->id;
            $routePin->order            = $order;
            $routePin->save();
        }

        foreach ([$bravoCollection, $alphaCollection] as $order => $dungeonRouteCollection) {
            $collectionPin                              = new UserPinnedDungeonRouteCollection();
            $collectionPin->user_id                     = $creator->id;
            $collectionPin->dungeon_route_collection_id = $dungeonRouteCollection->id;
            $collectionPin->order                       = $order;
            $collectionPin->save();
        }

        try {
            // Act
            $response = $this->actingAs($creator)->get(route('profile.edit'));

            // Assert
            $response->assertOk();
            $content = (string)$response->getContent();
            $this->assertSame([$bravoRoute->id, $alphaRoute->id], $this->listedIds($content, 'pinned_dungeon_routes'));
            $this->assertSame(
                [$bravoCollection->id, $alphaCollection->id],
                $this->listedIds($content, 'pinned_dungeon_route_collections'),
            );
        } finally {
            UserPinnedDungeonRoute::where('user_id', $creator->id)->delete();
            UserPinnedDungeonRouteCollection::where('user_id', $creator->id)->delete();
            Feature::for($creator)->forget(CreatorProfiles::class);
            $bravoCollection->delete();
            $alphaCollection->delete();
            $bravoRoute->delete();
            $alphaRoute->delete();
            $creator->delete();
        }
    }

    #[Test]
    public function edit_givenPinnedRoutes_rendersTheRoutePickerDrawerWithThemAsExisting(): void
    {
        // Arrange
        $creator = $this->createCreator();
        Feature::for($creator)->activate(CreatorProfiles::class);

        $alphaRoute   = DungeonRoute::factory()->create(['author_id' => $creator->id, 'expires_at' => null, 'title' => 'ZzTestAlpha']);
        $bravoRoute   = DungeonRoute::factory()->create(['author_id' => $creator->id, 'expires_at' => null, 'title' => 'ZzTestBravo']);
        $sandboxRoute = DungeonRoute::factory()->create(['author_id' => $creator->id, 'expires_at' => now()->addDay()]);

        foreach ([$bravoRoute, $alphaRoute] as $order => $dungeonRoute) {
            $routePin                   = new UserPinnedDungeonRoute();
            $routePin->user_id          = $creator->id;
            $routePin->dungeon_route_id = $dungeonRoute->id;
            $routePin->order            = $order;
            $routePin->save();
        }

        try {
            // Act
            $response = $this->actingAs($creator)->get(route('profile.edit'));

            // Assert
            $response->assertOk();
            $content = (string)$response->getContent();

            $this->assertStringContainsString('id="creator_pinned_routes_picker" class="offcanvas', $content);
            $this->assertStringContainsString('"openButtonSelector":"#pinned_dungeon_routes_add_button"', $content);
            $this->assertStringContainsString(sprintf(
                '"existingPublicKeys":["%s","%s"],"max":%d',
                $bravoRoute->public_key,
                $alphaRoute->public_key,
                UserPinnedDungeonRoute::MAX_PINNED_ROUTES,
            ), $content);
            // The drawer hands the picked routes to the page instead of saving them itself
            $this->assertStringContainsString('"actionUrl":null', $content);
            // The drawer's filters are not posted with the creator profile form
            $saveButtonPosition = strpos($content, sprintf('value="%s"', __('view_profile.edit.creator_save')));
            $this->assertNotFalse($saveButtonPosition);
            $formEndPosition = strpos($content, '</form>', $saveButtonPosition);
            $this->assertNotFalse($formEndPosition);
            $this->assertGreaterThan($formEndPosition, strpos($content, 'id="creator_pinned_routes_picker"'));
            // The drawer picks the routes, so the ordered list keeps its order but trades its add select for a button
            $this->assertSame([$bravoRoute->id, $alphaRoute->id], $this->listedIds($content, 'pinned_dungeon_routes'));
            $this->assertStringNotContainsString('id="pinned_dungeon_routes_add"', $content);
            $this->assertStringContainsString('id="pinned_dungeon_routes_add_button"', $content);
            // Only routes that may be pinned are mapped to the ids the form posts
            $this->assertStringContainsString(sprintf('"%s":%d', $alphaRoute->public_key, $alphaRoute->id), $content);
            $this->assertStringNotContainsString(sprintf('"%s":%d', $sandboxRoute->public_key, $sandboxRoute->id), $content);
        } finally {
            UserPinnedDungeonRoute::where('user_id', $creator->id)->delete();
            Feature::for($creator)->forget(CreatorProfiles::class);
            $sandboxRoute->delete();
            $bravoRoute->delete();
            $alphaRoute->delete();
            $creator->delete();
        }
    }

    #[Test]
    public function edit_givenARouteWithAZeroExpiry_offersItForPinning(): void
    {
        // Arrange - the route picker lists a route whose expires_at is 0 as a regular route
        $creator = $this->createCreator();
        Feature::for($creator)->activate(CreatorProfiles::class);
        $legacyRoute = null;

        try {
            $legacyRoute = $this->createLegacyZeroExpiryRoute($creator);

            // Act
            $response = $this->actingAs($creator)->get(route('profile.edit'));

            // Assert
            $response->assertOk();
            $this->assertStringContainsString(
                sprintf('"%s":%d', $legacyRoute->public_key, $legacyRoute->id),
                (string)$response->getContent(),
            );
        } finally {
            Feature::for($creator)->forget(CreatorProfiles::class);
            $legacyRoute?->delete();
            $creator->delete();
        }
    }

    #[Test]
    public function updateCreatorProfile_givenARouteWithAZeroExpiry_pinsIt(): void
    {
        // Arrange
        $creator = $this->createCreator();
        Feature::for($creator)->activate(CreatorProfiles::class);
        $legacyRoute = null;

        try {
            $legacyRoute = $this->createLegacyZeroExpiryRoute($creator);

            // Act
            $response = $this->actingAs($creator)->patch(route('profile.creator.update'), [
                'pinned_dungeon_routes' => [$legacyRoute->id],
            ]);

            // Assert
            $response->assertSessionHasNoErrors();
            $this->assertSame(
                [$legacyRoute->id],
                UserPinnedDungeonRoute::where('user_id', $creator->id)->pluck('dungeon_route_id')->all(),
            );
        } finally {
            UserPinnedDungeonRoute::where('user_id', $creator->id)->delete();
            Feature::for($creator)->forget(CreatorProfiles::class);
            $legacyRoute?->delete();
            $creator->delete();
        }
    }

    #[Test]
    public function edit_givenFeatureActive_showsThePublicProfileUrlInAReadonlyFieldWithACopyButton(): void
    {
        // Arrange
        $creator = $this->createCreator();
        Feature::for($creator)->activate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($creator)->get(route('profile.edit'));

            // Assert
            $response->assertOk();
            $this->assertMatchesRegularExpression(
                sprintf(
                    '/<input(?=[^>]*id="creator_public_profile_url")(?=[^>]*value="%s")(?=[^>]*readonly)[^>]*>/',
                    preg_quote(e(route('profile.view', ['user' => $creator])), '/'),
                ),
                (string)$response->getContent(),
            );
            $response->assertSee('id="creator_public_profile_url_copy_to_clipboard"', false);
            $response->assertSee('"publicProfileUrlCopyToClipboardSelector"', false);
        } finally {
            Feature::for($creator)->forget(CreatorProfiles::class);
            $creator->delete();
        }
    }

    #[Test]
    public function edit_givenFeatureInactive_doesNotShowThePublicProfileUrlField(): void
    {
        // Arrange
        $creator = $this->createCreator();
        Feature::for($creator)->deactivate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($creator)->get(route('profile.edit'));

            // Assert
            $response->assertOk();
            $response->assertDontSee('id="creator_public_profile_url"', false);
        } finally {
            Feature::for($creator)->forget(CreatorProfiles::class);
            $creator->delete();
        }
    }

    #[Test]
    public function updateCreatorProfile_givenPinsInNonAlphabeticalOrder_storesThemInSubmittedOrder(): void
    {
        // Arrange
        $creator = $this->createCreator();
        Feature::for($creator)->activate(CreatorProfiles::class);

        $alphaRoute = DungeonRoute::factory()->create(['author_id' => $creator->id, 'expires_at' => null, 'title' => 'ZzTestAlpha']);
        $bravoRoute = DungeonRoute::factory()->create(['author_id' => $creator->id, 'expires_at' => null, 'title' => 'ZzTestBravo']);

        $alphaCollection = DungeonRouteCollection::factory()->create(['user_id' => $creator->id, 'name' => 'ZzTestAlpha']);
        $bravoCollection = DungeonRouteCollection::factory()->create(['user_id' => $creator->id, 'name' => 'ZzTestBravo']);

        try {
            // Act
            $response = $this->actingAs($creator)->patch(route('profile.creator.update'), [
                'pinned_dungeon_routes'            => [$bravoRoute->id, $alphaRoute->id],
                'pinned_dungeon_route_collections' => [$bravoCollection->id, $alphaCollection->id],
            ]);

            // Assert
            $response->assertSessionHasNoErrors();
            $this->assertSame(
                [$bravoRoute->id, $alphaRoute->id],
                $creator->pinnedDungeonRoutes()->pluck('dungeon_route_id')->all(),
            );
            $this->assertSame(
                [$bravoCollection->id, $alphaCollection->id],
                $creator->pinnedDungeonRouteCollections()->pluck('dungeon_route_collection_id')->all(),
            );
        } finally {
            UserPinnedDungeonRoute::where('user_id', $creator->id)->delete();
            UserPinnedDungeonRouteCollection::where('user_id', $creator->id)->delete();
            Feature::for($creator)->forget(CreatorProfiles::class);
            $bravoCollection->delete();
            $alphaCollection->delete();
            $bravoRoute->delete();
            $alphaRoute->delete();
            $creator->delete();
        }
    }

    #[Test]
    public function updateCreatorProfile_givenACollectionOwnedByAnotherUser_failsValidation(): void
    {
        // Arrange
        $creator           = $this->createCreator();
        $someoneElse       = User::factory()->create();
        $foreignCollection = DungeonRouteCollection::factory()->create(['user_id' => $someoneElse->id]);

        Feature::for($creator)->activate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($creator)->patch(route('profile.creator.update'), [
                'pinned_dungeon_route_collections' => [$foreignCollection->id],
            ]);

            // Assert
            $response->assertSessionHasErrors('pinned_dungeon_route_collections.0');
            $this->assertSame(0, UserPinnedDungeonRouteCollection::where('user_id', $creator->id)->count());
        } finally {
            Feature::for($creator)->forget(CreatorProfiles::class);
            $foreignCollection->delete();
            $someoneElse->delete();
            $creator->delete();
        }
    }

    #[Test]
    public function updateCreatorProfile_givenMoreCollectionsThanTheCap_failsValidation(): void
    {
        // Arrange
        $creator     = $this->createCreator();
        $collections = collect();

        for ($i = 0; $i <= UserPinnedDungeonRouteCollection::MAX_PINNED_COLLECTIONS; $i++) {
            $collections->push(DungeonRouteCollection::factory()->create(['user_id' => $creator->id]));
        }

        Feature::for($creator)->activate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($creator)->patch(route('profile.creator.update'), [
                'pinned_dungeon_route_collections' => $collections->pluck('id')->all(),
            ]);

            // Assert
            $response->assertSessionHasErrors('pinned_dungeon_route_collections');
            $this->assertSame(0, UserPinnedDungeonRouteCollection::where('user_id', $creator->id)->count());
        } finally {
            Feature::for($creator)->forget(CreatorProfiles::class);
            $collections->each->delete();
            $creator->delete();
        }
    }

    #[Test]
    public function view_givenAPinnedPublishedRoute_stampsItAsAccessed(): void
    {
        // Arrange
        Queue::fake();
        $creator = User::factory()->create();
        $viewer  = User::factory()->create();

        $publishedRoute = DungeonRoute::factory()->create([
            'author_id'          => $creator->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
        ]);

        $pin                   = new UserPinnedDungeonRoute();
        $pin->user_id          = $creator->id;
        $pin->dungeon_route_id = $publishedRoute->id;
        $pin->order            = 0;
        $pin->save();

        Feature::for($viewer)->activate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($viewer)->get(route('profile.view', ['user' => $creator]));

            // Assert
            $response->assertOk();
            $this->assertTrue($publishedRoute->refresh()->last_accessed_at?->isToday() ?? false);
        } finally {
            Feature::for($viewer)->forget(CreatorProfiles::class);
            $pin->delete();
            $publishedRoute->delete();
            $viewer->delete();
            $creator->delete();
        }
    }

    #[Test]
    public function updateCreatorProfile_givenValidPayload_persistsBioSocialsAndPins(): void
    {
        // Arrange
        $creator = $this->createCreator();
        $route   = DungeonRoute::factory()->create([
            'author_id'  => $creator->id,
            'expires_at' => null,
        ]);

        Feature::for($creator)->activate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($creator)->patch(route('profile.creator.update'), [
                'bio'                         => 'Routes for everyone',
                'hide_from_creator_directory' => 1,
                'social_links'                => [
                    UserSocialLinkPlatform::Twitch->value  => 'https://twitch.tv/someone',
                    UserSocialLinkPlatform::Youtube->value => '',
                ],
                'pinned_dungeon_routes' => [$route->id],
            ]);

            // Assert
            $response->assertSessionHasNoErrors();
            $response->assertRedirect(sprintf('%s#creator', route('profile.edit')));

            $creator->refresh();
            $this->assertSame('Routes for everyone', $creator->bio);
            $this->assertTrue($creator->hide_from_creator_directory);

            // The blank YouTube field must not be stored as an empty link
            $this->assertSame(1, $creator->socialLinks()->count());
            $this->assertSame('https://twitch.tv/someone', $creator->socialLinks()->firstOrFail()->url);

            $this->assertSame(1, $creator->pinnedDungeonRoutes()->count());
            $this->assertSame($route->id, $creator->pinnedDungeonRoutes()->firstOrFail()->dungeon_route_id);
        } finally {
            Feature::for($creator)->forget(CreatorProfiles::class);
            UserSocialLink::where('user_id', $creator->id)->delete();
            UserPinnedDungeonRoute::where('user_id', $creator->id)->delete();
            $route->delete();
            $creator->delete();
        }
    }

    /**
     * Without the author_id constraint on the exists rule, any user could pin - and thereby
     * surface on their own profile - a route belonging to somebody else.
     */
    #[Test]
    public function updateCreatorProfile_givenARouteOwnedByAnotherUser_failsValidation(): void
    {
        // Arrange
        $creator      = $this->createCreator();
        $someoneElse  = User::factory()->create();
        $foreignRoute = DungeonRoute::factory()->create([
            'author_id'  => $someoneElse->id,
            'expires_at' => null,
        ]);

        Feature::for($creator)->activate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($creator)->patch(route('profile.creator.update'), [
                'pinned_dungeon_routes' => [$foreignRoute->id],
            ]);

            // Assert
            $response->assertSessionHasErrors('pinned_dungeon_routes.0');
            $this->assertSame(0, UserPinnedDungeonRoute::where('user_id', $creator->id)->count());
        } finally {
            Feature::for($creator)->forget(CreatorProfiles::class);
            UserPinnedDungeonRoute::where('user_id', $creator->id)->delete();
            $foreignRoute->delete();
            $someoneElse->delete();
            $creator->delete();
        }
    }

    /**
     * edit() deliberately excludes sandbox routes from the pickable list since they expire - the
     * exists rule must mirror that exclusion, or a hand-crafted post could still pin one.
     */
    #[Test]
    public function updateCreatorProfile_givenASandboxRoute_failsValidation(): void
    {
        // Arrange
        $creator      = $this->createCreator();
        $sandboxRoute = DungeonRoute::factory()->create([
            'author_id'  => $creator->id,
            'expires_at' => now()->addDay(),
        ]);

        Feature::for($creator)->activate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($creator)->patch(route('profile.creator.update'), [
                'pinned_dungeon_routes' => [$sandboxRoute->id],
            ]);

            // Assert
            $response->assertSessionHasErrors('pinned_dungeon_routes.0');
            $this->assertSame(0, UserPinnedDungeonRoute::where('user_id', $creator->id)->count());
        } finally {
            Feature::for($creator)->forget(CreatorProfiles::class);
            UserPinnedDungeonRoute::where('user_id', $creator->id)->delete();
            $sandboxRoute->delete();
            $creator->delete();
        }
    }

    #[Test]
    public function updateCreatorProfile_givenUsernamesAndPastedLinks_storesEachAsItsProfileLink(): void
    {
        // Arrange
        $creator = $this->createCreator();
        Feature::for($creator)->activate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($creator)->patch(route('profile.creator.update'), [
                'social_links' => [
                    UserSocialLinkPlatform::Twitch->value  => 'someone',
                    UserSocialLinkPlatform::Youtube->value => 'https://www.youtube.com/@someone/videos',
                    UserSocialLinkPlatform::Discord->value => 'Some.One',
                ],
            ]);

            // Assert
            $response->assertSessionHasNoErrors();
            $this->assertSame([
                UserSocialLinkPlatform::Discord->value => 'some.one',
                UserSocialLinkPlatform::Twitch->value  => 'https://twitch.tv/someone',
                UserSocialLinkPlatform::Youtube->value => 'https://youtube.com/@someone',
            ], $creator->socialLinks()->orderBy('platform')->pluck('url', 'platform')->all());
        } finally {
            Feature::for($creator)->forget(CreatorProfiles::class);
            UserSocialLink::where('user_id', $creator->id)->delete();
            $creator->delete();
        }
    }

    #[Test]
    public function edit_givenAStoredSocialLink_showsOnlyTheUsernameAfterThePlatformPrefix(): void
    {
        // Arrange
        $creator = $this->createCreator();
        Feature::for($creator)->activate(CreatorProfiles::class);

        $socialLink = UserSocialLink::create([
            'user_id'  => $creator->id,
            'platform' => UserSocialLinkPlatform::Twitch->value,
            'url'      => 'https://twitch.tv/someone',
        ]);

        try {
            // Act
            $response = $this->actingAs($creator)->get(route('profile.edit'));

            // Assert
            $response->assertOk();
            $content = $response->content();
            $this->assertMatchesRegularExpression(
                '#<div class="form-control creator_profile_edit_social_field">\s*<label for="social_links_twitch" class="creator_profile_edit_social_prefix">twitch\.tv/</label>\s*<input[^>]*name="social_links\[twitch\]"[^>]*value="someone"#',
                $content,
            );
            $this->assertMatchesRegularExpression('/<input[^>]*class="form-control"[^>]*name="social_links\[website\]"/', $content);
            $this->assertStringNotContainsString('<label for="social_links_website" class="creator_profile_edit_social_prefix">', $content);
        } finally {
            $socialLink->delete();
            Feature::for($creator)->forget(CreatorProfiles::class);
            $creator->delete();
        }
    }

    #[Test]
    public function view_givenADiscordUsername_rendersItWithoutALink(): void
    {
        // Arrange
        $creator = $this->createCreator();
        Feature::for($creator)->activate(CreatorProfiles::class);

        $socialLinks = collect([
            UserSocialLinkPlatform::Discord->value => 'some.one',
            UserSocialLinkPlatform::Twitch->value  => 'https://twitch.tv/someone',
        ])->map(static fn(string $url, string $platform): UserSocialLink => UserSocialLink::create([
            'user_id'  => $creator->id,
            'platform' => $platform,
            'url'      => $url,
        ]));

        try {
            // Act
            $response = $this->actingAs($creator)->get(route('profile.view', ['user' => $creator]));

            // Assert
            $response->assertOk();
            $content = $response->content();
            $this->assertStringContainsString('href="https://twitch.tv/someone"', $content);
            $this->assertStringNotContainsString('href="some.one"', $content);
            $this->assertMatchesRegularExpression(
                sprintf('/<span class="creator_social_link"[^>]*aria-label="%s"/', preg_quote(e(__('view_profile.view.social_username', [
                    'platform' => __('view_profile.view.platform.discord'),
                    'username' => 'some.one',
                ])), '/')),
                $content,
            );
        } finally {
            $socialLinks->each(static fn(UserSocialLink $socialLink) => $socialLink->delete());
            Feature::for($creator)->forget(CreatorProfiles::class);
            $creator->delete();
        }
    }

    #[Test]
    public function view_givenAWebsiteLink_linksToItsDestinationThroughTheLeavingPageNamingItsHost(): void
    {
        // Arrange
        $creator = $this->createCreator();
        Feature::for($creator)->activate(CreatorProfiles::class);

        $websiteLink = UserSocialLink::create([
            'user_id'  => $creator->id,
            'platform' => UserSocialLinkPlatform::Website->value,
            'url'      => 'https://Example.com/me',
        ]);
        $twitchLink = UserSocialLink::create([
            'user_id'  => $creator->id,
            'platform' => UserSocialLinkPlatform::Twitch->value,
            'url'      => 'https://twitch.tv/someone',
        ]);

        try {
            // Act
            $response = $this->actingAs($creator)->get(route('profile.view', ['user' => $creator]));

            // Assert
            $response->assertOk();
            $content = $response->content();
            $this->assertMatchesRegularExpression(sprintf(
                '~href="https://Example\.com/me"\s+data-leaving-href="%s"~',
                preg_quote(route('profile.sociallink.leave', ['user' => $creator, 'socialLink' => $websiteLink]), '~'),
            ), $content);
            $this->assertSame(1, substr_count($content, 'data-leaving-href="'));
            $this->assertStringContainsString(sprintf('aria-label="%s"', e(__('view_profile.view.social_link_host', [
                'platform' => __('view_profile.view.platform.website'),
                'host'     => 'example.com',
            ]))), $content);
            // A link that can only reach its own platform stays direct
            $this->assertStringContainsString('href="https://twitch.tv/someone"', $content);
        } finally {
            $websiteLink->delete();
            $twitchLink->delete();
            Feature::for($creator)->forget(CreatorProfiles::class);
            $creator->delete();
        }
    }

    #[Test]
    public function leaveToSocialLink_givenAWebsiteLink_showsTheDestinationAndContinueLink(): void
    {
        // Arrange
        $creator = $this->createCreator();
        Feature::for($creator)->activate(CreatorProfiles::class);

        $websiteLink = UserSocialLink::create([
            'user_id'  => $creator->id,
            'platform' => UserSocialLinkPlatform::Website->value,
            'url'      => 'https://example.com/me',
        ]);

        try {
            // Act
            $response = $this->actingAs($creator)->get(route('profile.sociallink.leave', ['user' => $creator, 'socialLink' => $websiteLink]));

            // Assert
            $response->assertOk();
            $response->assertSee(__('view_profile.leave.title'));
            $response->assertSee('<code class="d-block text-break">https://example.com/me</code>', false);
            $response->assertSee('<a href="https://example.com/me" class="btn btn-primary" rel="nofollow noopener noreferrer">', false);
            $response->assertSee(__('view_profile.leave.continue', ['host' => 'example.com']));
        } finally {
            $websiteLink->delete();
            Feature::for($creator)->forget(CreatorProfiles::class);
            $creator->delete();
        }
    }

    #[Test]
    public function leaveToSocialLink_givenAnotherUsersLink_returnsNotFound(): void
    {
        // Arrange
        $creator = $this->createCreator();
        $other   = $this->createCreator();
        Feature::for($creator)->activate(CreatorProfiles::class);

        $othersLink = UserSocialLink::create([
            'user_id'  => $other->id,
            'platform' => UserSocialLinkPlatform::Website->value,
            'url'      => 'https://example.com/other',
        ]);

        try {
            // Act
            $response        = $this->actingAs($creator)->get(route('profile.sociallink.leave', ['user' => $creator, 'socialLink' => $othersLink]));
            $positiveControl = $this->actingAs($creator)->get(route('profile.sociallink.leave', ['user' => $other, 'socialLink' => $othersLink]));

            // Assert
            $response->assertNotFound();
            $positiveControl->assertOk();
        } finally {
            $othersLink->delete();
            Feature::for($creator)->forget(CreatorProfiles::class);
            $creator->delete();
            $other->delete();
        }
    }

    #[Test]
    public function leaveToSocialLink_givenADiscordUsername_returnsNotFound(): void
    {
        // Arrange
        $creator = $this->createCreator();
        Feature::for($creator)->activate(CreatorProfiles::class);

        $discordLink = UserSocialLink::create([
            'user_id'  => $creator->id,
            'platform' => UserSocialLinkPlatform::Discord->value,
            'url'      => 'some.one',
        ]);

        try {
            // Act
            $response = $this->actingAs($creator)->get(route('profile.sociallink.leave', ['user' => $creator, 'socialLink' => $discordLink]));

            // Assert
            $response->assertNotFound();
        } finally {
            $discordLink->delete();
            Feature::for($creator)->forget(CreatorProfiles::class);
            $creator->delete();
        }
    }

    #[Test]
    public function leaveToSocialLink_givenFeatureInactive_isNotServed(): void
    {
        // Arrange
        $creator = $this->createCreator();
        Feature::for($creator)->deactivate(CreatorProfiles::class);

        $websiteLink = UserSocialLink::create([
            'user_id'  => $creator->id,
            'platform' => UserSocialLinkPlatform::Website->value,
            'url'      => 'https://example.com/me',
        ]);

        try {
            // Act
            $response = $this->actingAs($creator)->get(route('profile.sociallink.leave', ['user' => $creator, 'socialLink' => $websiteLink]));

            // Assert
            $response->assertNotFound();
        } finally {
            $websiteLink->delete();
            Feature::for($creator)->forget(CreatorProfiles::class);
            $creator->delete();
        }
    }

    #[Test]
    public function updateCreatorProfile_givenALinkFlaggedAsUnsafe_failsValidationAndStoresNothing(): void
    {
        // Arrange
        $creator = $this->createCreator();
        Feature::for($creator)->activate(CreatorProfiles::class);
        config(['services.url_threat_check.enabled' => true]);
        Http::fake([
            'security.cloudflare-dns.com/dns-query*' => Http::response(['Status' => 0, 'Answer' => [['name' => 'phishing.example.com', 'type' => 1, 'data' => '0.0.0.0']]]),
        ]);

        try {
            // Act
            $response = $this->actingAs($creator)->patch(route('profile.creator.update'), [
                'social_links' => [
                    UserSocialLinkPlatform::Website->value => 'https://phishing.example.com/login',
                ],
            ]);

            // Assert
            $response->assertSessionHasErrors(['social_links.website' => __('validation.custom.social_links.unsafe')]);
            $this->assertSame(0, UserSocialLink::where('user_id', $creator->id)->count());
        } finally {
            Feature::for($creator)->forget(CreatorProfiles::class);
            UserSocialLink::where('user_id', $creator->id)->delete();
            $creator->delete();
        }
    }

    #[Test]
    public function updateCreatorProfile_givenAnUnchangedLinkAndADiscordUsername_looksNeitherUp(): void
    {
        // Arrange
        $creator = $this->createCreator();
        Feature::for($creator)->activate(CreatorProfiles::class);
        config(['services.url_threat_check.enabled' => true]);
        Http::fake([
            'security.cloudflare-dns.com/dns-query*' => Http::response(['Status' => 0, 'Answer' => [['name' => 'example.com', 'type' => 1, 'data' => '0.0.0.0']]]),
        ]);

        UserSocialLink::create([
            'user_id'  => $creator->id,
            'platform' => UserSocialLinkPlatform::Website->value,
            'url'      => 'https://example.com/me',
        ]);

        try {
            // Act
            $response = $this->actingAs($creator)->patch(route('profile.creator.update'), [
                'social_links' => [
                    UserSocialLinkPlatform::Website->value => 'https://example.com/me',
                    UserSocialLinkPlatform::Discord->value => 'someone',
                ],
            ]);

            // Assert
            $response->assertSessionHasNoErrors();
            Http::assertNothingSent();
            $this->assertSame(2, UserSocialLink::where('user_id', $creator->id)->count());
        } finally {
            Feature::for($creator)->forget(CreatorProfiles::class);
            UserSocialLink::where('user_id', $creator->id)->delete();
            $creator->delete();
        }
    }

    #[Test]
    public function updateCreatorProfile_givenAnInvalidSocialUrl_failsValidation(): void
    {
        // Arrange
        $creator = $this->createCreator();
        Feature::for($creator)->activate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($creator)->patch(route('profile.creator.update'), [
                'social_links' => [
                    UserSocialLinkPlatform::Twitch->value => 'https://evil.example.com/someone',
                ],
            ]);

            // Assert
            $response->assertSessionHasErrors('social_links.twitch');
            $this->assertSame(0, UserSocialLink::where('user_id', $creator->id)->count());
        } finally {
            Feature::for($creator)->forget(CreatorProfiles::class);
            UserSocialLink::where('user_id', $creator->id)->delete();
            $creator->delete();
        }
    }

    #[Test]
    #[DataProvider('updateCreatorProfile_givenASocialLinkWhoseFullLinkIsTooLong_failsValidation_dataProvider')]
    public function updateCreatorProfile_givenASocialLinkWhoseFullLinkIsTooLong_failsValidation(UserSocialLinkPlatform $platform, string $value): void
    {
        // Arrange
        $creator = $this->createCreator();
        Feature::for($creator)->activate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($creator)->patch(route('profile.creator.update'), [
                'social_links' => [
                    $platform->value => $value,
                ],
            ]);

            // Assert
            $response->assertSessionHasErrors([
                sprintf('social_links.%s', $platform->value) => __('validation.custom.social_links.too_long', ['max' => 255]),
            ]);
            $this->assertSame(0, UserSocialLink::where('user_id', $creator->id)->count());
        } finally {
            Feature::for($creator)->forget(CreatorProfiles::class);
            UserSocialLink::where('user_id', $creator->id)->delete();
            $creator->delete();
        }
    }

    /**
     * Each value fits the 255-character input limit on its own, but not once the scheme or profile prefix is added.
     *
     * @return array<string, array{UserSocialLinkPlatform, string}>
     */
    public static function updateCreatorProfile_givenASocialLinkWhoseFullLinkIsTooLong_failsValidation_dataProvider(): array
    {
        return [
            'website without a scheme' => [UserSocialLinkPlatform::Website, sprintf('example.com/%s', str_repeat('a', 243))],
            'bluesky domain handle'    => [UserSocialLinkPlatform::Bluesky, sprintf('%s.com', str_repeat('a', 240))],
        ];
    }

    #[Test]
    public function updateCreatorProfile_givenAWebsiteThatFillsTheColumnOnceCompleted_storesIt(): void
    {
        // Arrange
        $creator = $this->createCreator();
        Feature::for($creator)->activate(CreatorProfiles::class);
        $website = sprintf('example.com/%s', str_repeat('a', 235));

        try {
            // Act
            $response = $this->actingAs($creator)->patch(route('profile.creator.update'), [
                'social_links' => [
                    UserSocialLinkPlatform::Website->value => $website,
                ],
            ]);

            // Assert
            $response->assertSessionHasNoErrors();
            $this->assertSame(
                sprintf('https://%s', $website),
                UserSocialLink::where('user_id', $creator->id)->value('url'),
            );
        } finally {
            Feature::for($creator)->forget(CreatorProfiles::class);
            UserSocialLink::where('user_id', $creator->id)->delete();
            $creator->delete();
        }
    }

    #[Test]
    public function updateCreatorProfile_givenMoreThanTheMaximumPins_failsValidation(): void
    {
        // Arrange
        $creator = $this->createCreator();
        $routes  = collect();

        for ($i = 0; $i <= UserPinnedDungeonRoute::MAX_PINNED_ROUTES; $i++) {
            $routes->push(DungeonRoute::factory()->create([
                'author_id'  => $creator->id,
                'expires_at' => null,
            ]));
        }

        Feature::for($creator)->activate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($creator)->patch(route('profile.creator.update'), [
                'pinned_dungeon_routes' => $routes->pluck('id')->all(),
            ]);

            // Assert
            $response->assertSessionHasErrors('pinned_dungeon_routes');
            $this->assertSame(0, UserPinnedDungeonRoute::where('user_id', $creator->id)->count());
        } finally {
            Feature::for($creator)->forget(CreatorProfiles::class);
            UserPinnedDungeonRoute::where('user_id', $creator->id)->delete();
            foreach ($routes as $route) {
                $route->delete();
            }
            $creator->delete();
        }
    }

    /**
     * The whole point of the podium is a page a streamer links from their Twitch bio, so the
     * overwhelming majority of viewers arrive logged out. profile.view carries no auth middleware,
     * but nothing else pinned that down - and a guest means Auth::user() is null inside the
     * mayUserView() filter.
     */
    #[Test]
    public function view_givenAGuestAndFeatureActiveForEveryone_rendersThePodium(): void
    {
        // Arrange
        $creator = User::factory()->create(['bio' => 'Routes by a streamer you follow']);

        $publishedRoute = DungeonRoute::factory()->create([
            'author_id'          => $creator->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
        ]);
        $unpublishedRoute = DungeonRoute::factory()->create([
            'author_id'          => $creator->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
            'title'              => 'Guest must not see this draft',
        ]);

        $pins = collect();
        foreach ([$publishedRoute, $unpublishedRoute] as $order => $dungeonRoute) {
            $pin                   = new UserPinnedDungeonRoute();
            $pin->user_id          = $creator->id;
            $pin->dungeon_route_id = $dungeonRoute->id;
            $pin->order            = $order;
            $pin->save();
            $pins->push($pin);
        }

        // The guest scope is Pennant's null scope; activateForEveryone() does not create that row
        Feature::for(null)->activate(CreatorProfiles::class);

        try {
            // Act - explicitly NOT actingAs(), so this is an anonymous visitor
            $response = $this->get(route('profile.view', ['user' => $creator]));

            // Assert
            $response->assertOk();
            $response->assertViewHas('creatorProfileActive', true);
            $response->assertSee('Routes by a streamer you follow');

            // Only the published pin survives the guest's visibility filter
            $response->assertViewHas('pinnedDungeonRoutes', static fn($routes): bool => $routes->count() === 1);
            $response->assertDontSee('Guest must not see this draft');
        } finally {
            Feature::for(null)->forget(CreatorProfiles::class);
            foreach ($pins as $pin) {
                $pin->delete();
            }
            $unpublishedRoute->delete();
            $publishedRoute->delete();
            $creator->delete();
        }
    }

    /**
     * user_pinned_dungeon_routes is unique on (user_id, dungeon_route_id), so a duplicate must be
     * rejected by validation rather than blowing up on the constraint mid-transaction.
     */
    #[Test]
    public function updateCreatorProfile_givenTheSameRoutePinnedTwice_failsValidation(): void
    {
        // Arrange
        $creator = $this->createCreator();
        $route   = DungeonRoute::factory()->create([
            'author_id'  => $creator->id,
            'expires_at' => null,
        ]);

        Feature::for($creator)->activate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($creator)->patch(route('profile.creator.update'), [
                'pinned_dungeon_routes' => [$route->id, $route->id],
            ]);

            // Assert
            $response->assertSessionHasErrors('pinned_dungeon_routes.0');
            $this->assertSame(0, UserPinnedDungeonRoute::where('user_id', $creator->id)->count());
        } finally {
            Feature::for($creator)->forget(CreatorProfiles::class);
            UserPinnedDungeonRoute::where('user_id', $creator->id)->delete();
            $route->delete();
            $creator->delete();
        }
    }

    #[Test]
    public function changepassword_givenFeatureActiveAndIncorrectCurrentPassword_rendersPodiumViewDataWithoutError(): void
    {
        // Arrange
        $creator = $this->createCreator();
        Feature::for($creator)->activate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($creator)->followingRedirects()->patch(route('profile.changepassword'), [
                'current_password'     => 'wrong-password',
                'new_password'         => 'new-password',
                'new_password-confirm' => 'new-password',
            ]);

            // Assert
            $response->assertOk();
            $response->assertViewHas('creatorProfileActive', true);
            $response->assertViewHas('ownDungeonRoutes');
            $response->assertViewHas('pinnedDungeonRouteIds');
            $response->assertViewHas('errors', static fn($errors): bool => $errors->has('current_password'));
        } finally {
            Feature::for($creator)->forget(CreatorProfiles::class);
            $creator->delete();
        }
    }

    #[Test]
    public function updateCreatorProfile_givenFeatureInactive_returnsNotFound(): void
    {
        // Arrange
        $creator = $this->createCreator();
        Feature::for($creator)->deactivate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($creator)->patch(route('profile.creator.update'), [
                'bio' => 'Should not be saved',
            ]);

            // Assert
            $response->assertNotFound();
            $creator->refresh();
            $this->assertNull($creator->bio);
        } finally {
            Feature::for($creator)->forget(CreatorProfiles::class);
            $creator->delete();
        }
    }

    /**
     * The profile routes sit behind the role:user|admin middleware, and a factory user carries no
     * roles at all - without this it is a 403 rather than the behaviour under test.
     */
    #[Test]
    public function view_givenFeatureActive_rendersTheCreatorsNameAsTheOnlyH1(): void
    {
        // Arrange
        $creator = User::factory()->create(['name' => 'ZzTestHeadingCreator']);
        Feature::for($creator)->activate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($creator)->get(route('profile.view', ['user' => $creator]));

            // Assert
            $response->assertOk();
            $content = (string)$response->getContent();
            $this->assertSame(1, substr_count($content, '<h1'));
            $this->assertMatchesRegularExpression('/<h1 class="creator_hero_name h3">\s*ZzTestHeadingCreator\s*<\/h1>/', $content);
        } finally {
            Feature::for($creator)->forget(CreatorProfiles::class);
            $creator->delete();
        }
    }

    #[Test]
    public function view_givenFeatureInactive_rendersThePageTitleAsTheH1(): void
    {
        // Arrange
        $creator = User::factory()->create();
        Feature::for($creator)->deactivate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($creator)->get(route('profile.view', ['user' => $creator]));

            // Assert
            $response->assertOk();
            $this->assertMatchesRegularExpression(
                sprintf('/<h1 class="[^"]*">\\s*%s\\s*<\\/h1>/', preg_quote(e(sprintf(__('view_profile.view.header'), $creator->name)), '/')),
                (string)$response->getContent(),
            );
        } finally {
            Feature::for($creator)->forget(CreatorProfiles::class);
            $creator->delete();
        }
    }

    #[Test]
    public function updateCreatorProfile_givenAnInvalidSocialUrl_returnsToTheCreatorTabWithTheErrorDescribingTheInput(): void
    {
        // Arrange
        $creator = $this->createCreator();
        Feature::for($creator)->activate(CreatorProfiles::class);

        try {
            // Act
            $response = $this->actingAs($creator)
                ->from(route('profile.edit'))
                ->patch(route('profile.creator.update'), [
                    'social_links' => [
                        UserSocialLinkPlatform::Twitch->value => 'https://evil.example.com/someone',
                    ],
                ]);
            $editResponse = $this->actingAs($creator)->get(route('profile.edit'));

            // Assert
            $response->assertRedirect(sprintf('%s#creator', route('profile.edit')));
            $content = (string)$editResponse->getContent();
            $this->assertMatchesRegularExpression(
                '/<input[^>]*id="social_links_twitch"[^>]*aria-describedby="social_links_help social_links_twitch_error"/',
                $content,
            );
            $this->assertStringContainsString('id="social_links_twitch_error"', $content);
        } finally {
            Feature::for($creator)->forget(CreatorProfiles::class);
            UserSocialLink::where('user_id', $creator->id)->delete();
            $creator->delete();
        }
    }

    /**
     * Rows written before expires_at became nullable still hold the zero date. The strict sql_mode
     * (NO_ZERO_DATE) refuses to write it, so the session mode is relaxed for this one statement only.
     */
    private function createLegacyZeroExpiryRoute(User $creator): DungeonRoute
    {
        $legacyRoute = DungeonRoute::factory()->create(['author_id' => $creator->id, 'expires_at' => null]);

        $connection = $legacyRoute->getConnection();
        $sqlMode    = $connection->selectOne('SELECT @@SESSION.sql_mode AS sql_mode')->sql_mode;
        $connection->statement("SET SESSION sql_mode = ''");

        try {
            DungeonRoute::query()->whereKey($legacyRoute->id)->update(['expires_at' => '0000-00-00 00:00:00']);
        } finally {
            $connection->statement('SET SESSION sql_mode = ?', [$sqlMode]);
        }

        return $legacyRoute;
    }

    private function createCreator(): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::ROLE_USER);

        return $user;
    }

    /**
     * The ids the ordered pick list renders for a field, in list order. Its row template carries id 0.
     *
     * @return array<int, int>
     */
    private function listedIds(string $content, string $name): array
    {
        preg_match_all(
            sprintf('/<input type="hidden" name="%s\[\]" value="(\d+)">/', preg_quote($name, '/')),
            $content,
            $matches,
        );

        return array_values(array_filter(array_map(intval(...), $matches[1])));
    }
}
