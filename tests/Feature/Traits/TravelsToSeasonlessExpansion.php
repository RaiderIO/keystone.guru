<?php

namespace Tests\Feature\Traits;

use App\Models\Expansion;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Moves the clock to a moment at which the current expansion is out, but its first season has not started yet.
 */
trait TravelsToSeasonlessExpansion
{
    /** The Last Titan is released on 2027-09-07 and has no season yet; its reset has passed in every region by now */
    private const string SEASONLESS_DATE = '2027-09-10 12:00:00';

    /**
     * @return Season The season that started last, which belongs to an earlier expansion.
     */
    protected function travelToSeasonlessExpansion(): Season
    {
        // Entries of the 'tmp_file' store survive between test runs, and the ones written below expire in 2027
        $this->beforeApplicationDestroyed(static fn() => Cache::store('tmp_file')->flush());
        Cache::store('tmp_file')->flush();

        $this->travelTo(Carbon::parse(self::SEASONLESS_DATE, 'UTC'));

        $expansion = Expansion::query()->where('key', Expansion::EXPANSION_TLT)->firstOrFail();
        $this->assertFalse(
            Season::query()->where('expansion_id', $expansion->id)->where('start', '<=', now())->exists(),
            'The Last Titan has a season that started by then: pick a date in another gap between seasons',
        );
        $this->assertNull(
            app(SeasonServiceInterface::class)->getSeasonAt(Carbon::now(), GameServerRegion::getDefaultRegion()),
        );

        /** @var Season $lastStartedSeason */
        $lastStartedSeason = Season::query()->where('start', '<=', now()->subWeek())->orderByDesc('start')->firstOrFail();

        return $lastStartedSeason;
    }
}
