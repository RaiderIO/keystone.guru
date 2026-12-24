<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\Laratrust\Role;
use App\Models\Patreon\PatreonAdFreeGiveaway;
use App\Models\Patreon\PatreonBenefit;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Teapot\StatusCode;
use Tests\Fixtures\Traits\GrantsPatreonBenefits;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;
use Tests\Traits\AssertsAdFreeGiveawayLocking;

#[Group('Controller')]
#[Group('Profile')]
#[Group(Tier::FULL)]
final class AjaxProfileControllerTest extends PublicTestCase
{
    use AssertsAdFreeGiveawayLocking;
    use GrantsPatreonBenefits;

    private const array AJAX_HEADERS = [
        'X-Requested-With' => 'XMLHttpRequest',
    ];

    #[Test]
    public function legalAgree_givenGuest_returnsUnauthorizedInsteadOf500(): void
    {
        // Act - no actingAs(), request is unauthenticated
        $response = $this->post('/ajax/profile/legal', [], self::AJAX_HEADERS);

        // Assert
        $response->assertStatus(StatusCode::UNAUTHORIZED);
    }

    #[Test]
    public function legalAgree_givenAuthenticatedUserWithoutRole_isAllowedToAgree(): void
    {
        // Arrange - e.g. the seeded Internal Team account has no 'user'/'admin' role, but must
        // still be able to clear its own legal modal (it re-shows on every page until agreed)
        $roleLessUser = User::factory()->create();

        try {
            $this->actingAs($roleLessUser);

            // Act
            $response = $this->post('/ajax/profile/legal', [], self::AJAX_HEADERS);

            // Assert
            $response->assertNoContent();
            $this->assertSame(1, self::freshModel($roleLessUser)->legal_agreed);
        } finally {
            $roleLessUser->delete();
        }
    }

    #[Test]
    public function addAdFreeGiveaway_givenGuest_returnsUnauthorizedInsteadOf500(): void
    {
        // Arrange
        $target = User::factory()->create([
            'public_key' => User::generateRandomPublicKey(),
        ]);

        try {
            // Act - no actingAs(), request is unauthenticated
            $response = $this->post(sprintf('/ajax/profile/adfree/%s', $target->public_key), [], self::AJAX_HEADERS);

            // Assert
            $response->assertStatus(StatusCode::UNAUTHORIZED);
        } finally {
            $target->delete();
        }
    }

    #[Test]
    public function removeAdFreeGiveaway_givenGuest_returnsUnauthorized(): void
    {
        // Arrange
        $target = User::factory()->create([
            'public_key' => User::generateRandomPublicKey(),
        ]);

        try {
            // Act - no actingAs(), request is unauthenticated
            $response = $this->delete(sprintf('/ajax/profile/adfree/%s', $target->public_key), [], self::AJAX_HEADERS);

            // Assert
            $response->assertStatus(StatusCode::UNAUTHORIZED);
        } finally {
            $target->delete();
        }
    }

    #[Test]
    public function addAdFreeGiveaway_givenAdminGiver_returnsCreatedAndCreatesGiveaway(): void
    {
        // Arrange - the route requires role 'user' or 'admin', and PatreonAdFreeGiveaway::getCountLeft()
        // only allows giveaways for users with the AD_FREE_TEAM_MEMBERS patreon benefit, which
        // User::hasPatreonBenefit() grants automatically to admins
        $admin = User::factory()->create();
        $admin->addRole(Role::ROLE_ADMIN);

        $target = User::factory()->create([
            'public_key' => User::generateRandomPublicKey(),
        ]);

        try {
            $this->actingAs($admin);

            // Act
            $response = $this->post(sprintf('/ajax/profile/adfree/%s', $target->public_key), [], self::AJAX_HEADERS);

            // Assert - the controller returns the created PatreonAdFreeGiveaway model directly,
            // so Laravel auto-responds 201 Created rather than 200
            $response->assertCreated();
            $this->assertTrue(
                PatreonAdFreeGiveaway::query()
                    ->where('giver_user_id', $admin->id)
                    ->where('receiver_user_id', $target->id)
                    ->exists(),
            );
            $this->assertTrue(self::freshModel($target)->hasAdFreeGiveaway());
        } finally {
            PatreonAdFreeGiveaway::query()->where('receiver_user_id', $target->id)->delete();
            $target->delete();
            $admin->delete();
        }
    }

    #[Test]
    public function addAdFreeGiveaway_givenAdminGiver_locksTheGiverBeforeCountingAndInserting(): void
    {
        // Arrange
        $admin = User::factory()->create();
        $admin->addRole(Role::ROLE_ADMIN);

        $target = User::factory()->create([
            'public_key' => User::generateRandomPublicKey(),
        ]);

        try {
            $this->actingAs($admin);

            // Act & Assert
            $this->assertGiveawayCreatedWhileGiverLocked(
                $admin,
                fn() => $this->post(sprintf('/ajax/profile/adfree/%s', $target->public_key), [], self::AJAX_HEADERS),
            );
        } finally {
            PatreonAdFreeGiveaway::query()->where('receiver_user_id', $target->id)->delete();
            $target->delete();
            $admin->delete();
        }
    }

    #[Test]
    public function addAdFreeGiveaway_givenGiverWithoutGiveawaysLeft_returnsUnprocessable(): void
    {
        // Arrange - a plain user carries no AD_FREE_TEAM_MEMBERS benefit, so has no giveaways to hand out
        $giver = User::factory()->create();
        $giver->addRole(Role::ROLE_USER);

        $target = User::factory()->create([
            'public_key' => User::generateRandomPublicKey(),
        ]);

        try {
            $this->actingAs($giver);

            // Act
            $response = $this->post(sprintf('/ajax/profile/adfree/%s', $target->public_key), [], self::AJAX_HEADERS);

            // Assert
            $response->assertUnprocessable();
            $this->assertFalse(PatreonAdFreeGiveaway::query()->where('receiver_user_id', $target->id)->exists());
        } finally {
            PatreonAdFreeGiveaway::query()->where('receiver_user_id', $target->id)->delete();
            $target->delete();
            $giver->delete();
        }
    }

    #[Test]
    public function addAdFreeGiveaway_givenReceiverThatAlreadyHasAGiveaway_returnsUnprocessable(): void
    {
        // Arrange
        $admin = User::factory()->create();
        $admin->addRole(Role::ROLE_ADMIN);

        $otherGiver = User::factory()->create();
        $target     = User::factory()->create([
            'public_key' => User::generateRandomPublicKey(),
        ]);

        try {
            $this->grantPatreonBenefit($otherGiver, PatreonBenefit::AD_FREE_TEAM_MEMBERS);
            PatreonAdFreeGiveaway::create([
                'giver_user_id'    => $otherGiver->id,
                'receiver_user_id' => $target->id,
            ]);

            $this->actingAs($admin);

            // Act
            $response = $this->post(sprintf('/ajax/profile/adfree/%s', $target->public_key), [], self::AJAX_HEADERS);

            // Assert
            $response->assertUnprocessable();
            $this->assertFalse(PatreonAdFreeGiveaway::query()->where('giver_user_id', $admin->id)->exists());
        } finally {
            PatreonAdFreeGiveaway::query()->where('receiver_user_id', $target->id)->delete();
            $target->delete();
            $otherGiver->delete();
            $admin->delete();
        }
    }

    #[Test]
    public function removeAdFreeGiveaway_givenTheGiver_deletesTheGiveaway(): void
    {
        // Arrange
        $giver = User::factory()->create();
        $giver->addRole(Role::ROLE_USER);

        $target = User::factory()->create([
            'public_key' => User::generateRandomPublicKey(),
        ]);

        try {
            PatreonAdFreeGiveaway::create([
                'giver_user_id'    => $giver->id,
                'receiver_user_id' => $target->id,
            ]);

            $this->actingAs($giver);

            // Act
            $response = $this->delete(sprintf('/ajax/profile/adfree/%s', $target->public_key), [], self::AJAX_HEADERS);

            // Assert
            $response->assertNoContent();
            $this->assertFalse(PatreonAdFreeGiveaway::query()->where('receiver_user_id', $target->id)->exists());
        } finally {
            PatreonAdFreeGiveaway::query()->where('receiver_user_id', $target->id)->delete();
            $target->delete();
            $giver->delete();
        }
    }

    #[Test]
    public function removeAdFreeGiveaway_givenSomeoneOtherThanTheGiver_returnsForbidden(): void
    {
        // Arrange
        $giver    = User::factory()->create();
        $outsider = User::factory()->create();
        $outsider->addRole(Role::ROLE_USER);

        $target = User::factory()->create([
            'public_key' => User::generateRandomPublicKey(),
        ]);

        try {
            PatreonAdFreeGiveaway::create([
                'giver_user_id'    => $giver->id,
                'receiver_user_id' => $target->id,
            ]);

            $this->actingAs($outsider);

            // Act
            $response = $this->delete(sprintf('/ajax/profile/adfree/%s', $target->public_key), [], self::AJAX_HEADERS);

            // Assert
            $response->assertForbidden();
            $this->assertTrue(PatreonAdFreeGiveaway::query()->where('receiver_user_id', $target->id)->exists());
        } finally {
            PatreonAdFreeGiveaway::query()->where('receiver_user_id', $target->id)->delete();
            $target->delete();
            $outsider->delete();
            $giver->delete();
        }
    }

    #[Test]
    public function removeAdFreeGiveaway_givenReceiverWithoutAGiveaway_returnsUnprocessable(): void
    {
        // Arrange
        $user = User::factory()->create();
        $user->addRole(Role::ROLE_USER);

        $target = User::factory()->create([
            'public_key' => User::generateRandomPublicKey(),
        ]);

        try {
            $this->actingAs($user);

            // Act - the profile page asks for JSON, as every jQuery call with dataType 'json' does
            $response = $this->deleteJson(sprintf('/ajax/profile/adfree/%s', $target->public_key), [], self::AJAX_HEADERS);

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['user']);
        } finally {
            $target->delete();
            $user->delete();
        }
    }
}
