<?php

namespace App\Service\BattleNet;

use App\Jobs\RefreshCharacterBestRuns;
use App\Models\GameServerRegion;
use App\Models\User;
use App\Models\UserBattleNetAccount;
use App\Models\UserCharacter;
use App\Models\UserCharacterBestRun;
use App\Models\UserCharacterSeasonScore;
use App\Service\BattleNet\Dtos\AccountCharacter;
use App\Service\BattleNet\Dtos\AccountCharactersFailure;
use App\Service\BattleNet\Dtos\AccountLinkOutcome;
use App\Service\BattleNet\Dtos\AccountLinkResult;
use App\Service\BattleNet\Dtos\BattleNetGrant;
use App\Service\BattleNet\Dtos\SkippedCharacter;
use App\Service\BattleNet\Logging\BattleNetAccountLinkServiceLoggingInterface;
use App\Service\UserCharacter\Dtos\BestRunsPass;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BattleNetAccountLinkService implements BattleNetAccountLinkServiceInterface
{
    private const int TRANSACTION_ATTEMPTS = 3;

    public function __construct(
        private readonly BattleNetProfileServiceInterface            $battleNetProfileService,
        private readonly BattleNetAccountLinkServiceLoggingInterface $log,
    ) {
    }

    public function link(User $user, string $region, BattleNetGrant $grant): AccountLinkResult
    {
        $this->log->linkStart(userId: $user->id, region: $region);

        try {
            // Blizzard answers a missing scope with the same 403 as "log out and back in"
            if (!$grant->mayReadCharacters()) {
                $this->log->linkScopeMissing();

                return new AccountLinkResult(AccountLinkOutcome::ScopeMissing);
            }

            $accountCharacters = $this->battleNetProfileService->getAccountCharacters(
                $grant->accessToken,
                BattleNetProfileServiceInterface::ACCOUNT_PROFILE_REGIONS,
            );

            if ($accountCharacters->hasFailures()) {
                $failures = $accountCharacters->failures;
                $this->log->linkRegionsFailed(
                    failures: $failures->map(static fn(AccountCharactersFailure $failure): string => $failure->value)->all(),
                );

                return new AccountLinkResult(
                    $failures->contains(AccountCharactersFailure::NeedsRelog) ? AccountLinkOutcome::NeedsRelog : AccountLinkOutcome::RegionFailed,
                    failedRegions: array_keys($failures->all()),
                );
            }

            $skippedCharacters = $accountCharacters->skippedCharacters;
            if ($accountCharacters->characters->isEmpty() && $skippedCharacters->isNotEmpty()) {
                $this->log->linkCharactersUnreadable(skippedCount: $skippedCharacters->count());

                return new AccountLinkResult(AccountLinkOutcome::CharactersUnreadable, isIncomplete: true);
            }

            $characters = $this->withoutDuplicateNames($accountCharacters->characters);

            DB::transaction(function () use ($user, $region, $grant, $characters, $skippedCharacters): void {
                $now                    = now();
                $userBattleNetAccountId = $this->storeAccount($user, $region, $grant, $now);
                $this->storeCharacters($user, $userBattleNetAccountId, $characters, $skippedCharacters, $now);
            }, self::TRANSACTION_ATTEMPTS);

            RefreshCharacterBestRuns::dispatch(new BestRunsPass($user->id));

            $user->unsetRelation('battleNetAccount')->unsetRelation('characters')->unsetRelation('publicCharacter');

            return new AccountLinkResult(
                AccountLinkOutcome::Linked,
                $characters->count(),
                isIncomplete: $skippedCharacters->isNotEmpty(),
            );
        } finally {
            $this->log->linkEnd();
        }
    }

    public function unlink(User $user): void
    {
        DB::transaction(static function () use ($user): void {
            // Through the model, whose `deleting` hook deletes the characters. Locked before that: a refresh at the same
            // moment would otherwise store new ones in between, which stay behind without an account
            $user->battleNetAccount()->lockForUpdate()->first()?->delete();
        }, self::TRANSACTION_ATTEMPTS);

        $this->log->unlinkAccount(userId: $user->id);
        $user->unsetRelation('battleNetAccount')->unsetRelation('characters')->unsetRelation('publicCharacter');
    }

    public function setPublicCharacter(User $user, ?UserCharacter $userCharacter): void
    {
        DB::transaction(static function () use ($user, $userCharacter): void {
            // The unique key on `public_user_id` rejects the new choice while the old one is there
            $user->characters()->whereNotNull('public_user_id')->update(['public_user_id' => null]);

            if ($userCharacter !== null) {
                $user->characters()->whereKey($userCharacter->id)->update(['public_user_id' => $user->id]);
            }
        }, self::TRANSACTION_ATTEMPTS);

        $user->unsetRelation('characters')->unsetRelation('publicCharacter');
    }

    public function getListedCharacters(User $user): Collection
    {
        $minimumLevel = config('keystoneguru.characters.level_cap') - config('keystoneguru.characters.listed_levels_below_cap');

        return $user->characters()
            ->where(static fn(Builder $query) => $query->where('level', '>=', $minimumLevel)->orWhereNotNull('public_user_id'))
            ->with(['characterClass', 'gameServerRegion'])
            ->orderByDesc('level')
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return int UserBattleNetAccount::$id
     */
    private function storeAccount(User $user, string $region, BattleNetGrant $grant, Carbon $now): int
    {
        $values = [
            'battletag'             => $grant->battletag,
            'game_server_region_id' => GameServerRegion::ALL[$region],
            'scope'                 => implode(' ', $grant->scopes),
            'linked_at'             => $now,
            'characters_synced_at'  => $now,
        ];

        $userBattleNetAccounts = UserBattleNetAccount::query()
            ->where('user_id', $user->id)
            ->orWhere('battle_net_account_id', $grant->accountId)
            ->lockForUpdate()
            ->get();

        foreach ($userBattleNetAccounts as $userBattleNetAccount) {
            if ($userBattleNetAccount->user_id === $user->id && $userBattleNetAccount->battle_net_account_id === $grant->accountId) {
                $userBattleNetAccount->update($values);

                return $userBattleNetAccount->id;
            }
        }

        // The user's previous account, and the row of the user who had this account: the unique keys block the insert while they exist
        foreach ($userBattleNetAccounts as $userBattleNetAccount) {
            $this->log->linkReplacedAccount(previousUserId: $userBattleNetAccount->user_id);
            $userBattleNetAccount->delete();
        }

        return UserBattleNetAccount::query()->create([
            'user_id'               => $user->id,
            'battle_net_account_id' => $grant->accountId,
            ...$values,
        ])->id;
    }

    /**
     * @param Collection<int, AccountCharacter> $characters
     * @param Collection<int, SkippedCharacter> $skippedCharacters
     */
    private function storeCharacters(
        User       $user,
        int        $userBattleNetAccountId,
        Collection $characters,
        Collection $skippedCharacters,
        Carbon     $now,
    ): void {
        $rows = $characters->map(static fn(AccountCharacter $character): array => [
            'user_id'                    => $user->id,
            'user_battle_net_account_id' => $userBattleNetAccountId,
            'game_server_region_id'      => GameServerRegion::ALL[$character->region],
            'blizzard_character_id'      => $character->blizzardCharacterId,
            'realm_slug'                 => $character->realmSlug,
            'realm_name'                 => $character->realmName,
            'name'                       => $character->name,
            'character_class_id'         => $character->characterClassId,
            'character_race_id'          => $character->characterRaceId,
            'faction_id'                 => $character->factionId,
            'level'                      => $character->level,
            'synced_at'                  => $now,
        ]);
        $names = $rows->mapWithKeys(fn(array $row): array => [$this->getCharacterKey($row) => $row['name']]);

        // Every stored character that is in the answer, whoever it belongs to, plus the rest of this user's
        $storedCharacters = UserCharacter::query()
            ->where('user_id', $user->id)
            ->orWhere(static fn(Builder $query) => $query
                ->whereIn('game_server_region_id', $rows->pluck('game_server_region_id')->unique())
                ->whereIn('realm_slug', $rows->pluck('realm_slug')->unique())
                ->whereIn('blizzard_character_id', $rows->pluck('blizzard_character_id')->unique()))
            ->lockForUpdate()
            ->get();

        [$incoming, $others] = $storedCharacters->partition(
            fn(UserCharacter $userCharacter): bool => $names->has($this->getCharacterKey($userCharacter->getAttributes())),
        );

        // The new owner starts without the previous one's choice. The database would also reject the whole upsert when a
        // public character changes owner
        UserCharacter::query()
            ->whereKey($incoming->where('user_id', '!=', $user->id)->modelKeys())
            ->whereNotNull('public_user_id')
            ->update(['public_user_id' => null]);

        // Raider.IO is asked by name, so runs and scores read under an old name can be those of the character that has it now
        $rereadIds = $incoming->filter(
            fn(UserCharacter $userCharacter): bool => $userCharacter->user_id !== $user->id
                || $userCharacter->name !== $names->get($this->getCharacterKey($userCharacter->getAttributes())),
        )->modelKeys();
        UserCharacter::query()->whereKey($rereadIds)->update(['best_runs_checked_at' => null]);
        UserCharacterBestRun::query()->whereIn('user_character_id', $rereadIds)->delete();
        UserCharacterSeasonScore::query()->whereIn('user_character_id', $rereadIds)->delete();

        [$identified, $unidentified] = $skippedCharacters->partition(
            static fn(SkippedCharacter $skippedCharacter): bool => $skippedCharacter->isIdentified(),
        );
        $skippedKeys = $identified->mapWithKeys(fn(SkippedCharacter $skippedCharacter): array => [$this->getCharacterKey([
            'game_server_region_id' => GameServerRegion::ALL[$skippedCharacter->region],
            'realm_slug'            => $skippedCharacter->realmSlug,
            'blizzard_character_id' => $skippedCharacter->blizzardCharacterId,
        ]) => true]);
        $incompleteRegionIds = $unidentified->map(static fn(SkippedCharacter $skippedCharacter): int => GameServerRegion::ALL[$skippedCharacter->region]);

        $gone = $others->where('user_id', $user->id)->reject(
            fn(UserCharacter $userCharacter): bool => $incompleteRegionIds->contains($userCharacter->game_server_region_id)
                || $skippedKeys->has($this->getCharacterKey($userCharacter->getAttributes())),
        );
        foreach ($gone as $userCharacter) {
            $userCharacter->delete();
        }

        if ($rows->isNotEmpty()) {
            UserCharacter::query()->upsert(
                $rows->all(),
                ['game_server_region_id', 'realm_slug', 'blizzard_character_id'],
                // Without `public_user_id`, so the user's own choice stays
                array_keys($rows->first()),
            );
        }

        $this->log->linkCharactersStored(characterCount: $rows->count(), deletedCount: $gone->count());
    }

    /**
     * Blizzard keeps listing a character that was deleted or moved away next to the one that took its name: the highest
     * id is the current one.
     *
     * @param Collection<int, AccountCharacter> $characters
     *
     * @return Collection<int, AccountCharacter>
     */
    private function withoutDuplicateNames(Collection $characters): Collection
    {
        return $characters
            ->sortByDesc(static fn(AccountCharacter $character): int => $character->blizzardCharacterId)
            ->unique(static fn(AccountCharacter $character): string => sprintf(
                '%s|%s|%s',
                $character->region,
                $character->realmSlug,
                mb_strtolower($character->name),
            ))
            ->values();
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function getCharacterKey(array $attributes): string
    {
        return sprintf(
            '%d|%s|%d',
            $attributes['game_server_region_id'],
            mb_strtolower($attributes['realm_slug']),
            $attributes['blizzard_character_id'],
        );
    }
}
