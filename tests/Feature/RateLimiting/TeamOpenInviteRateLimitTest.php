<?php

namespace Tests\Feature\RateLimiting;

use App\Providers\AppServiceProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Tests\Fixtures\Traits\CreatesTeam;
use Tests\TestCases\PublicTestCase;

/**
 * Opening a pasted invite link, bounded per user for whoever is not exempt.
 */
#[Group('RateLimiting')]
#[Group('Team')]
final class TeamOpenInviteRateLimitTest extends PublicTestCase
{
    use CreatesTeam;

    #[Test]
    public function openInvite_givenTooManyRequestsFromAUser_isRateLimited(): void
    {
        // Arrange - one request per hour is enough to prove the throttle is applied to the route
        $team = $this->createTeam();
        $this->actingAs($this->createTeamUser($team, null));
        $this->overrideHttpRateLimit(1);

        try {
            // Act
            $firstResponse  = $this->post(route('team.invite.open'), ['invite_link' => $team->invite_code]);
            $secondResponse = $this->post(route('team.invite.open'), ['invite_link' => $team->invite_code]);

            // Assert
            $firstResponse->assertRedirect(route('team.invite', ['invitecode' => $team->invite_code]));
            $secondResponse->assertStatus(429);
        } finally {
            $this->overrideHttpRateLimit(null);
        }
    }

    private function overrideHttpRateLimit(?int $limit): void
    {
        new ReflectionProperty(AppServiceProvider::class, 'rateLimitOverrideHttp')->setValue(null, $limit);
    }
}
