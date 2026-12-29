<?php

namespace Tests\Feature\Browser;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Expansion;
use App\Models\GameServerRegion;
use App\Models\Team;
use App\Models\User;
use App\Service\Expansion\ExpansionServiceInterface;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Browser\SmokeFixtures;
use Tests\Fixtures\Traits\CreatesExpansion;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Browser')]
#[Group(Tier::FULL)]
final class SmokeFixturesTest extends PublicTestCase
{
    use CreatesExpansion;

    private int $lastUserId;

    private int $lastTeamId;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.type' => 'local']);

        $this->lastUserId = (int)User::query()->max('id');
        $this->lastTeamId = (int)Team::query()->max('id');
    }

    #[Test]
    public function create_givenNonLocalAppType_throwsWithoutCreatingAUser(): void
    {
        // Arrange
        config(['app.type' => 'staging']);
        $exception = null;

        try {
            // Act
            try {
                app(SmokeFixtures::class)->create();
            } catch (RuntimeException $runtimeException) {
                $exception = $runtimeException;
            }

            // Assert
            $this->assertNotNull($exception);
            $this->assertStringContainsString('APP_TYPE=local', $exception->getMessage());
            $this->assertSame($this->lastUserId, (int)User::query()->max('id'));
        } finally {
            $this->deleteCreatedRows();
        }
    }

    #[Test]
    public function create_givenExpansionWithoutSeasons_createsRoutesOfADungeonWithASeason(): void
    {
        // Arrange
        $releasedAt = Carbon::parse((string)Expansion::query()->max('released_at'))->addYear();
        $expansion  = $this->createExpansion(['released_at' => $releasedAt]);
        Carbon::setTestNow($releasedAt->copy()->addDays(3));

        try {
            $currentExpansion = app(ExpansionServiceInterface::class)->getCurrentExpansion(GameServerRegion::getDefaultRegion());

            // Act
            $state = app(SmokeFixtures::class)->create();

            // Assert
            $this->assertSame($expansion->id, $currentExpansion->id);
            $dungeonRoutes = DungeonRoute::query()->where('author_id', $state['userId'])->get();
            $this->assertCount(2, $dungeonRoutes);
            $this->assertNotNull($dungeonRoutes->firstOrFail()->season_id);
        } finally {
            Carbon::setTestNow();
            $this->deleteCreatedRows();
        }
    }

    #[Test]
    public function delete_givenCreatedState_returnsTheDatabaseToWhatItWas(): void
    {
        try {
            // Arrange
            $state      = app(SmokeFixtures::class)->create();
            $routeCount = DungeonRoute::query()->where('author_id', $state['userId'])->count();

            // Act
            app(SmokeFixtures::class)->delete($state);

            // Assert
            $this->assertSame(2, $routeCount);
            $this->assertSame(0, DungeonRoute::query()->where('author_id', $state['userId'])->count());
            $this->assertNull(User::query()->find($state['userId']));
            $this->assertNull(Team::query()->find($state['teamId']));
        } finally {
            $this->deleteCreatedRows();
        }
    }

    /**
     * Cleans up without SmokeFixtures::delete(), which is what these tests may find broken.
     */
    private function deleteCreatedRows(): void
    {
        Team::query()->where('id', '>', $this->lastTeamId)->where('name', 'Browser smoke test')->get()->each->delete();
        User::query()->where('id', '>', $this->lastUserId)->where('name', 'Browser smoke test')->get()->each->delete();
    }
}
