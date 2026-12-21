<?php

namespace Tests\Feature\Browser;

use App\Features\DungeonRouteCompare;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Feature\Feature;
use App\Models\Team;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Browser\SmokeFixtures;
use Tests\TestCases\PublicTestCase;

#[Group('Browser')]
final class SmokeFixturesTest extends PublicTestCase
{
    #[Test]
    public function create_givenNonLocalAppType_throwsWithoutCreatingAUser(): void
    {
        // Arrange
        config(['app.type' => 'staging']);
        $userCount = User::query()->count();

        // Act
        $exception = null;

        try {
            $state = app(SmokeFixtures::class)->create();
            config(['app.type' => 'local']);
            app(SmokeFixtures::class)->delete($state);
        } catch (RuntimeException $runtimeException) {
            $exception = $runtimeException;
        }

        // Assert
        $this->assertNotNull($exception);
        $this->assertStringContainsString('APP_TYPE=local', $exception->getMessage());
        $this->assertSame($userCount, User::query()->count());
    }

    #[Test]
    public function delete_givenCreatedState_returnsTheDatabaseToWhatItWas(): void
    {
        // Arrange
        // phpunit.xml keeps feature values in memory; the switch the fixtures restore is a database row
        config(['app.type' => 'local', 'pennant.default' => 'database']);
        $compareValue = $this->getStoredCompareValue();
        $state        = app(SmokeFixtures::class)->create();
        $routeCount   = DungeonRoute::query()->where('author_id', $state['userId'])->count();
        $createdValue = $this->getStoredCompareValue();

        // Act
        app(SmokeFixtures::class)->delete($state);

        // Assert
        $this->assertSame(2, $routeCount);
        $this->assertSame('true', $createdValue);
        $this->assertSame(0, DungeonRoute::query()->where('author_id', $state['userId'])->count());
        $this->assertNull(User::query()->find($state['userId']));
        $this->assertNull(Team::query()->find($state['teamId']));
        $this->assertSame($compareValue, $this->getStoredCompareValue());
    }

    private function getStoredCompareValue(): ?string
    {
        return Feature::query()
            ->where('name', DungeonRouteCompare::class)
            ->where('scope', sprintf('%s|%d', User::class, Feature::ADMIN_USER_ID))
            ->value('value');
    }
}
