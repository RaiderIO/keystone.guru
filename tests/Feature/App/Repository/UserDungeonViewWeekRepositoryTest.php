<?php

namespace Tests\Feature\App\Repository;

use App\Models\Dungeon;
use App\Models\PageView;
use App\Models\User;
use App\Models\UserDungeonViewWeek;
use App\Repositories\Database\UserDungeonViewWeekRepository;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('PageView')]
#[Group(Tier::FULL)]
final class UserDungeonViewWeekRepositoryTest extends PublicTestCase
{
    /**
     * page-views:prune also deletes the rows of these users afterwards, so only a call of the repository itself shows
     * that they are never written.
     */
    #[Test]
    public function aggregateWeek_givenAnOptedOutUser_writesOnlyTheWeekOfTheOtherUser(): void
    {
        // Arrange
        $weekStart    = Carbon::today()->startOfWeek(Carbon::MONDAY)->subWeek();
        $user         = User::factory()->create();
        $optedOutUser = User::factory()->create();
        $optedOutUser->forceFill(['dungeon_view_weeks_opt_out' => true])->save();
        $userIds = [$user->id, $optedOutUser->id];

        try {
            foreach ($userIds as $userId) {
                PageView::forceCreate([
                    'user_id'     => $userId,
                    'model_id'    => 1,
                    'model_class' => Dungeon::class,
                    'session_id'  => 'test-session',
                    'source'      => Dungeon::PAGE_VIEW_SOURCE_VIEW_DUNGEON,
                    'created_at'  => $weekStart,
                    'updated_at'  => $weekStart,
                ]);
            }

            // Act
            new UserDungeonViewWeekRepository()->aggregateWeek($weekStart);

            // Assert
            $this->assertSame([$user->id], UserDungeonViewWeek::query()->whereIn('user_id', $userIds)->pluck('user_id')->all());
        } finally {
            PageView::query()->whereIn('user_id', $userIds)->delete();
            UserDungeonViewWeek::query()->whereIn('user_id', $userIds)->delete();
            $user->delete();
            $optedOutUser->delete();
        }
    }
}
