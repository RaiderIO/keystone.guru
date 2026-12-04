<?php

namespace App\Service\Notification\RouteChange;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Notification\Enums\NotificationType;
use App\Service\Notification\RouteChange\Dtos\RouteChangeCandidate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Decides which changed routes a route-change scan looks at, how they group into subjects, who hears
 * about each subject, and what kind of notification they get.
 * {@see RouteChangeNotificationScanServiceInterface} does the rest.
 */
interface RouteChangeScanSourceInterface
{
    public function getType(): NotificationType;

    /**
     * The message param that identifies a subject, e.g. `dungeon_route_id`.
     */
    public function getSubjectParamKey(): string;

    /**
     * A route-subject type whose messages go to the route's favoriters. A recipient such a message
     * already covered the current change of every route a message of this source would cover for is
     * left out of that message; null to leave nobody out.
     */
    public function getSuppressingType(): ?NotificationType;

    /**
     * A subject whose last notification of this type was created at or after this moment does not
     * notify again yet.
     */
    public function getCooldownStartsAt(Carbon $now): Carbon;

    /**
     * The subjects with at least one route whose `content_updated_at` lies in [$changedAfter, $changedBefore),
     * each with those routes and its recipients. Each route's `dungeon` relation must be loaded.
     *
     * @return Collection<int, RouteChangeCandidate>
     */
    public function getCandidates(Carbon $changedAfter, Carbon $changedBefore): Collection;

    /**
     * The params of the message about $candidate, which covers $dungeonRoutes: the candidate's routes
     * that changed after what the subject's previous notification covered. They must include the
     * subject param.
     *
     * @param  Collection<int, DungeonRoute> $dungeonRoutes
     * @return array<string, mixed>
     */
    public function getParams(RouteChangeCandidate $candidate, Collection $dungeonRoutes): array;

    /**
     * Where the message about $candidate, which covers $dungeonRoutes, links to.
     *
     * @param Collection<int, DungeonRoute> $dungeonRoutes
     */
    public function getUrl(RouteChangeCandidate $candidate, Collection $dungeonRoutes): string;
}
