<?php

namespace Tests\Feature\App\Models;

use App\Models\GameServerRegion;
use App\Models\User;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('GameServerRegion')]
#[Group(Tier::FULL)]
final class GameServerRegionTest extends PublicTestCase
{
    #[Test]
    public function GameServerRegion_givenSeededRows_haveTheirKey(): void
    {
        // Arrange
        $expectedKeysById = array_flip(GameServerRegion::ALL);

        // Act
        $rows = GameServerRegion::query()->orderBy('id')->get(['id', 'key']);

        // Assert
        $this->assertCount(count($expectedKeysById), $rows);
        foreach ($rows as $row) {
            $this->assertSame($expectedKeysById[$row->id], $row->key, sprintf('%s %d has the wrong key', GameServerRegion::class, $row->id));
        }
    }

    #[Test]
    public function getUserOrDefaultRegion_givenGuest_returnsRegionWithDefaultKey(): void
    {
        // Arrange
        $id = GameServerRegion::ALL[GameServerRegion::DEFAULT_REGION];

        // Act
        $region = GameServerRegion::getUserOrDefaultRegion(null);

        // Assert
        $this->assertInstanceOf(GameServerRegion::class, $region);
        $this->assertSame($id, $region->id);
        $this->assertSame(GameServerRegion::DEFAULT_REGION, $region->key);
    }

    #[Test]
    public function getUserOrDefaultRegion_givenUserWithRegion_returnsTheUsersRegion(): void
    {
        // Arrange
        $user = User::factory()->create(['game_server_region_id' => GameServerRegion::ALL[GameServerRegion::EUROPE]]);

        try {
            // Act
            $region = GameServerRegion::getUserOrDefaultRegion($user);

            // Assert
            $this->assertSame(GameServerRegion::EUROPE, $region->key);
        } finally {
            $user->delete();
        }
    }

    #[Test]
    public function getUserOrDefaultRegion_givenUserWhileAnotherUserIsLoggedIn_returnsThePassedUsersRegion(): void
    {
        // Arrange
        $loggedInUser = User::factory()->create(['game_server_region_id' => GameServerRegion::ALL[GameServerRegion::KOREA]]);
        $user         = User::factory()->create(['game_server_region_id' => GameServerRegion::ALL[GameServerRegion::EUROPE]]);

        try {
            $this->actingAs($loggedInUser);

            // Act
            $region = GameServerRegion::getUserOrDefaultRegion($user);

            // Assert
            $this->assertSame(GameServerRegion::EUROPE, $region->key);
        } finally {
            $user->delete();
            $loggedInUser->delete();
        }
    }

    #[Test]
    public function getUserOrDefaultRegion_givenNullWhileUserIsLoggedIn_returnsTheDefaultRegion(): void
    {
        // Arrange
        $loggedInUser = User::factory()->create(['game_server_region_id' => GameServerRegion::ALL[GameServerRegion::EUROPE]]);

        try {
            $this->actingAs($loggedInUser);

            // Act
            $region = GameServerRegion::getUserOrDefaultRegion(null);

            // Assert
            $this->assertSame(GameServerRegion::DEFAULT_REGION, $region->key);
        } finally {
            $loggedInUser->delete();
        }
    }

    #[Test]
    public function getRegionEpochByDate_givenEuropeKey_returnsEuEpochChangeDate(): void
    {
        // Arrange
        $europe = GameServerRegion::query()->findOrFail(GameServerRegion::ALL[GameServerRegion::EUROPE]);

        // Act
        $epoch = $europe->getRegionEpochByDate(Carbon::parse(GameServerRegion::EU_EPOCH_CHANGE_STARTED_AT_DATE)->addWeek());

        // Assert
        $this->assertTrue(Carbon::parse(GameServerRegion::EU_EPOCH_CHANGE_DATE)->equalTo($epoch));
    }
}
