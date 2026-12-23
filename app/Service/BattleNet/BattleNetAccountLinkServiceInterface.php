<?php

namespace App\Service\BattleNet;

use App\Models\User;
use App\Models\UserCharacter;
use App\Service\BattleNet\Dtos\AccountLinkResult;
use App\Service\BattleNet\Dtos\BattleNetGrant;
use Illuminate\Support\Collection;

interface BattleNetAccountLinkServiceInterface
{
    /**
     * Links the Battle.net account to the user and replaces their characters with the ones on it, or changes nothing
     * when the characters of any region cannot be read. A stored character that Battle.net still lists, but that cannot be
     * read, stays as it is.
     *
     * An account or character that belongs to another user moves to this one, as a private character. Linking the same
     * account again keeps the character the user chose to show.
     *
     * @param string $region GameServerRegion::* the user linked through; the characters of every region are read.
     */
    public function link(User $user, string $region, BattleNetGrant $grant): AccountLinkResult;

    /** Deletes the linked account, its characters and the choice to show one. */
    public function unlink(User $user): void;

    /**
     * @param UserCharacter|null $userCharacter One of the user's own characters, or null to show none.
     */
    public function setPublicCharacter(User $user, ?UserCharacter $userCharacter): void;

    /**
     * The user's characters worth showing: those near the level cap, plus the public one at any level so the user
     * always sees what they show. Highest level first.
     *
     * @return Collection<int, UserCharacter>
     */
    public function getListedCharacters(User $user): Collection;
}
