<?php

namespace Tests\Feature\App\Models;

use App\Models\CharacterClass;
use App\Models\CharacterRace;
use App\Models\Faction;
use App\Models\GameServerRegion;
use App\Models\UserBattleNetAccount;
use App\Models\UserCharacter;
use App\Models\UserCharacterBestRun;
use App\Models\UserCharacterSeasonScore;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('User')]
#[Group('BattleNet')]
#[Group(Tier::FULL)]
final class UserCharacterTest extends PublicTestCase
{
    private const int CHARACTER_ID_ABOVE_32_BITS = 2 ** 40 + 1;

    #[Test]
    public function relations_givenAStoredCharacter_returnTheRowsItPointsAt(): void
    {
        // Arrange
        $account     = UserBattleNetAccount::factory()->create();
        $characterId = UserCharacter::factory()->forAccount($account)->create([
            'blizzard_character_id' => self::CHARACTER_ID_ABOVE_32_BITS,
        ])->id;

        try {
            // Act
            $character = UserCharacter::query()->findOrFail($characterId);

            // Assert
            $this->assertSame(self::CHARACTER_ID_ABOVE_32_BITS, $character->blizzard_character_id);
            $this->assertTrue($character->user->is($account->user));
            $this->assertTrue($character->userBattleNetAccount->is($account));
            $this->assertSame(GameServerRegion::EUROPE, $character->gameServerRegion->key);
            $this->assertSame(CharacterClass::CHARACTER_CLASS_WARRIOR, $character->characterClass->key);
            $this->assertSame(CharacterRace::CHARACTER_RACE_HUMAN, $character->characterRace->key);
            $this->assertSame(Faction::FACTION_ALLIANCE, $character->faction->key);
            $this->assertSame([$characterId], $account->user->characters->pluck('id')->all());
            $this->assertTrue($account->user->battleNetAccount?->is($account));
        } finally {
            $account->user->delete();
        }
    }

    #[Test]
    public function create_givenACharacterOfAnotherUser_isRejected(): void
    {
        // Arrange
        $character    = UserCharacter::factory()->create();
        $otherAccount = UserBattleNetAccount::factory()->create();

        try {
            // Act
            $rejectedBy = $this->getRejectionMessage(static fn() => UserCharacter::factory()->forAccount($otherAccount)->create([
                'blizzard_character_id' => $character->blizzard_character_id,
            ]));

            // Assert
            $this->assertStringContainsString('uc_region_realm_character_unq', (string)$rejectedBy);
        } finally {
            $character->user->delete();
            $otherAccount->user->delete();
        }
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[Test]
    #[DataProvider('create_givenTheSameBlizzardIdElsewhere_isADifferentCharacter_DataProvider')]
    public function create_givenTheSameBlizzardIdElsewhere_isADifferentCharacter(array $attributes): void
    {
        // Arrange
        $character = UserCharacter::factory()->create();

        try {
            // Act
            $rejectedBy = $this->getRejectionMessage(
                static fn() => UserCharacter::factory()->forAccount($character->userBattleNetAccount)->create([
                    'blizzard_character_id' => $character->blizzard_character_id,
                    ...$attributes,
                ]),
            );

            // Assert
            $this->assertNull($rejectedBy);
            $this->assertSame(2, $character->user->characters()->count());
        } finally {
            $character->user->delete();
        }
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function create_givenTheSameBlizzardIdElsewhere_isADifferentCharacter_DataProvider(): array
    {
        return [
            'other region' => [['game_server_region_id' => GameServerRegion::ALL[GameServerRegion::AMERICAS]]],
            'other realm'  => [['realm_slug' => 'kazzak', 'realm_name' => 'Kazzak']],
        ];
    }

    #[Test]
    public function publicCharacter_givenPrivateCharacters_returnsOnlyTheChosenOne(): void
    {
        // Arrange
        $account    = UserBattleNetAccount::factory()->create();
        $characters = UserCharacter::factory()->forAccount($account)->count(3)->create();

        try {
            // Act
            $beforeChoosing = $account->user->publicCharacter()->first();
            UserCharacter::query()->whereKey($characters[1]->id)->update(['public_user_id' => $account->user_id]);
            $afterChoosing = $account->user->publicCharacter()->first();

            // Assert
            $this->assertNull($beforeChoosing);
            $this->assertSame($characters[1]->id, $afterChoosing?->id);
        } finally {
            $account->user->delete();
        }
    }

    #[Test]
    public function create_givenAUserWhoAlreadyShowsACharacter_isRejected(): void
    {
        // Arrange
        $character = UserCharacter::factory()->shownPublicly()->create();

        try {
            // Act
            $rejectedBy = $this->getRejectionMessage(
                static fn() => UserCharacter::factory()->forAccount($character->userBattleNetAccount)->shownPublicly()->create(),
            );

            // Assert
            $this->assertStringContainsString('uc_public_user_unq', (string)$rejectedBy);
        } finally {
            $character->user->delete();
        }
    }

    #[Test]
    public function upsert_givenAPublicCharacterThatStillExists_keepsTheRowAndTheChoice(): void
    {
        // Arrange
        $character = UserCharacter::factory()->shownPublicly()->create(['level' => 80]);
        $refreshed = [
            ...collect($character->getAttributes())->except(['id', 'public_user_id'])->all(),
            'name'  => 'Renamed',
            'level' => 90,
        ];

        try {
            // Act
            UserCharacter::query()->upsert([$refreshed], ['game_server_region_id', 'realm_slug', 'blizzard_character_id']);

            // Assert
            $publicCharacter = $character->user->publicCharacter()->first();
            $this->assertSame($character->id, $publicCharacter?->id);
            $this->assertSame('Renamed', $publicCharacter->name);
            $this->assertSame(90, $publicCharacter->level);
        } finally {
            $character->user->delete();
        }
    }

    #[Test]
    public function update_givenAPublicCharacterThatMovesToAnotherUser_isRejectedUntilTheChoiceIsCleared(): void
    {
        // Arrange
        $character    = UserCharacter::factory()->shownPublicly()->create();
        $previousUser = $character->user;
        $newAccount   = UserBattleNetAccount::factory()->create();
        $move         = ['user_id' => $newAccount->user_id, 'user_battle_net_account_id' => $newAccount->id];

        try {
            // Act
            $rejectedBy = $this->getRejectionMessage(
                static fn() => UserCharacter::query()->whereKey($character->id)->update($move),
            );
            UserCharacter::query()->whereKey($character->id)->update([...$move, 'public_user_id' => null]);

            // Assert
            $this->assertStringContainsString('uc_public_user_is_owner_chk', (string)$rejectedBy);
            $this->assertSame([$character->id], $newAccount->user->characters()->pluck('id')->all());
            $this->assertNull($newAccount->user->publicCharacter()->first());
            $this->assertNull($previousUser->publicCharacter()->first());
        } finally {
            $previousUser->delete();
            $newAccount->user->delete();
        }
    }

    #[Test]
    public function upsert_givenAPublicCharacterThatMovesToAnotherUser_movesItPrivatelyOnceTheChoiceIsCleared(): void
    {
        // Arrange
        $character    = UserCharacter::factory()->shownPublicly()->create();
        $previousUser = $character->user;
        $newAccount   = UserBattleNetAccount::factory()->create();
        $incoming     = [
            ...collect($character->getAttributes())->except(['id', 'public_user_id'])->all(),
            'user_id'                    => $newAccount->user_id,
            'user_battle_net_account_id' => $newAccount->id,
        ];
        $upsert = static fn() => UserCharacter::query()->upsert(
            [$incoming],
            ['game_server_region_id', 'realm_slug', 'blizzard_character_id'],
        );

        try {
            // Act
            $rejectedBeforeClearing = $this->getRejectionMessage($upsert);
            $rejectedAfterClearing  = $this->getRejectionMessage(static fn() => DB::transaction(static function () use ($character, $newAccount, $upsert): void {
                UserCharacter::query()
                    ->where('game_server_region_id', $character->game_server_region_id)
                    ->where('realm_slug', $character->realm_slug)
                    ->where('blizzard_character_id', $character->blizzard_character_id)
                    ->where('user_id', '!=', $newAccount->user_id)
                    ->update(['public_user_id' => null]);
                $upsert();
            }));

            // Assert
            $this->assertStringContainsString('uc_public_user_is_owner_chk', (string)$rejectedBeforeClearing);
            $this->assertNull($rejectedAfterClearing);
            $this->assertSame([$character->id], $newAccount->user->characters()->pluck('id')->all());
            $this->assertNull($newAccount->user->publicCharacter()->first());
            $this->assertNull($previousUser->publicCharacter()->first());
        } finally {
            $previousUser->delete();
            $newAccount->user->delete();
        }
    }

    #[Test]
    public function delete_givenBestRunsAndScores_deletesOnlyThoseOfTheCharacter(): void
    {
        // Arrange
        $account        = UserBattleNetAccount::factory()->create();
        $character      = UserCharacter::factory()->forAccount($account)->create();
        $otherCharacter = UserCharacter::factory()->forAccount($account)->create();
        $characterIds   = [$character->id, $otherCharacter->id];
        foreach ($characterIds as $characterId) {
            UserCharacterBestRun::factory()->create(['user_character_id' => $characterId]);
            UserCharacterSeasonScore::factory()->create(['user_character_id' => $characterId]);
        }

        try {
            // Act
            $character->delete();

            // Assert
            $this->assertModelMissing($character);
            $this->assertSame(
                [$otherCharacter->id],
                UserCharacterBestRun::query()->whereIn('user_character_id', $characterIds)->pluck('user_character_id')->all(),
            );
            $this->assertSame(
                [$otherCharacter->id],
                UserCharacterSeasonScore::query()->whereIn('user_character_id', $characterIds)->pluck('user_character_id')->all(),
            );
        } finally {
            UserCharacterBestRun::query()->whereIn('user_character_id', $characterIds)->delete();
            UserCharacterSeasonScore::query()->whereIn('user_character_id', $characterIds)->delete();
            $account->user->delete();
        }
    }

    #[Test]
    public function toArray_givenAPublicCharacter_leavesOutTheChoiceAndTheBlizzardId(): void
    {
        // Arrange
        $character = UserCharacter::factory()->make([
            'user_battle_net_account_id' => 1,
            'user_id'                    => 1,
            'public_user_id'             => 1,
        ]);

        // Act
        $serialized = $character->toArray();

        // Assert
        $this->assertArrayHasKey('name', $serialized);
        $this->assertSame([], array_intersect(['blizzard_character_id', 'public_user_id'], array_keys($serialized)));
    }

    /**
     * @param callable(): mixed $write
     */
    private function getRejectionMessage(callable $write): ?string
    {
        try {
            $write();
        } catch (QueryException $exception) {
            return $exception->getMessage();
        }

        return null;
    }
}
