<?php

namespace App\Service\Patreon;

use App\Models\Patreon\PatreonAdFreeGiveaway;
use App\Models\Patreon\PatreonManualGrant;
use App\Models\User;
use App\Service\Patreon\Dtos\ApplyPaidBenefitsForMemberResult;
use App\Service\Patreon\Dtos\LinkToUserIdResult;
use App\Service\Patreon\Dtos\PatreonCampaignMembers;
use App\Service\Patreon\Dtos\PatreonMemberSyncPlan;
use Symfony\Component\HttpKernel\Exception\HttpException;

interface PatreonServiceInterface
{
    /**
     * Refreshes the admin account's Patreon token when it has expired. The campaign requests do so by themselves, but
     * within the timeout of a web request; a caller that can wait longer calls this first. After a refresh that failed
     * those requests return null and do not try again.
     */
    public function refreshExpiredAdminToken(int $timeoutSeconds): void;

    /**
     * @return array<int, array<string, mixed>>|null
     */
    public function loadCampaignBenefits(): ?array;

    /**
     * @return array<int, array<string, mixed>>|null
     */
    public function loadCampaignTiers(): ?array;

    public function loadCampaignMembers(): ?PatreonCampaignMembers;

    /**
     * @param array<int, array<string, mixed>> $campaignBenefits
     * @param array<int, array<string, mixed>> $campaignTiers
     * @param array<string, mixed>             $member
     */
    public function applyPaidBenefitsForMember(array $campaignBenefits, array $campaignTiers, array $member): ApplyPaidBenefitsForMemberResult;

    /**
     * Works out what applyPaidBenefitsForMember() would do to this member, without writing anything.
     *
     * @param array<int, array<string, mixed>> $campaignBenefits
     * @param array<int, array<string, mixed>> $campaignTiers
     * @param array<string, mixed>             $member
     */
    public function planPaidBenefitsForMember(array $campaignBenefits, array $campaignTiers, array $member): PatreonMemberSyncPlan;

    public function linkToUserAccount(User $user, string $code, string $redirectUri): LinkToUserIdResult;

    /**
     * Manually grants a user every Patreon benefit, recording why and by whom. The grant overrides
     * whatever tier the hourly sync would otherwise compute for them, until it is revoked.
     */
    public function grantAllBenefits(User $user, User $grantedBy, string $reason): PatreonManualGrant;

    /**
     * Takes back a manual grant: removes the granted benefits, marks any audit record as revoked, and
     * cleans up the Patreon link if the admin panel fabricated it in the first place. A user with a
     * real Patreon link keeps that link, and the next patreon:refreshmembers run restores their true
     * tier.
     *
     * @return bool Whether anything was actually revoked.
     */
    public function revokeManualGrant(User $user, User $revokedBy): bool;

    /**
     * Gives the receiver one of the giver's ad-free giveaways, holding row locks on both so concurrent requests cannot
     * exceed the giver's limit or hand the receiver two. A giveaway whose giver lacks the benefit is replaced.
     *
     * @throws HttpException 422 when the giver has no giveaways left, or the receiver is already ad-free.
     */
    public function grantAdFreeGiveaway(User $giver, User $receiver): PatreonAdFreeGiveaway;
}
