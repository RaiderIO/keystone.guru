<?php

namespace Tests\Feature\Service\Notification;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameVersion\GameVersion;
use App\Models\Patreon\PatreonBenefit;
use App\Models\Patreon\PatreonUserLink;
use App\Models\PublishedState;
use App\Models\User;
use App\Service\Notification\Dtos\NotificationUserFilter;
use App\Service\Notification\NotificationTarget;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Service')]
#[Group('Notification')]
#[Group(Tier::FULL)]
final class NotificationTargetFilterTest extends PublicTestCase
{
    /** @var array<int, User> */
    private array $users = [];

    #[Test]
    public function newUserIdQuery_givenCreatedRouteWithinDays_matchesOnlyUsersWithARecentNonSandboxNonDemoRoute(): void
    {
        try {
            // Arrange
            $justInside       = $this->createUser();
            $justOutside      = $this->createUser();
            $recentSandbox    = $this->createUser();
            $recentDemo       = $this->createUser();
            $withoutAnyRoutes = $this->createUser();
            // An unpublished route still counts: creating one is the activity
            $this->createRoute($justInside, ['created_at' => Carbon::now()->subDays(7)->addHour(), 'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED]]);
            $this->createRoute($justOutside, ['created_at' => Carbon::now()->subDays(7)->subHour()]);
            $this->createRoute($recentSandbox, ['created_at' => Carbon::now()->subDay(), 'expires_at' => Carbon::now()->addHour()]);
            $this->createRoute($recentDemo, ['created_at' => Carbon::now()->subDay(), 'demo' => true]);

            // Act
            $matchingUserIds = $this->getMatchingFixtureUserIds(new NotificationUserFilter(createdRouteWithinDays: 7));

            // Assert
            self::assertSame([$justInside->id], $matchingUserIds);
            self::assertNotContains($withoutAnyRoutes->id, $matchingUserIds);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function newUserIdQuery_givenMinimumPublicRoutes_matchesOnlyUsersWithAtLeastThatManyWorldRoutes(): void
    {
        try {
            // Arrange
            $atMinimum    = $this->createUser();
            $belowMinimum = $this->createUser();
            $this->createRoute($atMinimum);
            $this->createRoute($atMinimum);
            // One qualifying route, plus one of every kind that must not count towards the minimum
            $this->createRoute($belowMinimum);
            $this->createRoute($belowMinimum, ['published_state_id' => PublishedState::ALL[PublishedState::WORLD_WITH_LINK]]);
            $this->createRoute($belowMinimum, ['expires_at' => Carbon::now()->addHour()]);
            $this->createRoute($belowMinimum, ['demo' => true]);

            // Act
            $matchingUserIds = $this->getMatchingFixtureUserIds(new NotificationUserFilter(minimumPublicRoutes: 2));

            // Assert
            self::assertSame([$atMinimum->id], $matchingUserIds);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function newUserIdQuery_givenPatronsOnly_matchesOnlyUsersCurrentlyHoldingABenefit(): void
    {
        try {
            // Arrange
            $patron       = $this->createUser();
            $formerPatron = $this->createUser();
            $neverPatron  = $this->createUser();
            $this->createPatreonLink($patron, [PatreonBenefit::ALL[PatreonBenefit::ANIMATED_POLYLINES]]);
            $this->createPatreonLink($formerPatron, []);

            // Act
            $matchingUserIds = $this->getMatchingFixtureUserIds(new NotificationUserFilter(patronsOnly: true));

            // Assert
            self::assertSame([$patron->id], $matchingUserIds);
            self::assertNotContains($neverPatron->id, $matchingUserIds);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function newUserIdQuery_givenPatreonBenefit_matchesOnlyUsersHoldingThatBenefit(): void
    {
        try {
            // Arrange
            $holder      = $this->createUser();
            $otherPatron = $this->createUser();
            $this->createPatreonLink($holder, [PatreonBenefit::ALL[PatreonBenefit::AD_FREE], PatreonBenefit::ALL[PatreonBenefit::ANIMATED_POLYLINES]]);
            $this->createPatreonLink($otherPatron, [PatreonBenefit::ALL[PatreonBenefit::ANIMATED_POLYLINES]]);

            // Act
            $matchingUserIds = $this->getMatchingFixtureUserIds(new NotificationUserFilter(patreonBenefitId: PatreonBenefit::ALL[PatreonBenefit::AD_FREE]));

            // Assert
            self::assertSame([$holder->id], $matchingUserIds);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function newUserIdQuery_givenNonDefaultGameVersion_matchesOnlyUsersPreferringIt(): void
    {
        try {
            // Arrange
            $classicUser        = $this->createUser(['game_version_id' => GameVersion::ALL[GameVersion::GAME_VERSION_CLASSIC_ERA]]);
            $retailUser         = $this->createUser(['game_version_id' => GameVersion::ALL[GameVersion::GAME_VERSION_RETAIL]]);
            $userWithoutVersion = $this->createUser(['game_version_id' => null]);

            // Act
            $matchingUserIds = $this->getMatchingFixtureUserIds(new NotificationUserFilter(gameVersionId: GameVersion::ALL[GameVersion::GAME_VERSION_CLASSIC_ERA]));

            // Assert
            self::assertSame([$classicUser->id], $matchingUserIds);
            self::assertNotContains($retailUser->id, $matchingUserIds);
            self::assertNotContains($userWithoutVersion->id, $matchingUserIds);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function newUserIdQuery_givenDefaultGameVersion_alsoMatchesUsersWithoutAPreference(): void
    {
        try {
            // Arrange
            $classicUser        = $this->createUser(['game_version_id' => GameVersion::ALL[GameVersion::GAME_VERSION_CLASSIC_ERA]]);
            $retailUser         = $this->createUser(['game_version_id' => GameVersion::ALL[GameVersion::GAME_VERSION_RETAIL]]);
            $userWithoutVersion = $this->createUser(['game_version_id' => null]);

            // Act
            $matchingUserIds = $this->getMatchingFixtureUserIds(new NotificationUserFilter(gameVersionId: GameVersion::getDefaultGameVersion()->id));

            // Assert
            self::assertSame([$retailUser->id, $userWithoutVersion->id], $matchingUserIds);
            self::assertNotContains($classicUser->id, $matchingUserIds);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function newUserIdQuery_givenSeveralCriteria_matchesOnlyUsersMeetingAllOfThem(): void
    {
        try {
            // Arrange
            $classicPatron    = $this->createUser(['game_version_id' => GameVersion::ALL[GameVersion::GAME_VERSION_CLASSIC_ERA]]);
            $classicNonPatron = $this->createUser(['game_version_id' => GameVersion::ALL[GameVersion::GAME_VERSION_CLASSIC_ERA]]);
            $retailPatron     = $this->createUser(['game_version_id' => GameVersion::ALL[GameVersion::GAME_VERSION_RETAIL]]);
            $this->createPatreonLink($classicPatron, [PatreonBenefit::ALL[PatreonBenefit::AD_FREE]]);
            $this->createPatreonLink($retailPatron, [PatreonBenefit::ALL[PatreonBenefit::AD_FREE]]);

            // Act
            $matchingUserIds = $this->getMatchingFixtureUserIds(new NotificationUserFilter(
                patronsOnly: true,
                gameVersionId: GameVersion::ALL[GameVersion::GAME_VERSION_CLASSIC_ERA],
            ));

            // Assert
            self::assertSame([$classicPatron->id], $matchingUserIds);
            self::assertNotContains($classicNonPatron->id, $matchingUserIds);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function newUserIdQuery_givenEmptyFilter_matchesNobody(): void
    {
        try {
            // Arrange
            $this->createUser();

            // Act
            $matchingUserCount = NotificationTarget::filter(new NotificationUserFilter())->newUserIdQuery()->count();

            // Assert
            self::assertSame(0, $matchingUserCount);
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * @return array<int, int>
     */
    private function getMatchingFixtureUserIds(NotificationUserFilter $filter): array
    {
        return NotificationTarget::filter($filter)
            ->newUserIdQuery()
            ->whereIn('users.id', array_map(static fn(User $user): int => $user->id, $this->users))
            ->orderBy('users.id')
            ->pluck('users.id')
            ->map(static fn($id): int => (int)$id)
            ->all();
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createUser(array $attributes = []): User
    {
        $user          = User::factory()->create($attributes);
        $this->users[] = $user;

        return $user;
    }

    /**
     * A non-sandbox, non-demo route published to the world unless the attributes say otherwise.
     *
     * @param array<string, mixed> $attributes
     */
    private function createRoute(User $author, array $attributes = []): DungeonRoute
    {
        return DungeonRoute::factory()->create(array_merge([
            'author_id'          => $author->id,
            'expires_at'         => null,
            'demo'               => false,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
        ], $attributes));
    }

    /**
     * @param array<int, int> $patreonBenefitIds
     */
    private function createPatreonLink(User $user, array $patreonBenefitIds): void
    {
        $patreonUserLink = PatreonUserLink::factory()->create(['user_id' => $user->id, 'email' => $user->email]);
        $patreonUserLink->patreonBenefits()->attach($patreonBenefitIds);
    }

    private function cleanUp(): void
    {
        foreach ($this->users as $user) {
            $user->delete();
        }

        $this->users = [];
    }
}
