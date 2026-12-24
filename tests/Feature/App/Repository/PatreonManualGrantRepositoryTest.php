<?php

namespace Tests\Feature\App\Repository;

use App\Models\Patreon\PatreonManualGrant;
use App\Models\User;
use App\Repositories\Interfaces\Patreon\PatreonManualGrantRepositoryInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('PatreonManualGrantRepository')]
#[Group(Tier::FULL)]
final class PatreonManualGrantRepositoryTest extends PublicTestCase
{
    #[Test]
    public function getActiveGrantForUserId_givenUserWithRevokedAndActiveGrant_returnsActiveGrant(): void
    {
        // Arrange
        $user        = User::factory()->create();
        $otherUser   = User::factory()->create();
        $otherActive = PatreonManualGrant::factory()->create(['user_id' => $otherUser->id]);
        $revoked     = PatreonManualGrant::factory()->revoked()->create(['user_id' => $user->id]);
        $active      = PatreonManualGrant::factory()->create(['user_id' => $user->id]);

        try {
            // Act
            $result = app(PatreonManualGrantRepositoryInterface::class)->getActiveGrantForUserId($user->id);

            // Assert
            $this->assertNotNull($result);
            $this->assertSame($active->id, $result->id);
            $this->assertNotSame($revoked->id, $result->id);
            $this->assertNotSame($otherActive->id, $result->id);
        } finally {
            PatreonManualGrant::query()->whereIn('id', [$otherActive->id, $revoked->id, $active->id])->delete();
            User::query()->whereIn('id', [$user->id, $otherUser->id])->delete();
        }
    }

    #[Test]
    public function getActiveGrantForUserId_givenUserWithOnlyRevokedGrant_returnsNull(): void
    {
        // Arrange
        $user        = User::factory()->create();
        $otherUser   = User::factory()->create();
        $otherActive = PatreonManualGrant::factory()->create(['user_id' => $otherUser->id]);
        $revoked     = PatreonManualGrant::factory()->revoked()->create(['user_id' => $user->id]);

        try {
            // Act
            $result = app(PatreonManualGrantRepositoryInterface::class)->getActiveGrantForUserId($user->id);

            // Assert
            $this->assertNull($result);
        } finally {
            PatreonManualGrant::query()->whereIn('id', [$otherActive->id, $revoked->id])->delete();
            User::query()->whereIn('id', [$user->id, $otherUser->id])->delete();
        }
    }
}
