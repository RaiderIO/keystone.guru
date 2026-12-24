<?php

namespace Tests\Feature\App\Service\DungeonRoute;

use App\Models\CharacterClassSpecialization;
use App\Models\CharacterRace;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAiProvider;
use App\Models\DungeonRoute\DungeonRoutePlayerClass;
use App\Models\DungeonRoute\DungeonRoutePlayerRace;
use App\Models\DungeonRoute\DungeonRoutePlayerSpecialization;
use App\Models\KillZone\KillZone;
use App\Models\MapIcon;
use App\Models\MapIconType;
use App\Models\MapText;
use App\Models\Polygon;
use App\Models\PublishedState;
use App\Models\Team;
use App\Models\User;
use App\Service\DungeonRoute\ThumbnailServiceInterface;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[Group('DungeonRouteSaveService')]
final class DungeonRouteSaveServiceCloneTest extends DungeonRouteSaveServiceTestCase
{
    #[Test]
    public function cloneRoute_givenSourceRoute_createsRouteWithCloneOfAndNullTeamId(): void
    {
        // Arrange — a team route of another author, cloned by a user who is neither
        $author = User::factory()->create();
        $cloner = User::factory()->create();
        $team   = Team::create([
            'public_key'  => Team::generateRandomPublicKey(),
            'name'        => 'Clone route test team',
            'description' => 'Clone route test team',
            'invite_code' => Team::generateRandomPublicKey(12, 'invite_code'),
        ]);
        $source = DungeonRoute::factory()->create(['author_id' => $author->id, 'team_id' => $team->id]);

        $thumbnailService = $this->createStubPublic(ThumbnailServiceInterface::class);
        $thumbnailService->method('copyThumbnails')->willReturn(null);

        $service = $this->buildService(thumbnailService: $thumbnailService);
        $clone   = null;

        try {
            // Act
            $clone = $service->cloneRoute($source, $cloner);

            // Assert
            $this->assertTrue($clone->exists);
            $this->assertEquals($source->public_key, $clone->clone_of);
            $this->assertNull($clone->team_id);
            $this->assertSame($cloner->id, $clone->author_id);
            $this->assertNotEquals($source->public_key, $clone->public_key);
            $this->assertEquals($source->dungeon_id, $clone->dungeon_id);
        } finally {
            if ($clone?->id !== null) {
                $this->cleanupRoute($clone);
            }
            $this->cleanupRoute($source);
            $team->delete();
            $cloner->delete();
            $author->delete();
        }
    }

    #[Test]
    #[DataProvider('publishedStateProvider')]
    public function cloneRoute_givenNoUnpublishedArgument_returnsUnpublishedClone(string $sourcePublishedState): void
    {
        // Arrange
        $source = DungeonRoute::factory()->create([
            'published_state_id' => PublishedState::ALL[$sourcePublishedState],
        ]);

        $thumbnailService = $this->createStubPublic(ThumbnailServiceInterface::class);
        $thumbnailService->method('copyThumbnails')->willReturn(null);

        $service = $this->buildService(thumbnailService: $thumbnailService);
        $clone   = null;

        try {
            // Act
            $clone = $service->cloneRoute($source, User::findOrFail(1));

            // Assert
            $this->assertEquals(
                PublishedState::ALL[PublishedState::UNPUBLISHED],
                $clone->published_state_id,
                'An ordinary clone must be unpublished whatever the state of its source',
            );
        } finally {
            if ($clone?->id !== null) {
                $this->cleanupRoute($clone);
            }
            $this->cleanupRoute($source);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function publishedStateProvider(): array
    {
        return array_map(static fn(string $publishedState): array => [$publishedState], array_combine(
            PublishedState::VISIBILITY_ORDER,
            PublishedState::VISIBILITY_ORDER,
        ));
    }

    #[Test]
    public function cloneRoute_givenAiCreatedSource_keepsTheAiProvider(): void
    {
        // Arrange
        $source = DungeonRoute::factory()->create([
            'ai_client_name' => 'Codex',
            'ai_provider'    => DungeonRouteAiProvider::OpenAi,
            'ai_model'       => 'gpt-5',
        ]);

        $thumbnailService = $this->createStubPublic(ThumbnailServiceInterface::class);
        $thumbnailService->method('copyThumbnails')->willReturn(null);

        $service = $this->buildService(thumbnailService: $thumbnailService);
        $clone   = null;

        try {
            // Act
            $clone = $service->cloneRoute($source, User::findOrFail(1));

            // Assert
            $this->assertSame('Codex', self::freshModel($clone)->ai_client_name);
            $this->assertSame(DungeonRouteAiProvider::OpenAi, self::freshModel($clone)->ai_provider);
            $this->assertSame('gpt-5', self::freshModel($clone)->ai_model);
        } finally {
            if ($clone?->id !== null) {
                $this->cleanupRoute($clone);
            }
            $this->cleanupRoute($source);
        }
    }

    #[Test]
    public function cloneRoute_givenAiManagedSource_returnsCloneNotManagedByAi(): void
    {
        // Arrange
        $source = DungeonRoute::factory()->create([
            'ai_provider' => DungeonRouteAiProvider::Anthropic,
            'ai_managed'  => true,
        ]);

        $thumbnailService = $this->createStubPublic(ThumbnailServiceInterface::class);
        $thumbnailService->method('copyThumbnails')->willReturn(null);

        $service = $this->buildService(thumbnailService: $thumbnailService);
        $clone   = null;

        try {
            // Act
            $clone = $service->cloneRoute($source, User::findOrFail(1));

            // Assert
            $this->assertTrue(self::freshModel($source)->isManagedByAi());
            $this->assertSame(DungeonRouteAiProvider::Anthropic, self::freshModel($clone)->ai_provider);
            $this->assertFalse(self::freshModel($clone)->isManagedByAi());
        } finally {
            if ($clone?->id !== null) {
                $this->cleanupRoute($clone);
            }
            $this->cleanupRoute($source);
        }
    }

    #[Test]
    public function cloneRoute_givenUnpublishedFalseAndTeamSource_copiesSourcePublishedState(): void
    {
        // Arrange
        $source = DungeonRoute::factory()->create([
            'published_state_id' => PublishedState::ALL[PublishedState::TEAM],
        ]);

        $thumbnailService = $this->createStubPublic(ThumbnailServiceInterface::class);
        $thumbnailService->method('copyThumbnails')->willReturn(null);

        $service = $this->buildService(thumbnailService: $thumbnailService);
        $clone   = null;

        try {
            // Act
            $clone = $service->cloneRoute($source, User::findOrFail(1), false);

            // Assert
            $this->assertEquals(
                PublishedState::ALL[PublishedState::TEAM],
                $clone->published_state_id,
                sprintf(
                    'Cloning with unpublished=false must copy published_state_id from source (%d)',
                    PublishedState::ALL[PublishedState::TEAM],
                ),
            );
        } finally {
            if ($clone?->id !== null) {
                $this->cleanupRoute($clone);
            }
            $this->cleanupRoute($source);
        }
    }

    #[Test]
    public function cloneRoute_givenTeamRouteWithTeamWideMapIcon_cloneGetsOnlyTheRoutesOwnIcons(): void
    {
        // Arrange
        $team        = null;
        $source      = null;
        $clone       = null;
        $teamMapIcon = null;

        try {
            $dungeon = $this->getDungeonWithNonFacadeFloor();
            $floor   = $dungeon->floors()->where('facade', 0)->firstOrFail();

            $team = Team::create([
                'public_key'  => Team::generateRandomPublicKey(),
                'name'        => 'Clone route test team',
                'description' => 'Clone route test team',
                'invite_code' => Team::generateRandomPublicKey(12, 'invite_code'),
            ]);

            $source = DungeonRoute::factory()->create([
                'dungeon_id' => $dungeon->id,
                'team_id'    => $team->id,
            ]);

            // An icon the route owns, and an icon that belongs to the team but not to this route
            $routeMapIcon = MapIcon::factory()->create([
                'dungeon_route_id'   => $source->id,
                'mapping_version_id' => null,
                'floor_id'           => $floor->id,
                'team_id'            => null,
                'map_icon_type_id'   => MapIconType::ALL[MapIconType::MAP_ICON_TYPE_COMMENT],
            ]);
            $teamMapIcon = MapIcon::factory()->create([
                'dungeon_route_id'   => null,
                'mapping_version_id' => null,
                'floor_id'           => $floor->id,
                'team_id'            => $team->id,
                'map_icon_type_id'   => MapIconType::ALL[MapIconType::MAP_ICON_TYPE_COMMENT],
            ]);

            $thumbnailService = $this->createStubPublic(ThumbnailServiceInterface::class);
            $thumbnailService->method('copyThumbnails')->willReturn(null);

            $service = $this->buildService(thumbnailService: $thumbnailService);

            // Act
            $clone = $service->cloneRoute($source, User::findOrFail(1));

            // Assert
            $cloneMapIcons = MapIcon::query()->where('dungeon_route_id', $clone->id)->get();
            $this->assertCount(1, $cloneMapIcons, 'The clone must only get the route\'s own map icon, not the team-wide one');
            $this->assertEquals($routeMapIcon->comment, $cloneMapIcons->firstOrFail()->comment);
        } finally {
            if ($clone?->id !== null) {
                $this->cleanupRoute($clone);
            }
            if ($source !== null) {
                $this->cleanupRoute($source);
            }
            $teamMapIcon?->delete();
            $team?->delete();
        }
    }

    #[Test]
    public function cloneRoute_givenSourceWithPlayerSpecializations_copiesSpecializationsToClone(): void
    {
        // Arrange
        $source = DungeonRoute::factory()->create(['team_id' => null]);
        $clone  = null;

        $specialization = CharacterClassSpecialization::query()->firstOrFail();
        DungeonRoutePlayerSpecialization::create([
            'dungeon_route_id'                  => $source->id,
            'character_class_specialization_id' => $specialization->id,
        ]);

        try {
            $thumbnailService = $this->createStubPublic(ThumbnailServiceInterface::class);
            $thumbnailService->method('copyThumbnails')->willReturn(null);

            $service = $this->buildService(thumbnailService: $thumbnailService);

            // Act
            $clone = $service->cloneRoute($source, User::findOrFail(1));

            // Assert - re-query, cloneRelationsInto() mutates the source's loaded instances in place
            $cloneSpecializations = DungeonRoutePlayerSpecialization::query()->where('dungeon_route_id', $clone->id)->get();
            $this->assertCount(1, $cloneSpecializations, 'The clone must keep the source\'s player specializations');
            $this->assertEquals($specialization->id, $cloneSpecializations->firstOrFail()->character_class_specialization_id);
        } finally {
            if ($clone?->id !== null) {
                $this->cleanupRoute($clone);
            }
            $this->cleanupRoute($source);
        }
    }

    #[Test]
    public function cloneRoute_givenAPartyWithGaps_keepsEveryValueInItsSlot(): void
    {
        // Arrange
        $source         = DungeonRoute::factory()->create(['team_id' => null]);
        $clone          = null;
        $specialization = CharacterClassSpecialization::query()->firstOrFail();
        $raceId         = (int)CharacterRace::query()->orderBy('id')->value('id');

        try {
            DungeonRoutePlayerClass::create(['dungeon_route_id' => $source->id, 'character_class_id' => $specialization->character_class_id, 'slot' => 3]);
            DungeonRoutePlayerSpecialization::create(['dungeon_route_id' => $source->id, 'character_class_specialization_id' => $specialization->id, 'slot' => 3]);
            DungeonRoutePlayerRace::create(['dungeon_route_id' => $source->id, 'character_race_id' => $raceId, 'slot' => 1]);
            $thumbnailService = $this->createStubPublic(ThumbnailServiceInterface::class);
            $thumbnailService->method('copyThumbnails')->willReturn(null);

            // Act
            $clone = $this->buildService(thumbnailService: $thumbnailService)->cloneRoute($source, User::findOrFail(1));

            // Assert
            $this->assertSame([3], $clone->playerClasses()->pluck('slot')->all());
            $this->assertSame([3], $clone->playerSpecializations()->pluck('slot')->all());
            $this->assertSame([1], $clone->playerRaces()->pluck('slot')->all());
        } finally {
            if ($clone?->id !== null) {
                $this->cleanupRoute($clone);
            }
            $this->cleanupRoute($source);
        }
    }

    #[Test]
    public function cloneRoute_givenSourceWithMapText_copiesTheText(): void
    {
        // Arrange
        $source  = DungeonRoute::factory()->create();
        $mapText = MapText::factory()->create(['dungeon_route_id' => $source->id, 'text' => 'Wait here', 'rotation' => 45]);

        $thumbnailService = $this->createStubPublic(ThumbnailServiceInterface::class);
        $thumbnailService->method('copyThumbnails')->willReturn(null);

        $service = $this->buildService(thumbnailService: $thumbnailService);
        $clone   = null;

        try {
            // Act
            $clone = $service->cloneRoute($source, User::findOrFail(1));

            // Assert
            $this->assertSame(1, $clone->mapTexts()->count());
            $clonedMapText = $clone->mapTexts()->sole();
            $this->assertSame(['Wait here', 45, $mapText->lat], [$clonedMapText->text, $clonedMapText->rotation, $clonedMapText->lat]);
            $this->assertSame($mapText->id, $source->mapTexts()->sole()->id);
        } finally {
            if ($clone?->id !== null) {
                $this->cleanupRoute($clone);
            }
            $this->cleanupRoute($source);
        }
    }

    #[Test]
    public function cloneRoute_givenSourceWithPolygon_copiesThePolygonWithItsOwnPolyline(): void
    {
        // Arrange
        $source  = DungeonRoute::factory()->create();
        $polygon = Polygon::factory()->withPolyline()->create(['dungeon_route_id' => $source->id, 'fill_opacity' => 70]);

        $thumbnailService = $this->createStubPublic(ThumbnailServiceInterface::class);
        $thumbnailService->method('copyThumbnails')->willReturn(null);

        $service = $this->buildService(thumbnailService: $thumbnailService);
        $clone   = null;

        try {
            // Act
            $clone = $service->cloneRoute($source, User::findOrFail(1));

            // Assert
            $this->assertSame(1, $clone->polygons()->count());
            $clonedPolygon = $clone->polygons()->sole();
            $this->assertSame(70, $clonedPolygon->fill_opacity);
            $this->assertNotSame($polygon->polyline_id, $clonedPolygon->polyline_id);
            $this->assertSame($polygon->polyline?->vertices_json, $clonedPolygon->polyline?->vertices_json);
            $this->assertSame($polygon->id, $source->polygons()->sole()->id);
        } finally {
            if ($clone?->id !== null) {
                $this->cleanupRoute($clone);
            }
            $this->cleanupRoute($source);
        }
    }

    #[Test]
    public function cloneRoute_givenAnAuthorWhileAnotherUserIsAuthenticated_attributesTheCopyToThePassedAuthor(): void
    {
        // Arrange
        $authenticated = User::factory()->create();
        $author        = User::factory()->create();
        $source        = DungeonRoute::factory()->create(['author_id' => 1]);
        Auth::login($authenticated);

        $thumbnailService = $this->createStubPublic(ThumbnailServiceInterface::class);
        $thumbnailService->method('copyThumbnails')->willReturn(null);

        $service = $this->buildService(thumbnailService: $thumbnailService);
        $clone   = null;

        try {
            // Act
            $clone = $service->cloneRoute($source, $author);

            // Assert
            $this->assertSame($author->id, self::freshModel($clone)->author_id);
        } finally {
            // Logging out after the delete would save the user's remember token, inserting the row again
            Auth::logout();
            if ($clone?->id !== null) {
                $this->cleanupRoute($clone);
            }
            $this->cleanupRoute($source);
            $author->delete();
            $authenticated->delete();
        }
    }

    #[Test]
    public function cloneRoute_givenChainedPull_copiesTheFlagToTheClone(): void
    {
        // Arrange
        $author = User::factory()->create();
        $source = DungeonRoute::factory()->create(['author_id' => $author->id]);
        foreach ([1 => false, 2 => true] as $index => $chained) {
            KillZone::factory()->create(['dungeon_route_id' => $source->id, 'floor_id' => null, 'lat' => null, 'lng' => null, 'index' => $index, 'chained' => $chained]);
        }

        $thumbnailService = $this->createStubPublic(ThumbnailServiceInterface::class);
        $thumbnailService->method('copyThumbnails')->willReturn(null);

        $clone = null;

        try {
            // Act
            $clone = $this->buildService(thumbnailService: $thumbnailService)->cloneRoute($source, $author);

            // Assert
            $this->assertSame([1 => false, 2 => true], $clone->killZones()->get()->pluck('chained', 'index')->all());
        } finally {
            if ($clone?->id !== null) {
                $this->cleanupRoute($clone);
            }
            $this->cleanupRoute($source);
            $author->delete();
        }
    }
}
