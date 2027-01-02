<?php

namespace Tests\Feature\Console\Commands\Scheduler\Patreon;

use App\Console\Commands\Scheduler\Patreon\RefreshMembershipStatus;
use App\Models\Patreon\PatreonBenefit;
use App\Models\Patreon\PatreonSyncRun;
use App\Models\Patreon\PatreonUserBenefit;
use App\Models\Patreon\PatreonUserLink;
use App\Models\User;
use App\Repositories\Interfaces\Patreon\PatreonManualGrantRepositoryInterface;
use App\Service\Patreon\Dtos\ApplyPaidBenefitsForMemberResult;
use App\Service\Patreon\Dtos\PatreonCampaignMembers;
use App\Service\Patreon\Logging\PatreonServiceLoggingInterface;
use App\Service\Patreon\PatreonApiServiceInterface;
use App\Service\Patreon\PatreonClient;
use App\Service\Patreon\PatreonService;
use App\Service\Patreon\PatreonServiceInterface;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Contracts\Debug\ExceptionHandler;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\Fixtures\Traits\StallsHttpConnections;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('Scheduler')]
#[Group('Patreon')]
#[Group(Tier::FULL)]
final class RefreshMembershipStatusTest extends PublicTestCase
{
    use StallsHttpConnections;

    private int $lastPatreonSyncRunIdBeforeTheTest;

    /** @var array<int, PatreonUserLink> */
    private array $createdLinks = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->lastPatreonSyncRunIdBeforeTheTest = (int)PatreonSyncRun::query()->max('id');
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            // Every run of the command under test writes one of these
            PatreonSyncRun::query()->where('id', '>', $this->lastPatreonSyncRunIdBeforeTheTest)->delete();

            foreach ($this->createdLinks as $patreonUserLink) {
                PatreonUserBenefit::query()->where('patreon_user_link_id', $patreonUserLink->id)->delete();
                $patreonUserLink->delete();
                User::query()->whereKey($patreonUserLink->user_id)->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    #[TestWith(['loadCampaignBenefits', 'Unable to load the campaign benefits'])]
    #[TestWith(['loadCampaignTiers', 'Unable to load the campaign tiers'])]
    #[TestWith(['loadCampaignMembers', 'Unable to load the campaign members'])]
    public function handle_givenAFailingLoad_returnsFailureAndNamesTheFailingLoad(string $failingMethod, string $expectedOutput): void
    {
        // Arrange
        $patreonService = $this->createMockPublic(PatreonServiceInterface::class);
        foreach (['loadCampaignBenefits', 'loadCampaignTiers', 'loadCampaignMembers'] as $method) {
            $patreonService->method($method)->willReturn(
                $method === $failingMethod ? null : ($method === 'loadCampaignMembers' ? new PatreonCampaignMembers([], 1, 0, truncated: false) : []),
            );
        }
        $patreonService->expects($this->never())->method('applyPaidBenefitsForMember');
        $this->app->instance(PatreonServiceInterface::class, $patreonService);

        // Act & Assert
        $this->artisan(RefreshMembershipStatus::class)
            ->expectsOutputToContain($expectedOutput)
            ->assertExitCode(Command::FAILURE);
    }

    #[Test]
    public function handle_givenAMemberThatThrows_reportsItAndKeepsUpdatingTheRemainingMembers(): void
    {
        // Arrange
        $exception = new RuntimeException('Undefined array key "some-new-benefit"');

        $exceptionHandler = $this->createMockPublic(ExceptionHandler::class);
        $exceptionHandler->expects($this->once())
            ->method('report')
            ->with($exception);
        $this->app->instance(ExceptionHandler::class, $exceptionHandler);

        $members = [
            ['id' => 'member-1', 'type' => 'member'],
            ['id' => 'member-2', 'type' => 'member'],
            ['id' => 'member-3', 'type' => 'member'],
        ];

        $patreonService = $this->createMockPublic(PatreonServiceInterface::class);
        $patreonService->method('loadCampaignBenefits')->willReturn([]);
        $patreonService->method('loadCampaignTiers')->willReturn([]);
        $patreonService->method('loadCampaignMembers')->willReturn(new PatreonCampaignMembers($members, 1, count($members), truncated: false));
        $patreonService->expects($this->exactly(count($members)))
            ->method('applyPaidBenefitsForMember')
            ->willReturnCallback(static function (array $campaignBenefits, array $campaignTiers, array $member) use ($exception): ApplyPaidBenefitsForMemberResult {
                if ($member['id'] === 'member-2') {
                    throw $exception;
                }

                return ApplyPaidBenefitsForMemberResult::Applied;
            });
        $this->app->instance(PatreonServiceInterface::class, $patreonService);

        // Act & Assert
        $this->artisan(RefreshMembershipStatus::class)
            ->expectsOutputToContain('Updated memberships of 2 users')
            ->expectsOutputToContain('member-2')
            ->assertExitCode(Command::FAILURE);
    }

    #[Test]
    public function handle_givenAllMembersApplySuccessfully_returnsSuccess(): void
    {
        // Arrange
        $members = [
            ['id' => 'member-1', 'type' => 'member'],
            ['id' => 'member-2', 'type' => 'member'],
        ];

        $patreonService = $this->createMockPublic(PatreonServiceInterface::class);
        $patreonService->method('loadCampaignBenefits')->willReturn([]);
        $patreonService->method('loadCampaignTiers')->willReturn([]);
        $patreonService->method('loadCampaignMembers')->willReturn(new PatreonCampaignMembers($members, 1, count($members), truncated: false));
        $patreonService->expects($this->exactly(count($members)))
            ->method('applyPaidBenefitsForMember')
            ->willReturn(ApplyPaidBenefitsForMemberResult::Applied);
        $this->app->instance(PatreonServiceInterface::class, $patreonService);

        // Act & Assert
        $this->artisan(RefreshMembershipStatus::class)
            ->expectsOutputToContain('Updated memberships of 2 users')
            ->assertExitCode(Command::SUCCESS);
    }

    #[Test]
    public function handle_givenAMemberWithUnknownBenefits_countsItAsUpdatedAndReturnsSuccess(): void
    {
        // Arrange - a perk added on patreon.com before the site knows it must not turn the hourly sync red
        $members = [
            ['id' => 'member-1', 'type' => 'member'],
            ['id' => 'member-2', 'type' => 'member'],
        ];

        $patreonService = $this->createStubPublic(PatreonServiceInterface::class);
        $patreonService->method('loadCampaignBenefits')->willReturn([]);
        $patreonService->method('loadCampaignTiers')->willReturn([]);
        $patreonService->method('loadCampaignMembers')->willReturn(new PatreonCampaignMembers($members, 1, count($members), truncated: false));
        $patreonService->method('applyPaidBenefitsForMember')
            ->willReturnCallback(static fn(array $campaignBenefits, array $campaignTiers, array $member) => $member['id'] === 'member-2'
                ? ApplyPaidBenefitsForMemberResult::UnknownBenefits
                : ApplyPaidBenefitsForMemberResult::Applied);
        $this->app->instance(PatreonServiceInterface::class, $patreonService);

        // Act & Assert
        $this->artisan(RefreshMembershipStatus::class)
            ->expectsOutputToContain('Updated memberships of 2 users')
            ->assertExitCode(Command::SUCCESS);

        /** @var PatreonSyncRun $syncRun */
        $syncRun = PatreonSyncRun::query()->latest('id')->firstOrFail();
        $this->assertSame(1, $syncRun->members_unknown_benefits);
        $this->assertSame(0, $syncRun->members_failed);
    }

    #[Test]
    public function handle_givenACampaignTierCarryingAnUnknownBenefitTitle_syncsEveryMember(): void
    {
        // Arrange - only the campaign loaders are replaced, so every member goes through the real sync
        $campaignBenefits = [
            ['id' => '10', 'type' => 'benefit', 'attributes' => ['title' => PatreonBenefit::AD_FREE]],
            ['id' => '11', 'type' => 'benefit', 'attributes' => ['title' => 'a-perk-the-site-does-not-know-yet']],
        ];
        $campaignTiers = [
            ['id' => '1', 'type' => 'tier', 'relationships' => ['benefits' => ['data' => [['id' => '10']]]]],
            ['id' => '2', 'type' => 'tier', 'relationships' => ['benefits' => ['data' => [['id' => '10'], ['id' => '11']]]]],
        ];

        $downgradedLink          = $this->createLinkedUser();
        $unknownBenefitLink      = $this->createLinkedUser();
        $afterUnknownBenefitLink = $this->createLinkedUser();
        PatreonUserBenefit::create([
            'patreon_user_link_id' => $downgradedLink->id,
            'patreon_benefit_id'   => PatreonBenefit::ALL[PatreonBenefit::ANIMATED_POLYLINES],
        ]);

        $members = [
            $this->campaignMember($downgradedLink->email, '1'),
            $this->campaignMember($unknownBenefitLink->email, '2'),
            $this->campaignMember($afterUnknownBenefitLink->email, '1'),
        ];

        $patreonService = $this->getStubBuilderPublic(PatreonService::class)
            ->setConstructorArgs([
                $this->createStubPublic(PatreonApiServiceInterface::class),
                app(PatreonManualGrantRepositoryInterface::class),
                $this->createStubPublic(PatreonServiceLoggingInterface::class),
            ])
            ->onlyMethods(['loadCampaignBenefits', 'loadCampaignTiers', 'loadCampaignMembers'])
            ->getStub();
        $patreonService->method('loadCampaignBenefits')->willReturn($campaignBenefits);
        $patreonService->method('loadCampaignTiers')->willReturn($campaignTiers);
        $patreonService->method('loadCampaignMembers')->willReturn(new PatreonCampaignMembers($members, 1, count($members), truncated: false));
        $this->app->instance(PatreonServiceInterface::class, $patreonService);

        // Act
        $this->artisan(RefreshMembershipStatus::class)->assertExitCode(Command::SUCCESS);

        // Assert
        foreach ([$downgradedLink, $unknownBenefitLink, $afterUnknownBenefitLink] as $patreonUserLink) {
            $this->assertSame(
                [PatreonBenefit::ALL[PatreonBenefit::AD_FREE]],
                PatreonUserBenefit::query()->where('patreon_user_link_id', $patreonUserLink->id)->pluck('patreon_benefit_id')->all(),
            );
        }

        /** @var PatreonSyncRun $syncRun */
        $syncRun = PatreonSyncRun::query()->latest('id')->firstOrFail();
        $this->assertSame(2, $syncRun->members_applied);
        $this->assertSame(1, $syncRun->members_unknown_benefits);
        $this->assertSame(0, $syncRun->members_failed);
    }

    #[Test]
    public function handle_givenAMemberWithoutALinkedAccount_countsItAsUpdatedAndReturnsSuccess(): void
    {
        // Arrange - by far the most common outcome, and not something to alert on
        $members = [
            ['id' => 'member-1', 'type' => 'member'],
            ['id' => 'member-2', 'type' => 'member'],
        ];

        $patreonService = $this->createStubPublic(PatreonServiceInterface::class);
        $patreonService->method('loadCampaignBenefits')->willReturn([]);
        $patreonService->method('loadCampaignTiers')->willReturn([]);
        $patreonService->method('loadCampaignMembers')->willReturn(new PatreonCampaignMembers($members, 1, count($members), truncated: false));
        $patreonService->method('applyPaidBenefitsForMember')
            ->willReturn(ApplyPaidBenefitsForMemberResult::MemberNotLinked);
        $this->app->instance(PatreonServiceInterface::class, $patreonService);

        // Act & Assert
        $this->artisan(RefreshMembershipStatus::class)
            ->assertExitCode(Command::SUCCESS);
    }

    #[Test]
    public function handle_givenMoreFailingMembersThanTheReportCap_reportsOnlyTheCappedAmount(): void
    {
        // Arrange - a systemic failure throws on every member, which must not write the same stack trace
        // to the log once per member
        $members = array_map(static fn(int $index) => ['id' => sprintf('member-%d', $index), 'type' => 'member'], range(1, 10));

        $exceptionHandler = $this->createMockPublic(ExceptionHandler::class);
        $exceptionHandler->expects($this->exactly(3))
            ->method('report');
        $this->app->instance(ExceptionHandler::class, $exceptionHandler);

        $patreonService = $this->createMockPublic(PatreonServiceInterface::class);
        $patreonService->method('loadCampaignBenefits')->willReturn([]);
        $patreonService->method('loadCampaignTiers')->willReturn([]);
        $patreonService->method('loadCampaignMembers')->willReturn(new PatreonCampaignMembers($members, 1, count($members), truncated: false));
        $patreonService->expects($this->exactly(count($members)))
            ->method('applyPaidBenefitsForMember')
            ->willThrowException(new RuntimeException('Everything is broken'));
        $this->app->instance(PatreonServiceInterface::class, $patreonService);

        // Act & Assert
        $this->artisan(RefreshMembershipStatus::class)
            ->expectsOutputToContain('Updated memberships of 0 users')
            ->assertExitCode(Command::FAILURE);
    }

    #[Test]
    public function handle_givenASuccessfulRun_recordsWhatItFetchedAndDecided(): void
    {
        // Arrange - the run row is the only trace of a sync that survives outside the container, so a
        // successful run that saw only half the campaign has to be visible in it afterwards (#4373)
        $members = [
            ['id' => 'member-1', 'type' => 'member'],
            ['id' => 'member-2', 'type' => 'member'],
            ['id' => 'member-3', 'type' => 'member'],
        ];

        $patreonService = $this->createStubPublic(PatreonServiceInterface::class);
        $patreonService->method('loadCampaignBenefits')->willReturn([]);
        $patreonService->method('loadCampaignTiers')->willReturn([]);
        $patreonService->method('loadCampaignMembers')->willReturn(new PatreonCampaignMembers($members, 4, count($members), truncated: false));
        $patreonService->method('applyPaidBenefitsForMember')
            ->willReturnCallback(static fn(array $campaignBenefits, array $campaignTiers, array $member) => $member['id'] === 'member-3'
                ? ApplyPaidBenefitsForMemberResult::MemberNotLinked
                : ApplyPaidBenefitsForMemberResult::Applied);
        $this->app->instance(PatreonServiceInterface::class, $patreonService);

        // Act
        $this->artisan(RefreshMembershipStatus::class)->assertExitCode(Command::SUCCESS);

        // Assert
        /** @var PatreonSyncRun $syncRun */
        $syncRun = PatreonSyncRun::query()->latest('id')->firstOrFail();
        $this->assertSame(4, $syncRun->pages_fetched);
        $this->assertSame(3, $syncRun->members_fetched);
        $this->assertSame(2, $syncRun->members_applied);
        $this->assertSame(1, $syncRun->members_not_linked);
        $this->assertSame(0, $syncRun->members_failed);
        $this->assertTrue($syncRun->successful);
        $this->assertFalse($syncRun->truncated);
        $this->assertNotNull($syncRun->finished_at);
    }

    #[Test]
    public function handle_givenATruncatedMemberFetch_recordsHowFarItGotAndAppliesNothing(): void
    {
        // Arrange - the fetch died on page 5 having collected 400 members. None of them may be applied
        // (every member it never saw would read as a cancellation), but the run row has to say where it
        // stopped - a failure after 400 members and one on the very first request are different problems
        $patreonService = $this->createMockPublic(PatreonServiceInterface::class);
        $patreonService->method('loadCampaignBenefits')->willReturn([]);
        $patreonService->method('loadCampaignTiers')->willReturn([]);
        $patreonService->method('loadCampaignMembers')->willReturn(new PatreonCampaignMembers([], 5, 400, truncated: true));
        $patreonService->expects($this->never())->method('applyPaidBenefitsForMember');
        $this->app->instance(PatreonServiceInterface::class, $patreonService);

        // Act
        $this->artisan(RefreshMembershipStatus::class)->assertExitCode(Command::FAILURE);

        // Assert
        /** @var PatreonSyncRun $syncRun */
        $syncRun = PatreonSyncRun::query()->latest('id')->firstOrFail();
        $this->assertTrue($syncRun->truncated);
        $this->assertFalse($syncRun->successful);
        $this->assertSame(5, $syncRun->pages_fetched);
        $this->assertSame(400, $syncRun->members_fetched);
        $this->assertSame('Unable to load the campaign members', $syncRun->failure_reason);
    }

    #[Test]
    public function handle_givenPatreonDoesNotAnswer_failsAfterOneTimeoutAndKeepsEveryBenefit(): void
    {
        // Arrange
        $patronLink = $this->createLinkedUserWithBenefit();
        config([
            'keystoneguru.patreon.api_url' => $this->openStalledServer(),
            'keystoneguru.patreon.timeout' => 0.3,
        ]);

        // Act
        $this->withLinkedAdmin(fn() => $this->artisan(RefreshMembershipStatus::class)->assertExitCode(Command::FAILURE));

        // Assert
        $syncRun = PatreonSyncRun::query()->latest('id')->firstOrFail();
        $this->assertFalse($syncRun->successful);
        $this->assertSame('Unable to load the campaign benefits', $syncRun->failure_reason);
        $this->assertNotNull($syncRun->finished_at);
        $this->assertSame(1, $this->countStalledConnections());
        $this->assertSame(1, PatreonUserBenefit::query()->where('patreon_user_link_id', $patronLink->id)->count());
    }

    #[Test]
    public function handle_givenAnExpiredAdminToken_waitsLongerForTheNewOneAndSyncsWithIt(): void
    {
        // Arrange
        $patreonClient = $this->createMockPublic(PatreonClient::class);
        $patreonClient->expects($this->once())
            ->method('getTokensFromRefreshToken')
            ->with('admin-refresh-token', 60)
            ->willReturn(['access_token' => 'new-access-token', 'refresh_token' => 'new-refresh-token', 'expires_in' => 3600]);
        $patreonClient->method('get')->willReturnCallback(static fn(string $accessToken, string $path): array => match (true) {
            $accessToken !== 'new-access-token' => ['errors' => [['detail' => 'Unauthorized']]],
            str_contains($path, '/members')     => ['data' => []],
            default                             => ['data' => ['id' => '1', 'type' => 'campaign'], 'included' => []],
        });
        $this->app->instance(PatreonClient::class, $patreonClient);

        // Act & Assert
        $this->withLinkedAdmin(function (PatreonUserLink $adminLink): void {
            $this->artisan(RefreshMembershipStatus::class)->assertExitCode(Command::SUCCESS);

            $this->assertSame('new-refresh-token', $adminLink->refresh()->refresh_token);
        }, isTokenExpired: true);
    }

    #[Test]
    public function handle_givenNoAnswerForTheAdminToken_failsWithoutTryingAgainAndKeepsEveryBenefit(): void
    {
        // Arrange
        $patronLink    = $this->createLinkedUserWithBenefit();
        $patreonClient = $this->createMockPublic(PatreonClient::class);
        $patreonClient->expects($this->once())->method('getTokensFromRefreshToken')->willReturn(false);
        $patreonClient->expects($this->never())->method('get');
        $this->app->instance(PatreonClient::class, $patreonClient);

        // Act
        $this->withLinkedAdmin(
            fn() => $this->artisan(RefreshMembershipStatus::class)->assertExitCode(Command::FAILURE),
            isTokenExpired: true,
        );

        // Assert
        $this->assertFalse(PatreonSyncRun::query()->latest('id')->firstOrFail()->successful);
        $this->assertSame(1, PatreonUserBenefit::query()->where('patreon_user_link_id', $patronLink->id)->count());
    }

    #[Test]
    public function handle_givenNoAnswerForTheSecondMembersPage_recordsATruncatedRunAndKeepsEveryBenefit(): void
    {
        // Arrange - the first page holds the patron without a tier, which on its own revokes everything they have
        $patronLink = $this->createLinkedUserWithBenefit();
        $firstPage  = [
            'data'  => [['id' => 'member-1', 'type' => 'member', 'attributes' => ['email' => $patronLink->email]]],
            'links' => ['next' => 'https://patreon.test/next'],
            'meta'  => ['pagination' => ['cursors' => ['next' => 'cursor-2']]],
        ];
        $patreonClient = $this->createStubPublic(PatreonClient::class);
        $patreonClient->method('get')->willReturnCallback(static fn(string $accessToken, string $path): array|false => match (true) {
            !str_contains($path, '/members') => ['data' => ['id' => '1', 'type' => 'campaign'], 'included' => []],
            !str_contains($path, 'cursor')   => $firstPage,
            default                          => false,
        });
        $this->app->instance(PatreonClient::class, $patreonClient);

        // Act
        $this->withLinkedAdmin(fn() => $this->artisan(RefreshMembershipStatus::class)->assertExitCode(Command::FAILURE));

        // Assert
        $syncRun = PatreonSyncRun::query()->latest('id')->firstOrFail();
        $this->assertFalse($syncRun->successful);
        $this->assertTrue($syncRun->truncated);
        $this->assertSame(2, $syncRun->pages_fetched);
        $this->assertSame(1, PatreonUserBenefit::query()->where('patreon_user_link_id', $patronLink->id)->count());
    }

    #[Test]
    public function handle_givenMembersThatCannotBeLoadedAtAll_recordsTheRunAsFailed(): void
    {
        // Arrange - null means the fetch could not even be attempted (no usable admin token)
        $patreonService = $this->createStubPublic(PatreonServiceInterface::class);
        $patreonService->method('loadCampaignBenefits')->willReturn([]);
        $patreonService->method('loadCampaignTiers')->willReturn([]);
        $patreonService->method('loadCampaignMembers')->willReturn(null);
        $this->app->instance(PatreonServiceInterface::class, $patreonService);

        // Act
        $this->artisan(RefreshMembershipStatus::class)->assertExitCode(Command::FAILURE);

        // Assert
        /** @var PatreonSyncRun $syncRun */
        $syncRun = PatreonSyncRun::query()->latest('id')->firstOrFail();
        $this->assertFalse($syncRun->truncated);
        $this->assertFalse($syncRun->successful);
        $this->assertSame(0, $syncRun->members_fetched);
    }

    #[Test]
    public function handle_givenAMemberWithUnknownTiers_returnsFailureAndRecordsIt(): void
    {
        // Arrange
        $members = [['id' => 'member-1', 'type' => 'member']];

        $patreonService = $this->createStubPublic(PatreonServiceInterface::class);
        $patreonService->method('loadCampaignBenefits')->willReturn([]);
        $patreonService->method('loadCampaignTiers')->willReturn([]);
        $patreonService->method('loadCampaignMembers')->willReturn(new PatreonCampaignMembers($members, 1, count($members), truncated: false));
        $patreonService->method('applyPaidBenefitsForMember')
            ->willReturn(ApplyPaidBenefitsForMemberResult::UnknownTiers);
        $this->app->instance(PatreonServiceInterface::class, $patreonService);

        // Act & Assert - it must not go quiet: the member kept their benefits, but nobody synced them
        $this->artisan(RefreshMembershipStatus::class)
            ->expectsOutputToContain('member-1')
            ->assertExitCode(Command::FAILURE);

        /** @var PatreonSyncRun $syncRun */
        $syncRun = PatreonSyncRun::query()->latest('id')->firstOrFail();
        $this->assertSame(1, $syncRun->members_unknown_tiers);
    }

    #[Test]
    public function handle_givenFailingMembers_recordsWhichMembersFailedInTheRun(): void
    {
        // Arrange
        $members = [
            ['id' => 'member-1', 'type' => 'member'],
            ['id' => 'member-2', 'type' => 'member'],
            ['id' => 'member-3', 'type' => 'member'],
        ];

        $exceptionHandler = $this->createStubPublic(ExceptionHandler::class);
        $this->app->instance(ExceptionHandler::class, $exceptionHandler);

        $patreonService = $this->createStubPublic(PatreonServiceInterface::class);
        $patreonService->method('loadCampaignBenefits')->willReturn([]);
        $patreonService->method('loadCampaignTiers')->willReturn([]);
        $patreonService->method('loadCampaignMembers')->willReturn(new PatreonCampaignMembers($members, 1, count($members), truncated: false));
        $patreonService->method('applyPaidBenefitsForMember')
            ->willReturnCallback(static fn(array $campaignBenefits, array $campaignTiers, array $member) => match ($member['id']) {
                'member-1' => ApplyPaidBenefitsForMemberResult::Applied,
                'member-2' => ApplyPaidBenefitsForMemberResult::UnknownBenefits,
                default    => throw new RuntimeException('Everything is broken'),
            });
        $this->app->instance(PatreonServiceInterface::class, $patreonService);

        // Act
        $this->artisan(RefreshMembershipStatus::class)->assertExitCode(Command::FAILURE);

        // Assert
        /** @var PatreonSyncRun $syncRun */
        $syncRun = PatreonSyncRun::query()->latest('id')->firstOrFail();
        $this->assertSame(1, $syncRun->members_applied);
        $this->assertSame(1, $syncRun->members_unknown_benefits);
        $this->assertSame(1, $syncRun->members_failed);
        $this->assertFalse($syncRun->successful);
        $this->assertNotNull($syncRun->finished_at);
        $this->assertSame('Unable to update the memberships of 1 member(s): member-3', $syncRun->failure_reason);
    }

    #[Test]
    public function handle_givenMoreFailingMembersThanTheFailureReasonHolds_recordsTheRunWithATruncatedReason(): void
    {
        // Arrange - every member id lands in the reason, which outgrows the 255 characters of its column
        $members = [];
        for ($i = 1; $i <= 40; $i++) {
            $members[] = ['id' => sprintf('member-%d', $i), 'type' => 'member'];
        }

        $patreonService = $this->createStubPublic(PatreonServiceInterface::class);
        $patreonService->method('loadCampaignBenefits')->willReturn([]);
        $patreonService->method('loadCampaignTiers')->willReturn([]);
        $patreonService->method('loadCampaignMembers')->willReturn(new PatreonCampaignMembers($members, 1, count($members), truncated: false));
        $patreonService->method('applyPaidBenefitsForMember')
            ->willReturn(ApplyPaidBenefitsForMemberResult::UnknownTiers);
        $this->app->instance(PatreonServiceInterface::class, $patreonService);

        // Act
        $this->artisan(RefreshMembershipStatus::class)->assertExitCode(Command::FAILURE);

        // Assert
        /** @var PatreonSyncRun $syncRun */
        $syncRun = PatreonSyncRun::query()->latest('id')->firstOrFail();
        $this->assertSame(40, $syncRun->members_failed);
        $this->assertNotNull($syncRun->finished_at);
        $this->assertNotNull($syncRun->failure_reason);
        $this->assertSame(255, mb_strlen($syncRun->failure_reason));
        $this->assertStringStartsWith('Unable to update the memberships of 40 member(s): member-1, member-2, ', $syncRun->failure_reason);
    }

    #[Test]
    public function handle_givenALoadThatThrows_closesTheRunAsInterrupted(): void
    {
        // Arrange
        $exceptionHandler = $this->createStubPublic(ExceptionHandler::class);
        $this->app->instance(ExceptionHandler::class, $exceptionHandler);

        $patreonService = $this->createMockPublic(PatreonServiceInterface::class);
        $patreonService->method('loadCampaignBenefits')->willReturn([]);
        $patreonService->method('loadCampaignTiers')->willThrowException(new RuntimeException('Patreon is down'));
        $patreonService->expects($this->never())->method('loadCampaignMembers');
        $this->app->instance(PatreonServiceInterface::class, $patreonService);

        // Act
        $this->artisan(RefreshMembershipStatus::class)->assertExitCode(Command::FAILURE);

        // Assert
        /** @var PatreonSyncRun $syncRun */
        $syncRun = PatreonSyncRun::query()->latest('id')->firstOrFail();
        $this->assertFalse($syncRun->successful);
        $this->assertNotNull($syncRun->finished_at);
        $this->assertSame('The run was interrupted by an unexpected error', $syncRun->failure_reason);
    }

    private function createLinkedUser(): PatreonUserLink
    {
        $user            = User::factory()->create();
        $patreonUserLink = PatreonUserLink::factory()->create(['user_id' => $user->id]);
        $user->update(['patreon_user_link_id' => $patreonUserLink->id]);

        $this->createdLinks[] = $patreonUserLink;

        return $patreonUserLink;
    }

    private function createLinkedUserWithBenefit(): PatreonUserLink
    {
        $patreonUserLink = $this->createLinkedUser();
        PatreonUserBenefit::create([
            'patreon_user_link_id' => $patreonUserLink->id,
            'patreon_benefit_id'   => PatreonBenefit::ALL[PatreonBenefit::AD_FREE],
        ]);

        return $patreonUserLink;
    }

    /**
     * Runs the callback with a Patreon link on the admin user, whose token every campaign request is sent with.
     */
    private function withLinkedAdmin(Closure $callback, bool $isTokenExpired = false): void
    {
        $admin          = User::findOrFail(1);
        $previousLinkId = $admin->patreon_user_link_id;
        $adminLink      = PatreonUserLink::factory()->create([
            'user_id'       => $admin->id,
            'refresh_token' => 'admin-refresh-token',
            'expires_at'    => $isTokenExpired ? now()->subDay() : now()->addDay(),
        ]);

        try {
            $admin->update(['patreon_user_link_id' => $adminLink->id]);
            $callback($adminLink);
        } finally {
            $admin->update(['patreon_user_link_id' => $previousLinkId]);
            PatreonUserLink::query()->whereKey($adminLink->id)->delete();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function campaignMember(string $email, string $entitledTierId): array
    {
        return [
            'id'            => sprintf('member-%s', $email),
            'type'          => 'member',
            'attributes'    => ['email' => $email],
            'relationships' => ['currently_entitled_tiers' => ['data' => [['id' => $entitledTierId, 'type' => 'tier']]]],
        ];
    }
}
