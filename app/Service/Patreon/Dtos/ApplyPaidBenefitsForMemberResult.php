<?php

namespace App\Service\Patreon\Dtos;

enum ApplyPaidBenefitsForMemberResult: int
{
    /** The member's benefits are now in sync */
    case Applied = 1;

    /** The member has no Keystone.guru account linked to it - by far the most common outcome, and not a problem */
    case MemberNotLinked = 10;

    /**
     * The member is entitled to a benefit title missing from PatreonBenefit::ALL - typically a perk added on
     * patreon.com before the site knows about it. The unknown title is ignored and the known benefits are
     * granted, but nothing is revoked from this member: a renamed title looks exactly like an unknown one, and
     * revoking would take away the benefit under its old title. Not a failure; adding the title to
     * PatreonBenefit::ALL makes the member sync fully again.
     */
    case UnknownBenefits = 20;

    /**
     * The member is entitled to a tier that the campaign response does not describe, so the benefits
     * computed for them are incomplete and nothing is written.
     */
    case UnknownTiers = 30;

    /**
     * Whether a sync writes the member's benefits for this result.
     */
    public function writesBenefits(): bool
    {
        return $this === self::Applied || $this === self::UnknownBenefits;
    }
}
