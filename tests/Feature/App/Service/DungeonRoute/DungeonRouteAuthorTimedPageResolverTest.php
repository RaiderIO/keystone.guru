<?php

namespace Tests\Feature\App\Service\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Season;
use App\Models\UserCharacter;
use App\Repositories\Interfaces\UserCharacterBestRunRepositoryInterface;
use App\Service\BattleNet\BattleNetAccountLinkServiceInterface;
use App\Service\DungeonRoute\DungeonRouteAuthorTimedPageResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesTimedRoutes;
use Tests\TestCases\PublicTestCase;

#[Group('DungeonRoute')]
#[Group('DungeonRouteAuthorTimedPageResolver')]
final class DungeonRouteAuthorTimedPageResolverTest extends PublicTestCase
{
    use CreatesTimedRoutes;

    #[Test]
    #[DataProvider('isTimedByAuthor_givenATimedLevel_comparesItToTheLowestLevel_DataProvider')]
    public function isTimedByAuthor_givenATimedLevel_comparesItToTheLowestLevel(int $timedLevel, bool $expected): void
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
    public static function isTimedByAuthor_givenATimedLevel_comparesItToTheLowestLevel_DataProvider(): array
    {
        return [
            'just below'                           => [9, false],
            'equal'                                => [10, true],
            'above, but below the highest level'   => [11, true],
            'above the highest level of the route' => [20, true],
        ];
    }

    #[Test]
    #[DataProvider('isTimedByAuthor_givenARouteTheRunIsNotFor_returnsFalse_DataProvider')]
    public function isTimedByAuthor_givenARouteTheRunIsNotFor_returnsFalse(string $case): void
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
            $result = $resolver->isTimedByAuthor($route);

            // Assert
            $this->assertFalse($result);
            $this->assertTrue($resolver->isTimedByAuthor($matching));
        } finally {
            $this->deleteRoutesAndUsers([$route, $matching], [$author]);
        }
    }

    /** @return array<string, array{string}> */
    public static function isTimedByAuthor_givenARouteTheRunIsNotFor_returnsFalse_DataProvider(): array
    {
        return [
            'another season'  => ['another season'],
            'another dungeon' => ['another dungeon'],
            'no season'       => ['no season'],
            'no lowest level' => ['no lowest level'],
        ];
    }

    #[Test]
    public function isTimedByAuthor_givenARunOfAnotherAuthor_returnsFalse(): void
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
            $result = $resolver->isTimedByAuthor($otherRoute);

            // Assert
            $this->assertFalse($result);
            $this->assertTrue($resolver->isTimedByAuthor($route));
        } finally {
            $this->deleteRoutesAndUsers([$route, $otherRoute], [$author, $otherAuthor]);
        }
    }

    /**
     * @param int|null $shownLevel  What the shown character timed. Null when it timed nothing, or when none is shown.
     * @param int|null $hiddenLevel The same for the hidden character.
     */
    #[Test]
    #[DataProvider('isTimedByAuthor_givenAHiddenCharacter_countsOnlyTheShownOne_DataProvider')]
    public function isTimedByAuthor_givenAHiddenCharacter_countsOnlyTheShownOne(bool $showsCharacter, ?int $shownLevel, ?int $hiddenLevel, bool $expected): void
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
    public static function isTimedByAuthor_givenAHiddenCharacter_countsOnlyTheShownOne_DataProvider(): array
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
    public function isTimedByAuthor_givenAnotherOrNoCharacterIsShown_followsTheChoiceAtOnce(): void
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
    public function isTimedByAuthor_givenTheAuthorUnlinkedTheirCharacters_returnsFalse(): void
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
    public function isTimedByAuthor_givenAPageOfRoutesOfSeveralAuthors_queriesOnce(): void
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
            [$results, $queries] = $this->countCharacterQueries(static fn(): array => array_map($resolver->isTimedByAuthor(...), $routes));

            // Assert
            $this->assertSame([true, false, true, false, true, false], $results);
            $this->assertSame(1, $queries);
        } finally {
            $this->deleteRoutesAndUsers($routes, $authors);
        }
    }

    #[Test]
    public function isTimedByAuthor_givenTheFeatureIsOff_returnsFalseWithoutAQuery(): void
    {
        // Arrange
        $author = $this->createAuthor();
        $this->createTimedRun($this->createCharacter($author, isPublic: true), 20);
        $route    = $this->createRouteBy($author);
        $resolver = $this->resolver([$route], isActive: false);

        try {
            // Act
            [$result, $queries] = $this->countCharacterQueries(static fn(): bool => $resolver->isTimedByAuthor($route));

            // Assert
            $this->assertFalse($result);
            $this->assertSame(0, $queries);
            $this->assertTrue($this->isTimed($route));
        } finally {
            $this->deleteRoutesAndUsers([$route], [$author]);
        }
    }

    #[Test]
    public function isTimedByAuthor_givenNoRouteThatCanQualify_doesNotQuery(): void
    {
        // Arrange
        $author   = $this->createAuthor();
        $routes   = [$this->createRouteBy($author, ['season_id' => null]), $this->createRouteBy($author, ['level_min' => null])];
        $resolver = $this->resolver($routes);

        try {
            // Act
            [$results, $queries] = $this->countCharacterQueries(static fn(): array => array_map($resolver->isTimedByAuthor(...), $routes));

            // Assert
            $this->assertSame([false, false], $results);
            $this->assertSame(0, $queries);
        } finally {
            $this->deleteRoutesAndUsers($routes, [$author]);
        }
    }

    private function isTimed(DungeonRoute $dungeonRoute): bool
    {
        return $this->resolver([$dungeonRoute])->isTimedByAuthor($dungeonRoute);
    }

    /**
     * @param array<int, DungeonRoute> $dungeonRoutes
     */
    private function resolver(array $dungeonRoutes, bool $isActive = true): DungeonRouteAuthorTimedPageResolver
    {
        return new DungeonRouteAuthorTimedPageResolver(
            app(UserCharacterBestRunRepositoryInterface::class),
            collect($dungeonRoutes),
            $isActive,
        );
    }
}
