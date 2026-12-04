<?php

namespace App\Service\Notification\Dtos;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameVersion\GameVersion;
use App\Models\PublishedState;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Narrows a notification's audience by what users did on the site. Every criterion that is set
 * narrows the audience further, so two criteria select the users matching both.
 *
 * Holds scalars only: it travels inside the queued fan-out job and is turned into a query there.
 */
readonly class NotificationUserFilter
{
    /**
     * @param int|null $createdRouteWithinDays Created a non-sandbox, non-demo route in the last N days.
     * @param bool     $patronsOnly            Currently holds at least one Patreon benefit.
     * @param int|null $patreonBenefitId       Currently holds this Patreon benefit.
     * @param int|null $gameVersionId          Prefers this game version; users without a preference
     *                                         count as preferring the default game version.
     * @param int|null $minimumPublicRoutes    Authored at least N routes published to the world.
     */
    public function __construct(
        public ?int $createdRouteWithinDays = null,
        public bool $patronsOnly = false,
        public ?int $patreonBenefitId = null,
        public ?int $gameVersionId = null,
        public ?int $minimumPublicRoutes = null,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->createdRouteWithinDays === null
            && !$this->patronsOnly
            && $this->patreonBenefitId === null
            && $this->gameVersionId === null
            && $this->minimumPublicRoutes === null;
    }

    /**
     * @param  Builder<User> $query
     * @return Builder<User>
     */
    public function applyTo(Builder $query): Builder
    {
        return $query
            ->when($this->createdRouteWithinDays !== null, fn(Builder $query): Builder => $query->whereHas(
                'dungeonRoutes',
                fn(Builder $dungeonRouteQuery): Builder => $this->whereCountsAsRealRoute($dungeonRouteQuery)
                    ->where('dungeon_routes.created_at', '>=', Carbon::now()->subDays($this->createdRouteWithinDays ?? 0)),
            ))
            ->when($this->patronsOnly || $this->patreonBenefitId !== null, fn(Builder $query): Builder => $query->whereHas(
                'patreonUserLink.patreonUserBenefits',
                fn(Builder $patreonUserBenefitQuery): Builder => $patreonUserBenefitQuery->when(
                    $this->patreonBenefitId !== null,
                    fn(Builder $patreonUserBenefitQuery): Builder => $patreonUserBenefitQuery->where('patreon_user_benefits.patreon_benefit_id', $this->patreonBenefitId),
                ),
            ))
            ->when($this->gameVersionId !== null, fn(Builder $query): Builder => $query->where(function (Builder $gameVersionQuery): void {
                $gameVersionQuery->where('users.game_version_id', $this->gameVersionId);

                if ($this->gameVersionId === GameVersion::getDefaultGameVersion()->id) {
                    $gameVersionQuery->orWhereNull('users.game_version_id');
                }
            }))
            ->when($this->minimumPublicRoutes !== null, fn(Builder $query): Builder => $query->has(
                'dungeonRoutes',
                '>=',
                (int)$this->minimumPublicRoutes,
                'and',
                fn(Builder $dungeonRouteQuery): Builder => $this->whereCountsAsRealRoute($dungeonRouteQuery)
                    ->where('dungeon_routes.published_state_id', PublishedState::ALL[PublishedState::WORLD]),
            ));
    }

    /**
     * @param  Builder<DungeonRoute> $query
     * @return Builder<DungeonRoute>
     */
    private function whereCountsAsRealRoute(Builder $query): Builder
    {
        return $query
            ->whereNull('dungeon_routes.expires_at')
            ->where('dungeon_routes.demo', false);
    }
}
