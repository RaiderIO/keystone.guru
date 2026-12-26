<?php

namespace App\Service\Patreon;

use App\Models\Patreon\PatreonAdFreeGiveaway;
use App\Models\Patreon\PatreonBenefit;
use App\Models\Patreon\PatreonManualGrant;
use App\Models\Patreon\PatreonUserBenefit;
use App\Models\Patreon\PatreonUserLink;
use App\Models\User;
use App\Repositories\Interfaces\Patreon\PatreonManualGrantRepositoryInterface;
use App\Service\Patreon\Dtos\ApplyPaidBenefitsForMemberResult;
use App\Service\Patreon\Dtos\LinkToUserIdResult;
use App\Service\Patreon\Dtos\PatreonCampaignMembers;
use App\Service\Patreon\Dtos\PatreonMemberSyncPlan;
use App\Service\Patreon\Dtos\PatreonPagedResponse;
use App\Service\Patreon\Logging\PatreonServiceLoggingInterface;
use Exception;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PatreonService implements PatreonServiceInterface
{
    private ?User $cachedAdminUser = null;

    private bool $adminTokenRefreshFailed = false;

    /** The campaign's tiers and benefits come in one answer, which both loadCampaignBenefits() and loadCampaignTiers() read. */
    private ?PatreonPagedResponse $cachedTiersAndBenefits = null;

    public function __construct(
        private readonly PatreonApiServiceInterface            $patreonApiService,
        private readonly PatreonManualGrantRepositoryInterface $patreonManualGrantRepository,
        private readonly PatreonServiceLoggingInterface        $log,
    ) {
    }

    public function refreshExpiredAdminToken(int $timeoutSeconds): void
    {
        $this->loadAdminUser($timeoutSeconds);
    }

    /**
     * @param-out bool $requestFailed Whether Patreon refused the campaign request, as opposed to an answer that makes no sense
     *
     * @return array<int, array{id: int, type: string, attributes: array{title: string}}>|null
     */
    public function loadCampaignBenefits(?bool &$requestFailed = null): ?array
    {
        $requestFailed = false;

        if (($adminUser = $this->loadAdminUser()) === null) {
            $this->log->loadCampaignBenefitsAdminUserNull();

            return null;
        }

        try {
            $this->log->loadCampaignBenefitsStart();

            // Fetch the tiers and benefits of a campaign
            $pagedResponse            = $this->getCampaignTiersAndBenefits($adminUser);
            $tiersAndBenefitsResponse = $pagedResponse->response;
            $requestFailed            = $pagedResponse->requestFailed;
            if (isset($tiersAndBenefitsResponse['errors'])) {
                $this->log->loadCampaignBenefitsRetrieveTiersErrors(errors: $tiersAndBenefitsResponse['errors']);

                return null;
            }

            if (!isset($tiersAndBenefitsResponse['included'])) {
                $this->log->loadCampaignBenefitsRetrieveTiersIncludedNotSet(responseKeys: array_keys($tiersAndBenefitsResponse));

                return null;
            }

            /** @var array<int, mixed> $tiersAndBenefitsResponseIncluded */
            $tiersAndBenefitsResponseIncluded = $tiersAndBenefitsResponse['included'];

            return collect($tiersAndBenefitsResponseIncluded)->filter(static fn(
                $included,
            ) => $included['type'] === 'benefit')->toArray();
        } finally {
            $this->log->loadCampaignBenefitsEnd();
        }
    }

    /**
     * @return array<int, array<string, mixed>>|null
     */
    public function loadCampaignTiers(): ?array
    {
        if (($adminUser = $this->loadAdminUser()) === null) {
            $this->log->loadCampaignTiersAdminUserNull();

            return null;
        }

        try {
            $this->log->loadCampaignTiersStart();

            // Fetch the tiers and benefits of a campaign
            $pagedResponse            = $this->getCampaignTiersAndBenefits($adminUser);
            $tiersAndBenefitsResponse = $pagedResponse->response;
            if (isset($tiersAndBenefitsResponse['errors'])) {
                $this->log->loadCampaignTiersRetrieveTiersAndBenefitsErrors(errors: $tiersAndBenefitsResponse['errors']);

                return null;
            }

            if (!isset($tiersAndBenefitsResponse['included'])) {
                $this->log->loadCampaignTiersRetrieveMembersIncludedNotSet(responseKeys: array_keys($tiersAndBenefitsResponse));

                return null;
            }

            /** @var array<int, mixed> $tiersAndBenefitsResponseIncluded */
            $tiersAndBenefitsResponseIncluded = $tiersAndBenefitsResponse['included'];

            return collect($tiersAndBenefitsResponseIncluded)->filter(static fn(
                $included,
            ) => $included['type'] === 'tier')->toArray();
        } finally {
            $this->log->loadCampaignTiersEnd();
        }
    }

    public function loadCampaignMembers(): ?PatreonCampaignMembers
    {
        if (($adminUser = $this->loadAdminUser()) === null) {
            $this->log->loadCampaignMembersAdminUserNull();

            return null;
        }

        try {
            $this->log->loadCampaignMembersStart();

            // Now that we have a valid token - perform the members request
            $pagedResponse   = $this->patreonApiService->getCampaignMembers($this->getAdminAccessToken($adminUser));
            $membersResponse = $pagedResponse->response;

            // A truncated fetch comes back memberless rather than as null, so the caller can still record
            // how far it got - a failure on page 5 is not the same as one on page 1
            if (isset($membersResponse['errors'])) {
                $this->log->loadCampaignTiersRetrieveMembersErrors(errors: $membersResponse['errors']);

                return new PatreonCampaignMembers([], $pagedResponse->pageCount, $pagedResponse->rowCount, truncated: true);
            }

            if (!isset($membersResponse['data'])) {
                $this->log->loadCampaignTiersRetrieveMembersDataNotSet(responseKeys: array_keys($membersResponse));

                return new PatreonCampaignMembers([], $pagedResponse->pageCount, $pagedResponse->rowCount, truncated: true);
            }

            /** @var array<int, mixed> $membersResponseData */
            $membersResponseData = $membersResponse['data'];

            /** @var array<int, array<string, mixed>> $members */
            $members = collect($membersResponseData)->filter(static fn(
                $included,
            ) => $included['type'] === 'member')->values()->toArray();

            return new PatreonCampaignMembers($members, $pagedResponse->pageCount, $pagedResponse->rowCount, truncated: false);
        } finally {
            $this->log->loadCampaignMembersEnd();
        }
    }

    /**
     * @param array<int, array<string, mixed>> $campaignBenefits
     * @param array<int, array<string, mixed>> $campaignTiers
     * @param array<string, mixed>             $member
     */
    public function applyPaidBenefitsForMember(array $campaignBenefits, array $campaignTiers, array $member): ApplyPaidBenefitsForMemberResult
    {
        try {
            $this->log->applyPaidBenefitsForMemberStart(memberId: $member['id']);

            $plan = $this->planPaidBenefitsForMember($campaignBenefits, $campaignTiers, $member);

            $patreonUserLink = $plan->patreonUserLink;

            // Stamp every link the campaign still lists, whatever the outcome was - this is the only record
            // that a sync actually reached this patron
            if ($patreonUserLink !== null) {
                PatreonUserLink::query()->whereKey($patreonUserLink->id)->update([
                    'last_seen_at'     => Carbon::now(),
                    'last_sync_result' => $plan->result->value,
                ]);
            }

            // The other results leave no trustworthy benefit set behind, so nothing is written - see the individual
            // enum cases
            if (!$plan->result->writesBenefits() || $patreonUserLink === null || $plan->manuallyGranted) {
                return $plan->result;
            }

            $user = $patreonUserLink->user;

            // If the user has no benefits (maybe user unsubbed or didn't pay up)
            if ($plan->resolvedBenefits === []) {
                // A row-level delete rather than a revoke of each benefit in the plan: it also clears rows
                // for benefits no longer in PatreonBenefit::ALL, which have no id to revoke by
                $patreonUserLink->patreonUserBenefits()->delete();
                $this->log->applyPaidBenefitsForMemberRemovedAllBenefits();
            } else {
                // Write against the link the member was matched to, not $user->patreon_user_link_id: the two
                // differ when the account's link pointer is stale, and then the pointer is the wrong one
                foreach ($plan->benefitsToAdd as $benefit) {
                    PatreonUserBenefit::create([
                        'patreon_user_link_id' => $patreonUserLink->id,
                        'patreon_benefit_id'   => PatreonBenefit::ALL[$benefit],
                    ]);
                    $this->log->applyPaidBenefitsAddedPatreonBenefit(benefit: $benefit, userId: $user?->id);
                }

                foreach ($plan->benefitsToRevoke as $removedBenefit) {
                    // Benefits are keyed by title, so a benefit row in the database that we no longer know about
                    // (PatreonBenefit::ALL is the source of truth) has no id to delete by. Defensive only - every
                    // key currently seeded into patreon_benefits is present in PatreonBenefit::ALL
                    if (!isset(PatreonBenefit::ALL[$removedBenefit])) {
                        $this->log->applyPaidBenefitsForMemberUnknownPatreonBenefits(benefits: [$removedBenefit], userId: $user?->id);

                        continue;
                    }

                    PatreonUserBenefit::where('patreon_user_link_id', $patreonUserLink->id)
                        ->where('patreon_benefit_id', PatreonBenefit::ALL[$removedBenefit])
                        ->delete();

                    $this->log->applyPaidBenefitsRevokedPatreonBenefit(removedBenefit: $removedBenefit, userId: $user?->id);
                }
            }
        } finally {
            $this->log->applyPaidBenefitsForMemberEnd();
        }

        return $plan->result;
    }

    /**
     * Works out - without writing anything - what a sync would do to the account behind one campaign member.
     *
     * @param array<int, array<string, mixed>> $campaignBenefits
     * @param array<int, array<string, mixed>> $campaignTiers
     * @param array<string, mixed>             $member
     */
    public function planPaidBenefitsForMember(array $campaignBenefits, array $campaignTiers, array $member): PatreonMemberSyncPlan
    {
        $memberId = isset($member['id']) && is_scalar($member['id']) ? (string)$member['id'] : '';

        // The email attribute can be entirely absent for a member instead of present-but-null, so this can't
        // rely on the key always being set (#3767) - a missing key is handled the same as an empty value below
        $rawMemberEmail = $member['attributes']['email'] ?? null;
        $memberEmail    = is_string($rawMemberEmail) && $rawMemberEmail !== '' ? $rawMemberEmail : null;

        /** @var array<int, mixed> $entitledTierData */
        $entitledTierData = $member['relationships']['currently_entitled_tiers']['data'] ?? [];
        /** @var array<int, string> $entitledTierIds */
        $entitledTierIds = [];
        foreach ($entitledTierData as $currentlyEntitledTier) {
            if (isset($currentlyEntitledTier['id']) && is_scalar($currentlyEntitledTier['id'])) {
                $entitledTierIds[] = (string)$currentlyEntitledTier['id'];
            }
        }

        if ($memberEmail === null) {
            $this->log->applyPaidBenefitsForMemberEmptyMemberEmail();

            return $this->memberNotLinkedPlan($memberId, $memberEmail, $entitledTierIds);
        }

        /** @var PatreonUserLink|null $patreonUserLink */
        $patreonUserLink = PatreonUserLink::with(['user'])->where('email', $memberEmail)->first();

        if ($patreonUserLink === null) {
            $this->log->applyPaidBenefitsForMemberCannotFindPatreonData();

            return $this->memberNotLinkedPlan($memberId, $memberEmail, $entitledTierIds);
        }

        $user = $patreonUserLink->user;
        if ($user === null) {
            $this->log->applyPaidBenefitsForMemberCannotFindUserForPatreonUserLink();

            return $this->memberNotLinkedPlan($memberId, $memberEmail, $entitledTierIds);
        }

        /** @var array<int, string> $currentBenefits */
        $currentBenefits = $user->getPatreonBenefits()->values()->all();

        // Exception for users that were granted their membership status
        if ($patreonUserLink->refresh_token === PatreonUserLink::PERMANENT_TOKEN ||
            $this->patreonManualGrantRepository->hasActiveGrantForUserId($user->id)) {
            $this->log->applyPaidBenefitsForMemberUserManuallyAssignedAllBenefits();

            return new PatreonMemberSyncPlan(
                memberId: $memberId,
                memberEmail: $memberEmail,
                patreonUserLink: $patreonUserLink,
                entitledTierIds: $entitledTierIds,
                unresolvedTierIds: [],
                resolvedBenefits: [],
                unknownBenefits: [],
                currentBenefits: $currentBenefits,
                benefitsToAdd: [],
                benefitsToRevoke: [],
                manuallyGranted: true,
                result: ApplyPaidBenefitsForMemberResult::Applied,
            );
        }

        // We now know which user this is - work out the benefits of this user
        /** @var Collection<int, string> $resolvedBenefits */
        $resolvedBenefits = collect();
        /** @var array<int, string> $unresolvedTierIds */
        $unresolvedTierIds = [];
        foreach ($entitledTierIds as $entitledTierId) {
            // For all tiers this user is paying for - combine the benefits to one big array
            $tierBenefits = $this->getBenefitsByTierId($campaignTiers, $campaignBenefits, $entitledTierId);

            if ($tierBenefits === null) {
                $unresolvedTierIds[] = $entitledTierId;

                continue;
            }

            $resolvedBenefits = $resolvedBenefits->merge($tierBenefits);
        }
        $resolvedBenefits = $resolvedBenefits->unique()->values();

        // A tier the campaign response does not describe leaves an incomplete benefit set behind: with every
        // tier unresolved it computes to empty, which reads as "unsubscribed" below and revokes everything
        if ($unresolvedTierIds !== []) {
            $this->log->applyPaidBenefitsForMemberUnknownPatreonTiers(tierIds: $unresolvedTierIds, userId: $user->id);

            return new PatreonMemberSyncPlan(
                memberId: $memberId,
                memberEmail: $memberEmail,
                patreonUserLink: $patreonUserLink,
                entitledTierIds: $entitledTierIds,
                unresolvedTierIds: $unresolvedTierIds,
                resolvedBenefits: $resolvedBenefits->all(),
                unknownBenefits: [],
                currentBenefits: $currentBenefits,
                benefitsToAdd: [],
                benefitsToRevoke: [],
                manuallyGranted: false,
                result: ApplyPaidBenefitsForMemberResult::UnknownTiers,
            );
        }

        // The benefit titles come straight from the campaign on patreon.com, so a newly added or renamed benefit is
        // not necessarily one we know about. Unknown titles are ignored and the known ones are still granted. The
        // revocations are held back for this member though: a renamed title would make the diff revoke the benefit
        // under its old title, and an unknown title cannot tell a rename apart from an addition
        /** @var Collection<int, string> $knownBenefits */
        $knownBenefits   = $resolvedBenefits->filter(static fn(string $benefit) => isset(PatreonBenefit::ALL[$benefit]))->values();
        $unknownBenefits = $resolvedBenefits->diff($knownBenefits)->values();
        if ($unknownBenefits->isNotEmpty()) {
            $this->log->applyPaidBenefitsForMemberUnknownPatreonBenefits(benefits: $unknownBenefits->all(), userId: $user->id);
        }

        return new PatreonMemberSyncPlan(
            memberId: $memberId,
            memberEmail: $memberEmail,
            patreonUserLink: $patreonUserLink,
            entitledTierIds: $entitledTierIds,
            unresolvedTierIds: [],
            resolvedBenefits: $resolvedBenefits->all(),
            unknownBenefits: $unknownBenefits->all(),
            currentBenefits: $currentBenefits,
            benefitsToAdd: $knownBenefits->diff($currentBenefits)->values()->all(),
            benefitsToRevoke: $unknownBenefits->isEmpty() ? collect($currentBenefits)->diff($resolvedBenefits)->values()->all() : [],
            manuallyGranted: false,
            result: $unknownBenefits->isEmpty() ? ApplyPaidBenefitsForMemberResult::Applied : ApplyPaidBenefitsForMemberResult::UnknownBenefits,
        );
    }

    public function linkToUserAccount(User $user, string $code, string $redirectUri): LinkToUserIdResult
    {
        $result = LinkToUserIdResult::LinkSuccessful;

        try {
            $this->log->linkToUserAccountStart(id: $user->id, redirectUri: $redirectUri);

            $tokens = $this->patreonApiService->getAccessTokenFromCode($code, $redirectUri);
            $this->log->linkToUserAccountTokens($tokens);

            if (isset($tokens['errors']) || (!isset($tokens['error']) && !isset($tokens['access_token']))) {
                $result = LinkToUserIdResult::PatreonErrorOccurred;
                $this->log->linkToUserAccountTokensError(errors: $tokens['errors'] ?? []);
            } elseif (!isset($tokens['error'])) {
                // Save new tokens to database
                $patreonUserLinkAttributes = [
                    'user_id'       => $user->id,
                    'scope'         => $tokens['scope'],
                    'access_token'  => $tokens['access_token'],
                    'refresh_token' => $tokens['refresh_token'],
                    'version'       => $tokens['version'] ?? 2,
                    'expires_at'    => date('Y-m-d H:i:s', time() + $tokens['expires_in']),
                ];

                // Special case for the admin user - since the service needs this account to exist we need to just create
                // the PatreonData for this user and ignore the paid benefits (admins get everything, anyways)
                if ($user->id === 1) {
                    $this->log->linkToUserAccountAdminUser();
                    $patreonUserLinkAttributes['email'] = 'admin@app.com';
                    $this->createPatreonUserLink($patreonUserLinkAttributes, $user);
                } else {
                    $identityResponse = $this->patreonApiService->getIdentity($tokens['access_token']);
                    $this->log->linkToUserAccountIdentityResponse(responseKeys: array_keys($identityResponse ?? []));
                    if (isset($identityResponse['errors'])) {
                        $result = LinkToUserIdResult::PatreonErrorOccurred;
                        // Not sure if this is an array - make it so
                        if (!is_array($identityResponse['errors'])) {
                            $identityResponse['errors'] = [$identityResponse['errors']];
                        }
                        $this->log->linkToUserAccountIdentityError(errors: $identityResponse['errors']);
                    } elseif (($identityResponse['data']['attributes']['is_email_verified'] ?? null) === false) {
                        $result = LinkToUserIdResult::EmailNotVerified;
                        $this->log->linkToUserAccountIdentityEmailNotVerified();
                    } elseif (!isset($identityResponse['data']['attributes']['email'])) {
                        $result = LinkToUserIdResult::InternalErrorOccurred;
                        $this->log->linkToUserAccountIdentityEmailNotSet();
                    } else {
                        if (($identityResponse['data']['attributes']['is_email_verified'] ?? null) !== true) {
                            $this->log->linkToUserAccountIdentityEmailVerificationUnknown();
                        }

                        // JSON:API omits 'included' entirely when the user has no memberships at all
                        /** @var array<int, array<string, mixed>> $identityResponseIncluded */
                        $identityResponseIncluded = $identityResponse['included'] ?? [];
                        $member                   = $this->findCampaignMember($identityResponseIncluded);

                        // Before the link is created, so a campaign that did not load leaves an existing link as it was.
                        if ($member !== null) {
                            $campaignBenefits = $this->loadCampaignBenefits($benefitsRequestFailed);
                            if ($benefitsRequestFailed) {
                                return $result = LinkToUserIdResult::PatreonErrorOccurred;
                            }
                            $campaignBenefits ?? throw new RuntimeException('Unable to load the Patreon campaign benefits');

                            $campaignTiers = $this->loadCampaignTiers();
                            $campaignTiers ?? throw new RuntimeException('Unable to load the Patreon campaign tiers');
                        }

                        $patreonUserLinkAttributes['email'] = $identityResponse['data']['attributes']['email'];
                        $this->createPatreonUserLink($patreonUserLinkAttributes, $user);

                        if ($member === null) {
                            // Nothing to apply - the link itself still stands, and the hourly sync picks the user
                            // up as soon as they become a member of our campaign
                            $this->log->linkToUserAccountNotAMemberOfCampaign();
                        } else {
                            // Now that the PatreonData object was created, apply the correct paid benefits to the account
                            $this->applyPaidBenefitsForMember($campaignBenefits, $campaignTiers, $member);
                        }
                    }
                }
            } elseif ($tokens['error'] === 'invalid_client') {
                $result = LinkToUserIdResult::PatreonErrorOccurred;
                $this->log->linkToUserAccountInvalidClient();
            } else {
                $result = LinkToUserIdResult::PatreonSessionExpired;
                $this->log->linkToUserAccountSessionExpired();
            }
        } catch (Exception $e) {
            $result = LinkToUserIdResult::InternalErrorOccurred;

            $this->log->linkToUserAccountException(e: $e);
        } finally {
            $this->log->linkToUserAccountEnd(result: $result);
        }

        return $result;
    }

    public function grantAllBenefits(User $user, User $grantedBy, string $reason): PatreonManualGrant
    {
        // No retry count on purpose: $user is a route-bound model that outlives this closure, and a
        // retried transaction would find it clean on the second attempt and silently skip the
        // patreon_user_link_id write below (#4250)
        return DB::transaction(function () use ($user, $grantedBy, $reason): PatreonManualGrant {
            $this->lockUserAndRefresh($user);

            if ($user->patreonUserLink === null) {
                // The user has no Patreon account at all - fabricate a link to hang the benefits off.
                // The permanent token is what tells the hourly sync this link has nothing to refresh
                $patreonUserLink = PatreonUserLink::create([
                    'user_id'       => $user->id,
                    'email'         => $user->email,
                    'scope'         => 'identity identity[email] identity.memberships campaigns',
                    'access_token'  => PatreonUserLink::PERMANENT_TOKEN,
                    'refresh_token' => PatreonUserLink::PERMANENT_TOKEN,
                    'version'       => '0.0.1',
                    'expires_at'    => PatreonUserLink::PERMANENT_EXPIRES_AT,
                ]);

                $user->setRelation('patreonUserLink', $patreonUserLink);
                $user->patreon_user_link_id = $patreonUserLink->id;
                $user->save();
            } else {
                // The user has a real Patreon link - leave its tokens and expires_at completely alone.
                // Rewriting them would break the OAuth refresh, and expires_at is ON UPDATE
                // CURRENT_TIMESTAMP so any write to that row expires the link
                $user->patreonUserLink->patreonUserBenefits()->delete();
            }

            foreach (PatreonBenefit::ALL as $patreonBenefitId) {
                PatreonUserBenefit::create([
                    'patreon_user_link_id' => $user->patreon_user_link_id,
                    'patreon_benefit_id'   => $patreonBenefitId,
                ]);
            }

            // Re-granting supersedes any grant already in place, so the audit trail stays a chain of
            // one active grant with the previous ones revoked, rather than several overlapping rows
            $this->revokeActiveGrantRecords($user, $grantedBy);

            $grant = PatreonManualGrant::create([
                'user_id'            => $user->id,
                'granted_by_user_id' => $grantedBy->id,
                'reason'             => $reason,
            ]);

            $this->log->grantAllBenefits(userId: $user->id, grantedByUserId: $grantedBy->id, reason: $reason);

            return $grant;
        });
    }

    public function revokeManualGrant(User $user, User $revokedBy): bool
    {
        return DB::transaction(function () use ($user, $revokedBy): bool {
            $this->lockUserAndRefresh($user);

            $revokedGrants   = $this->revokeActiveGrantRecords($user, $revokedBy);
            $patreonUserLink = $user->patreonUserLink;

            // A link the admin panel fabricated represents nothing but the grant itself, so it goes
            // away with it. A real link stays: the user is still a Patreon member, and the next
            // patreon:refreshmembers run puts their actual tier's benefits back
            if ($patreonUserLink?->refresh_token === PatreonUserLink::PERMANENT_TOKEN) {
                // Deleting the link cascades to its benefits through the model's deleting hook
                $patreonUserLink->delete();

                User::query()->whereKey($user->id)->update(['patreon_user_link_id' => null]);
                $user->patreon_user_link_id = null;
                $user->unsetRelation('patreonUserLink');

                $this->log->revokeManualGrantDeletedFabricatedLink(userId: $user->id, revokedByUserId: $revokedBy->id);

                return true;
            }

            $patreonUserLink?->patreonUserBenefits()->delete();

            $this->log->revokeManualGrant(userId: $user->id, revokedByUserId: $revokedBy->id, revokedGrants: $revokedGrants);

            return $revokedGrants > 0 || $patreonUserLink !== null;
        });
    }

    public function grantAdFreeGiveaway(User $giver, User $receiver): PatreonAdFreeGiveaway
    {
        return PatreonAdFreeGiveaway::createWhileLocked($giver, $receiver, static function () use ($giver, $receiver): PatreonAdFreeGiveaway {
            if (PatreonAdFreeGiveaway::getCountLeft($giver) <= 0) {
                abort(422, __('controller.profile.error.add_ad_free_giveaway_limit_reached'));
            }

            if ($receiver->hasPatreonBenefit(PatreonBenefit::AD_FREE)) {
                abort(422, __('controller.profile.error.add_ad_free_giveaway_already_ad_free'));
            }

            if ($receiver->hasAdFreeGiveaway()) {
                abort(422, __('controller.profile.error.add_ad_free_giveaway_already_has_giveaway'));
            }

            // Any row still here is paused. Deleted by key, only when found: a delete on receiver_user_id that matches
            // nothing takes a gap lock, on which concurrent grants deadlock
            foreach (PatreonAdFreeGiveaway::query()->where('receiver_user_id', $receiver->id)->get() as $pausedGiveaway) {
                $pausedGiveaway->delete();
            }

            return PatreonAdFreeGiveaway::create([
                'giver_user_id'    => $giver->id,
                'receiver_user_id' => $receiver->id,
            ]);
        });
    }

    /**
     * Takes a row lock on the user for the rest of the surrounding transaction, then re-reads them so
     * the caller sees whatever the request that held the lock before it committed.
     *
     * Granting and revoking both read the user's link state and then write based on it, so without
     * this a double-submitted modal (or a grant racing a revoke) has both requests act on the same
     * stale read: two fabricated links for one user, a doubled-up set of benefit rows, or an active
     * grant whose benefits the other request just deleted.
     */
    private function lockUserAndRefresh(User $user): void
    {
        User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

        $user->refresh();
    }

    /**
     * Marks every active grant of this user as revoked.
     *
     * @return int The amount of grant records that were revoked.
     */
    private function revokeActiveGrantRecords(User $user, User $revokedBy): int
    {
        return PatreonManualGrant::query()
            ->active()
            ->where('user_id', $user->id)
            ->update([
                'revoked_at'         => Carbon::now(),
                'revoked_by_user_id' => $revokedBy->id,
            ]);
    }

    private function getCampaignTiersAndBenefits(User $adminUser): PatreonPagedResponse
    {
        if ($this->cachedTiersAndBenefits !== null) {
            return $this->cachedTiersAndBenefits;
        }

        $pagedResponse = $this->patreonApiService->getCampaignTiersAndBenefits($this->getAdminAccessToken($adminUser));
        if (!$pagedResponse->hasErrors()) {
            $this->cachedTiersAndBenefits = $pagedResponse;
        }

        return $pagedResponse;
    }

    /**
     * loadAdminUser() only returns a user whose Patreon link is set.
     */
    private function getAdminAccessToken(User $adminUser): string
    {
        return $adminUser->patreonUserLink->access_token ?? throw new RuntimeException('The admin user has no Patreon link');
    }

    private function loadAdminUser(?int $tokenRefreshTimeoutSeconds = null): ?User
    {
        if (isset($this->cachedAdminUser)) {
            $this->log->loadAdminUserIsCached(id: $this->cachedAdminUser->id);

            return $this->cachedAdminUser;
        }

        if ($this->adminTokenRefreshFailed) {
            return null;
        }

        try {
            $this->log->loadAdminUserStart();

            // Admin is always user ID 1
            $adminUser = User::find(1);

            if ($adminUser === null) {
                $this->log->loadAdminUserAdminUserNotFound();

                return null;
            }

            // Check if admin was setup correctly
            $adminUser->load(['patreonUserLink']);
            if ($adminUser->patreonUserLink === null) {
                $this->log->loadAdminUserPatreonUserLinkNotSet();

                return null;
            }

            // Check if token is expired, if so refresh it
            if ($adminUser->patreonUserLink->isExpired()) {
                $this->log->loadAdminUserTokenExpired();

                if (!$this->refreshAdminToken($adminUser->patreonUserLink, $tokenRefreshTimeoutSeconds)) {
                    $this->adminTokenRefreshFailed = true;

                    return null;
                }
            }

            return $this->cachedAdminUser = $adminUser;
        } finally {
            $this->log->loadAdminUserEnd();
        }
    }

    private function refreshAdminToken(PatreonUserLink $adminLink, ?int $timeoutSeconds): bool
    {
        $tokens = $this->patreonApiService->getAccessTokenFromRefreshToken($adminLink->refresh_token, $timeoutSeconds);

        if (isset($tokens['errors'])) {
            $this->log->loadAdminUserTokenRefreshError(errors: $tokens['errors']);

            return false;
        }

        if (($tokens['error'] ?? null) === 'invalid_grant') {
            $this->log->loadAdminUserRefreshTokenRejected(
                adminUserId: $adminLink->user_id,
                action: 'Patreon no longer accepts the refresh token of the admin account. Log in as this account and link Patreon again; until then no Patreon sync can run.',
            );

            return false;
        }

        if (!isset($tokens['access_token'])) {
            $error = $tokens['error'] ?? null;
            $this->log->loadAdminUserAccessTokenNotSet(responseKeys: array_keys($tokens), error: is_string($error) ? $error : null);

            return false;
        }

        if (!isset($tokens['refresh_token'])) {
            $this->log->loadAdminUserRefreshTokenNotSet(responseKeys: array_keys($tokens));

            return false;
        }

        if (!isset($tokens['expires_in'])) {
            $this->log->loadAdminUserExpiresInNotSet(responseKeys: array_keys($tokens));

            return false;
        }

        $expiresAt = date('Y-m-d H:i:s', time() + $tokens['expires_in']);
        $adminLink->update([
            'access_token'  => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'],
            'expires_at'    => $expiresAt,
        ]);
        $this->log->loadAdminUserUpdatedTokenSuccessfully(expiresAt: $expiresAt);

        return true;
    }

    /**
     * The benefit titles one tier grants, or null when the campaign does not describe that tier at all.
     *
     * Null and an empty array mean different things to the caller: "we do not know what this tier grants"
     * versus "this tier grants nothing".
     *
     * Ids are compared as strings: the Patreon API is JSON:API, where resource ids are strings, so a
     * `===` against an int would never match and would land on the "tier not found" path.
     *
     * @param  array<int, array<string, mixed>> $campaignTiers
     * @param  array<int, array<string, mixed>> $campaignBenefits
     * @return array<int, string>|null
     */
    private function getBenefitsByTierId(array $campaignTiers, array $campaignBenefits, string $tierId): ?array
    {
        foreach ($campaignTiers as $tier) {
            if (!isset($tier['id']) || !is_scalar($tier['id']) || (string)$tier['id'] !== $tierId) {
                continue;
            }

            $result = [];

            // Found the tier, now match the benefits..
            /** @var array<int, array<string, mixed>> $tierBenefitData */
            $tierBenefitData = $tier['relationships']['benefits']['data'] ?? [];
            foreach ($tierBenefitData as $benefitData) {
                // Search the list of benefits for a match, and if found add the title to the result array
                foreach ($campaignBenefits as $campaignBenefit) {
                    if ((string)$campaignBenefit['id'] === (string)$benefitData['id']) {
                        $result[] = $campaignBenefit['attributes']['title'];
                        break;
                    }
                }
            }

            return $result;
        }

        return null;
    }

    /**
     * The user's membership of our campaign, out of the memberships an identity response includes.
     *
     * The identity.memberships scope makes Patreon return a membership for every creator the user supports,
     * in no particular order - any other membership's entitled tiers are unknown to our campaign.
     *
     * @param  array<int, array<string, mixed>> $identityResponseIncluded
     * @return array<string, mixed>|null
     */
    private function findCampaignMember(array $identityResponseIncluded): ?array
    {
        $campaignId = (string)config('keystoneguru.patreon.campaign_id');

        foreach ($identityResponseIncluded as $included) {
            if (($included['type'] ?? null) !== 'member') {
                continue;
            }

            $memberCampaignId = $included['relationships']['campaign']['data']['id'] ?? null;
            if (is_scalar($memberCampaignId) && (string)$memberCampaignId === $campaignId) {
                return $included;
            }
        }

        return null;
    }

    /**
     * @param array<int, string> $entitledTierIds
     */
    private function memberNotLinkedPlan(string $memberId, ?string $memberEmail, array $entitledTierIds): PatreonMemberSyncPlan
    {
        return new PatreonMemberSyncPlan(
            memberId: $memberId,
            memberEmail: $memberEmail,
            patreonUserLink: null,
            entitledTierIds: $entitledTierIds,
            unresolvedTierIds: [],
            resolvedBenefits: [],
            unknownBenefits: [],
            currentBenefits: [],
            benefitsToAdd: [],
            benefitsToRevoke: [],
            manuallyGranted: false,
            result: ApplyPaidBenefitsForMemberResult::MemberNotLinked,
        );
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createPatreonUserLink(array $attributes, User $user): PatreonUserLink
    {
        // Delete existing patreon data, if any
        $user->patreonUserLink?->delete();

        $existingPatreonUserLink = PatreonUserLink::where('email', $attributes['email'])->first();

        // If the link already exists, remove it entirely. Can't couple the same Patreon account to 2 Keystone.guru accounts
        if ($existingPatreonUserLink !== null) {
            $existingPatreonUserLink->user()->update(['patreon_user_link_id' => null]);

            $existingPatreonUserLink->delete();
        }

        // Create a new PatreonData object and assign it to the user
        $patreonUserLink = PatreonUserLink::create($attributes);
        $user->update([
            'patreon_user_link_id' => $patreonUserLink->id,
        ]);
        $user->patreonUserLink = $patreonUserLink;

        $this->log->createPatreonUserLinkSuccessful(userId: $user->id, patreonUserLinkId: $patreonUserLink->id);

        return $patreonUserLink;
    }
}
