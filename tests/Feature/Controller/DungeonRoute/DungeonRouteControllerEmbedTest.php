<?php

namespace Tests\Feature\Controller\DungeonRoute;

use App\Models\AffixGroup\AffixGroup;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Floor\Floor;
use App\Models\PublishedState;
use App\Models\User;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * embed() previously never declared a `Dungeon $dungeon` parameter even though `{dungeon}` is part
 * of its route (`/route/{dungeon}/{dungeonroute}/{title?}/embed/{floorIndex}`), so Laravel's
 * positional dependency resolution silently shifted the raw route values into the wrong untyped
 * parameters and {floorIndex} was always dropped in favour of floor 1 (#4266).
 */
#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group(Tier::FULL)]
final class DungeonRouteControllerEmbedTest extends PublicTestCase
{
    use ProvidesDungeon;

    #[Test]
    public function embed_givenNoFloorIndex_rendersDefaultFloor(): void
    {
        // Arrange
        $owner = User::factory()->create();
        $route = $this->createRoute($owner);
        /** @var Floor $floorOne */
        $floorOne = $route->dungeon->floors()->where('facade', 0)->where('index', 1)->firstOrFail();

        try {
            // Act
            $response = $this->get(route('dungeonroute.embed', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
            ]));

            // Assert
            $response->assertOk();
            $response->assertViewHas('floor', static fn(Floor $viewFloor) => $viewFloor->id === $floorOne->id);
            $response->assertViewHas('dungeonroute', static fn(DungeonRoute $viewRoute) => $viewRoute->id === $route->id);
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function embed_givenExistingNonDefaultFloorIndex_rendersRequestedFloor(): void
    {
        // Arrange
        $owner = User::factory()->create();
        $route = $this->createRoute($owner);
        /** @var Floor $otherFloor */
        $otherFloor = $route->dungeon->floors()->where('facade', 0)->where('index', '!=', 1)->firstOrFail();

        try {
            // Act - request an explicit, existing, non-1 floor index
            $response = $this->get(route('dungeonroute.embed.floor', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
                'floorIndex'   => $otherFloor->index,
            ]));

            // Assert - the requested floor is honored, not floor 1
            $response->assertOk();
            $response->assertViewHas('floor', static fn(Floor $viewFloor) => $viewFloor->id === $otherFloor->id);
            $response->assertViewHas('dungeonroute', static fn(DungeonRoute $viewRoute) => $viewRoute->id === $route->id);
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function embed_givenNonExistentDungeonroutePublicKey_returnsNotFound(): void
    {
        // Act
        $response = $this->get('/route/some-dungeon/does-not-exist-as-a-public-key/some-title/embed/1');

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function embed_givenUnpublishedRouteAndGuest_returnsForbidden(): void
    {
        // Arrange
        $owner = User::factory()->create();
        $route = $this->createRoute($owner);
        $route->update(['published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED]]);

        try {
            // Act
            $response = $this->get(route('dungeonroute.embed', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
            ]));

            // Assert
            $response->assertForbidden();
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function embed_givenSandboxRoute_returnsForbidden(): void
    {
        // Arrange
        $owner = User::factory()->create();
        $route = $this->createRoute($owner);
        $route->update(['expires_at' => now()->addHour()]);

        try {
            // Act
            $response = $this->get(route('dungeonroute.embed', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
            ]));

            // Assert
            $response->assertForbidden();
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    /**
     * A published, non-sandbox route owned by $owner. Sandbox routes (which the factory creates by
     * default) are editable by anyone, so expires_at must be null here.
     */
    #[Test]
    public function embed_givenFacadeNavigation_showsFloorSelection(): void
    {
        // Arrange - guests default to the facade map style
        $owner                      = User::factory()->create();
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true, facadeNavigation: false, requireDefaultFloor: true);
        $route                      = $this->createRouteOn($owner, $dungeon->id, $mappingVersion->id);
        /** @var Floor $facadeFloor */
        $facadeFloor = $dungeon->floors()->where('facade', 1)->firstOrFail();

        try {
            $facadeFloor->update(['facade_navigation' => 1]);

            // Act
            $response = $this->get(route('dungeonroute.embed', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
            ]));

            // Assert
            $response->assertOk();
            $response->assertSee('id="map_floor_selection_dropdown"', false);
        } finally {
            $facadeFloor->update(['facade_navigation' => 0]);
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function embed_givenFacadeWithoutFacadeNavigation_hidesFloorSelection(): void
    {
        // Arrange - guests default to the facade map style
        $owner                      = User::factory()->create();
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true, facadeNavigation: false, requireDefaultFloor: true);
        $route                      = $this->createRouteOn($owner, $dungeon->id, $mappingVersion->id);

        try {
            // Act
            $response = $this->get(route('dungeonroute.embed', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
            ]));

            // Assert
            $response->assertOk();
            $response->assertDontSee('id="map_floor_selection_dropdown"', false);
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    #[DataProvider('embed_givenWhatTheHeaderShows_passesTheAffixGroupOnlyWhenItIsShown_DataProvider')]
    public function embed_givenWhatTheHeaderShows_passesTheAffixGroupOnlyWhenItIsShown(string $style, string $query, bool $isShown): void
    {
        // Arrange
        $owner      = User::factory()->create();
        $route      = $this->createRoute($owner);
        $affixGroup = AffixGroup::query()->firstOrFail();

        $seasonAffixGroupService = $this->createStubPublic(SeasonAffixGroupServiceInterface::class);
        $seasonAffixGroupService->method('getMostRelevantAffixGroup')->willReturn($affixGroup);
        $this->app->instance(SeasonAffixGroupServiceInterface::class, $seasonAffixGroupService);

        try {
            // Act
            $response = $this->get(sprintf('%s?style=%s%s', route('dungeonroute.embed', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
            ]), $style, $query));

            // Assert
            $response->assertOk();
            $response->assertViewHas('mostRelevantAffixGroup', static fn(?AffixGroup $viewAffixGroup): bool => $viewAffixGroup?->id === ($isShown ? $affixGroup->id : null));
            $this->assertSame($isShown, str_contains((string)$response->getContent(), sprintf('m-auto affix_group_%d"', $affixGroup->id)));
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function embed_givenWhatTheHeaderShows_passesTheAffixGroupOnlyWhenItIsShown_DataProvider(): array
    {
        return [
            'regular'                 => ['regular', '', true],
            'compact'                 => ['compact', '', true],
            'regular without affixes' => ['regular', '&showAffixes=0', false],
            'compact without affixes' => ['compact', '&showAffixes=0', false],
            'without a header'        => ['regular', '&showHeader=0', false],
        ];
    }

    private function createRoute(User $owner): DungeonRoute
    {
        // facadeEnabled: false - guests default to the facade map style (User::DEFAULT_MAP_FACADE_STYLE),
        // which would otherwise collapse floor selection and make these tests non-deterministic
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: false, minActiveFloors: 2, requireDefaultFloor: true);

        return DungeonRoute::factory()->create([
            'dungeon_id' => $dungeon->id,
            // The factory's own definition() picks a random dungeon and derives mapping_version_id
            // from it - overriding dungeon_id alone leaves mapping_version_id pointing at that other
            // dungeon's mapping version, so it must be overridden here too.
            'mapping_version_id' => $mappingVersion->id,
            'author_id'          => $owner->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
        ]);
    }

    private function createRouteOn(User $owner, int $dungeonId, int $mappingVersionId): DungeonRoute
    {
        return DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeonId,
            'mapping_version_id' => $mappingVersionId,
            'author_id'          => $owner->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
        ]);
    }
}
