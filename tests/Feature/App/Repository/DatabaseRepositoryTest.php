<?php

namespace Tests\Feature\App\Repository;

use App\Models\Notification\GlobalNotificationRead;
use App\Repositories\Database\DatabaseRepository;
use Illuminate\Database\Eloquent\Builder;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Tier\Tier;

#[Group('Repository')]
#[Group(Tier::FULL)]
final class DatabaseRepositoryTest extends TestCase
{
    /** No notification message has an id this high, so these reads match nothing seeded. */
    private const int MATCHING_MESSAGE_ID = 2_000_000_001;

    private const int OTHER_MESSAGE_ID = 2_000_000_002;

    #[Test]
    public function deleteInChunks_givenMatchesSpanningSeveralChunks_deletesAllMatchesAndCountsThem(): void
    {
        try {
            // Arrange
            foreach ([1, 2, 3] as $userId) {
                GlobalNotificationRead::factory()->create(['user_id' => $userId, 'notification_message_id' => self::MATCHING_MESSAGE_ID]);
            }
            $survivor   = GlobalNotificationRead::factory()->create(['user_id' => 1, 'notification_message_id' => self::OTHER_MESSAGE_ID]);
            $repository = new class extends DatabaseRepository {
                public function __construct()
                {
                    parent::__construct(GlobalNotificationRead::class);
                }

                /**
                 * @param Builder<GlobalNotificationRead> $query
                 */
                public function deleteInChunksPublic(Builder $query, int $chunkSize): int
                {
                    return $this->deleteInChunks($query, $chunkSize);
                }
            };

            // Act
            $result = $repository->deleteInChunksPublic(
                GlobalNotificationRead::query()->where('notification_message_id', self::MATCHING_MESSAGE_ID),
                2,
            );

            // Assert
            $this->assertSame(3, $result);
            $this->assertFalse(GlobalNotificationRead::query()->where('notification_message_id', self::MATCHING_MESSAGE_ID)->exists());
            $this->assertTrue(GlobalNotificationRead::query()->whereKey($survivor->id)->exists());
        } finally {
            GlobalNotificationRead::query()
                ->whereIn('notification_message_id', [self::MATCHING_MESSAGE_ID, self::OTHER_MESSAGE_ID])
                ->delete();
        }
    }
}
