<?php

namespace Tests\Feature\App\Service\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Season;
use App\Models\User;
use App\Models\UserCharacter;
use App\Repositories\Interfaces\UserCharacterBestRunRepositoryInterface;
use App\Service\BattleNet\BattleNetAccountLinkServiceInterface;
use App\Service\DungeonRoute\DungeonRouteAuthorCharacterPageResolver;
use App\Service\UserCharacter\UserCharacterScoreServiceInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesTimedRoutes;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group(Tier::FULL)]
#[Group('DungeonRoute')]
#[Group('DungeonRouteAuthorCharacterPageResolver')]
final class DungeonRouteAuthorCharacterPageResolverTest extends PublicTestCase
{
    use CreatesTimedRoutes;

    #[Test]
    #[DataProvider('getAuthorTimedRun_givenATimedLevel_comparesItToTheLowestLevel_DataProvider')]
    public function getAuthorTimedRun_givenATimedLevel_comparesItToTheLowestLevel(int $timedLevel, bool $expected): void
    {
        // Arrange
        $author = $this->createAuthor();
        $this->createTimedRun($this->createCharacter($author, isPublic: true), $timedLevel);
        $route = $this->createRouteBy($author, ['level_min' => 10, 'level_max' => 15]);

        try {
            // Act
            $result = $this->isTimed($route);

            // Assert
            $this->assertSame($expected, $result);
        } finally {
            $this->deleteRoutesAndUsers([$route], [$author]);
        }
    }

    /** @return array<string, array{int, bool}> */
    public static function getAuthorTimedRun_givenATimedLevel_comparesItToTheLowestLevel_DataProvider(): array
    {
        return [
            'just below'                           => [9, false],
            'equal'                                => [10, true],
            'above, but below the highest level'   => [11, true],
            'above the highest level of the route' => [20, true],
        ];
    }

    #[Test]
    public function getAuthorTimedRun_givenARunAboveTheLowestLevel_returnsItsOwnLevelAndCharacter(): void
    {
        // Arrange
        $author = $this->createAuthor();
        $this->createTimedRun($this->createCharacter($author, isPublic: true), 18);
        $route = $this->createRouteBy($author, ['level_min' => 12, 'level_max' => 20]);

        try {
            // Act
            $timedRun = $this->resolver([$route])->getAuthorTimedRun($route);

            // Assert
            $this->assertSame([
                'key_level'     => 18,
                'character_url' => sprintf('https://raiderio.com/characters/eu/tarren-mill/%s', self::CHARACTER_NAME),
            ], $timedRun?->toArray());
        } finally {
            $this->deleteRoutesAndUsers([$route], [$author]);
        }
    }

    #[Test]
    #[DataProvider('getAuthorTimedRun_givenARouteTheRunIsNotFor_returnsNull_DataProvider')]
    public function getAuthorTimedRun_givenARouteTheRunIsNotFor_returnsNull(string $case): void
    {
        // Arrange
        $author = $this->createAuthor();
        $this->createTimedRun($this->createCharacter($author, isPublic: true), 20);
        $matching = $this->createRouteBy($author);
        $route    = $this->createRouteBy($author, match ($case) {
            'another season'  => ['season_id' => Season::query()->where('id', '!=', $this->currentSeason()->id)->firstOrFail()->id],
            'another dungeon' => ['dungeon_id' => $this->seasonDungeon(1)->id],
            'no season'       => ['season_id' => null],
            default           => ['level_min' => null, 'level_max' => null],
        });
        $resolver = $this->resolver([$matching, $route]);

        try {
            // Act
            $result = $resolver->getAuthorTimedRun($route) !== null;

            // Assert
            $this->assertFalse($result);
            $this->assertTrue($resolver->getAuthorTimedRun($matching) !== null);
        } finally {
            $this->deleteRoutesAndUsers([$route, $matching], [$author]);
        }
    }

    /** @return array<string, array{string}> */
    public static function getAuthorTimedRun_givenARouteTheRunIsNotFor_returnsNull_DataProvider(): array
    {
        return [
            'another season'  => ['another season'],
            'another dungeon' => ['another dungeon'],
            'no season'       => ['no season'],
            'no lowest level' => ['no lowest level'],
        ];
    }

    #[Test]
    public function getAuthorTimedRun_givenARunOfAnotherAuthor_returnsNull(): void
    {
        // Arrange
        $author      = $this->createAuthor();
        $otherAuthor = $this->createAuthor();
        $this->createTimedRun($this->createCharacter($author, isPublic: true), 20);
        $route      = $this->createRouteBy($author);
        $otherRoute = $this->createRouteBy($otherAuthor);
        $resolver   = $this->resolver([$route, $otherRoute]);

        try {
            // Act
            $result = $resolver->getAuthorTimedRun($otherRoute) !== null;

            // Assert
            $this->assertFalse($result);
            $this->assertTrue($resolver->getAuthorTimedRun($route) !== null);
        } finally {
            $this->deleteRoutesAndUsers([$route, $otherRoute], [$author, $otherAuthor]);
        }
    }

    /**
     * @param int|null $shownLevel  What the shown character timed. Null when it timed nothing, or when none is shown.
     * @param int|null $hiddenLevel The same for the hidden character.
     */
    #[Test]
    #[DataProvider('getAuthorTimedRun_givenAHiddenCharacter_countsOnlyTheShownOne_DataProvider')]
    public function getAuthorTimedRun_givenAHiddenCharacter_countsOnlyTheShownOne(bool $showsCharacter, ?int $shownLevel, ?int $hiddenLevel, bool $expected): void
    {
        // Arrange
        $author = $this->createAuthor();
        $hidden = $this->createCharacter($author);
        $shown  = $showsCharacter ? $this->createCharacter($author, isPublic: true) : null;
        if ($hiddenLevel !== null) {
            $this->createTimedRun($hidden, $hiddenLevel);
        }
        if ($shown !== null && $shownLevel !== null) {
            $this->createTimedRun($shown, $shownLevel);
        }
        $route = $this->createRouteBy($author, ['level_min' => 12]);

        try {
            // Act
            $result = $this->isTimed($route);

            // Assert
            $this->assertSame($expected, $result);
        } finally {
            $this->deleteRoutesAndUsers([$route], [$author]);
        }
    }

    /** @return array<string, array{bool, int|null, int|null, bool}> */
    public static function getAuthorTimedRun_givenAHiddenCharacter_countsOnlyTheShownOne_DataProvider(): array
    {
        return [
            'none shown, hidden one timed it'               => [false, null, 20, false],
            'shown one timed nothing, hidden one timed it'  => [true, null, 20, false],
            'shown one timed it lower, hidden one timed it' => [true, 11, 20, false],
            'shown one timed it, hidden one timed it lower' => [true, 12, 5, true],
            'shown one timed it, hidden one timed nothing'  => [true, 12, null, true],
        ];
    }

    #[Test]
    public function getAuthorTimedRun_givenAnotherOrNoCharacterIsShown_followsTheChoiceAtOnce(): void
    {
        // Arrange
        $author     = $this->createAuthor();
        $timedIt    = $this->createCharacter($author, isPublic: true);
        $timedLower = $this->createCharacter($author);
        $this->createTimedRun($timedIt, 20);
        $this->createTimedRun($timedLower, 5);
        $route = $this->createRouteBy($author);

        try {
            $results = ['shown at first' => $this->isTimed($route)];

            // Act
            foreach (['switched' => $timedLower, 'switched back' => $timedIt, 'hidden' => null] as $step => $userCharacter) {
                app(BattleNetAccountLinkServiceInterface::class)->setPublicCharacter($author, $userCharacter);
                $results[$step] = $this->isTimed($route);
            }

            // Assert
            $this->assertSame(['shown at first' => true, 'switched' => false, 'switched back' => true, 'hidden' => false], $results);
        } finally {
            $this->deleteRoutesAndUsers([$route], [$author]);
        }
    }

    #[Test]
    public function getAuthorTimedRun_givenTheAuthorUnlinkedTheirCharacters_returnsNull(): void
    {
        // Arrange
        $author = $this->createAuthor();
        $this->createTimedRun($this->createCharacter($author, isPublic: true), 20);
        $route = $this->createRouteBy($author);

        try {
            $resultBefore = $this->isTimed($route);

            // Act
            $author->characters()->get()->each(static fn(UserCharacter $userCharacter) => $userCharacter->delete());
            $result = $this->isTimed($route);

            // Assert
            $this->assertSame([true, false], [$resultBefore, $result]);
        } finally {
            $this->deleteRoutesAndUsers([$route], [$author]);
        }
    }

    #[Test]
    public function getAuthorTimedRun_givenAPageOfRoutesOfSeveralAuthors_queriesOnce(): void
    {
        // Arrange
        $authors = [$this->createAuthor(), $this->createAuthor(), $this->createAuthor()];
        $routes  = [];
        foreach ($authors as $author) {
            $this->createTimedRun($this->createCharacter($author, isPublic: true), 12);
            $routes[] = $this->createRouteBy($author);
            $routes[] = $this->createRouteBy($author, ['level_min' => 15]);
        }
        $resolver = $this->resolver($routes);

        try {
            // Act
            [$results, $queries] = $this->countCharacterQueries(static fn(): array => array_map(static fn(DungeonRoute $route): bool => $resolver->getAuthorTimedRun($route) !== null, $routes));

            // Assert
            $this->assertSame([true, false, true, false, true, false], $results);
            $this->assertSame(1, $queries);
        } finally {
            $this->deleteRoutesAndUsers($routes, $authors);
        }
    }

    #[Test]
    public function getAuthorTimedRun_givenTheFeatureIsOff_returnsNullWithoutAQuery(): void
    {
        // Arrange
        $author = $this->createAuthor();
        $this->createTimedRun($this->createCharacter($author, isPublic: true), 20);
        $route    = $this->createRouteBy($author);
        $resolver = $this->resolver([$route], isActive: false);

        try {
            // Act
            [$result, $queries] = $this->countCharacterQueries(static fn(): bool => $resolver->getAuthorTimedRun($route) !== null);

            // Assert
            $this->assertFalse($result);
            $this->assertSame(0, $queries);
            $this->assertTrue($this->isTimed($route));
        } finally {
            $this->deleteRoutesAndUsers([$route], [$author]);
        }
    }

    #[Test]
    public function getAuthorTimedRun_givenNoRouteThatCanQualify_doesNotQuery(): void
    {
        // Arrange
        $author   = $this->createAuthor();
        $routes   = [$this->createRouteBy($author, ['season_id' => null]), $this->createRouteBy($author, ['level_min' => null])];
        $resolver = $this->resolver($routes);

        try {
            // Act
            [$results, $queries] = $this->countCharacterQueries(static fn(): array => array_map(static fn(DungeonRoute $route): bool => $resolver->getAuthorTimedRun($route) !== null, $routes));

            // Assert
            $this->assertSame([false, false], $results);
            $this->assertSame(0, $queries);
        } finally {
            $this->deleteRoutesAndUsers($routes, [$author]);
        }
    }

    #[Test]
    public function getAuthorScore_givenARouteWithoutSeasonOrLevel_returnsIt(): void
    {
        // Arrange
        $author = $this->createAuthor();
        $this->setScore($this->createCharacter($author, isPublic: true), 2500.5);
        $route = $this->createRouteBy($author, ['season_id' => null, 'level_min' => null]);

        try {
            // Act
            $score = $this->resolver([$route])->getAuthorScore($route);

            // Assert
            $this->assertSame(2500.5, $score?->score);
        } finally {
            $this->deleteRoutesAndUsers([$route], [$author]);
        }
    }

    #[Test]
    public function getAuthorScore_givenARouteThatIsNotOnThePage_answersForItToo(): void
    {
        // Arrange
        $authors = [$this->createAuthor(), $this->createAuthor()];
        $routes  = [];
        foreach ($authors as $index => $author) {
            $character = $this->createCharacter($author, isPublic: true);
            $this->setScore($character, 2500 + $index);
            $this->createTimedRun($character, 12 + $index);
            $routes[] = $this->createRouteBy($author);
        }
        $resolver = $this->resolver([$routes[0]]);
        $getShown = static fn(DungeonRoute $route): array => [$resolver->getAuthorScore($route)?->score, $resolver->getAuthorTimedRun($route)?->keyLevel];

        try {
            // Act
            $onPage                 = $getShown($routes[0]);
            $notOnPage              = $getShown($routes[1]);
            [$shownAgain, $queries] = $this->countCharacterQueries(static fn(): array => array_map($getShown, $routes));

            // Assert
            $this->assertSame([2500.0, 12], $onPage);
            $this->assertSame([2501.0, 13], $notOnPage);
            $this->assertSame([$onPage, $notOnPage], $shownAgain);
            $this->assertSame(0, $queries);
        } finally {
            $this->deleteRoutesAndUsers($routes, $authors);
        }
    }

    #[Test]
    public function getAuthorScore_givenRoutesOfSeveralAuthors_queriesOnceForEachShownCharacter(): void
    {
        // Arrange
        $authors = [$this->createAuthor(), $this->createAuthor(), $this->createAuthor()];
        $this->setScore($this->createCharacter($authors[0], isPublic: true), 2500);
        $this->setScore($this->createCharacter($authors[1], isPublic: true), 1200);
        $this->setScore($this->createCharacter($authors[2]), 3999);
        $routes   = array_map(fn(User $author): DungeonRoute => $this->createRouteBy($author), $authors);
        $getScore = static fn(DungeonRouteAuthorCharacterPageResolver $resolver): array => array_map(static fn(DungeonRoute $route): ?float => $resolver->getAuthorScore($route)?->score, $routes);

        try {
            // Act
            [$scores, $queries]       = $this->countCharacterQueries(fn(): array => $getScore($this->resolver($routes)));
            [$offScores, $offQueries] = $this->countCharacterQueries(fn(): array => $getScore($this->resolver($routes, isActive: false)));

            // Assert
            $this->assertSame([2500.0, 1200.0, null], $scores);
            // The characters, and their scores
            $this->assertSame(2, $queries);
            $this->assertSame([null, null, null], $offScores);
            $this->assertSame(0, $offQueries);
        } finally {
            $this->deleteRoutesAndUsers($routes, $authors);
        }
    }

    private function isTimed(DungeonRoute $dungeonRoute): bool
    {
        return $this->resolver([$dungeonRoute])->getAuthorTimedRun($dungeonRoute) !== null;
    }

    /**
     * @param array<int, DungeonRoute> $dungeonRoutes
     */
    private function resolver(array $dungeonRoutes, bool $isActive = true): DungeonRouteAuthorCharacterPageResolver
    {
        return new DungeonRouteAuthorCharacterPageResolver(
            app(UserCharacterBestRunRepositoryInterface::class),
            app(UserCharacterScoreServiceInterface::class),
            collect($dungeonRoutes),
            $isActive,
        );
    }
}
