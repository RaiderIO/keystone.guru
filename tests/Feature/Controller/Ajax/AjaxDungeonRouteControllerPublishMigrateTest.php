<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\AffixGroup\AffixGroup;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAffixGroup;
use App\Models\DungeonRoute\DungeonRouteChange;
use App\Models\Enemies\EnemySeasonalType;
use App\Models\Laratrust\Role;
use App\Models\PublishedState;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Fixtures\Traits\RendersCachedRouteCards;
use Tests\TestCases\AjaxPublicTestCase;
use Tests\Tier\Tier;

/**
 * publishedState()'s unavailable-state refusal and migrateToSeasonalType(), for a non-admin owner.
 */
#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group(Tier::FULL)]
final class AjaxDungeonRouteControllerPublishMigrateTest extends AjaxPublicTestCase
{
    use CreatesDungeon;
    use RendersCachedRouteCards;

    private User $owner;

    private DungeonRoute $dungeonRoute;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->owner->addRole(Role::ROLE_USER);

        // An own active dungeon with an empty mapping version: no required enemies, so the publish policy lets every
        // state through to the controller's own check
        $dungeon        = $this->createDungeon(['active' => true]);
        $mappingVersion = $dungeon->mappingVersions()->firstOrFail();

        $this->dungeonRoute = DungeonRoute::factory()->create([
            'author_id'          => $this->owner->id,
            'dungeon_id'         => $mappingVersion->dungeon_id,
            'mapping_version_id' => $mappingVersion->id,
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
            'expires_at'         => null,
        ]);

        $this->actingAs($this->owner);
    }

    #[\Override]
    protected function tearDown(): void
    {
        DungeonRouteAffixGroup::query()->where('dungeon_route_id', $this->dungeonRoute->id)->delete();
        DungeonRouteChange::query()->where('dungeon_route_id', $this->dungeonRoute->id)->delete();
        $this->dungeonRoute->delete();
        $this->owner->delete();
        $this->deleteCreatedDungeons();

        parent::tearDown();
    }

    #[Test]
    public function publishedState_givenWorldWithLinkWithoutThePatreonBenefit_returnsUnprocessableAndKeepsTheState(): void
    {
        // Act
        $response = $this->postJson(route('api.dungeonroute.publishedstate', ['dungeonRoute' => $this->dungeonRoute]), [
            'published_state' => PublishedState::WORLD_WITH_LINK,
        ]);

        // Assert
        $response->assertUnprocessable();
        $this->assertSame('This sharing state is not available for this route', $response->json('message'));
        $this->assertSame(PublishedState::ALL[PublishedState::UNPUBLISHED], $this->dungeonRoute->fresh()?->published_state_id);
    }

    #[Test]
    public function publishedState_givenTeam_savesIt(): void
    {
        // Act
        $response = $this->postJson(route('api.dungeonroute.publishedstate', ['dungeonRoute' => $this->dungeonRoute]), [
            'published_state' => PublishedState::TEAM,
        ]);

        // Assert
        $response->assertNoContent();
        $this->assertSame(PublishedState::ALL[PublishedState::TEAM], $this->dungeonRoute->fresh()?->published_state_id);
    }

    #[Test]
    public function publishedState_givenWorldAndACachedCard_marksTheCardAsNew(): void
    {
        // Arrange
        $this->enableCardCache();
        DungeonRoute::query()->whereKey($this->dungeonRoute->id)->update(['published_at' => now()->subYear()]);

        try {
            $before = $this->renderCachedCard($this->dungeonRoute);

            // Act
            $response = $this->postJson(route('api.dungeonroute.publishedstate', ['dungeonRoute' => $this->dungeonRoute]), [
                'published_state' => PublishedState::WORLD,
            ]);

            // Assert
            $response->assertNoContent();
            $this->assertStringNotContainsString('leaderboard_new', $before);
            $this->assertStringContainsString('leaderboard_new', $this->renderCachedCard($this->dungeonRoute));
        } finally {
            DungeonRoute::dropCaches($this->dungeonRoute->id);
        }
    }

    #[Test]
    public function migrateToSeasonalType_givenOwnRoute_returnsNoContentAndReplacesTheAffixGroups(): void
    {
        // Arrange
        /** @var AffixGroup $affixGroup */
        $affixGroup         = AffixGroup::query()->orderBy('id')->firstOrFail();
        $existingAffixGroup = DungeonRouteAffixGroup::create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'affix_group_id'   => $affixGroup->id,
        ]);

        // Act
        $response = $this->postJson(sprintf(
            '/ajax/%s/migrate/%s',
            $this->dungeonRoute->public_key,
            EnemySeasonalType::Tormented->value,
        ));

        // Assert
        $response->assertNoContent();
        $this->assertDatabaseMissing('dungeon_route_affix_groups', ['id' => $existingAffixGroup->id]);
        $this->assertSame(1, DungeonRouteAffixGroup::query()->where('dungeon_route_id', $this->dungeonRoute->id)->count());
    }
}
