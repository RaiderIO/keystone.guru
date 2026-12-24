<?php

namespace Tests\Feature\Controller;

use App\Features\CreatorProfiles;
use App\Models\Creator\CreatorFollow;
use App\Models\Laratrust\Role;
use App\Models\User;
use Illuminate\Support\Carbon;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('Profile')]
#[Group(Tier::FULL)]
final class ProfileSubscriptionsTabTest extends PublicTestCase
{
    /** @var array<int, User> */
    private array $users = [];

    #[Test]
    public function edit_givenFollows_listsOnlyTheViewersFollowsNewestFirst(): void
    {
        try {
            // Arrange
            $viewer        = $this->createUser(true);
            $olderCreator  = $this->createUser();
            $newerCreator  = $this->createUser();
            $otherFollower = $this->createUser();
            $otherCreator  = $this->createUser();
            CreatorFollow::factory()->forFollower($viewer)->forCreator($olderCreator)->create(['created_at' => Carbon::now()->subDays(3)]);
            CreatorFollow::factory()->forFollower($viewer)->forCreator($newerCreator)->create(['created_at' => Carbon::now()->subDay()]);
            CreatorFollow::factory()->forFollower($otherFollower)->forCreator($otherCreator)->create();

            // Act
            $response = $this->actingAs($viewer)->get(route('profile.edit'));

            // Assert
            $response->assertOk();
            $response->assertSee('id="subscriptions"', false);
            $response->assertSeeInOrder([
                route('ajax.profile.follow.delete', ['user' => $newerCreator]),
                route('ajax.profile.follow.delete', ['user' => $olderCreator]),
            ], false);
            $response->assertDontSee(route('ajax.profile.follow.delete', ['user' => $otherCreator]), false);
            $response->assertSee('id="profile_subscriptions_empty" style="display: none;"', false);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function edit_givenNoFollows_showsTheEmptyState(): void
    {
        try {
            // Arrange
            $viewer = $this->createUser(true);

            // Act
            $response = $this->actingAs($viewer)->get(route('profile.edit'));

            // Assert
            $response->assertOk();
            $response->assertSee('id="subscriptions"', false);
            $response->assertSee('id="profile_subscriptions_empty" style=""', false);
            $response->assertDontSee('class="profile_subscription_row"', false);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function edit_givenADeletedCreator_skipsTheirFollow(): void
    {
        try {
            // Arrange
            $viewer         = $this->createUser(true);
            $liveCreator    = $this->createUser();
            $deletedCreator = $this->createUser();
            CreatorFollow::factory()->forFollower($viewer)->forCreator($liveCreator)->create();
            $deletedFollowId = CreatorFollow::factory()->forFollower($viewer)->forCreator($deletedCreator)->create()->id;
            // Without User::deleting, the way a row removed outside Eloquent leaves its follows behind
            User::query()->whereKey($deletedCreator->id)->toBase()->delete();

            // Act
            $response = $this->actingAs($viewer)->get(route('profile.edit'));

            // Assert
            $response->assertOk();
            self::assertSame(1, substr_count((string)$response->getContent(), 'class="profile_subscription_row"'));
            $response->assertSee(route('ajax.profile.follow.delete', ['user' => $liveCreator]), false);
            CreatorFollow::query()->whereKey($deletedFollowId)->delete();
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function edit_givenCreatorProfilesOff_rendersNoSubscriptionsTab(): void
    {
        try {
            // Arrange
            $viewer = $this->createUser(false);
            CreatorFollow::factory()->forFollower($viewer)->forCreator($this->createUser())->create();

            // Act
            $response = $this->actingAs($viewer)->get(route('profile.edit'));

            // Assert
            $response->assertOk();
            $response->assertSee('id="privacy"', false);
            $response->assertDontSee('id="subscriptions"', false);
        } finally {
            $this->cleanUp();
        }
    }

    private function createUser(?bool $creatorProfilesActive = null): User
    {
        $user = User::factory()->create([
            'public_key' => User::generateRandomPublicKey(),
        ]);
        $user->addRole(Role::ROLE_USER);

        if ($creatorProfilesActive !== null) {
            $creatorProfilesActive ?
                Feature::for($user)->activate(CreatorProfiles::class) :
                Feature::for($user)->deactivate(CreatorProfiles::class);
        }

        $this->users[] = $user;

        return $user;
    }

    private function cleanUp(): void
    {
        foreach ($this->users as $user) {
            CreatorFollow::query()->where('user_id', $user->id)->orWhere('creator_user_id', $user->id)->delete();
            Feature::for($user)->forget(CreatorProfiles::class);
            $user->delete();
        }
    }
}
