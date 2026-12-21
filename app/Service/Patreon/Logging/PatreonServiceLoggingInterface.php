<?php

namespace App\Service\Patreon\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use App\Service\Patreon\Dtos\LinkToUserIdResult;
use Monolog\Level;

/**
 * @method void loadCampaignBenefitsAdminUserNull()
 * @method void loadCampaignBenefitsStart()
 * @method void loadCampaignBenefitsRetrieveTiersErrors(array<string, mixed> $tiersAndBenefitsResponse)
 * @method void loadCampaignBenefitsRetrieveTiersIncludedNotSet(array<string, mixed> $tiersAndBenefitsResponse)
 * @method void loadCampaignBenefitsEnd()
 * @method void loadCampaignTiersAdminUserNull()
 * @method void loadCampaignTiersStart()
 * @method void loadCampaignTiersRetrieveTiersAndBenefitsErrors(array<string, mixed> $tiersAndBenefitsResponse)
 * @method void loadCampaignTiersRetrieveMembersIncludedNotSet(array<string, mixed> $tiersAndBenefitsResponse)
 * @method void loadCampaignTiersEnd()
 * @method void loadCampaignMembersAdminUserNull()
 * @method void loadCampaignMembersStart()
 * @method void loadCampaignTiersRetrieveMembersErrors(array<string, mixed> $membersResponse)
 * @method void loadCampaignTiersRetrieveMembersDataNotSet(array<string, mixed> $membersResponse)
 * @method void loadCampaignMembersEnd()
 * @method void applyPaidBenefitsForMemberEmptyMemberEmail()
 * @method void applyPaidBenefitsForMemberStart(string $memberId)
 * @method void applyPaidBenefitsForMemberCannotFindPatreonData()
 * @method void applyPaidBenefitsForMemberCannotFindUserForPatreonUserLink()
 * @method void applyPaidBenefitsForMemberUserManuallyAssignedAllBenefits()
 * @method void applyPaidBenefitsForMemberRemovedAllBenefits()
 * @method void applyPaidBenefitsAddedPatreonBenefit(string $benefit, ?string $email)
 * @method void applyPaidBenefitsRevokedPatreonBenefit(string $removedBenefit, ?string $email)
 * @method void applyPaidBenefitsForMemberUnknownPatreonBenefits(array<int, string> $benefits, ?string $email)
 * @method void applyPaidBenefitsForMemberUnknownPatreonTiers(array<int, string> $tierIds, string $email)
 * @method void applyPaidBenefitsForMemberEnd()
 * @method void linkToUserAccountStart(int $id, string $redirectUri)
 * @method void linkToUserAccountAdminUser()
 * @method void linkToUserAccountIdentityResponse(array<string, mixed>|null $identityResponse)
 * @method void linkToUserAccountIdentityError(array<int, mixed> $errors)
 * @method void linkToUserAccountIdentityEmailNotSet()
 * @method void linkToUserAccountIdentityEmailNotVerified()
 * @method void linkToUserAccountIdentityEmailVerificationUnknown()
 * @method void linkToUserAccountNotAMemberOfCampaign()
 * @method void linkToUserAccountSessionExpired()
 * @method void linkToUserAccountException(\Exception $e)
 * @method void linkToUserAccountEnd(LinkToUserIdResult $result)
 * @method void loadAdminUserIsCached(int $id)
 * @method void loadAdminUserStart()
 * @method void loadAdminUserAdminUserNotFound()
 * @method void loadAdminUserPatreonUserLinkNotSet()
 * @method void loadAdminUserTokenExpired()
 * @method void loadAdminUserTokenRefreshError(array<string, mixed> $errors)
 * @method void loadAdminUserAccessTokenNotSet(array<string, mixed> $tokens)
 * @method void loadAdminUserRefreshTokenNotSet(array<string, mixed> $tokens)
 * @method void loadAdminUserExpiresInNotSet(array<string, mixed> $tokens)
 * @method void loadAdminUserUpdatedTokenSuccessfully(string $expiresAt)
 * @method void loadAdminUserEnd()
 * @method void createPatreonUserLinkSuccessful(int $userId, int $patreonUserLinkId)
 * @method void grantAllBenefits(int $userId, int $grantedByUserId, string $reason)
 * @method void revokeManualGrant(int $userId, int $revokedByUserId, int $revokedGrants)
 * @method void revokeManualGrantDeletedFabricatedLink(int $userId, int $revokedByUserId)
 */
#[LogEvent('loadCampaignBenefitsAdminUserNull', Level::Error)]
#[LogEvent('loadCampaignBenefitsStart')]
#[LogEvent('loadCampaignBenefitsRetrieveTiersErrors', Level::Error)]
#[LogEvent('loadCampaignBenefitsRetrieveTiersIncludedNotSet', Level::Error)]
#[LogEvent('loadCampaignBenefitsEnd')]
#[LogEvent('loadCampaignTiersAdminUserNull', Level::Error)]
#[LogEvent('loadCampaignTiersStart')]
#[LogEvent('loadCampaignTiersRetrieveTiersAndBenefitsErrors', Level::Error)]
#[LogEvent('loadCampaignTiersRetrieveMembersIncludedNotSet', Level::Error)]
#[LogEvent('loadCampaignTiersEnd')]
#[LogEvent('loadCampaignMembersAdminUserNull', Level::Error)]
#[LogEvent('loadCampaignMembersStart')]
#[LogEvent('loadCampaignTiersRetrieveMembersErrors', Level::Error)]
#[LogEvent('loadCampaignTiersRetrieveMembersDataNotSet', Level::Error)]
#[LogEvent('loadCampaignMembersEnd')]
#[LogEvent('applyPaidBenefitsForMemberEmptyMemberEmail', Level::Info)]
#[LogEvent('applyPaidBenefitsForMemberStart')]
#[LogEvent('applyPaidBenefitsForMemberCannotFindPatreonData', Level::Debug)]
#[LogEvent('applyPaidBenefitsForMemberCannotFindUserForPatreonUserLink', Level::Error)]
#[LogEvent('applyPaidBenefitsForMemberUserManuallyAssignedAllBenefits', Level::Debug)]
#[LogEvent('applyPaidBenefitsForMemberRemovedAllBenefits', Level::Info)]
#[LogEvent('applyPaidBenefitsAddedPatreonBenefit', Level::Info)]
#[LogEvent('applyPaidBenefitsRevokedPatreonBenefit', Level::Info)]
// Below error on purpose: a perk added on patreon.com before the site knows it is expected, and error would
// page through Discord and Sentry for every member on every hourly sync.
#[LogEvent('applyPaidBenefitsForMemberUnknownPatreonBenefits', Level::Notice)]
// Error level on purpose: the member is skipped entirely, and error is the only level that reaches
// Discord and Sentry.
#[LogEvent('applyPaidBenefitsForMemberUnknownPatreonTiers', Level::Error)]
#[LogEvent('applyPaidBenefitsForMemberEnd')]
#[LogEvent('linkToUserAccountStart')]
#[LogEvent('linkToUserAccountAdminUser', Level::Debug)]
#[LogEvent('linkToUserAccountIdentityResponse', Level::Debug)]
#[LogEvent('linkToUserAccountIdentityError', Level::Error)]
#[LogEvent('linkToUserAccountIdentityEmailNotSet', Level::Error)]
#[LogEvent('linkToUserAccountIdentityEmailNotVerified', Level::Info)]
#[LogEvent('linkToUserAccountIdentityEmailVerificationUnknown', Level::Warning)]
#[LogEvent('linkToUserAccountNotAMemberOfCampaign', Level::Info)]
#[LogEvent('linkToUserAccountSessionExpired', Level::Info)]
#[LogEvent('linkToUserAccountException', Level::Error)]
#[LogEvent('linkToUserAccountEnd')]
#[LogEvent('loadAdminUserIsCached', Level::Debug)]
#[LogEvent('loadAdminUserStart')]
#[LogEvent('loadAdminUserAdminUserNotFound', Level::Error)]
#[LogEvent('loadAdminUserPatreonUserLinkNotSet', Level::Error)]
#[LogEvent('loadAdminUserTokenExpired', Level::Debug)]
#[LogEvent('loadAdminUserTokenRefreshError', Level::Error)]
#[LogEvent('loadAdminUserAccessTokenNotSet', Level::Error)]
#[LogEvent('loadAdminUserRefreshTokenNotSet', Level::Error)]
#[LogEvent('loadAdminUserExpiresInNotSet', Level::Error)]
#[LogEvent('loadAdminUserUpdatedTokenSuccessfully', Level::Debug)]
#[LogEvent('loadAdminUserEnd')]
#[LogEvent('createPatreonUserLinkSuccessful', Level::Info)]
#[LogEvent('grantAllBenefits', Level::Info)]
#[LogEvent('revokeManualGrant', Level::Info)]
#[LogEvent('revokeManualGrantDeletedFabricatedLink', Level::Info)]
interface PatreonServiceLoggingInterface extends EventStructuredLoggingInterface
{
    /**
     * @param array<string, mixed> $tokens
     */
    public function linkToUserAccountTokens(array $tokens): void;
}
