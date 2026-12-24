<?php

namespace Tests\Feature\App\Service\Patreon;

use App\Models\Patreon\PatreonBenefit;
use App\Models\Patreon\PatreonManualGrant;
use App\Models\Patreon\PatreonUserBenefit;
use App\Models\Patreon\PatreonUserLink;
use App\Models\User;
use App\Service\Patreon\Dtos\ApplyPaidBenefitsForMemberResult;
use App\Service\Patreon\PatreonServiceInterface;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Patreon')]
final class PatreonServiceTest extends PublicTestCase
{
    private const string PATRON_EMAIL = 'patreonservicetest@keystone.guru';

    /** A benefit title that is not in PatreonBenefit::ALL - i.e. one that was renamed or added on patreon.com */
    private const string UNKNOWN_BENEFIT = 'some-benefit-we-do-not-know-about';

    private ?User $user = null;

    private ?PatreonUserLink $patreonUserLink = null;

    #[\Override]
    protected function tearDown(): void
    {
        try {
            try {
                if ($this->patreonUserLink !== null) {
                    PatreonUserBenefit::query()->where('patreon_user_link_id', $this->patreonUserLink->id)->delete();
                    $this->user?->update(['patreon_user_link_id' => null]);
                    $this->patreonUserLink->delete();
                }
            } finally {
                if ($this->user !== null) {
                    PatreonManualGrant::query()->where('user_id', $this->user->id)->delete();
                }

                $this->user?->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function applyPaidBenefitsForMember_givenOnlyKnownBenefitTitles_appliesThem(): void
    {
        // Arrange
        $this->createPatron();

        $campaignBenefits = [
            ['id' => '10', 'type' => 'benefit', 'attributes' => ['title' => PatreonBenefit::AD_FREE]],
        ];
        $campaignTiers = $this->campaignTiersWithBenefitIds(['10']);

        // Act
        $result = $this->applyPaidBenefitsForMember($campaignBenefits, $campaignTiers);

        // Assert
        $this->assertSame(ApplyPaidBenefitsForMemberResult::Applied, $result);
        $this->assertDatabaseHas('patreon_user_benefits', [
            'patreon_user_link_id' => $this->patreonUserLink()->id,
            'patreon_benefit_id'   => PatreonBenefit::ALL[PatreonBenefit::AD_FREE],
        ]);
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function applyPaidBenefitsForMember_givenOnlyKnownBenefitTitles_revokesTheBenefitsTheTierNoLongerGrants(): void
    {
        // Arrange
        $this->createPatron();

        PatreonUserBenefit::create([
            'patreon_user_link_id' => $this->patreonUserLink()->id,
            'patreon_benefit_id'   => PatreonBenefit::ALL[PatreonBenefit::ANIMATED_POLYLINES],
        ]);

        $campaignBenefits = [
            ['id' => '10', 'type' => 'benefit', 'attributes' => ['title' => PatreonBenefit::AD_FREE]],
        ];
        $campaignTiers = $this->campaignTiersWithBenefitIds(['10']);

        // Act
        $result = $this->applyPaidBenefitsForMember($campaignBenefits, $campaignTiers);

        // Assert
        $this->assertSame(ApplyPaidBenefitsForMemberResult::Applied, $result);
        $this->assertDatabaseMissing('patreon_user_benefits', [
            'patreon_user_link_id' => $this->patreonUserLink()->id,
            'patreon_benefit_id'   => PatreonBenefit::ALL[PatreonBenefit::ANIMATED_POLYLINES],
        ]);
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function applyPaidBenefitsForMember_givenKnownAndUnknownBenefitTitles_grantsTheKnownOnes(): void
    {
        // Arrange - a perk added on patreon.com before the site knows about it
        $this->createPatron();

        $campaignBenefits = [
            ['id' => '10', 'type' => 'benefit', 'attributes' => ['title' => PatreonBenefit::AD_FREE]],
            ['id' => '11', 'type' => 'benefit', 'attributes' => ['title' => self::UNKNOWN_BENEFIT]],
        ];
        $campaignTiers = $this->campaignTiersWithBenefitIds(['10', '11']);

        // Act
        $result = $this->applyPaidBenefitsForMember($campaignBenefits, $campaignTiers);

        // Assert
        $this->assertSame(ApplyPaidBenefitsForMemberResult::UnknownBenefits, $result);
        $this->assertDatabaseHas('patreon_user_benefits', [
            'patreon_user_link_id' => $this->patreonUserLink()->id,
            'patreon_benefit_id'   => PatreonBenefit::ALL[PatreonBenefit::AD_FREE],
        ]);
        $this->assertSame(1, PatreonUserBenefit::query()
            ->where('patreon_user_link_id', $this->patreonUserLink()->id)
            ->count());
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function applyPaidBenefitsForMember_givenARenamedBenefitTitle_doesNotRevokeTheBenefitItWasRenamedFrom(): void
    {
        // Arrange
        $this->createPatron();

        $patreonUserBenefit = PatreonUserBenefit::create([
            'patreon_user_link_id' => $this->patreonUserLink()->id,
            'patreon_benefit_id'   => PatreonBenefit::ALL[PatreonBenefit::AD_FREE],
        ]);

        // The patron keeps paying for the exact same tier - its benefit was merely renamed on patreon.com, so the
        // benefits we compute are incomplete and must not be used to revoke anything
        $campaignBenefits = [
            ['id' => '10', 'type' => 'benefit', 'attributes' => ['title' => self::UNKNOWN_BENEFIT]],
        ];
        $campaignTiers = $this->campaignTiersWithBenefitIds(['10']);

        // Act
        $result = $this->applyPaidBenefitsForMember($campaignBenefits, $campaignTiers);

        // Assert
        $this->assertSame(ApplyPaidBenefitsForMemberResult::UnknownBenefits, $result);
        $this->assertDatabaseHas('patreon_user_benefits', ['id' => $patreonUserBenefit->id]);
        $this->assertSame(ApplyPaidBenefitsForMemberResult::UnknownBenefits, $this->patreonUserLink()->refresh()->last_sync_result);
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function applyPaidBenefitsForMember_givenAnUnknownBenefitTitleAlongsideAKnownOne_revokesNothing(): void
    {
        // Arrange - the patron holds animated polylines, which the tier does not grant under that title. With an
        // unknown title in the tier that may be the very same benefit renamed, so it must stay
        $this->createPatron();

        $patreonUserBenefit = PatreonUserBenefit::create([
            'patreon_user_link_id' => $this->patreonUserLink()->id,
            'patreon_benefit_id'   => PatreonBenefit::ALL[PatreonBenefit::ANIMATED_POLYLINES],
        ]);

        $campaignBenefits = [
            ['id' => '10', 'type' => 'benefit', 'attributes' => ['title' => PatreonBenefit::AD_FREE]],
            ['id' => '11', 'type' => 'benefit', 'attributes' => ['title' => self::UNKNOWN_BENEFIT]],
        ];
        $campaignTiers = $this->campaignTiersWithBenefitIds(['10', '11']);

        // Act
        $result = $this->applyPaidBenefitsForMember($campaignBenefits, $campaignTiers);

        // Assert
        $this->assertSame(ApplyPaidBenefitsForMemberResult::UnknownBenefits, $result);
        $this->assertDatabaseHas('patreon_user_benefits', ['id' => $patreonUserBenefit->id]);
        $this->assertDatabaseHas('patreon_user_benefits', [
            'patreon_user_link_id' => $this->patreonUserLink()->id,
            'patreon_benefit_id'   => PatreonBenefit::ALL[PatreonBenefit::AD_FREE],
        ]);
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function applyPaidBenefitsForMember_givenUserWithActiveManualGrant_doesNotRevokeTheirBenefits(): void
    {
        // Arrange - a real patron (real tokens, so the permanent-token exception does not apply) who was
        // manually granted all benefits. Before #4385 the sync happily diffed those benefits away again,
        // which made a manual override on an already-linked user silently evaporate within the hour.
        $this->createPatron();

        $patreonUserBenefit = PatreonUserBenefit::create([
            'patreon_user_link_id' => $this->patreonUserLink()->id,
            'patreon_benefit_id'   => PatreonBenefit::ALL[PatreonBenefit::ANIMATED_POLYLINES],
        ]);

        PatreonManualGrant::factory()->create([
            'user_id' => $this->user()->id,
            'reason'  => 'Bought the top tier but it never applied',
        ]);

        // The campaign says this member is only entitled to ad-free, so an unguarded sync would revoke
        // the granted animated polylines and add ad-free instead
        $campaignBenefits = [
            ['id' => '10', 'type' => 'benefit', 'attributes' => ['title' => PatreonBenefit::AD_FREE]],
        ];
        $campaignTiers = $this->campaignTiersWithBenefitIds(['10']);

        // Act
        $result = $this->applyPaidBenefitsForMember($campaignBenefits, $campaignTiers);

        // Assert
        $this->assertSame(ApplyPaidBenefitsForMemberResult::Applied, $result);
        $this->assertDatabaseHas('patreon_user_benefits', ['id' => $patreonUserBenefit->id]);
        $this->assertSame(1, PatreonUserBenefit::query()
            ->where('patreon_user_link_id', $this->patreonUserLink()->id)
            ->count());
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function applyPaidBenefitsForMember_givenUserWithRevokedManualGrant_syncsThemNormally(): void
    {
        // Arrange - the same setup, except the grant has been revoked; the user is back to being an
        // ordinary patron and their benefits must follow the tier they actually pay for again
        $this->createPatron();

        PatreonUserBenefit::create([
            'patreon_user_link_id' => $this->patreonUserLink()->id,
            'patreon_benefit_id'   => PatreonBenefit::ALL[PatreonBenefit::ANIMATED_POLYLINES],
        ]);

        PatreonManualGrant::factory()->revoked()->create(['user_id' => $this->user()->id]);

        $campaignBenefits = [
            ['id' => '10', 'type' => 'benefit', 'attributes' => ['title' => PatreonBenefit::AD_FREE]],
        ];
        $campaignTiers = $this->campaignTiersWithBenefitIds(['10']);

        // Act
        $result = $this->applyPaidBenefitsForMember($campaignBenefits, $campaignTiers);

        // Assert
        $this->assertSame(ApplyPaidBenefitsForMemberResult::Applied, $result);
        $this->assertDatabaseHas('patreon_user_benefits', [
            'patreon_user_link_id' => $this->patreonUserLink()->id,
            'patreon_benefit_id'   => PatreonBenefit::ALL[PatreonBenefit::AD_FREE],
        ]);
        $this->assertDatabaseMissing('patreon_user_benefits', [
            'patreon_user_link_id' => $this->patreonUserLink()->id,
            'patreon_benefit_id'   => PatreonBenefit::ALL[PatreonBenefit::ANIMATED_POLYLINES],
        ]);
    }

    #[Test]
    public function applyPaidBenefitsForMember_givenMemberAttributesWithoutEmailKey_returnsMemberNotLinked(): void
    {
        // Arrange
        $member = [
            'id'            => 'member-1',
            'type'          => 'member',
            'attributes'    => [],
            'relationships' => ['currently_entitled_tiers' => ['data' => []]],
        ];

        /** @var PatreonServiceInterface $patreonService */
        $patreonService = $this->app->make(PatreonServiceInterface::class);

        // Act
        $result = $patreonService->applyPaidBenefitsForMember([], [], $member);

        // Assert
        $this->assertSame(ApplyPaidBenefitsForMemberResult::MemberNotLinked, $result);
    }

    private function createPatron(): void
    {
        $this->user = User::factory()->create();

        $this->patreonUserLink = PatreonUserLink::create([
            'user_id'       => $this->user()->id,
            'email'         => self::PATRON_EMAIL,
            'scope'         => 'identity',
            'access_token'  => 'access-token',
            'refresh_token' => 'refresh-token',
            'version'       => 2,
            'expires_at'    => Carbon::now()->addDay()->toDateTimeString(),
        ]);
        $this->user()->update(['patreon_user_link_id' => $this->patreonUserLink()->id]);
    }

    /**
     * @param  array<int, string>               $benefitIds
     * @return array<int, array<string, mixed>>
     */
    private function campaignTiersWithBenefitIds(array $benefitIds): array
    {
        return [
            [
                'id'            => '1',
                'type'          => 'tier',
                'relationships' => [
                    'benefits' => ['data' => array_map(static fn(string $benefitId) => ['id' => $benefitId], $benefitIds)],
                ],
            ],
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $campaignBenefits
     * @param array<int, array<string, mixed>> $campaignTiers
     */
    private function applyPaidBenefitsForMember(array $campaignBenefits, array $campaignTiers): ApplyPaidBenefitsForMemberResult
    {
        $member = [
            'id'            => 'member-1',
            'type'          => 'member',
            'attributes'    => ['email' => self::PATRON_EMAIL],
            'relationships' => ['currently_entitled_tiers' => ['data' => [['id' => '1', 'type' => 'tier']]]],
        ];

        /** @var PatreonServiceInterface $patreonService */
        $patreonService = $this->app->make(PatreonServiceInterface::class);

        return $patreonService->applyPaidBenefitsForMember($campaignBenefits, $campaignTiers, $member);
    }

    private function patreonUserLink(): PatreonUserLink
    {
        $this->assertNotNull($this->patreonUserLink);

        return $this->patreonUserLink;
    }

    private function user(): User
    {
        $this->assertNotNull($this->user);

        return $this->user;
    }
}
