<?php

namespace App\Service\RaiderIO;

use App\Models\Season;
use InvalidArgumentException;

/**
 * Builds the season identifiers Raider.IO's API expects, e.g. `season-mn-2`. Raider.IO keeps the runs of
 * a PTR realm in a season of their own, named after the live season they precede: `season-mn-2-ptr`.
 */
final class RaiderIOSeasonSlug
{
    private const string PREFIX = 'season-';

    private const string PTR_SUFFIX = '-ptr';

    private const array EXPANSION_SHORTNAME_OVERRIDE = [
        'midnight' => 'mn',
    ];

    public static function forSeason(Season $season): string
    {
        return self::build($season->expansion->key, $season->index);
    }

    /**
     * A PTR season stops receiving runs the moment its live season starts, so the PTR season that holds
     * runs is the one of the season following the given one.
     */
    public static function forUpcomingPtrSeason(Season $season): string
    {
        return sprintf('%s%s', self::build($season->expansion->key, $season->index + 1), self::PTR_SUFFIX);
    }

    /**
     * @param  string                   $slug A Raider.IO season slug, with or without the `season-` prefix.
     * @param  bool                     $ptr  Whether to make it the PTR variant of that season.
     * @throws InvalidArgumentException When the slug holds anything other than lowercase letters, digits and dashes.
     */
    public static function normalize(string $slug, bool $ptr = false): string
    {
        $slug = trim($slug);

        if (!str_starts_with($slug, self::PREFIX)) {
            $slug = sprintf('%s%s', self::PREFIX, $slug);
        }

        if (preg_match('/^season-[a-z0-9]+(-[a-z0-9]+)+$/', $slug) !== 1) {
            throw new InvalidArgumentException(sprintf('Invalid Raider.IO season slug "%s"', $slug));
        }

        if ($ptr && !str_ends_with($slug, self::PTR_SUFFIX)) {
            $slug = sprintf('%s%s', $slug, self::PTR_SUFFIX);
        }

        return $slug;
    }

    /**
     * @return string The key of the expansion that a season identifier names, in either Raider.IO's spelling or ours
     */
    public static function toExpansionKey(string $expansionShortname): string
    {
        $expansionShortname = strtolower($expansionShortname);

        return array_flip(self::EXPANSION_SHORTNAME_OVERRIDE)[$expansionShortname] ?? $expansionShortname;
    }

    public static function build(string $expansionShortname, int $seasonIndex): string
    {
        return sprintf(
            '%s%s-%d',
            self::PREFIX,
            self::EXPANSION_SHORTNAME_OVERRIDE[$expansionShortname] ?? $expansionShortname,
            $seasonIndex,
        );
    }
}
