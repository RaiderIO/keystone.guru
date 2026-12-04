<?php

namespace App\Service\Patreon\Logging;

use App\Logging\StructuredLogging;
use App\Service\Patreon\Dtos\LinkToUserIdResult;
use Exception;
use Illuminate\Support\Arr;

class PatreonServiceLogging extends StructuredLogging implements PatreonServiceLoggingInterface
{
    public function loadCampaignBenefitsAdminUserNull(): void
    {
        $this->error(__METHOD__);
    }

    public function loadCampaignBenefitsStart(): void
    {
        $this->start(__METHOD__);
    }

    /**
     * @param array<string, mixed> $tiersAndBenefitsResponse
     */
    public function loadCampaignBenefitsRetrieveTiersErrors(array $tiersAndBenefitsResponse): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    /**
     * @param array<string, mixed> $tiersAndBenefitsResponse
     */
    public function loadCampaignBenefitsRetrieveTiersIncludedNotSet(array $tiersAndBenefitsResponse): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    public function loadCampaignBenefitsEnd(): void
    {
        $this->end(__METHOD__);
    }

    public function loadCampaignTiersAdminUserNull(): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    public function loadCampaignTiersStart(): void
    {
        $this->start(__METHOD__);
    }

    /**
     * @param array<string, mixed> $tiersAndBenefitsResponse
     */
    public function loadCampaignTiersRetrieveTiersAndBenefitsErrors(array $tiersAndBenefitsResponse): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    /**
     * @param array<string, mixed> $tiersAndBenefitsResponse
     */
    public function loadCampaignTiersRetrieveMembersIncludedNotSet(array $tiersAndBenefitsResponse): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    public function loadCampaignTiersEnd(): void
    {
        $this->end(__METHOD__);
    }

    public function loadCampaignMembersAdminUserNull(): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    public function loadCampaignMembersStart(): void
    {
        $this->start(__METHOD__);
    }

    /**
     * @param array<string, mixed> $membersResponse
     */
    public function loadCampaignTiersRetrieveMembersErrors(array $membersResponse): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    /**
     * @param array<string, mixed> $membersResponse
     */
    public function loadCampaignTiersRetrieveMembersDataNotSet(array $membersResponse): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    public function loadCampaignMembersEnd(): void
    {
        $this->end(__METHOD__);
    }

    public function applyPaidBenefitsForMemberEmptyMemberEmail(): void
    {
        $this->info(__METHOD__, get_defined_vars());
    }

    public function applyPaidBenefitsForMemberStart(string $memberId): void
    {
        $this->start(__METHOD__, get_defined_vars());
    }

    public function applyPaidBenefitsForMemberCannotFindPatreonData(): void
    {
        $this->debug(__METHOD__, get_defined_vars());
    }

    public function applyPaidBenefitsForMemberCannotFindUserForPatreonUserLink(): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    public function applyPaidBenefitsForMemberUserManuallyAssignedAllBenefits(): void
    {
        $this->debug(__METHOD__, get_defined_vars());
    }

    public function applyPaidBenefitsForMemberRemovedAllBenefits(): void
    {
        $this->info(__METHOD__, get_defined_vars());
    }

    public function applyPaidBenefitsAddedPatreonBenefit(string $benefit, ?string $email): void
    {
        $this->info(__METHOD__, get_defined_vars());
    }

    public function applyPaidBenefitsRevokedPatreonBenefit(string $removedBenefit, ?string $email): void
    {
        $this->info(__METHOD__, get_defined_vars());
    }

    /**
     * Below error on purpose: a perk added on patreon.com before the site knows it is expected, and error would
     * page through Discord and Sentry for every member on every hourly sync.
     *
     * @param array<int, string> $benefits
     */
    public function applyPaidBenefitsForMemberUnknownPatreonBenefits(array $benefits, ?string $email): void
    {
        $this->notice(__METHOD__, get_defined_vars());
    }

    /**
     * Error level on purpose: the member is skipped entirely, and error is the only level that reaches
     * Discord and Sentry.
     *
     * @param array<int, string> $tierIds
     */
    public function applyPaidBenefitsForMemberUnknownPatreonTiers(array $tierIds, string $email): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    public function applyPaidBenefitsForMemberEnd(): void
    {
        $this->end(__METHOD__);
    }

    public function linkToUserAccountStart(int $id, string $redirectUri): void
    {
        $this->start(__METHOD__, get_defined_vars());
    }

    /**
     * @param array<string, mixed> $tokens
     */
    public function linkToUserAccountTokens(array $tokens): void
    {
        $this->debug(__METHOD__, [
            'tokens' => Arr::except($tokens, ['access_token', 'refresh_token']),
        ]);
    }

    public function linkToUserAccountAdminUser(): void
    {
        $this->debug(__METHOD__);
    }

    /**
     * @param array<string, mixed>|null $identityResponse
     */
    public function linkToUserAccountIdentityResponse(?array $identityResponse): void
    {
        $this->debug(__METHOD__, get_defined_vars());
    }

    /**
     * @param array<int, mixed> $errors
     */
    public function linkToUserAccountIdentityError(array $errors): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    public function linkToUserAccountIdentityEmailNotSet(): void
    {
        $this->error(__METHOD__);
    }

    public function linkToUserAccountNotAMemberOfCampaign(): void
    {
        $this->info(__METHOD__);
    }

    public function linkToUserAccountSessionExpired(): void
    {
        $this->info(__METHOD__);
    }

    public function linkToUserAccountException(Exception $e): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    public function linkToUserAccountEnd(LinkToUserIdResult $result): void
    {
        $this->end(__METHOD__, get_defined_vars());
    }

    public function loadAdminUserIsCached(int $id): void
    {
        $this->debug(__METHOD__, get_defined_vars());
    }

    public function loadAdminUserStart(): void
    {
        $this->start(__METHOD__);
    }

    public function loadAdminUserAdminUserNotFound(): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    public function loadAdminUserPatreonUserLinkNotSet(): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    public function loadAdminUserTokenExpired(): void
    {
        $this->debug(__METHOD__, get_defined_vars());
    }

    /**
     * @param array<string, mixed> $errors
     */
    public function loadAdminUserTokenRefreshError(array $errors): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    /**
     * @param array<string, mixed> $tokens
     */
    public function loadAdminUserAccessTokenNotSet(array $tokens): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    /**
     * @param array<string, mixed> $tokens
     */
    public function loadAdminUserRefreshTokenNotSet(array $tokens): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    /**
     * @param array<string, mixed> $tokens
     */
    public function loadAdminUserExpiresInNotSet(array $tokens): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    public function loadAdminUserUpdatedTokenSuccessfully(string $expiresAt): void
    {
        $this->debug(__METHOD__, get_defined_vars());
    }

    public function loadAdminUserEnd(): void
    {
        $this->end(__METHOD__);
    }

    public function createPatreonUserLinkSuccessful(int $userId, int $patreonUserLinkId): void
    {
        $this->info(__METHOD__, get_defined_vars());
    }

    public function grantAllBenefits(int $userId, int $grantedByUserId, string $reason): void
    {
        $this->info(__METHOD__, get_defined_vars());
    }

    public function revokeManualGrant(int $userId, int $revokedByUserId, int $revokedGrants): void
    {
        $this->info(__METHOD__, get_defined_vars());
    }

    public function revokeManualGrantDeletedFabricatedLink(int $userId, int $revokedByUserId): void
    {
        $this->info(__METHOD__, get_defined_vars());
    }
}
