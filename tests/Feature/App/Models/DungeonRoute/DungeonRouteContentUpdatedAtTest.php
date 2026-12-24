<?php

namespace Tests\Feature\App\Models\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('DungeonRoute')]
#[Group(Tier::FULL)]
final class DungeonRouteContentUpdatedAtTest extends PublicTestCase
{
    private const string BACKDATED_AT = '2026-01-01 00:00:00';

    #[Test]
    public function save_givenAnEditedTitle_movesContentUpdatedAtWithUpdatedAt(): void
    {
        $dungeonRoute = null;

        try {
            // Arrange
            Carbon::setTestNow(Carbon::parse('2026-06-01 12:00:00'));
            $dungeonRoute = $this->createBackdatedRoute();

            // Act
            $dungeonRoute->update(['title' => 'An edited title']);

            // Assert
            $fresh = self::freshModel($dungeonRoute);
            $this->assertSame('2026-06-01 12:00:00', $fresh->updated_at->toDateTimeString());
            $this->assertSame('2026-06-01 12:00:00', $fresh->content_updated_at?->toDateTimeString());
        } finally {
            Carbon::setTestNow();
            $dungeonRoute?->delete();
        }
    }

    #[Test]
    public function touch_givenARoute_movesContentUpdatedAtWithUpdatedAt(): void
    {
        $dungeonRoute = null;

        try {
            // Arrange
            Carbon::setTestNow(Carbon::parse('2026-06-01 12:00:00'));
            $dungeonRoute = $this->createBackdatedRoute();

            // Act
            $dungeonRoute->touch();

            // Assert
            $fresh = self::freshModel($dungeonRoute);
            $this->assertSame('2026-06-01 12:00:00', $fresh->updated_at->toDateTimeString());
            $this->assertSame('2026-06-01 12:00:00', $fresh->content_updated_at?->toDateTimeString());
        } finally {
            Carbon::setTestNow();
            $dungeonRoute?->delete();
        }
    }

    private function createBackdatedRoute(): DungeonRoute
    {
        $dungeonRoute = DungeonRoute::factory()->create();
        DungeonRoute::query()->whereKey($dungeonRoute->id)->toBase()->update([
            'updated_at'         => self::BACKDATED_AT,
            'content_updated_at' => self::BACKDATED_AT,
        ]);

        return self::freshModel($dungeonRoute);
    }
}
