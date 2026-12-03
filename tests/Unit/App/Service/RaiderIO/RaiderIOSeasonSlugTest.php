<?php

namespace Tests\Unit\App\Service\RaiderIO;

use App\Models\Expansion;
use App\Models\Season;
use App\Service\RaiderIO\RaiderIOSeasonSlug;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('RaiderIO')]
#[Group('RaiderIOSeasonSlug')]
final class RaiderIOSeasonSlugTest extends PublicTestCase
{
    #[Test]
    public function forSeason_givenMidnightSeason_returnsRaiderIOsShortExpansionName(): void
    {
        // Arrange
        $season = $this->makeSeason(Expansion::EXPANSION_MIDNIGHT, 2);

        // Act
        $slug = RaiderIOSeasonSlug::forSeason($season);

        // Assert
        $this->assertSame('season-mn-2', $slug);
    }

    #[Test]
    public function forSeason_givenExpansionWithoutOverride_returnsItsOwnKey(): void
    {
        // Arrange
        $season = $this->makeSeason(Expansion::EXPANSION_TWW, 3);

        // Act
        $slug = RaiderIOSeasonSlug::forSeason($season);

        // Assert
        $this->assertSame('season-tww-3', $slug);
    }

    #[Test]
    public function forUpcomingPtrSeason_givenSeason_returnsThePtrSlugOfTheSeasonAfterIt(): void
    {
        // Arrange
        $season = $this->makeSeason(Expansion::EXPANSION_MIDNIGHT, 2);

        // Act
        $slug = RaiderIOSeasonSlug::forUpcomingPtrSeason($season);

        // Assert
        $this->assertSame('season-mn-3-ptr', $slug);
    }

    #[Test]
    #[DataProvider('normalizeProvider')]
    public function normalize_givenSlug_returnsFullSlug(string $input, bool $ptr, string $expected): void
    {
        // Act
        $slug = RaiderIOSeasonSlug::normalize($input, $ptr);

        // Assert
        $this->assertSame($expected, $slug);
    }

    /**
     * @return array<string, array{0: string, 1: bool, 2: string}>
     */
    public static function normalizeProvider(): array
    {
        return [
            'full slug is kept'                   => ['season-mn-2', false, 'season-mn-2'],
            'missing prefix is added'             => ['mn-2', false, 'season-mn-2'],
            'ptr slug without the flag is kept'   => ['mn-2-ptr', false, 'season-mn-2-ptr'],
            'flag appends the ptr suffix'         => ['mn-3', true, 'season-mn-3-ptr'],
            'flag does not double the ptr suffix' => ['season-mn-3-ptr', true, 'season-mn-3-ptr'],
            'surrounding whitespace is trimmed'   => [' tww-3-ptr ', false, 'season-tww-3-ptr'],
        ];
    }

    #[Test]
    #[DataProvider('invalidSlugProvider')]
    public function normalize_givenInvalidSlug_throws(string $input): void
    {
        // Assert
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid Raider.IO season slug');

        // Act
        RaiderIOSeasonSlug::normalize($input);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidSlugProvider(): array
    {
        return [
            'query separator' => ['mn-2&type=characters'],
            'uppercase'       => ['MN-2'],
            'underscore'      => ['mn_2'],
            'prefix only'     => ['season-'],
            'no index'        => ['mn'],
        ];
    }

    private function makeSeason(string $expansionKey, int $index): Season
    {
        $expansion      = new Expansion();
        $expansion->key = $expansionKey;

        $season        = new Season();
        $season->index = $index;
        $season->setRelation('expansion', $expansion);

        return $season;
    }
}
