<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteChange;
use App\Models\Floor\Floor;
use App\Models\MapIcon;
use App\Models\MapIconType;
use App\Models\Mapping\MappingChangeLog;
use App\Models\Mapping\MappingVersion;
use App\Models\PublishedState;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Controller\DungeonRouteTestBase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('MapIcon')]
#[Group(Tier::FULL)]
final class AjaxMapIconControllerTest extends DungeonRouteTestBase
{
    #[Test]
    public function delete_givenAnExistingMapIcon_deletesIt(): void
    {
        // Arrange
        $mapIcon = $this->createMapIcon();

        // Act
        $response = $this->delete($this->mapIconUrl($this->dungeonRoute, $mapIcon));

        // Assert
        $response->assertNoContent();
        $this->assertEquals(0, $this->dungeonRoute->mapIcons()->count());
    }

    /**
     * Guards #4264: delete() cascaded the icon's awakened obelisk links away (MapIcon::deleting) and
     * only then wrote the change log row and touched the route, with no transaction around any of
     * it. A failure at the change log left the icon permanently gone while the route's change log -
     * the team's audit trail - had no record that it ever happened.
     */
    #[Test]
    public function delete_givenTheChangeLogWriteFails_rollsBackTheMapIconDelete(): void
    {
        // Arrange
        $mapIcon = $this->createMapIcon();

        // Fail the change log write, which is the write that follows the cascading delete
        DungeonRouteChange::creating(static function (): never {
            throw new Exception('Simulated failure writing the change log');
        });

        try {
            // Act
            $response = $this->delete($this->mapIconUrl($this->dungeonRoute, $mapIcon));

            // Assert - the client is told it failed, and the icon is still there to delete again
            $response->assertInternalServerError();
            $this->assertEquals(1, $this->dungeonRoute->mapIcons()->count());
        } finally {
            // Remove only the listener registered above - DungeonRouteChange::flushEventListeners()
            // would also wipe its own boot() listeners for the rest of the PHPUnit process
            Event::forget('eloquent.creating: ' . DungeonRouteChange::class);

            $mapIcon->delete();
        }
    }

    #[Test]
    public function dungeonRouteStore_givenAMapIconOfTheDungeonRouteInTheUrl_updatesIt(): void
    {
        // Arrange
        $mapIcon = $this->createMapIcon();

        try {
            // Act
            $response = $this->put(
                $this->mapIconUrl($this->dungeonRoute, $mapIcon),
                $this->storePayload($mapIcon, 'Updated by its own dungeon route'),
            );

            // Assert
            $response->assertOk();
            $mapIcon->refresh();
            $this->assertEquals('Updated by its own dungeon route', $mapIcon->comment);
            $this->assertEquals($this->dungeonRoute->id, $mapIcon->dungeon_route_id);
        } finally {
            $mapIcon->delete();
        }
    }

    #[Test]
    #[DataProvider('dungeonRouteStore_comment_dataProvider')]
    public function dungeonRouteStore_givenACommentWithHtml_storesItWithoutTags(string $comment, string $expectedComment): void
    {
        // Arrange
        $mapIcon = $this->createMapIcon();

        try {
            // Act
            $response = $this->put(
                $this->mapIconUrl($this->dungeonRoute, $mapIcon),
                $this->storePayload($mapIcon, $comment),
            );

            // Assert
            $response->assertOk();
            $response->assertJsonPath('comment', $expectedComment);
            $mapIcon->refresh();
            $this->assertSame($expectedComment, $mapIcon->comment);
        } finally {
            $mapIcon->delete();
        }
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function dungeonRouteStore_comment_dataProvider(): array
    {
        return [
            'plain text'                  => ["Use the door\nthen stack", "Use the door\nthen stack"],
            'bold'                        => ['<b>x</b>', 'x'],
            'image with an event handler' => ['Look<img src=x onerror=alert(1)>', 'Look'],
            'script'                      => ['<script>alert(1)</script>', 'alert(1)'],
            'allowed link'                => ['<a href="https://raider.io">Raider.IO</a>', 'Raider.IO'],
            'less than that is no tag'    => ['a < b', 'a < b'],
        ];
    }

    #[Test]
    public function store_givenANewMapIconWithAHtmlComment_createsItWithoutTags(): void
    {
        // Arrange
        $floor = $this->randomNonFacadeFloor($this->dungeonRoute);

        try {
            // Act
            $response = $this->post(sprintf('/ajax/%s/mapicon', $this->dungeonRoute->getRouteKey()), [
                'mapping_version_id'         => null,
                'floor_id'                   => $floor->id,
                'team_id'                    => null,
                'map_icon_type_id'           => $this->nonAdminMapIconType()->id,
                'linked_awakened_obelisk_id' => null,
                'lat'                        => -100,
                'lng'                        => 100,
                'comment'                    => '<b>Stack</b> here<script>alert(1)</script>',
                'permanent_tooltip'          => 0,
                'seasonal_index'             => null,
            ]);

            // Assert
            $response->assertCreated();
            /** @var MapIcon $mapIcon */
            $mapIcon = $this->dungeonRoute->mapIcons()->firstOrFail();
            $this->assertSame('Stack herealert(1)', $mapIcon->comment);
        } finally {
            $this->dungeonRoute->mapIcons()->get()->each(static fn(MapIcon $mapIcon) => $mapIcon->delete());
        }
    }

    /**
     * The form request declares team_id and linked_awakened_obelisk_id nullable, so a payload that leaves them out
     * has neither key in validated() - the controller must treat an absent key the same as an explicit null.
     */
    #[Test]
    public function store_givenAPayloadWithoutTeamIdAndLinkedObeliskId_createsIt(): void
    {
        // Arrange
        $payload = $this->newMapIconPayload('No optional keys');
        unset($payload['team_id'], $payload['linked_awakened_obelisk_id']);

        try {
            // Act
            $response = $this->post(sprintf('/ajax/%s/mapicon', $this->dungeonRoute->getRouteKey()), $payload);

            // Assert
            $response->assertCreated();
            /** @var MapIcon $mapIcon */
            $mapIcon = $this->dungeonRoute->mapIcons()->firstOrFail();
            $this->assertNull($mapIcon->team_id);
            $this->assertNull($mapIcon->linked_awakened_obelisk_id);
        } finally {
            $this->dungeonRoute->mapIcons()->get()->each(static fn(MapIcon $mapIcon) => $mapIcon->delete());
        }
    }

    #[Test]
    public function dungeonRouteStore_givenAdminOnlyMapIconTypeAsAdmin_updatesIt(): void
    {
        // Arrange
        $mapIcon     = $this->createMapIcon();
        $mapIconType = MapIconType::query()->where('admin_only', true)->firstOrFail();
        $payload     = [...$this->storePayload($mapIcon, 'Admin only'), 'map_icon_type_id' => $mapIconType->id];
        $this->actingAs(User::findOrFail(1));

        try {
            // Act
            $response = $this->put($this->mapIconUrl($this->dungeonRoute, $mapIcon), $payload);

            // Assert
            $response->assertOk();
            $this->assertSame($mapIconType->id, $mapIcon->refresh()->map_icon_type_id);
        } finally {
            $mapIcon->delete();
        }
    }

    #[Test]
    public function dungeonRouteStore_givenAPayloadWithoutTeamIdAndLinkedObeliskId_updatesIt(): void
    {
        // Arrange
        $mapIcon = $this->createMapIcon();
        $payload = $this->storePayload($mapIcon, 'Updated without optional keys');
        unset($payload['team_id'], $payload['linked_awakened_obelisk_id']);

        try {
            // Act
            $response = $this->put($this->mapIconUrl($this->dungeonRoute, $mapIcon), $payload);

            // Assert
            $response->assertOk();
            $mapIcon->refresh();
            $this->assertEquals('Updated without optional keys', $mapIcon->comment);
            $this->assertNull($mapIcon->team_id);
        } finally {
            $mapIcon->delete();
        }
    }

    /**
     * The front-end replaces the gateway of an obelisk by comparing this id to the obelisk on the map.
     */
    #[Test]
    public function dungeonRouteStore_givenAGatewayThatGetsLinkedToAnObelisk_returnsTheObeliskOfTheRoutesMappingVersion(): void
    {
        // Arrange
        $gateway             = $this->createMapIcon();
        $otherMappingVersion = MappingVersion::query()->whereKeyNot($this->dungeonRoute->mapping_version_id)->firstOrFail();
        $otherObelisk        = $this->createObelisk($otherMappingVersion->id, $gateway->floor_id);
        $obelisk             = $this->createObelisk($this->dungeonRoute->mapping_version_id, $gateway->floor_id);

        try {
            // Act
            $response = $this->put($this->mapIconUrl($this->dungeonRoute, $gateway), [
                ...$this->storePayload($gateway, 'Gateway'),
                'linked_awakened_obelisk_id' => $obelisk->id,
            ]);

            // Assert
            $response->assertOk();
            $response->assertJsonPath('linked_awakened_obelisk_id', $obelisk->id);
            $this->assertSame($obelisk->id, MapIcon::query()->findOrFail($gateway->id)->linked_awakened_obelisk_id);
        } finally {
            $gateway->delete();
            $obelisk->delete();
            $otherObelisk->delete();
        }
    }

    #[Test]
    public function store_givenTheLongestCommentOfFourByteCharacters_storesItWhole(): void
    {
        // Arrange
        $comment = str_repeat('😀', MapIcon::COMMENT_MAX_LENGTH);

        try {
            // Act
            $response = $this->post(sprintf('/ajax/%s/mapicon', $this->dungeonRoute->getRouteKey()), $this->newMapIconPayload($comment));

            // Assert
            $response->assertCreated();
            $this->assertSame($comment, $this->dungeonRoute->mapIcons()->firstOrFail()->comment);
        } finally {
            $this->dungeonRoute->mapIcons()->get()->each(static fn(MapIcon $mapIcon) => $mapIcon->delete());
        }
    }

    #[Test]
    public function store_givenACommentLongerThanItsColumnHolds_returnsValidationErrorAndCreatesNothing(): void
    {
        // Arrange
        $comment = str_repeat('😀', MapIcon::COMMENT_MAX_LENGTH + 1);

        try {
            // Act
            $response = $this->postJson(sprintf('/ajax/%s/mapicon', $this->dungeonRoute->getRouteKey()), $this->newMapIconPayload($comment));

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['comment']);
            $this->assertSame(0, $this->dungeonRoute->mapIcons()->count());
        } finally {
            $this->dungeonRoute->mapIcons()->get()->each(static fn(MapIcon $mapIcon) => $mapIcon->delete());
        }
    }

    #[Test]
    public function dungeonRouteStore_givenAMapIconFromAnotherDungeonRoute_returnsNotFoundAndKeepsIt(): void
    {
        // Arrange
        $otherDungeonRoute = $this->createNonFacadeDungeonRouteWithEnemies();
        $otherDungeonRoute->save();

        $mapIcon = $this->createMapIcon($otherDungeonRoute);

        try {
            // Act
            $response = $this->put(
                $this->mapIconUrl($this->dungeonRoute, $mapIcon),
                $this->storePayload($mapIcon, 'Updated through another dungeon route'),
            );

            // Assert - the icon is untouched, it does not belong to the route in the URL
            $response->assertNotFound();
            $mapIcon->refresh();
            $this->assertEquals($otherDungeonRoute->id, $mapIcon->dungeon_route_id);
            $this->assertNotEquals('Updated through another dungeon route', $mapIcon->comment);
        } finally {
            $mapIcon->delete();
            $otherDungeonRoute->delete();
        }
    }

    #[Test]
    public function dungeonRouteStore_givenAGuestAndAMapIconOfAnotherSandboxDungeonRoute_returnsNotFoundAndKeepsIt(): void
    {
        // Arrange
        $otherDungeonRoute = $this->createNonFacadeDungeonRouteWithEnemies();
        $otherDungeonRoute->save();
        $this->assertTrue($otherDungeonRoute->isSandbox());

        $mapIcon = $this->createMapIcon($otherDungeonRoute);
        Auth::logout();

        try {
            // Act
            $response = $this->put(
                $this->mapIconUrl($this->dungeonRoute, $mapIcon),
                $this->storePayload($mapIcon, 'Updated by a guest through another dungeon route'),
            );

            // Assert
            $response->assertNotFound();
            $this->assertDatabaseHas('map_icons', ['id' => $mapIcon->id, 'dungeon_route_id' => $otherDungeonRoute->id]);
            $this->assertNotEquals('Updated by a guest through another dungeon route', self::freshModel($mapIcon)->comment);
        } finally {
            $mapIcon->delete();
            DungeonRouteChange::query()->where('dungeon_route_id', $otherDungeonRoute->id)->delete();
            $otherDungeonRoute->delete();
        }
    }

    #[Test]
    public function dungeonRouteStore_givenATeamMapIconThroughADungeonRouteAsTeamCollaborator_updatesIt(): void
    {
        // Arrange - a team icon carries no dungeon route, so there is no route to match against
        $team = Team::create([
            'name'         => sprintf('Ajax map icon test %s', uniqid()),
            'public_key'   => Team::generateRandomPublicKey(),
            'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
            'description'  => 'Created by AjaxMapIconControllerTest',
            'icon_file_id' => -1,
        ]);
        $mapIcon = MapIcon::factory()->create([
            'dungeon_route_id'   => null,
            'team_id'            => $team->id,
            'mapping_version_id' => null,
            'floor_id'           => $this->randomNonFacadeFloor($this->dungeonRoute)->id,
            'map_icon_type_id'   => $this->nonAdminMapIconType()->id,
        ]);
        $collaborator = User::factory()->create();
        TeamUser::create([
            'team_id' => $team->id,
            'user_id' => $collaborator->id,
            'role'    => TeamUserRole::Collaborator,
        ]);

        $payload            = $this->storePayload($mapIcon, 'Team icon updated through a dungeon route');
        $payload['team_id'] = $team->id;

        try {
            $this->actingAs($collaborator);

            // Act
            $response = $this->put($this->mapIconUrl($this->dungeonRoute, $mapIcon), $payload);

            // Assert
            $response->assertOk();
            $mapIcon->refresh();
            $this->assertEquals('Team icon updated through a dungeon route', $mapIcon->comment);
            $this->assertEquals($team->id, $mapIcon->team_id);
            $this->assertNull($mapIcon->dungeon_route_id);
        } finally {
            MapIcon::query()->whereKey($mapIcon->id)->delete();
            $this->deleteMappingChangeLogs($mapIcon);
            DungeonRouteChange::query()->where('dungeon_route_id', $this->dungeonRoute->id)->delete();
            TeamUser::query()->where('team_id', $team->id)->delete();
            $team->delete();
            $collaborator->delete();
        }
    }

    #[Test]
    public function dungeonRouteStore_givenAMappingMapIcon_returns403(): void
    {
        // Arrange - an icon that is part of the mapping itself, so it belongs to no dungeon route
        /** @var MappingVersion $mappingVersion */
        $mappingVersion = $this->dungeonRoute->mappingVersion;

        $mapIcon = MapIcon::factory()->create([
            'dungeon_route_id'   => null,
            'team_id'            => null,
            'mapping_version_id' => $mappingVersion->id,
            'floor_id'           => $this->randomNonFacadeFloor($this->dungeonRoute)->id,
            'map_icon_type_id'   => $this->nonAdminMapIconType()->id,
        ]);

        try {
            // Act
            $response = $this->put(
                $this->mapIconUrl($this->dungeonRoute, $mapIcon),
                $this->storePayload($mapIcon, 'Updated through a dungeon route'),
            );

            // Assert - the icon stays part of the mapping instead of being attached to the route
            $response->assertForbidden();
            $mapIcon->refresh();
            $this->assertNull($mapIcon->dungeon_route_id);
            $this->assertEquals($mappingVersion->id, $mapIcon->mapping_version_id);
        } finally {
            $mapIcon->delete();
        }
    }

    #[Test]
    public function dungeonRouteStore_givenAGuestOnASandboxDungeonRoute_updatesIt(): void
    {
        // Arrange - a sandbox route may be edited without being logged in
        $this->assertTrue($this->dungeonRoute->isSandbox());
        Auth::logout();

        $mapIcon = $this->createMapIcon();

        try {
            // Act
            $response = $this->put(
                $this->mapIconUrl($this->dungeonRoute, $mapIcon),
                $this->storePayload($mapIcon, 'Updated by a guest'),
            );

            // Assert
            $response->assertOk();
            $mapIcon->refresh();
            $this->assertEquals('Updated by a guest', $mapIcon->comment);
            $this->assertEquals($this->dungeonRoute->id, $mapIcon->dungeon_route_id);
        } finally {
            $mapIcon->delete();
        }
    }

    #[Test]
    public function dungeonRouteStore_givenATeamTheUserIsNoCollaboratorOf_leavesTheTeamUnset(): void
    {
        // Arrange
        $outsider = User::factory()->create();
        $team     = Team::create([
            'name'         => sprintf('Ajax map icon test %s', uniqid()),
            'public_key'   => Team::generateRandomPublicKey(),
            'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
            'description'  => 'Created by AjaxMapIconControllerTest',
            'icon_file_id' => -1,
        ]);
        TeamUser::create([
            'team_id' => $team->id,
            'user_id' => $outsider->id,
            'role'    => TeamUserRole::Admin,
        ]);

        $mapIcon = $this->createMapIcon();

        $payload            = $this->storePayload($mapIcon, 'Updated with a team of someone else');
        $payload['team_id'] = $team->id;

        try {
            // Act
            $response = $this->put($this->mapIconUrl($this->dungeonRoute, $mapIcon), $payload);

            // Assert - the team is only applied once the assignToTeam gate passes
            $response->assertOk();
            $mapIcon->refresh();
            $this->assertNull($mapIcon->team_id);
            $this->assertEquals($this->dungeonRoute->id, $mapIcon->dungeon_route_id);
        } finally {
            $mapIcon->delete();
            TeamUser::query()->where('team_id', $team->id)->delete();
            $team->delete();
            $outsider->delete();
        }
    }

    #[Test]
    public function dungeonRouteStore_givenAUserWhoCannotEditTheDungeonRoute_returnsForbidden(): void
    {
        // Arrange
        $this->makeDungeonRouteNonSandbox();
        $outsider = User::factory()->create();
        $floor    = $this->randomNonFacadeFloor($this->dungeonRoute);

        try {
            $this->actingAs($outsider);

            // Act
            $response = $this->post(sprintf('/ajax/%s/mapicon', $this->dungeonRoute->getRouteKey()), [
                'mapping_version_id'         => null,
                'floor_id'                   => $floor->id,
                'team_id'                    => null,
                'map_icon_type_id'           => $this->nonAdminMapIconType()->id,
                'linked_awakened_obelisk_id' => null,
                'lat'                        => -100,
                'lng'                        => 100,
                'comment'                    => 'Placed by an outsider',
                'permanent_tooltip'          => 0,
                'seasonal_index'             => null,
            ]);

            // Assert
            $response->assertForbidden();
            $this->assertEquals(0, $this->dungeonRoute->mapIcons()->count());
        } finally {
            $outsider->delete();
        }
    }

    #[Test]
    public function delete_givenAUserWhoCannotEditTheDungeonRoute_returnsForbidden(): void
    {
        // Arrange
        $mapIcon = $this->createMapIcon();
        $this->makeDungeonRouteNonSandbox();
        $outsider = User::factory()->create();

        try {
            $this->actingAs($outsider);

            // Act
            $response = $this->delete($this->mapIconUrl($this->dungeonRoute, $mapIcon));

            // Assert
            $response->assertForbidden();
            $this->assertNotNull(MapIcon::find($mapIcon->id));
        } finally {
            $mapIcon->delete();
            $outsider->delete();
        }
    }

    #[Test]
    public function delete_givenAMapIconOfAnotherSandboxDungeonRoute_returnsNotFoundAndKeepsIt(): void
    {
        // Arrange
        $otherDungeonRoute = $this->createNonFacadeDungeonRouteWithEnemies();
        $otherDungeonRoute->save();
        $this->assertTrue($otherDungeonRoute->isSandbox());

        $mapIcon = $this->createMapIcon($otherDungeonRoute);
        Auth::logout();

        try {
            // Act
            $response = $this->delete($this->mapIconUrl($this->dungeonRoute, $mapIcon));

            // Assert
            $response->assertNotFound();
            $this->assertDatabaseHas('map_icons', ['id' => $mapIcon->id, 'dungeon_route_id' => $otherDungeonRoute->id]);
        } finally {
            $mapIcon->delete();
            DungeonRouteChange::query()->where('dungeon_route_id', $otherDungeonRoute->id)->delete();
            $otherDungeonRoute->delete();
        }
    }

    #[Test]
    public function delete_givenAGuestOnTheSandboxDungeonRouteOfTheMapIcon_deletesIt(): void
    {
        // Arrange
        $this->assertTrue($this->dungeonRoute->isSandbox());
        $mapIcon = $this->createMapIcon();
        Auth::logout();

        try {
            // Act
            $response = $this->delete($this->mapIconUrl($this->dungeonRoute, $mapIcon));

            // Assert
            $response->assertNoContent();
            $this->assertDatabaseMissing('map_icons', ['id' => $mapIcon->id]);
        } finally {
            MapIcon::query()->whereKey($mapIcon->id)->delete();
        }
    }

    #[Test]
    public function delete_givenATeamMapIconThroughADungeonRouteAsAdmin_deletesIt(): void
    {
        // Arrange
        $team = Team::create([
            'name'         => sprintf('Ajax map icon test %s', uniqid()),
            'public_key'   => Team::generateRandomPublicKey(),
            'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
            'description'  => 'Created by AjaxMapIconControllerTest',
            'icon_file_id' => -1,
        ]);
        $mapIcon = MapIcon::factory()->create([
            'dungeon_route_id'   => null,
            'team_id'            => $team->id,
            'mapping_version_id' => null,
            'floor_id'           => $this->randomNonFacadeFloor($this->dungeonRoute)->id,
            'map_icon_type_id'   => $this->nonAdminMapIconType()->id,
        ]);

        try {
            // Act
            $response = $this->delete($this->mapIconUrl($this->dungeonRoute, $mapIcon));

            // Assert
            $response->assertNoContent();
            $this->assertDatabaseMissing('map_icons', ['id' => $mapIcon->id]);
        } finally {
            MapIcon::query()->whereKey($mapIcon->id)->delete();
            $this->deleteMappingChangeLogs($mapIcon);
            $team->delete();
        }
    }

    #[Test]
    public function delete_givenATeamMapIconThroughADungeonRouteAsTeamCollaborator_returnsForbiddenAndKeepsIt(): void
    {
        // Arrange - the route is a sandbox anyone may edit, so only the icon's own delete policy can refuse
        $team = Team::create([
            'name'         => sprintf('Ajax map icon test %s', uniqid()),
            'public_key'   => Team::generateRandomPublicKey(),
            'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
            'description'  => 'Created by AjaxMapIconControllerTest',
            'icon_file_id' => -1,
        ]);
        $mapIcon = MapIcon::factory()->create([
            'dungeon_route_id'   => null,
            'team_id'            => $team->id,
            'mapping_version_id' => null,
            'floor_id'           => $this->randomNonFacadeFloor($this->dungeonRoute)->id,
            'map_icon_type_id'   => $this->nonAdminMapIconType()->id,
        ]);
        $collaborator = User::factory()->create();
        TeamUser::create([
            'team_id' => $team->id,
            'user_id' => $collaborator->id,
            'role'    => TeamUserRole::Collaborator,
        ]);

        try {
            $this->actingAs($collaborator);

            // Act
            $response = $this->delete($this->mapIconUrl($this->dungeonRoute, $mapIcon));

            // Assert
            $response->assertForbidden();
            $this->assertDatabaseHas('map_icons', ['id' => $mapIcon->id]);
        } finally {
            MapIcon::query()->whereKey($mapIcon->id)->delete();
            TeamUser::query()->where('team_id', $team->id)->delete();
            $team->delete();
            $collaborator->delete();
        }
    }

    #[Test]
    public function adminDelete_givenAMappingMapIcon_deletesItAndLogsTheMappingChange(): void
    {
        // Arrange
        /** @var MappingVersion $mappingVersion */
        $mappingVersion = $this->dungeonRoute->mappingVersion;

        $mapIcon = MapIcon::factory()->create([
            'dungeon_route_id'   => null,
            'team_id'            => null,
            'mapping_version_id' => $mappingVersion->id,
            'floor_id'           => $this->randomNonFacadeFloor($this->dungeonRoute)->id,
            'map_icon_type_id'   => $this->nonAdminMapIconType()->id,
        ]);

        try {
            // Act
            $response = $this->delete(sprintf('/ajax/admin/mappingVersion/%d/mapicon/%d', $mappingVersion->id, $mapIcon->id));

            // Assert
            $response->assertNoContent();
            $this->assertDatabaseMissing('map_icons', ['id' => $mapIcon->id]);
            $this->assertSame(1, MappingChangeLog::query()
                ->where('model_class', MapIcon::class)
                ->where('model_id', $mapIcon->id)
                ->whereNull('after_model')
                ->count(), 'Deleting an icon of the mapping is a change of the mapping');
        } finally {
            MapIcon::query()->whereKey($mapIcon->id)->delete();
            $this->deleteMappingChangeLogs($mapIcon);
        }
    }

    #[Test]
    #[DataProvider('mapIconThatIsNoPartOfTheMapping_dataProvider')]
    public function dungeonRouteStore_givenAMapIconThatIsNoPartOfTheMapping_logsNoMappingChange(bool $sharedWithTeam): void
    {
        // Arrange - an admin that is a collaborator of the team may create, change and delete either kind of icon
        $team = $sharedWithTeam ? Team::create([
            'name'         => sprintf('Ajax map icon test %s', uniqid()),
            'public_key'   => Team::generateRandomPublicKey(),
            'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
            'description'  => 'Created by AjaxMapIconControllerTest',
            'icon_file_id' => -1,
        ]) : null;
        if ($team !== null) {
            TeamUser::create(['team_id' => $team->id, 'user_id' => 1, 'role' => TeamUserRole::Collaborator]);
        }
        $lastMappingChangeLogId = (int)MappingChangeLog::query()->max('id');
        $countMappingChangeLogs = static fn(): int => MappingChangeLog::query()->where('id', '>', $lastMappingChangeLogId)->count();
        $payload                = [...$this->newMapIconPayload('New'), 'team_id' => $team?->id];
        $mapIcon                = null;

        try {
            // Act
            $createResponse = $this->post(sprintf('/ajax/%s/mapicon', $this->dungeonRoute->getRouteKey()), $payload);
            $logsOfCreate   = $countMappingChangeLogs();
            $mapIcon        = MapIcon::query()->whereKey($createResponse->json('id'))->firstOrFail();

            $changeResponse = $this->put($this->mapIconUrl($this->dungeonRoute, $mapIcon), [...$payload, 'comment' => 'Changed']);
            $logsOfChange   = $countMappingChangeLogs() - $logsOfCreate;

            $deleteResponse = $this->delete($this->mapIconUrl($this->dungeonRoute, $mapIcon));
            $logsOfDelete   = $countMappingChangeLogs() - $logsOfCreate - $logsOfChange;

            // Assert
            $createResponse->assertCreated();
            $changeResponse->assertOk();
            $deleteResponse->assertNoContent();
            $this->assertSame($team?->id, $mapIcon->team_id);
            $this->assertSame($sharedWithTeam ? null : $this->dungeonRoute->id, $mapIcon->dungeon_route_id);
            $this->assertSame(
                ['create' => 0, 'change' => 0, 'delete' => 0],
                ['create' => $logsOfCreate, 'change' => $logsOfChange, 'delete' => $logsOfDelete],
            );
        } finally {
            MapIcon::query()->whereKey($mapIcon?->id)->delete();
            MappingChangeLog::query()->where('id', '>', $lastMappingChangeLogId)->delete();
            DungeonRouteChange::query()->where('dungeon_route_id', $this->dungeonRoute->id)->delete();
            TeamUser::query()->where('team_id', $team?->id)->delete();
            $team?->delete();
        }
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function mapIconThatIsNoPartOfTheMapping_dataProvider(): array
    {
        return [
            'icon on the route'       => [false],
            'icon shared with a team' => [true],
        ];
    }

    #[Test]
    public function dungeonRouteStore_givenTheRouteOwnerUpdatingAMapIcon_updatesIt(): void
    {
        // Arrange
        $mapIcon = $this->createMapIcon();
        $owner   = User::factory()->create();

        try {
            $this->makeDungeonRouteUnpublishedAndOwnedBy($owner);
            $this->actingAs($owner);

            // Act
            $response = $this->put($this->mapIconUrl($this->dungeonRoute, $mapIcon), $this->storePayload($mapIcon, 'Updated by the owner'));

            // Assert
            $response->assertOk();
            $this->assertSame('Updated by the owner', $mapIcon->refresh()->comment);
        } finally {
            $this->dungeonRoute->update(['author_id' => 1]);
            $mapIcon->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function dungeonRouteStore_givenAnotherUserUpdatingAMapIcon_returnsForbiddenAndKeepsIt(): void
    {
        // Arrange
        $mapIcon  = $this->createMapIcon();
        $comment  = $mapIcon->comment;
        $owner    = User::factory()->create();
        $stranger = User::factory()->create();

        try {
            $this->makeDungeonRouteUnpublishedAndOwnedBy($owner);
            $this->actingAs($stranger);

            // Act
            $response = $this->put($this->mapIconUrl($this->dungeonRoute, $mapIcon), $this->storePayload($mapIcon, 'Updated by a stranger'));

            // Assert
            $response->assertForbidden();
            $this->assertSame($comment, $mapIcon->refresh()->comment);
        } finally {
            $this->dungeonRoute->update(['author_id' => 1]);
            $mapIcon->delete();
            $stranger->delete();
            $owner->delete();
        }
    }

    private function deleteMappingChangeLogs(MapIcon $mapIcon): void
    {
        MappingChangeLog::query()
            ->where('model_class', MapIcon::class)
            ->where('model_id', $mapIcon->id)
            ->delete();
    }

    private function makeDungeonRouteNonSandbox(): void
    {
        $this->dungeonRoute->update([
            'author_id'          => 1,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
        ]);
    }

    /** @return array<string, mixed> */
    private function storePayload(MapIcon $mapIcon, string $comment): array
    {
        return [
            'mapping_version_id'         => null,
            'floor_id'                   => $mapIcon->floor_id,
            'team_id'                    => null,
            'map_icon_type_id'           => $this->nonAdminMapIconType()->id,
            'linked_awakened_obelisk_id' => null,
            'lat'                        => $mapIcon->lat,
            'lng'                        => $mapIcon->lng,
            'comment'                    => $comment,
            'permanent_tooltip'          => $mapIcon->permanent_tooltip,
            'seasonal_index'             => $mapIcon->seasonal_index,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function newMapIconPayload(string $comment): array
    {
        return [
            'mapping_version_id'         => null,
            'floor_id'                   => $this->randomNonFacadeFloor($this->dungeonRoute)->id,
            'team_id'                    => null,
            'map_icon_type_id'           => $this->nonAdminMapIconType()->id,
            'linked_awakened_obelisk_id' => null,
            'lat'                        => -100,
            'lng'                        => 100,
            'comment'                    => $comment,
            'permanent_tooltip'          => 0,
            'seasonal_index'             => null,
        ];
    }

    private function createMapIcon(?DungeonRoute $dungeonRoute = null): MapIcon
    {
        $dungeonRoute ??= $this->dungeonRoute;

        return MapIcon::factory()->create([
            'dungeon_route_id'   => $dungeonRoute->id,
            'mapping_version_id' => null,
            'floor_id'           => $this->randomNonFacadeFloor($dungeonRoute)->id,
            'map_icon_type_id'   => $this->nonAdminMapIconType()->id,
        ]);
    }

    private function createObelisk(?int $mappingVersionId, int $floorId): MapIcon
    {
        return MapIcon::factory()->create([
            'dungeon_route_id'   => null,
            'mapping_version_id' => $mappingVersionId,
            'floor_id'           => $floorId,
            'map_icon_type_id'   => MapIconType::ALL[MapIconType::MAP_ICON_TYPE_AWAKENED_OBELISK_BRUTAL],
            'seasonal_index'     => 9,
        ]);
    }

    private function nonAdminMapIconType(): MapIconType
    {
        /** @var MapIconType $mapIconType */
        $mapIconType = MapIconType::query()->where('admin_only', false)->firstOrFail();

        return $mapIconType;
    }

    private function randomNonFacadeFloor(DungeonRoute $dungeonRoute): Floor
    {
        /** @var Floor $randomFloor */
        $randomFloor = $dungeonRoute->dungeon->floors()
            ->where('facade', false)
            ->get()
            ->random();

        return $randomFloor;
    }

    private function mapIconUrl(DungeonRoute $dungeonRoute, MapIcon $mapIcon): string
    {
        return sprintf('/ajax/%s/mapicon/%s', $dungeonRoute->getRouteKey(), $mapIcon->getRouteKey());
    }

    private function makeDungeonRouteUnpublishedAndOwnedBy(User $owner): void
    {
        $this->dungeonRoute->update([
            'author_id'          => $owner->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
        ]);
    }
}
