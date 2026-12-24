<?php

namespace App\Models\Traits;

use App\Models\GameServerRegion;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $start
 */
trait HasStart
{
    /**
     * @param  GameServerRegion $region The region whose weekly reset and timezone to use.
     * @return Carbon           The start date of this object.
     */
    public function start(GameServerRegion $region): Carbon
    {
        $start = Carbon::createFromTimeString($this->start, 'UTC');

        // The reset_day_offset values are defined relative to a Monday week start, so normalise to Monday
        // explicitly - relying on the default would use the locale's first day of week (Sunday here), which
        // shifts every reset a day too early.
        $start->startOfWeek(Carbon::MONDAY);
        $start->addDays($region->reset_day_offset);
        $start->addHours($region->getResetHoursOffsetAt($start));
        $start->setTimezone($region->timezone);

        return $start;
    }
}
