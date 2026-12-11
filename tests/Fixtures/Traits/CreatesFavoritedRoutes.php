<?php

namespace Tests\Fixtures\Traits;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteFavorite;
use App\Models\Laratrust\Role;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Models\Notification\UserNotification;
use App\Models\PublishedState;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Tests\TestCase;

/**
 * Routes of the test's own with favoriters, the teams they are shared with, and a read of the
 * {@see NotificationType::FavoriteRouteUnavailable} messages sent about them.
 *
 * Everything created here, including those messages and their deliveries, is deleted again when the test's
 * application is torn down.
 *
 * @mixin TestCase
 */
trait CreatesFavoritedRoutes
{
    private ?int $lastNotificationMessageIdBeforeFavoritedRoutes = null;

    /** @var array<int, DungeonRoute> */
    private array $createdFavoritedRoutes = [];

    /** @var array<int, Team> */
    private array $createdFavoritedRouteTeams = [];

    /** @var array<int, User> */
    private array $createdFavoritedRouteUsers = [];

    protected function createFavoritedRouteUser(): User
    {
        $this->registerFavoritedRoutesCleanup();

        $user = User::factory()->create();
        $user->addRole(Role::query()->where('name', Role::ROLE_USER)->firstOrFail());
        $this->createdFavoritedRouteUsers[] = $user;

        return $user;
    }

    /**
     * A publicly listed, non-sandbox route of $author, favorited by every one of $favoriters.
     *
     * @param array<int, User>     $favoriters
     * @param array<string, mixed> $attributes Any `dungeon_routes` column.
     */
    protected function createFavoritedRoute(User $author, array $favoriters, array $attributes = []): DungeonRoute
    {
        $this->registerFavoritedRoutesCleanup();

        $dungeonRoute = DungeonRoute::factory()->create([
            'author_id'          => $author->id,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            'expires_at'         => null,
            'team_id'            => null,
            ...$attributes,
        ]);
        $this->createdFavoritedRoutes[] = $dungeonRoute;

        foreach ($favoriters as $favoriter) {
            DungeonRouteFavorite::create([
                'dungeon_route_id' => $dungeonRoute->id,
                'user_id'          => $favoriter->id,
            ]);
        }

        return $dungeonRoute;
    }

    /**
     * @param array<int, User> $members
     */
    protected function createFavoritedRouteTeam(array $members): Team
    {
        $this->registerFavoritedRoutesCleanup();

        $team = Team::create([
            'public_key'  => sprintf('t%s', substr(md5(uniqid('', true)), 0, 6)),
            'name'        => sprintf('Favorite Route Team %s', uniqid()),
            'description' => 'Team of the favorited route tests',
            'invite_code' => Team::generateRandomPublicKey(12, 'invite_code'),
        ]);
        $this->createdFavoritedRouteTeams[] = $team;

        foreach ($members as $member) {
            $team->addMember($member, TeamUserRole::Member);
        }

        return $team;
    }

    /**
     * @return EloquentCollection<int, NotificationMessage>
     */
    protected function getFavoriteRouteUnavailableMessages(int $dungeonRouteId): EloquentCollection
    {
        return NotificationMessage::query()
            ->where('type', NotificationType::FavoriteRouteUnavailable)
            ->where('params->dungeon_route_id', $dungeonRouteId)
            ->get();
    }

    /**
     * @return array<int, int>
     */
    protected function getFavoriteRouteUnavailableRecipientIds(NotificationMessage $notificationMessage): array
    {
        return UserNotification::query()
            ->where('notification_message_id', $notificationMessage->id)
            ->orderBy('user_id')
            ->pluck('user_id')
            ->map(static fn($userId): int => (int)$userId)
            ->all();
    }

    private function registerFavoritedRoutesCleanup(): void
    {
        if ($this->lastNotificationMessageIdBeforeFavoritedRoutes !== null) {
            return;
        }

        $this->lastNotificationMessageIdBeforeFavoritedRoutes = (int)NotificationMessage::query()->max('id');
        $this->beforeApplicationDestroyed(fn() => $this->deleteCreatedFavoritedRoutes());
    }

    private function deleteCreatedFavoritedRoutes(): void
    {
        foreach ($this->createdFavoritedRoutes as $dungeonRoute) {
            DungeonRouteFavorite::query()->where('dungeon_route_id', $dungeonRoute->id)->delete();
            $dungeonRoute->fresh()?->delete();
        }

        foreach ($this->createdFavoritedRouteTeams as $team) {
            $team->fresh()?->delete();
        }

        foreach ($this->createdFavoritedRouteUsers as $user) {
            $user->fresh()?->delete();
        }

        NotificationMessage::query()
            ->where('id', '>', (int)$this->lastNotificationMessageIdBeforeFavoritedRoutes)
            ->where('type', NotificationType::FavoriteRouteUnavailable)
            ->get()
            ->each(static function (NotificationMessage $notificationMessage): void {
                UserNotification::query()->where('notification_message_id', $notificationMessage->id)->delete();
                $notificationMessage->delete();
            });

        $this->createdFavoritedRoutes     = [];
        $this->createdFavoritedRouteTeams = [];
        $this->createdFavoritedRouteUsers = [];
    }
}
