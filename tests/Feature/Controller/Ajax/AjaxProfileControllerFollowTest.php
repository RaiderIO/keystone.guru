<?php

namespace Tests\Feature\Controller\Ajax;

use App\Features\CreatorProfiles;
use App\Models\Creator\CreatorFollow;
use App\Models\Laratrust\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Teapot\StatusCode;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('Profile')]
#[Group(Tier::FULL)]
final class AjaxProfileControllerFollowTest extends PublicTestCase
{
    private const array AJAX_HEADERS = [
        'X-Requested-With' => 'XMLHttpRequest',
    ];

    /** @var array<int, User> */
    private array $users = [];

    #[Test]
    public function follow_givenGuest_returnsUnauthorized(): void
    {
        try {
            // Arrange
            $creator = $this->createUser();

            // Act
            $response = $this->post($this->getFollowUrl($creator), [], self::AJAX_HEADERS);

            // Assert
            $response->assertStatus(StatusCode::UNAUTHORIZED);
            self::assertSame(0, CreatorFollow::query()->where('creator_user_id', $creator->id)->count());
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function follow_givenProfileUserCanView_createsTheFollow(): void
    {
        try {
            // Arrange
            $follower = $this->createUser(true);
            $creator  = $this->createUser();

            // Act
            $response = $this->actingAs($follower)->post($this->getFollowUrl($creator), [], self::AJAX_HEADERS);

            // Assert
            $response->assertNoContent();
            self::assertTrue($this->isFollowing($follower, $creator));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function follow_givenAlreadyFollowing_keepsOneFollow(): void
    {
        try {
            // Arrange
            $follower = $this->createUser(true);
            $creator  = $this->createUser();
            CreatorFollow::factory()->forFollower($follower)->forCreator($creator)->create();

            // Act
            $response = $this->actingAs($follower)->post($this->getFollowUrl($creator), [], self::AJAX_HEADERS);

            // Assert
            $response->assertNoContent();
            self::assertSame(1, $this->getFollowQuery($follower, $creator)->count());
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function follow_givenProfileUserCannotView_returnsForbidden(): void
    {
        try {
            // Arrange
            $follower = $this->createUser(false);
            $creator  = $this->createUser();

            // Act
            $response = $this->actingAs($follower)->post($this->getFollowUrl($creator), [], self::AJAX_HEADERS);

            // Assert
            $response->assertForbidden();
            self::assertFalse($this->isFollowing($follower, $creator));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function follow_givenOwnProfile_returnsForbidden(): void
    {
        try {
            // Arrange
            $creator = $this->createUser(true);

            // Act
            $response = $this->actingAs($creator)->post($this->getFollowUrl($creator), [], self::AJAX_HEADERS);

            // Assert
            $response->assertForbidden();
            self::assertFalse($this->isFollowing($creator, $creator));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function followDelete_givenFollowing_deletesTheFollow(): void
    {
        try {
            // Arrange
            $follower = $this->createUser(true);
            $creator  = $this->createUser();
            CreatorFollow::factory()->forFollower($follower)->forCreator($creator)->create();

            // Act
            $response = $this->actingAs($follower)->delete($this->getFollowUrl($creator), [], self::AJAX_HEADERS);

            // Assert
            $response->assertNoContent();
            self::assertFalse($this->isFollowing($follower, $creator));
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * Unfollowing never asks whether the viewer may see the creator profile.
     */
    #[Test]
    public function followDelete_givenProfileUserCannotView_stillDeletesTheFollow(): void
    {
        try {
            // Arrange
            $follower = $this->createUser(false);
            $creator  = $this->createUser();
            CreatorFollow::factory()->forFollower($follower)->forCreator($creator)->create();

            // Act
            $response = $this->actingAs($follower)->delete($this->getFollowUrl($creator), [], self::AJAX_HEADERS);

            // Assert
            $response->assertNoContent();
            self::assertFalse($this->isFollowing($follower, $creator));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function followDelete_givenNotFollowing_returnsNoContent(): void
    {
        try {
            // Arrange
            $follower = $this->createUser(true);
            $creator  = $this->createUser();

            // Act
            $response = $this->actingAs($follower)->delete($this->getFollowUrl($creator), [], self::AJAX_HEADERS);

            // Assert
            $response->assertNoContent();
            self::assertFalse($this->isFollowing($follower, $creator));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function followDelete_givenFollowingSeveralCreators_deletesOnlyThatFollow(): void
    {
        try {
            // Arrange
            $follower     = $this->createUser(true);
            $creator      = $this->createUser();
            $otherCreator = $this->createUser();
            CreatorFollow::factory()->forFollower($follower)->forCreator($creator)->create();
            CreatorFollow::factory()->forFollower($follower)->forCreator($otherCreator)->create();

            // Act
            $this->actingAs($follower)->delete($this->getFollowUrl($creator), [], self::AJAX_HEADERS);

            // Assert
            self::assertFalse($this->isFollowing($follower, $creator));
            self::assertTrue($this->isFollowing($follower, $otherCreator));
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * A non-admin with the user role, so no admin bypass is in play; $creatorProfilesActive pins the
     * CreatorProfiles feature for them, null leaves it untouched.
     */
    private function createUser(?bool $creatorProfilesActive = null): User
    {
        $user = User::factory()->create([
            'public_key' => User::generateRandomPublicKey(),
        ]);
        $user->addRole(Role::ROLE_USER);

        if ($creatorProfilesActive === true) {
            Feature::for($user)->activate(CreatorProfiles::class);
        } elseif ($creatorProfilesActive === false) {
            Feature::for($user)->deactivate(CreatorProfiles::class);
        }

        $this->users[] = $user;

        return $user;
    }

    private function getFollowUrl(User $creator): string
    {
        return route('ajax.profile.follow', ['user' => $creator]);
    }

    private function isFollowing(User $follower, User $creator): bool
    {
        return $this->getFollowQuery($follower, $creator)->exists();
    }

    /**
     * @return Builder<CreatorFollow>
     */
    private function getFollowQuery(User $follower, User $creator): Builder
    {
        return CreatorFollow::query()
            ->where('user_id', $follower->id)
            ->where('creator_user_id', $creator->id);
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
