<?php

namespace App\Repositories\Database;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\PageView;
use App\Models\User;
use App\Models\UserDungeonViewWeek;
use App\Repositories\Interfaces\UserDungeonViewWeekRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class UserDungeonViewWeekRepository extends DatabaseRepository implements UserDungeonViewWeekRepositoryInterface
{
    private const int CHUNK_SIZE = 1000;

    public function __construct()
    {
        parent::__construct(UserDungeonViewWeek::class);
    }

    public function aggregateWeek(Carbon $weekStart): int
    {
        $start = $weekStart->copy()->startOfDay();

        $rows = PageView::query()
            ->join('users', static fn(JoinClause $join) => $join
                ->on('users.id', '=', 'page_views.user_id')
                ->where('users.dungeon_view_weeks_opt_out', false))
            ->leftJoin('dungeon_routes', static fn(JoinClause $join) => $join
                ->on('dungeon_routes.id', '=', 'page_views.model_id')
                ->where('page_views.model_class', DungeonRoute::class))
            ->where('page_views.created_at', '>=', $start)
            ->where('page_views.created_at', '<', $start->copy()->addWeek())
            ->where(static fn(Builder $query) => $query
                ->where(static fn(Builder $query) => $query
                    ->where('page_views.model_class', Dungeon::class)
                    ->where('page_views.source', Dungeon::PAGE_VIEW_SOURCE_VIEW_DUNGEON))
                ->orWhere(static fn(Builder $query) => $query
                    ->whereNotNull('dungeon_routes.id')
                    ->whereIn('page_views.source', [
                        DungeonRoute::PAGE_VIEW_SOURCE_VIEW_ROUTE,
                        DungeonRoute::PAGE_VIEW_SOURCE_PRESENT_ROUTE,
                    ])))
            ->groupByRaw('`page_views`.`user_id`, COALESCE(`dungeon_routes`.`dungeon_id`, `page_views`.`model_id`)')
            ->selectRaw(
                '`page_views`.`user_id`, COALESCE(`dungeon_routes`.`dungeon_id`, `page_views`.`model_id`) AS `viewed_dungeon_id`, '
                . 'COUNT(*) AS `views`, COUNT(DISTINCT `dungeon_routes`.`id`) AS `routes_viewed`',
            )
            ->toBase()
            ->get()
            ->map(static fn(object $row): array => [
                'user_id'       => (int)$row->user_id,
                'week_start'    => $start->toDateString(),
                'dungeon_id'    => (int)$row->viewed_dungeon_id,
                'views'         => (int)$row->views,
                'routes_viewed' => (int)$row->routes_viewed,
            ]);

        // All or nothing: the prune resumes after the latest aggregated week, so a half-written week would never be completed.
        DB::transaction(static function () use ($rows): void {
            foreach ($rows->chunk(self::CHUNK_SIZE) as $chunk) {
                UserDungeonViewWeek::query()->upsert(
                    $chunk->values()->all(),
                    ['user_id', 'week_start', 'dungeon_id'],
                    ['views', 'routes_viewed'],
                );
            }
        });

        return $rows->count();
    }

    public function getLatestWeekStart(): ?Carbon
    {
        $latest = UserDungeonViewWeek::query()->max('week_start');

        return $latest === null ? null : Carbon::parse($latest);
    }

    public function deleteForUser(User $user): void
    {
        UserDungeonViewWeek::query()->where('user_id', $user->id)->delete();
    }

    public function deleteForOptedOutAndDeletedUsers(): int
    {
        return $this->deleteInChunks(
            UserDungeonViewWeek::query()->whereDoesntHave(
                'user',
                static fn(Builder $query) => $query->where('dungeon_view_weeks_opt_out', false),
            ),
            self::CHUNK_SIZE,
        );
    }

    public function deleteWeeksBefore(Carbon $date): int
    {
        return $this->deleteInChunks(
            UserDungeonViewWeek::query()->where('week_start', '<', $date->toDateString()),
            self::CHUNK_SIZE,
        );
    }
}
