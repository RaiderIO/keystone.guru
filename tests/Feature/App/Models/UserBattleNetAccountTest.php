<?php

namespace Tests\Feature\App\Models;

use App\Models\User;
use App\Models\UserBattleNetAccount;
use App\Models\UserCharacter;
use App\Models\UserCharacterBestRun;
use Illuminate\Database\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('User')]
#[Group('BattleNet')]
final class UserBattleNetAccountTest extends PublicTestCase
{
    #[Test]
    public function create_givenAnAccountLinkedToAnotherUser_isRejected(): void
    {
        // Arrange
        $account   = UserBattleNetAccount::factory()->create();
        $otherUser = User::factory()->create();

        try {
            // Act
            $rejectedBy = $this->getRejectionMessage([
                'user_id'               => $otherUser->id,
                'battle_net_account_id' => $account->battle_net_account_id,
            ]);

            // Assert
            $this->assertStringContainsString('ubna_account_unq', $rejectedBy);
        } finally {
            $account->user->delete();
            $otherUser->delete();
        }
    }

    #[Test]
    public function create_givenAUserWithALinkedAccount_isRejected(): void
    {
        // Arrange
        $account = UserBattleNetAccount::factory()->create();

        try {
            // Act
            $rejectedBy = $this->getRejectionMessage(['user_id' => $account->user_id]);

            // Assert
            $this->assertStringContainsString('ubna_user_unq', $rejectedBy);
        } finally {
            $account->user->delete();
        }
    }

    #[Test]
    public function delete_givenCharacters_deletesOnlyThoseOfTheAccount(): void
    {
        // Arrange
        $account        = UserBattleNetAccount::factory()->create();
        $otherAccount   = UserBattleNetAccount::factory()->create();
        $characters     = UserCharacter::factory()->forAccount($account)->count(2)->create();
        $otherCharacter = UserCharacter::factory()->forAccount($otherAccount)->create();
        foreach ([...$characters, $otherCharacter] as $character) {
            UserCharacterBestRun::factory()->create(['user_character_id' => $character->id]);
        }

        try {
            // Act
            $account->delete();

            // Assert
            $this->assertSame(
                [$otherCharacter->id],
                UserCharacter::query()->whereIn('user_id', [$account->user_id, $otherAccount->user_id])->pluck('id')->all(),
            );
            $this->assertSame(
                [$otherCharacter->id],
                UserCharacterBestRun::query()->whereIn('user_character_id', [...$characters->modelKeys(), $otherCharacter->id])->pluck('user_character_id')->all(),
            );
        } finally {
            UserCharacterBestRun::query()->whereIn('user_character_id', [...$characters->modelKeys(), $otherCharacter->id])->delete();
            $account->user->delete();
            $otherAccount->user->delete();
        }
    }

    #[Test]
    public function toArray_givenAnAccount_leavesOutWhatIdentifiesItAtBlizzard(): void
    {
        // Arrange
        $account = UserBattleNetAccount::factory()->make(['user_id' => 1]);

        // Act
        $serialized = $account->toArray();

        // Assert
        $this->assertArrayHasKey('user_id', $serialized);
        $this->assertSame([], array_intersect(['battle_net_account_id', 'battletag', 'scope'], array_keys($serialized)));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function getRejectionMessage(array $attributes): string
    {
        try {
            UserBattleNetAccount::factory()->create($attributes);
        } catch (UniqueConstraintViolationException $exception) {
            return $exception->getMessage();
        }

        return 'the account was not rejected';
    }
}
