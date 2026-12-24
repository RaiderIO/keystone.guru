<?php

namespace Tests\Feature\App\Models;

use App\Models\Laratrust\Role;
use App\Models\Patreon\PatreonAdFreeGiveaway;
use App\Models\Patreon\PatreonBenefit;
use App\Models\Patreon\PatreonUserLink;
use App\Models\User;
use Override;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\GrantsPatreonBenefits;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * An ad-free giveaway counts while its giver exists and has the benefit to give it.
 */
#[Group('User')]
#[Group('Patreon')]
#[Group(Tier::FULL)]
final class UserAdFreeGiveawayTest extends PublicTestCase
{
    use GrantsPatreonBenefits;

    private User $giver;

    private User $receiver;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->giver = User::factory()->create();
        $this->giver->addRole(Role::ROLE_USER);
        $this->receiver = User::factory()->create();
        $this->receiver->addRole(Role::ROLE_USER);
        PatreonAdFreeGiveaway::create(['giver_user_id' => $this->giver->id, 'receiver_user_id' => $this->receiver->id]);
    }

    #[Override]
    protected function tearDown(): void
    {
        try {
            PatreonAdFreeGiveaway::query()->where('receiver_user_id', $this->receiver->id)->delete();
            PatreonUserLink::query()->where('user_id', $this->giver->id)->get()->each->delete();
            $this->receiver->delete();
            $this->giver->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function hasAdFreeGiveaway_givenGiverWithTheBenefit_returnsTrue(): void
    {
        // Arrange
        $this->grantPatreonBenefit($this->giver, PatreonBenefit::AD_FREE_TEAM_MEMBERS);

        // Act & Assert
        $this->assertTrue($this->receiver->hasAdFreeGiveaway());
        $this->assertSame($this->giver->id, $this->receiver->getAdFreeGiveawayUser()?->id);
    }

    #[Test]
    public function hasAdFreeGiveaway_givenAdminGiver_returnsTrue(): void
    {
        // Arrange - admins hold every benefit without a Patreon link
        $this->giver->addRole(Role::ROLE_ADMIN);

        // Act & Assert
        $this->assertTrue($this->receiver->hasAdFreeGiveaway());
    }

    #[Test]
    public function hasAdFreeGiveaway_givenGiverWithOnlyAnotherBenefit_returnsFalse(): void
    {
        // Arrange
        $this->grantPatreonBenefit($this->giver, PatreonBenefit::AD_FREE);

        // Act & Assert
        $this->assertFalse($this->receiver->hasAdFreeGiveaway());
        $this->assertNull($this->receiver->getAdFreeGiveawayUser());
    }

    #[Test]
    public function hasAdFreeGiveaway_givenDeletedGiver_returnsFalse(): void
    {
        // Arrange - the Patreon link outlives its user, so only the missing user can end the giveaway
        $this->grantPatreonBenefit($this->giver, PatreonBenefit::AD_FREE_TEAM_MEMBERS);
        $this->assertTrue($this->receiver->hasAdFreeGiveaway());
        User::query()->whereKey($this->giver->id)->delete();

        // Act & Assert
        $this->assertFalse($this->receiver->hasAdFreeGiveaway());
    }

    #[Test]
    public function hasAdFreeGiveaway_givenGiverWhoReturns_resumesTheSameGiveaway(): void
    {
        // Arrange
        $giveawayId = PatreonAdFreeGiveaway::query()->where('receiver_user_id', $this->receiver->id)->sole()->id;
        $this->grantPatreonBenefit($this->giver, PatreonBenefit::AD_FREE_TEAM_MEMBERS);
        PatreonUserLink::query()->where('user_id', $this->giver->id)->sole()->delete();

        // Act
        $whileAway = $this->receiver->hasAdFreeGiveaway();
        $this->grantPatreonBenefit($this->giver, PatreonBenefit::AD_FREE_TEAM_MEMBERS);
        $afterReturn = $this->receiver->hasAdFreeGiveaway();

        // Assert
        $this->assertFalse($whileAway);
        $this->assertTrue($afterReturn);
        $this->assertSame($giveawayId, PatreonAdFreeGiveaway::query()->where('receiver_user_id', $this->receiver->id)->sole()->id);
    }

    #[Test]
    public function withPatreonBenefit_givenUserWithTwoPatreonLinks_agreesWithHasPatreonBenefit(): void
    {
        // Arrange - the benefit is on the second link only, and hasPatreonBenefit() reads the first
        PatreonUserLink::factory()->create(['user_id' => $this->giver->id]);
        $this->grantPatreonBenefit($this->giver, PatreonBenefit::AD_FREE_TEAM_MEMBERS);

        // Act
        $inScope = User::query()->whereKey($this->giver->id)->withPatreonBenefit(PatreonBenefit::AD_FREE_TEAM_MEMBERS)->exists();

        // Assert
        $this->assertFalse(self::freshModel($this->giver)->hasPatreonBenefit(PatreonBenefit::AD_FREE_TEAM_MEMBERS));
        $this->assertFalse($inScope);
    }
}
