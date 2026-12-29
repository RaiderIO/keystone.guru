<?php

namespace App\Models;

use App\Models\Traits\SeederModel;
use App\Service\Cache\CacheServiceInterface;
use Eloquent;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;

/**
 * @property int    $id
 * @property string $key
 * @property string $name
 * @property Carbon $epoch_start
 * @property string $timezone
 * @property int    $reset_day_offset   ISO-8601 numeric representation of the day of the week
 * @property int    $reset_hours_offset The current one, see getResetHoursOffsetAt() for past dates
 * 
 * @property EloquentCollection<int, User> $users
 *
 * @mixin Eloquent
 */
class GameServerRegion extends Model
{
    use SeederModel;

    // Blizzard changed the reset time on November 16th:
    //
    // Weekly Reset Time Changing to 05:00 CET on 16 November
    //
    // https://eu.forums.blizzard.com/en/wow/t/weekly-reset-time-changing-to-0500-cet-on-16-november/398498
    // the date at which the EU epoch change kicks in
    const string EU_EPOCH_CHANGE_STARTED_AT_DATE = '2022-11-16 04:00:00';

    // The base date we return when requesting a date using the new epoch
    const string EU_EPOCH_CHANGE_DATE = '2005-12-28 04:00:00';

    // The period that the EU epoch change started at
    const int EU_EPOCH_CHANGE_PERIOD = 881;

    public const string AMERICAS = 'us';
    public const string EUROPE   = 'eu';
    public const string CHINA    = 'cn';
    public const string TAIWAN   = 'tw';
    public const string KOREA    = 'kr';
    public const string WORLD    = 'world';

    public const string DEFAULT_REGION = GameServerRegion::AMERICAS;

    public const array ALL = [
        self::AMERICAS => 1,
        self::EUROPE   => 2,
        self::CHINA    => 3,
        self::TAIWAN   => 4,
        self::KOREA    => 5,
        self::WORLD    => 6,
    ];

    /**
     * The regions that Battle.net can actually authenticate against. WORLD is a Keystone.guru
     * construct with no matching Battle.net OAuth endpoint, so it must never be offered as a login
     * region - see #4004.
     *
     * @var array<int, string>
     */
    public const array BATTLE_NET_REGIONS = [
        self::AMERICAS,
        self::EUROPE,
        self::CHINA,
        self::TAIWAN,
        self::KOREA,
    ];

    protected $fillable = [
        'key',
        'name',
        'epoch_start',
        'timezone',
        'reset_day_offset',
        'reset_hours_offset',
    ];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'epoch_start' => 'datetime',
        ];
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @param User|null $user The user whose region to resolve; null for a guest.
     *
     * @return GameServerRegion The user's region, or the default region.
     */
    public static function getUserOrDefaultRegion(?User $user): GameServerRegion
    {
        if ($user !== null && $user->game_server_region_id > 0 && $user->gameServerRegion !== null) {
            return $user->gameServerRegion;
        }

        return self::getDefaultRegion();
    }

    /**
     * @return GameServerRegion The system default region, regardless of who is viewing.
     */
    public static function getDefaultRegion(): GameServerRegion
    {
        return once(static function (): GameServerRegion {
            /** @var CacheServiceInterface $cacheService */
            $cacheService = App::make(CacheServiceInterface::class);

            return $cacheService->remember(
                'default_game_server_region',
                static fn() => GameServerRegion::where('key', self::DEFAULT_REGION)->firstOrFail(),
                config('keystoneguru.cache.default_game_region.ttl'),
            );
        });
    }

    /**
     * Get the leaderboard period based on the region and a given date.
     *
     * @param  Carbon $dateTime
     * @return int
     */
    public function getKeystoneLeaderboardPeriod(Carbon $dateTime): int
    {
        $epoch = self::getRegionEpochByDate($dateTime);

        return (int)$epoch->diffInWeeks($dateTime, true);
    }

    /**
     * Get the epoch date for a region based on the given date.
     *
     * @param  Carbon $dateTime
     * @return Carbon
     */
    public function getRegionEpochByDate(Carbon $dateTime): Carbon
    {
        if ($this->key === self::EUROPE && $dateTime >= Carbon::parse(self::EU_EPOCH_CHANGE_STARTED_AT_DATE)) {
            return Carbon::parse(self::EU_EPOCH_CHANGE_DATE);
        }

        return Carbon::parse($this->epoch_start);
    }

    /**
     * Get the UTC hour of the region's weekly reset that applied on the given date.
     */
    public function getResetHoursOffsetAt(Carbon $dateTime): int
    {
        return $this->key === self::EUROPE ? $this->getRegionEpochByDate($dateTime)->hour : $this->reset_hours_offset;
    }
}
