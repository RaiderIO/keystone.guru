<?php

namespace Tests\Feature\App\Service\Patreon;

use App\Models\Patreon\PatreonBenefit;
use App\Models\Patreon\PatreonUserBenefit;
use App\Models\Patreon\PatreonUserLink;
use App\Models\User;
use App\Repositories\Interfaces\Patreon\PatreonManualGrantRepositoryInterface;
use App\Service\Patreon\Dtos\LinkToUserIdResult;
use App\Service\Patreon\Dtos\PatreonPagedResponse;
use App\Service\Patreon\Logging\PatreonApiServiceLoggingInterface;
use App\Service\Patreon\Logging\PatreonServiceLoggingInterface;
use App\Service\Patreon\PatreonApiService;
use App\Service\Patreon\PatreonApiServiceInterface;
use App\Service\Patreon\PatreonClient;
use App\Service\Patreon\PatreonService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use RuntimeException;
use Tests\Fixtures\LoggedEvents;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;
use Throwable;

/**
 * The OAuth link flow requests the identity.memberships scope, so the identity response carries the user's
 * membership of every creator they support - not just ours.
 */
#[Group('Patreon')]
#[Group(Tier::FULL)]
final class PatreonServiceLinkToUserAccountTest extends PublicTestCase
{
    private const string CAMPAIGN_ID = '2102279';

    private const string OTHER_CAMPAIGN_ID = '9999999';

    private const string PATRON_EMAIL = 'patreonservicelinktouseraccounttest@keystone.guru';

    private const string OUR_TIER_ID = '2971575';

    private const string OTHER_CAMPAIGN_TIER_ID = '10302662';

    private ?User $user = null;

    private PatreonServiceLoggingInterface&Stub $log;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['keystoneguru.patreon.campaign_id' => self::CAMPAIGN_ID]);

        $this->log = $this->createStubPublic(PatreonServiceLoggingInterface::class);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            if ($this->user !== null) {
                $patreonUserLinkIds = PatreonUserLink::query()->where('user_id', $this->user->id)->pluck('id');
                PatreonUserBenefit::query()->whereIn('patreon_user_link_id', $patreonUserLinkIds)->delete();
                PatreonUserLink::query()->whereIn('id', $patreonUserLinkIds)->delete();

                $this->user->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function linkToUserAccount_givenAnotherCampaignsMembershipFirst_appliesTheBenefitsOfOurCampaignsMembership(): void
    {
        // Arrange
        $this->user = User::factory()->create();

        $events = LoggingFixtures::recordEvents($this->log);

        $patreonService = $this->createPatreonService([
            $this->member('other-member', self::OTHER_CAMPAIGN_ID, self::OTHER_CAMPAIGN_TIER_ID),
            $this->member('our-member', self::CAMPAIGN_ID, self::OUR_TIER_ID),
        ]);

        // Act
        $result = $patreonService->linkToUserAccount($this->user, 'code', 'https://keystone.guru/patreon-link');

        // Assert
        $this->assertSame(0, $events->count('applyPaidBenefitsForMemberUnknownPatreonTiers'));
        $this->assertSame(LinkToUserIdResult::LinkSuccessful, $result);
        $patreonUserLink = PatreonUserLink::query()->where('user_id', $this->user->id)->firstOrFail();
        $this->assertDatabaseHas('patreon_user_benefits', [
            'patreon_user_link_id' => $patreonUserLink->id,
            'patreon_benefit_id'   => PatreonBenefit::ALL[PatreonBenefit::AD_FREE],
        ]);
    }

    #[Test]
    public function linkToUserAccount_givenOnlyAnotherCampaignsMembership_linksWithoutBenefits(): void
    {
        // Arrange
        $this->user = User::factory()->create();

        $events = LoggingFixtures::recordEvents($this->log);

        $patreonService = $this->createPatreonService([
            $this->member('other-member', self::OTHER_CAMPAIGN_ID, self::OTHER_CAMPAIGN_TIER_ID),
        ]);

        // Act
        $result = $patreonService->linkToUserAccount($this->user, 'code', 'https://keystone.guru/patreon-link');

        // Assert
        $this->assertSame(1, $events->count('linkToUserAccountNotAMemberOfCampaign'));
        $this->assertSame(0, $events->count('applyPaidBenefitsForMemberUnknownPatreonTiers'));
        $this->assertSame(LinkToUserIdResult::LinkSuccessful, $result);
        $patreonUserLink = PatreonUserLink::query()->where('user_id', $this->user->id)->firstOrFail();
        $this->assertSame(self::PATRON_EMAIL, $patreonUserLink->email);
        $this->assertSame(0, PatreonUserBenefit::query()->where('patreon_user_link_id', $patreonUserLink->id)->count());
    }

    #[Test]
    public function linkToUserAccount_givenNoMemberships_linksWithoutBenefits(): void
    {
        // Arrange
        $this->user = User::factory()->create();

        $events = LoggingFixtures::recordEvents($this->log);

        $patreonService = $this->createPatreonService([]);

        // Act
        $result = $patreonService->linkToUserAccount($this->user, 'code', 'https://keystone.guru/patreon-link');

        // Assert
        $this->assertSame(1, $events->count('linkToUserAccountNotAMemberOfCampaign'));
        $this->assertSame(0, $events->count('linkToUserAccountException'));
        $this->assertSame(LinkToUserIdResult::LinkSuccessful, $result);
        $this->assertDatabaseHas('patreon_user_links', ['user_id' => $this->user->id, 'email' => self::PATRON_EMAIL]);
    }

    #[Test]
    public function linkToUserAccount_givenATokenExchangeError_returnsSessionExpiredWithoutLinking(): void
    {
        // Arrange
        $this->user = User::factory()->create();

        $events = LoggingFixtures::recordEvents($this->log);

        $patreonService = $this->createPatreonService([], tokens: ['error' => 'invalid_grant']);

        // Act
        $result = $patreonService->linkToUserAccount($this->user, 'code', 'https://keystone.guru/patreon-link');

        // Assert
        $this->assertSame(LinkToUserIdResult::PatreonSessionExpired, $result);
        $this->assertSame(1, $events->count('linkToUserAccountSessionExpired'));
        $this->assertSame(0, $events->count('linkToUserAccountInvalidClient'));
        $this->assertDatabaseMissing('patreon_user_links', ['user_id' => $this->user->id]);
    }

    #[Test]
    public function linkToUserAccount_givenATokenResponseRejectingOurClient_returnsPatreonErrorWithoutLinking(): void
    {
        // Arrange
        $this->user = User::factory()->create();

        $events = LoggingFixtures::recordEvents($this->log);

        $patreonService = $this->createPatreonService([], tokens: ['error' => 'invalid_client']);

        // Act
        $result = $patreonService->linkToUserAccount($this->user, 'code', 'https://keystone.guru/patreon-link');

        // Assert
        $this->assertSame(LinkToUserIdResult::PatreonErrorOccurred, $result);
        $this->assertSame(1, $events->count('linkToUserAccountInvalidClient'));
        $this->assertSame(0, $events->count('linkToUserAccountSessionExpired'));
        $this->assertDatabaseMissing('patreon_user_links', ['user_id' => $this->user->id]);
    }

    /**
     * @param array<string, mixed> $tokens
     */
    #[Test]
    #[DataProvider('failedTokensProvider')]
    public function linkToUserAccount_givenATokenResponseWithoutTokens_returnsPatreonErrorWithoutLinking(array $tokens): void
    {
        // Arrange
        $this->user = User::factory()->create();

        $events = LoggingFixtures::recordEvents($this->log);

        $patreonService = $this->createPatreonService([], tokens: $tokens);

        // Act
        $result = $patreonService->linkToUserAccount($this->user, 'code', 'https://keystone.guru/patreon-link');

        // Assert
        $this->assertSame(LinkToUserIdResult::PatreonErrorOccurred, $result);
        $this->assertSame(['errors' => $tokens['errors'] ?? []], $events->context('linkToUserAccountTokensError'));
        $this->assertDatabaseMissing('patreon_user_links', ['user_id' => $this->user->id]);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function failedTokensProvider(): array
    {
        return [
            'errors'     => [['errors' => [['detail' => 'Service unavailable']]]],
            'other keys' => [['message' => 'Service unavailable']],
        ];
    }

    #[Test]
    public function linkToUserAccount_givenAMemberOfOurCampaign_logsIdsInsteadOfEmailAddresses(): void
    {
        // Arrange
        $this->user = User::factory()->create();

        $events = LoggingFixtures::recordEvents($this->log);

        $patreonService = $this->createPatreonService([$this->member('our-member', self::CAMPAIGN_ID, self::OUR_TIER_ID)]);

        // Act
        $patreonService->linkToUserAccount($this->user, 'code', 'https://keystone.guru/patreon-link');

        // Assert
        $this->assertSame(['responseKeys' => ['data', 'included']], $events->context('linkToUserAccountIdentityResponse'));
        $this->assertSame(
            ['benefit' => PatreonBenefit::AD_FREE, 'userId' => $this->user->id],
            $events->context('applyPaidBenefitsAddedPatreonBenefit'),
        );
        $this->assertNoEmailAddressLogged($events);
    }

    #[Test]
    public function applyPaidBenefitsForMember_givenChangedAndUnknownBenefits_logsTheUserId(): void
    {
        // Arrange - the link holds a benefit the tier does not grant
        $this->user      = User::factory()->create();
        $patreonUserLink = PatreonUserLink::factory()->create(['user_id' => $this->user->id, 'email' => self::PATRON_EMAIL]);
        $this->user->update(['patreon_user_link_id' => $patreonUserLink->id]);
        PatreonUserBenefit::create([
            'patreon_user_link_id' => $patreonUserLink->id,
            'patreon_benefit_id'   => PatreonBenefit::ALL[PatreonBenefit::ANIMATED_POLYLINES],
        ]);

        $events          = LoggingFixtures::recordEvents($this->log);
        $patreonService  = $this->createPatreonService([]);
        $unknownBenefits = [['id' => '367345', 'type' => 'benefit', 'attributes' => ['title' => 'a-new-perk']]];
        $benefits        = $patreonService->loadCampaignBenefits() ?? [];
        $tiers           = $patreonService->loadCampaignTiers() ?? [];

        // Act
        $patreonService->applyPaidBenefitsForMember($benefits, $tiers, $this->member('our-member', self::CAMPAIGN_ID, self::OUR_TIER_ID));
        $patreonService->applyPaidBenefitsForMember($unknownBenefits, $tiers, $this->member('our-member', self::CAMPAIGN_ID, self::OUR_TIER_ID));
        $patreonService->applyPaidBenefitsForMember($benefits, $tiers, $this->member('our-member', self::CAMPAIGN_ID, 'other-tier'));

        // Assert
        $this->assertSame(
            ['removedBenefit' => PatreonBenefit::ANIMATED_POLYLINES, 'userId' => $this->user->id],
            $events->context('applyPaidBenefitsRevokedPatreonBenefit'),
        );
        $this->assertSame(
            ['benefits' => ['a-new-perk'], 'userId' => $this->user->id],
            $events->context('applyPaidBenefitsForMemberUnknownPatreonBenefits'),
        );
        $this->assertSame(
            ['tierIds' => ['other-tier'], 'userId' => $this->user->id],
            $events->context('applyPaidBenefitsForMemberUnknownPatreonTiers'),
        );
        $this->assertNoEmailAddressLogged($events);
    }

    #[Test]
    public function loadCampaignMembers_givenAFetchThatFailedHalfway_logsTheErrorsWithoutTheMembers(): void
    {
        // Arrange
        $admin             = User::query()->findOrFail(1);
        $previousLinkId    = $admin->patreon_user_link_id;
        $adminLink         = PatreonUserLink::factory()->create(['user_id' => $admin->id, 'expires_at' => now()->addDay()]);
        $events            = LoggingFixtures::recordEvents($this->log);
        $errors            = [['detail' => 'Rate limited']];
        $patreonApiService = $this->createStubPublic(PatreonApiServiceInterface::class);
        $patreonApiService->method('getCampaignMembers')->willReturn(new PatreonPagedResponse(
            response: ['data' => [$this->member('our-member', self::CAMPAIGN_ID, self::OUR_TIER_ID)], 'errors' => $errors],
            pageCount: 2,
            rowCount: 1,
            truncated: true,
        ));

        try {
            $admin->update(['patreon_user_link_id' => $adminLink->id]);

            // Act
            $result = new PatreonService(
                $patreonApiService,
                $this->app->make(PatreonManualGrantRepositoryInterface::class),
                $this->log,
            )->loadCampaignMembers();

            // Assert
            $this->assertTrue($result?->truncated);
            $this->assertSame(['errors' => $errors], $events->context('loadCampaignTiersRetrieveMembersErrors'));
        } finally {
            $admin->update(['patreon_user_link_id' => $previousLinkId]);
            PatreonUserLink::query()->whereKey($adminLink->id)->delete();
        }
    }

    /**
     * @param array<string, mixed> $tokens
     * @param array<string, mixed> $expectedContext
     */
    #[Test]
    #[DataProvider('incompleteAdminTokensProvider')]
    public function loadCampaignMembers_givenAnIncompleteTokenRefresh_logsTheKeysAndTheErrorCodeOnly(
        array  $tokens,
        string $expectedEvent,
        array  $expectedContext,
    ): void {
        // Arrange
        $admin             = User::query()->findOrFail(1);
        $previousLinkId    = $admin->patreon_user_link_id;
        $adminLink         = PatreonUserLink::factory()->create(['user_id' => $admin->id, 'expires_at' => now()->subDay()]);
        $events            = LoggingFixtures::recordEvents($this->log);
        $patreonApiService = $this->createStubPublic(PatreonApiServiceInterface::class);
        $patreonApiService->method('getAccessTokenFromRefreshToken')->willReturn($tokens);

        try {
            $admin->update(['patreon_user_link_id' => $adminLink->id]);

            // Act
            $result = new PatreonService(
                $patreonApiService,
                $this->app->make(PatreonManualGrantRepositoryInterface::class),
                $this->log,
            )->loadCampaignMembers();

            // Assert
            $this->assertNull($result);
            $this->assertSame($expectedContext, $events->context($expectedEvent));
        } finally {
            $admin->update(['patreon_user_link_id' => $previousLinkId]);
            PatreonUserLink::query()->whereKey($adminLink->id)->delete();
        }
    }

    #[Test]
    public function loadCampaignMembers_givenAUsedRefreshToken_logsThatTheAdminHasToLinkPatreonAgain(): void
    {
        // Arrange
        $admin             = User::query()->findOrFail(1);
        $previousLinkId    = $admin->patreon_user_link_id;
        $adminLink         = PatreonUserLink::factory()->create(['user_id' => $admin->id, 'expires_at' => now()->subDay()]);
        $events            = LoggingFixtures::recordEvents($this->log);
        $patreonApiService = $this->createMockPublic(PatreonApiServiceInterface::class);
        // A null timeout is the one of a web request
        $patreonApiService->expects($this->once())
            ->method('getAccessTokenFromRefreshToken')
            ->with($adminLink->refresh_token, null)
            ->willReturn(['error' => 'invalid_grant']);

        try {
            $admin->update(['patreon_user_link_id' => $adminLink->id]);

            // Act
            $result = new PatreonService(
                $patreonApiService,
                $this->app->make(PatreonManualGrantRepositoryInterface::class),
                $this->log,
            )->loadCampaignMembers();

            // Assert
            $this->assertNull($result);
            $this->assertSame(1, $events->count('loadAdminUserRefreshTokenRejected'));
            $context = $events->context('loadAdminUserRefreshTokenRejected');
            $this->assertSame($admin->id, $context['adminUserId'] ?? null);
            $this->assertStringContainsString('link Patreon again', $context['action'] ?? '');
            $this->assertSame(0, $events->count('loadAdminUserAccessTokenNotSet'));
        } finally {
            $admin->update(['patreon_user_link_id' => $previousLinkId]);
            PatreonUserLink::query()->whereKey($adminLink->id)->delete();
        }
    }

    /**
     * @return array<string, array{array<string, mixed>, string, array<string, mixed>}>
     */
    public static function incompleteAdminTokensProvider(): array
    {
        return [
            'no access token' => [
                ['refresh_token' => 'refresh-token', 'expires_in' => 3600],
                'loadAdminUserAccessTokenNotSet',
                ['responseKeys' => ['refresh_token', 'expires_in'], 'error' => null],
            ],
            'an error code' => [
                ['error' => 'invalid_client', 'error_description' => 'A description'],
                'loadAdminUserAccessTokenNotSet',
                ['responseKeys' => ['error', 'error_description'], 'error' => 'invalid_client'],
            ],
            'an error that is not a code' => [
                ['error' => ['detail' => 'A description']],
                'loadAdminUserAccessTokenNotSet',
                ['responseKeys' => ['error'], 'error' => null],
            ],
            'no refresh token' => [
                ['access_token' => 'access-token', 'expires_in' => 3600],
                'loadAdminUserRefreshTokenNotSet',
                ['responseKeys' => ['access_token', 'expires_in']],
            ],
            'no expiry' => [
                ['access_token' => 'access-token', 'refresh_token' => 'refresh-token'],
                'loadAdminUserExpiresInNotSet',
                ['responseKeys' => ['access_token', 'refresh_token']],
            ],
        ];
    }

    #[Test]
    public function linkToUserAccount_givenAnIdentityResponseCarryingErrors_returnsPatreonErrorWithoutLinking(): void
    {
        // Arrange
        $this->user = User::factory()->create();

        $patreonService = $this->createPatreonService([], identityResponse: ['errors' => [['detail' => 'Unauthorized']]]);

        // Act
        $result = $patreonService->linkToUserAccount($this->user, 'code', 'https://keystone.guru/patreon-link');

        // Assert
        $this->assertSame(LinkToUserIdResult::PatreonErrorOccurred, $result);
        $this->assertDatabaseMissing('patreon_user_links', ['user_id' => $this->user->id]);
    }

    #[Test]
    public function linkToUserAccount_givenAnIdentityResponseWithoutIncluded_linksWithoutBenefits(): void
    {
        // Arrange
        $this->user = User::factory()->create();

        $events = LoggingFixtures::recordEvents($this->log);

        $patreonService = $this->createPatreonService([], identityResponse: [
            'data' => ['id' => 'user-1', 'type' => 'user', 'attributes' => ['email' => self::PATRON_EMAIL]],
        ]);

        // Act
        $result = $patreonService->linkToUserAccount($this->user, 'code', 'https://keystone.guru/patreon-link');

        // Assert
        $this->assertSame(1, $events->count('linkToUserAccountNotAMemberOfCampaign'));
        $this->assertSame(0, $events->count('linkToUserAccountIdentityEmailNotSet'));
        $this->assertSame(0, $events->count('linkToUserAccountException'));
        $this->assertSame(LinkToUserIdResult::LinkSuccessful, $result);
        $patreonUserLink = PatreonUserLink::query()->where('user_id', $this->user->id)->firstOrFail();
        $this->assertSame(self::PATRON_EMAIL, $patreonUserLink->email);
        $this->assertSame(0, PatreonUserBenefit::query()->where('patreon_user_link_id', $patreonUserLink->id)->count());
    }

    #[Test]
    public function linkToUserAccount_givenANullIdentityResponse_returnsInternalErrorWithoutLinking(): void
    {
        // Arrange - the exception handler also answers InternalErrorOccurred, so the log call tells the two apart
        $this->user = User::factory()->create();

        $events = LoggingFixtures::recordEvents($this->log);

        $patreonService = $this->createPatreonService([], identityResponse: null, identityResponseIsNull: true);

        // Act
        $result = $patreonService->linkToUserAccount($this->user, 'code', 'https://keystone.guru/patreon-link');

        // Assert
        $this->assertSame(1, $events->count('linkToUserAccountIdentityEmailNotSet'));
        $this->assertSame(0, $events->count('linkToUserAccountException'));
        $this->assertSame(LinkToUserIdResult::InternalErrorOccurred, $result);
        $this->assertDatabaseMissing('patreon_user_links', ['user_id' => $this->user->id]);
    }

    #[Test]
    public function linkToUserAccount_givenAUserWithAnExistingLink_replacesThatLink(): void
    {
        // Arrange - the existing link carries another email, so only the relink itself can remove it
        $this->user   = User::factory()->create();
        $existingLink = PatreonUserLink::factory()->create(['user_id' => $this->user->id]);
        $this->user->update(['patreon_user_link_id' => $existingLink->id]);

        $patreonService = $this->createPatreonService([]);

        // Act
        $result = $patreonService->linkToUserAccount($this->user, 'code', 'https://keystone.guru/patreon-link');

        // Assert
        $this->assertSame(LinkToUserIdResult::LinkSuccessful, $result);
        $this->assertDatabaseMissing('patreon_user_links', ['id' => $existingLink->id]);
        $this->assertSame(
            [self::PATRON_EMAIL],
            PatreonUserLink::query()->where('user_id', $this->user->id)->pluck('email')->all(),
        );
    }

    #[Test]
    public function linkToUserAccount_givenAnExistingLinkAndAnIdentityResponseCarryingErrors_returnsPatreonErrorAndKeepsTheExistingLink(): void
    {
        // Arrange
        $existingLink = $this->createUserWithExistingLinkAndBenefit();

        $patreonService = $this->createPatreonService([], identityResponse: ['errors' => [['detail' => 'Unauthorized']]]);

        // Act
        $result = $patreonService->linkToUserAccount($this->user(), 'code', 'https://keystone.guru/patreon-link');

        // Assert
        $this->assertSame(LinkToUserIdResult::PatreonErrorOccurred, $result);
        $this->assertExistingLinkIsIntact($existingLink);
    }

    #[Test]
    public function linkToUserAccount_givenAnExistingLinkAndANullIdentityResponse_returnsInternalErrorAndKeepsTheExistingLink(): void
    {
        // Arrange - the exception handler also answers InternalErrorOccurred, so the log call tells the two apart
        $existingLink = $this->createUserWithExistingLinkAndBenefit();

        $events = LoggingFixtures::recordEvents($this->log);

        $patreonService = $this->createPatreonService([], identityResponse: null, identityResponseIsNull: true);

        // Act
        $result = $patreonService->linkToUserAccount($this->user(), 'code', 'https://keystone.guru/patreon-link');

        // Assert
        $this->assertSame(1, $events->count('linkToUserAccountIdentityEmailNotSet'));
        $this->assertSame(0, $events->count('linkToUserAccountException'));
        $this->assertSame(LinkToUserIdResult::InternalErrorOccurred, $result);
        $this->assertExistingLinkIsIntact($existingLink);
    }

    #[Test]
    public function linkToUserAccount_givenAnExistingLinkAndAnIdentityFetchThatThrows_returnsInternalErrorAndKeepsTheExistingLink(): void
    {
        // Arrange
        $existingLink = $this->createUserWithExistingLinkAndBenefit();

        $events = LoggingFixtures::recordEvents($this->log);

        $patreonService = $this->createPatreonService([], identityException: new RuntimeException('Patreon is unreachable'));

        // Act
        $result = $patreonService->linkToUserAccount($this->user(), 'code', 'https://keystone.guru/patreon-link');

        // Assert
        $this->assertSame(1, $events->count('linkToUserAccountException'));
        $this->assertSame(LinkToUserIdResult::InternalErrorOccurred, $result);
        $this->assertExistingLinkIsIntact($existingLink);
    }

    #[Test]
    #[DataProvider('campaignNotLoadedProvider')]
    public function linkToUserAccount_givenAnExistingLinkAndACampaignThatDoesNotLoad_returnsInternalErrorAndKeepsTheExistingLink(
        bool   $benefitsLoad,
        bool   $tiersLoad,
        string $expectedMessage,
    ): void {
        // Arrange
        $existingLink   = $this->createUserWithExistingLinkAndBenefit();
        $events         = LoggingFixtures::recordEvents($this->log);
        $patreonService = $this->createPatreonService(
            [$this->member('our-member', self::CAMPAIGN_ID, self::OUR_TIER_ID)],
            benefitsLoad: $benefitsLoad,
            tiersLoad: $tiersLoad,
        );

        // Act
        $result = $patreonService->linkToUserAccount($this->user(), 'code', 'https://keystone.guru/patreon-link');

        // Assert
        $this->assertSame(LinkToUserIdResult::InternalErrorOccurred, $result);
        $exception = $events->context('linkToUserAccountException')['e'] ?? null;
        $this->assertInstanceOf(RuntimeException::class, $exception);
        $this->assertSame($expectedMessage, $exception->getMessage());
        $this->assertExistingLinkIsIntact($existingLink);
    }

    /**
     * @return array<string, array{bool, bool, string}>
     */
    public static function campaignNotLoadedProvider(): array
    {
        return [
            'no benefits' => [false, true, 'Unable to load the Patreon campaign benefits'],
            'no tiers'    => [true, false, 'Unable to load the Patreon campaign tiers'],
        ];
    }

    #[Test]
    public function linkToUserAccount_givenNoMembershipOfOurCampaignAndACampaignThatDoesNotLoad_linksWithoutBenefits(): void
    {
        // Arrange
        $this->user     = User::factory()->create();
        $patreonService = $this->createPatreonService([], benefitsLoad: false, tiersLoad: false);

        // Act
        $result = $patreonService->linkToUserAccount($this->user, 'code', 'https://keystone.guru/patreon-link');

        // Assert
        $this->assertSame(LinkToUserIdResult::LinkSuccessful, $result);
        $this->assertDatabaseHas('patreon_user_links', ['user_id' => $this->user->id, 'email' => self::PATRON_EMAIL]);
    }

    /**
     * @param array<string, mixed> $userAttributes
     */
    #[Test]
    #[DataProvider('linkToUserAccount_givenAnUnverifiedEmail_returnsEmailNotVerifiedWithoutLinking_dataProvider')]
    public function linkToUserAccount_givenAnUnverifiedEmail_returnsEmailNotVerifiedWithoutLinking(array $userAttributes): void
    {
        // Arrange
        $otherUser = null;
        $otherLink = null;

        try {
            $existingLink = $this->createUserWithExistingLinkAndBenefit();
            $otherUser    = User::factory()->create();
            $otherLink    = $this->createLinkWithPatronEmail($otherUser);

            $events = LoggingFixtures::recordEvents($this->log);

            $patreonService = $this->createPatreonService(
                [],
                identityResponse: ['data' => ['id' => 'user-1', 'type' => 'user', 'attributes' => $userAttributes]],
            );

            // Act
            $result = $patreonService->linkToUserAccount($this->user(), 'code', 'https://keystone.guru/patreon-link');

            // Assert
            $this->assertSame(LinkToUserIdResult::EmailNotVerified, $result);
            $this->assertSame(1, $events->count('linkToUserAccountIdentityEmailNotVerified'));
            $this->assertSame([], $events->context('linkToUserAccountIdentityEmailNotVerified'));
            $this->assertExistingLinkIsIntact($existingLink);
            $this->assertDatabaseHas('patreon_user_links', ['id' => $otherLink->id, 'user_id' => $otherUser->id]);
            $this->assertDatabaseHas('users', ['id' => $otherUser->id, 'patreon_user_link_id' => $otherLink->id]);
        } finally {
            $otherLink?->delete();
            $otherUser?->delete();
        }
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function linkToUserAccount_givenAnUnverifiedEmail_returnsEmailNotVerifiedWithoutLinking_dataProvider(): array
    {
        return [
            'with an email address' => [['email' => self::PATRON_EMAIL, 'is_email_verified' => false]],
            'email address is null' => [['email' => null, 'is_email_verified' => false]],
        ];
    }

    #[Test]
    public function linkToUserAccount_givenAnUnverifiedIdentityWithoutEmailAndWithAMembership_returnsEmailNotVerified(): void
    {
        // Arrange
        $existingLink = $this->createUserWithExistingLinkAndBenefit();

        $events = LoggingFixtures::recordEvents($this->log);

        $member = $this->member('our-member', self::CAMPAIGN_ID, self::OUR_TIER_ID);
        unset($member['attributes']['email']);

        $patreonService = $this->createPatreonService([], identityResponse: [
            'data'     => ['id' => 'user-1', 'type' => 'user', 'attributes' => ['is_email_verified' => false]],
            'included' => [$member],
        ], identityResponseIsFromApi: true);

        // Act
        $result = $patreonService->linkToUserAccount($this->user(), 'code', 'https://keystone.guru/patreon-link');

        // Assert
        $this->assertSame(LinkToUserIdResult::EmailNotVerified, $result);
        $this->assertSame(0, $events->count('linkToUserAccountException'));
        $this->assertExistingLinkIsIntact($existingLink);
    }

    #[Test]
    public function linkToUserAccount_givenAVerifiedEmail_linksWithoutLoggingAnUnknownVerification(): void
    {
        // Arrange
        $this->user = User::factory()->create();

        $events = LoggingFixtures::recordEvents($this->log);

        $patreonService = $this->createPatreonService([]);

        // Act
        $result = $patreonService->linkToUserAccount($this->user, 'code', 'https://keystone.guru/patreon-link');

        // Assert
        $this->assertSame(LinkToUserIdResult::LinkSuccessful, $result);
        $this->assertSame(0, $events->count('linkToUserAccountIdentityEmailVerificationUnknown'));
        $this->assertSame(
            [self::PATRON_EMAIL],
            PatreonUserLink::query()->where('user_id', $this->user->id)->pluck('email')->all(),
        );
    }

    /**
     * @param array<string, mixed> $verificationAttributes
     */
    #[Test]
    #[DataProvider('linkToUserAccount_givenAnUnknownEmailVerification_linksAndLogsWithoutTheEmail_dataProvider')]
    public function linkToUserAccount_givenAnUnknownEmailVerification_linksAndLogsWithoutTheEmail(array $verificationAttributes): void
    {
        // Arrange
        $this->user = User::factory()->create();

        $events = LoggingFixtures::recordEvents($this->log);

        $patreonService = $this->createPatreonService([], identityResponse: [
            'data' => ['id' => 'user-1', 'type' => 'user', 'attributes' => ['email' => self::PATRON_EMAIL, ...$verificationAttributes]],
        ]);

        // Act
        $result = $patreonService->linkToUserAccount($this->user, 'code', 'https://keystone.guru/patreon-link');

        // Assert
        $this->assertSame(LinkToUserIdResult::LinkSuccessful, $result);
        $this->assertSame(1, $events->count('linkToUserAccountIdentityEmailVerificationUnknown'));
        $this->assertSame([], $events->context('linkToUserAccountIdentityEmailVerificationUnknown'));
        $this->assertSame(
            [self::PATRON_EMAIL],
            PatreonUserLink::query()->where('user_id', $this->user->id)->pluck('email')->all(),
        );
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function linkToUserAccount_givenAnUnknownEmailVerification_linksAndLogsWithoutTheEmail_dataProvider(): array
    {
        return [
            'attribute is missing' => [[]],
            'attribute is null'    => [['is_email_verified' => null]],
        ];
    }

    #[Test]
    public function linkToUserAccount_givenAnIdentityResponseWithoutAttributes_returnsInternalErrorAndKeepsTheExistingLink(): void
    {
        // Arrange
        $existingLink = $this->createUserWithExistingLinkAndBenefit();

        $events = LoggingFixtures::recordEvents($this->log);

        $patreonService = $this->createPatreonService([], identityResponse: ['data' => ['id' => 'user-1', 'type' => 'user']]);

        // Act
        $result = $patreonService->linkToUserAccount($this->user(), 'code', 'https://keystone.guru/patreon-link');

        // Assert
        $this->assertSame(LinkToUserIdResult::InternalErrorOccurred, $result);
        $this->assertSame(1, $events->count('linkToUserAccountIdentityEmailNotSet'));
        $this->assertSame(0, $events->count('linkToUserAccountException'));
        $this->assertExistingLinkIsIntact($existingLink);
    }

    /**
     * @param array<int, array<string, mixed>> $memberships
     * @param array<string, mixed>|null        $tokens                    The token response, a successful exchange when null
     * @param array<string, mixed>|null        $identityResponse          The identity response, one carrying the memberships when null
     * @param bool                             $identityResponseIsNull    Whether getIdentity() returns null instead
     * @param Throwable|null                   $identityException         Thrown by getIdentity() instead of returning, when set
     * @param bool                             $identityResponseIsFromApi Whether the client answers with $identityResponse and the real getIdentity() handles it
     * @param bool                             $benefitsLoad              Whether the campaign's benefits load
     * @param bool                             $tiersLoad                 Whether the campaign's tiers load
     */
    private function createPatreonService(
        array      $memberships,
        ?array     $tokens = null,
        ?array     $identityResponse = null,
        bool       $identityResponseIsNull = false,
        ?Throwable $identityException = null,
        bool       $identityResponseIsFromApi = false,
        bool       $benefitsLoad = true,
        bool       $tiersLoad = true,
    ): PatreonService&Stub {
        $patreonApiService = $identityResponseIsFromApi
            ? $this->createPatreonApiServiceWithRealGetIdentity($identityResponse)
            : $this->createStubPublic(PatreonApiServiceInterface::class);
        $patreonApiService->method('getAccessTokenFromCode')->willReturn($tokens ?? [
            'scope'         => 'identity identity[email] identity.memberships campaigns',
            'access_token'  => 'access-token',
            'refresh_token' => 'refresh-token',
            'version'       => 2,
            'expires_in'    => 3600,
        ]);
        if ($identityException !== null) {
            $patreonApiService->method('getIdentity')->willThrowException($identityException);
        } elseif (!$identityResponseIsFromApi) {
            $patreonApiService->method('getIdentity')->willReturn($identityResponseIsNull ? null : $identityResponse ?? [
                'data'     => ['id' => 'user-1', 'type' => 'user', 'attributes' => ['email' => self::PATRON_EMAIL, 'is_email_verified' => true]],
                'included' => [
                    ['id' => self::CAMPAIGN_ID, 'type' => 'campaign'],
                    ['id' => self::OTHER_CAMPAIGN_ID, 'type' => 'campaign'],
                    ...$memberships,
                ],
            ]);
        }

        $patreonService = $this->getStubBuilderPublic(PatreonService::class)
            ->setConstructorArgs([
                $patreonApiService,
                $this->app->make(PatreonManualGrantRepositoryInterface::class),
                $this->log,
            ])
            ->onlyMethods(['loadCampaignBenefits', 'loadCampaignTiers'])
            ->getStub();

        $patreonService->method('loadCampaignBenefits')->willReturn(!$benefitsLoad ? null : [
            ['id' => '367345', 'type' => 'benefit', 'attributes' => ['title' => PatreonBenefit::AD_FREE]],
        ]);
        $patreonService->method('loadCampaignTiers')->willReturn(!$tiersLoad ? null : [
            [
                'id'            => self::OUR_TIER_ID,
                'type'          => 'tier',
                'relationships' => ['benefits' => ['data' => [['id' => '367345', 'type' => 'benefit']]]],
            ],
        ]);

        return $patreonService;
    }

    /**
     * @param array<string, mixed>|null $apiResponse
     */
    private function createPatreonApiServiceWithRealGetIdentity(?array $apiResponse): PatreonApiService&Stub
    {
        $patreonClient = $this->createStubPublic(PatreonClient::class);
        $patreonClient->method('get')->willReturn($apiResponse);

        $patreonApiService = $this->getStubBuilderPublic(PatreonApiService::class)
            ->setConstructorArgs([$patreonClient, $this->createStubPublic(PatreonApiServiceLoggingInterface::class)])
            ->onlyMethods(['getAccessTokenFromCode'])
            ->getStub();

        return $patreonApiService;
    }

    private function assertNoEmailAddressLogged(LoggedEvents $events): void
    {
        foreach (array_count_values($events->names()) as $name => $count) {
            for ($i = 0; $i < $count; $i++) {
                $context = json_encode($events->context($name, $i), JSON_THROW_ON_ERROR);
                $this->assertStringNotContainsString(self::PATRON_EMAIL, $context, $name);
                $this->assertStringNotContainsString($this->user()->email, $context, $name);
            }
        }
    }

    private function createUserWithExistingLinkAndBenefit(): PatreonUserLink
    {
        $this->user   = User::factory()->create();
        $existingLink = PatreonUserLink::factory()->create(['user_id' => $this->user->id]);
        $this->user->update(['patreon_user_link_id' => $existingLink->id]);
        PatreonUserBenefit::create([
            'patreon_user_link_id' => $existingLink->id,
            'patreon_benefit_id'   => PatreonBenefit::ALL[PatreonBenefit::AD_FREE],
        ]);

        return $existingLink;
    }

    private function createLinkWithPatronEmail(User $user): PatreonUserLink
    {
        $patreonUserLink = PatreonUserLink::factory()->create(['user_id' => $user->id, 'email' => self::PATRON_EMAIL]);
        $user->update(['patreon_user_link_id' => $patreonUserLink->id]);

        return $patreonUserLink;
    }

    private function assertExistingLinkIsIntact(PatreonUserLink $existingLink): void
    {
        $this->assertSame(
            [$existingLink->id],
            PatreonUserLink::query()->where('user_id', $this->user()->id)->pluck('id')->all(),
        );
        $this->assertDatabaseHas('users', ['id' => $this->user()->id, 'patreon_user_link_id' => $existingLink->id]);
        $this->assertDatabaseHas('patreon_user_benefits', [
            'patreon_user_link_id' => $existingLink->id,
            'patreon_benefit_id'   => PatreonBenefit::ALL[PatreonBenefit::AD_FREE],
        ]);
    }

    /**
     * A membership as getIdentity() hands it back - with the user's email already copied onto it.
     *
     * @return array<string, mixed>
     */
    private function member(string $memberId, string $campaignId, string $tierId): array
    {
        return [
            'id'            => $memberId,
            'type'          => 'member',
            'attributes'    => ['email' => self::PATRON_EMAIL, 'patron_status' => 'active_patron'],
            'relationships' => [
                'campaign'                 => ['data' => ['id' => $campaignId, 'type' => 'campaign']],
                'currently_entitled_tiers' => ['data' => [['id' => $tierId, 'type' => 'tier']]],
            ],
        ];
    }

    private function user(): User
    {
        $this->assertNotNull($this->user);

        return $this->user;
    }
}
