<?php

namespace Tests\Feature\RateLimiting;

use App\Features\CreatorProfiles;
use App\Models\Creator\CreatorFollow;
use App\Models\Laratrust\Role;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('RateLimiting')]
#[Group('Profile')]
#[Group(Tier::FULL)]
final class CreatorFollowRateLimitTest extends PublicTestCase
{
    private const array AJAX_HEADERS = [
        'X-Requested-With' => 'XMLHttpRequest',
    ];

    #[Test]
    public function follow_givenTooManyFollowRequests_isRateLimited(): void
    {
        // Arrange - one request per hour is enough to prove the throttle is applied to both routes
        $follower = User::factory()->create(['public_key' => User::generateRandomPublicKey()]);
        $follower->addRole(Role::ROLE_USER);
        Feature::for($follower)->activate(CreatorProfiles::class);
        $creator = User::factory()->create(['public_key' => User::generateRandomPublicKey()]);
        $url     = route('ajax.profile.follow', ['user' => $creator]);
        $this->overrideHttpRateLimit(1);

        try {
            // Act
            $followResponse   = $this->actingAs($follower)->post($url, [], self::AJAX_HEADERS);
            $unfollowResponse = $this->actingAs($follower)->delete(route('ajax.profile.follow.delete', ['user' => $creator]), [], self::AJAX_HEADERS);

            // Assert
            $followResponse->assertNoContent();
            $unfollowResponse->assertStatus(429);
        } finally {
            $this->overrideHttpRateLimit(null);
            CreatorFollow::query()->where('user_id', $follower->id)->delete();
            Feature::for($follower)->forget(CreatorProfiles::class);
            $follower->delete();
            $creator->delete();
        }
    }

    private function overrideHttpRateLimit(?int $limit): void
    {
        new ReflectionProperty(AppServiceProvider::class, 'rateLimitOverrideHttp')->setValue(null, $limit);
    }
}
