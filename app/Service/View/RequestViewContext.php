<?php

namespace App\Service\View;

use App\Features\BattleNetCharacters;
use App\Features\CreatorProfiles;
use App\Features\WalkGraphKillZonePaths;
use App\Models\Dungeon;
use App\Models\Expansion;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\Laratrust\Role;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Patreon\PatreonBenefit;
use App\Models\User;
use App\Models\UserReport;
use App\Service\Cookies\GuestContext;
use App\Service\Dungeon\DungeonServiceInterface;
use App\Service\Expansion\ExpansionServiceInterface;
use App\Service\GameVersion\GameVersionServiceInterface;
use App\Service\Notification\NotificationServiceInterface;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Route;
use Jenssegers\Agent\Agent;
use Laravel\Pennant\Feature;

class RequestViewContext implements RequestViewContextInterface
{
    /** Laravel's canonical alias for {@see RedirectIfAuthenticated} */
    private const string GUEST_MIDDLEWARE_ALIAS = 'guest';

    private ?GameServerRegion $userOrDefaultRegion = null;

    private ?Expansion $currentExpansion = null;

    private ?GameVersion $currentUserGameVersion = null;

    private ?bool $isUserAdmin = null;

    private ?bool $isAdFree = null;

    private ?bool $isMobile = null;

    private ?bool $isCurrentRouteGuestOnly = null;

    private ?int $numOpenUserReports = null;

    private ?int $numUnreadNotifications = null;

    private ?bool $isKillZonePathWalkGraphAvailable = null;

    private ?bool $isKillZonePathWalked = null;

    private ?MapFacadeStyle $forcedMapFacadeStyle = null;

    public function __construct(
        private readonly ExpansionServiceInterface    $expansionService,
        private readonly GameVersionServiceInterface  $gameVersionService,
        private readonly DungeonServiceInterface      $dungeonService,
        private readonly NotificationServiceInterface $notificationService,
        private readonly GuestContext                 $guestContext,
    ) {
    }

    public function getUserOrDefaultRegion(): GameServerRegion
    {
        return $this->userOrDefaultRegion ??= GameServerRegion::getUserOrDefaultRegion($this->getUser());
    }

    public function getCurrentExpansion(): Expansion
    {
        return $this->currentExpansion ??= $this->expansionService->getCurrentExpansion($this->getUserOrDefaultRegion());
    }

    public function getCurrentUserGameVersion(): GameVersion
    {
        return $this->currentUserGameVersion ??= $this->gameVersionService->getGameVersion($this->getUser(), $this->guestContext);
    }

    public function getMapFacadeStyle(): MapFacadeStyle
    {
        $cookieMapFacadeStyle = Request::cookie('map_facade_style');

        return $this->forcedMapFacadeStyle ??
            $this->getUser()->map_facade_style ??
            (is_string($cookieMapFacadeStyle) ? MapFacadeStyle::tryFrom($cookieMapFacadeStyle) : null) ??
            User::DEFAULT_MAP_FACADE_STYLE;
    }

    public function forceMapFacadeStyle(?MapFacadeStyle $mapFacadeStyle): void
    {
        $this->forcedMapFacadeStyle = $mapFacadeStyle;
    }

    public function isMapFacadeStyleForced(): bool
    {
        return $this->forcedMapFacadeStyle !== null;
    }

    public function getCurrentDungeonContext(): Dungeon
    {
        return $this->dungeonService->getDungeonContext($this->getUser(), $this->guestContext);
    }

    public function getGuestContext(): GuestContext
    {
        return $this->guestContext;
    }

    public function isUserAdmin(): bool
    {
        return $this->isUserAdmin ??= (bool)$this->getUser()?->hasRole(Role::ROLE_ADMIN);
    }

    public function isBattleNetCharactersActive(): bool
    {
        $features = Feature::for($this->getUser());
        // The site's header asks for the other one on every page, so one query answers both
        $features->loadMissing([BattleNetCharacters::class, CreatorProfiles::class]);

        return $features->active(BattleNetCharacters::class);
    }

    public function isAdFree(): bool
    {
        return $this->isAdFree ??= $this->getUser()?->hasPatreonBenefit(PatreonBenefit::AD_FREE)
            || $this->getUser()?->hasAdFreeGiveaway();
    }

    public function isMobile(): bool
    {
        return $this->isMobile ??= new Agent()->isMobile();
    }

    public function getNumOpenUserReports(): int
    {
        return $this->numOpenUserReports ??= UserReport::query()->where('status', 0)->count();
    }

    public function getNumUnreadNotifications(): int
    {
        if ($this->numUnreadNotifications !== null) {
            return $this->numUnreadNotifications;
        }

        $user = $this->getUser();

        // Notifications are for registered users only - a guest never sees a bell or a count
        return $this->numUnreadNotifications = $user === null ? 0 : $this->notificationService->getUnreadCount($user);
    }

    public function isCurrentRouteGuestOnly(): bool
    {
        return $this->isCurrentRouteGuestOnly ??= $this->hasGuestMiddleware(Request::route());
    }

    public function isKillZonePathWalkGraphAvailable(): bool
    {
        return $this->isKillZonePathWalkGraphAvailable ??= Feature::for($this->getUser())->active(WalkGraphKillZonePaths::class);
    }

    public function isKillZonePathWalked(): bool
    {
        return $this->isKillZonePathWalked ??= $this->getUser()?->kill_zone_path_walked ?? // @phpstan-ignore nullsafe.neverNull
            ($_COOKIE['kill_zone_path_walked'] ?? '1') !== '0';
    }

    public function shouldFollowKillZonePathWalkGraph(): bool
    {
        return $this->isKillZonePathWalkGraphAvailable() && $this->isKillZonePathWalked();
    }

    public function shouldKillZonePathAvoidAggro(): bool
    {
        return $this->shouldFollowKillZonePathWalkGraph();
    }

    /**
     * Whether the given route's middleware stack contains the `guest` middleware.
     *
     * Middleware is gathered exactly as it was registered, so it can be either Laravel's `guest`
     * alias (what every auth controller here registers) or the class name itself. The router's
     * alias map covers the second spelling, but it cannot be the only check: the map is only
     * complete once the HTTP kernel has synced its aliases into the router, which has not happened
     * in a console/test context, so the alias name is matched literally as well.
     *
     * There is no route at all while rendering an error page outside of routing, hence the guard.
     */
    private function hasGuestMiddleware(mixed $route): bool
    {
        if (!$route instanceof RoutingRoute) {
            return false;
        }

        $middlewareAliases = Route::getMiddleware();

        foreach ($route->gatherMiddleware() as $middleware) {
            if (!is_string($middleware)) {
                continue;
            }

            // Strip any parameters, e.g. `guest:web`
            $name = explode(':', $middleware)[0];

            if ($name === self::GUEST_MIDDLEWARE_ALIAS) {
                return true;
            }

            if (($middlewareAliases[$name] ?? null) === RedirectIfAuthenticated::class) {
                return true;
            }

            if ($name === RedirectIfAuthenticated::class) {
                return true;
            }
        }

        return false;
    }

    private function getUser(): ?User
    {
        /** @var User|null $user */
        $user = Auth::getUser();

        return $user;
    }
}
