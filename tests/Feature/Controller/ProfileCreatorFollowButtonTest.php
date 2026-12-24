<?php

namespace Tests\Feature\Controller;

use App\Features\CreatorProfiles;
use App\Models\Creator\CreatorFollow;
use App\Models\Laratrust\Role;
use App\Models\User;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('Profile')]
#[Group(Tier::FULL)]
final class ProfileCreatorFollowButtonTest extends PublicTestCase
{
    /** @var array<int, User> */
    private array $users = [];

    #[Test]
    public function view_givenViewerMayFollow_rendersTheFollowButtonNotFollowing(): void
    {
        try {
            // Arrange
            $viewer  = $this->createUser(true);
            $creator = $this->createUser();

            // Act
            $response = $this->actingAs($viewer)->get(route('profile.view', ['user' => $creator]));

            // Assert
            $response->assertOk();
            $response->assertViewHas('canFollowCreator', true);
            $response->assertViewHas('isFollowingCreator', false);
            $response->assertSee('id="creator_follow"', false);
            $response->assertSee('data-following="0"', false);
            $response->assertSee(json_encode(route('ajax.profile.follow', ['user' => $creator]), JSON_THROW_ON_ERROR), false);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function view_givenViewerFollowsTheCreator_rendersTheButtonFollowing(): void
    {
        try {
            // Arrange
            $viewer  = $this->createUser(true);
            $creator = $this->createUser();
            CreatorFollow::factory()->forFollower($viewer)->forCreator($creator)->create();

            // Act
            $response = $this->actingAs($viewer)->get(route('profile.view', ['user' => $creator]));

            // Assert
            $response->assertOk();
            $response->assertViewHas('isFollowingCreator', true);
            $response->assertSee('data-following="1"', false);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function view_givenOwnProfile_rendersNoFollowButton(): void
    {
        try {
            // Arrange
            $creator = $this->createUser(true);

            // Act
            $response = $this->actingAs($creator)->get(route('profile.view', ['user' => $creator]));

            // Assert
            $response->assertOk();
            $response->assertViewHas('creatorProfileActive', true);
            $response->assertViewHas('canFollowCreator', false);
            $response->assertDontSee('id="creator_follow"', false);
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * With the creator profile shown to guests, so it is the button's own condition that hides it.
     */
    #[Test]
    public function view_givenGuest_rendersNoFollowButton(): void
    {
        try {
            // Arrange
            $creator = $this->createUser();
            Feature::for(null)->activate(CreatorProfiles::class);

            // Act
            $response = $this->get(route('profile.view', ['user' => $creator]));

            // Assert
            $response->assertOk();
            $response->assertViewHas('creatorProfileActive', true);
            $response->assertViewHas('canFollowCreator', false);
            $response->assertDontSee('id="creator_follow"', false);
        } finally {
            Feature::for(null)->forget(CreatorProfiles::class);
            $this->cleanUp();
        }
    }

    /**
     * A non-admin with the user role; $creatorProfilesActive pins the CreatorProfiles feature for
     * them, null leaves it untouched.
     */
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
