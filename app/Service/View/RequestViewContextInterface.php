<?php

namespace App\Service\View;

use App\Models\Dungeon;
use App\Models\Expansion;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MapFacadeStyle;
use App\Service\Cookies\GuestContext;

/**
 * Per-request, request-scoped context exposing memoized values derived from the current user/request.
 *
 * Bound with the container's scoped() lifecycle so it is reset between requests under Octane.
 */
interface RequestViewContextInterface
{
    public function getUserOrDefaultRegion(): GameServerRegion;

    public function getCurrentExpansion(): Expansion;

    public function getCurrentUserGameVersion(): GameVersion;

    /** The viewer's map facade style: the one forced for this request, the user's, their cookie's, or the default. */
    public function getMapFacadeStyle(): MapFacadeStyle;

    /** Overrides the map facade style for the rest of this request, e.g. from an embed's query parameter. */
    public function forceMapFacadeStyle(?MapFacadeStyle $mapFacadeStyle): void;

    /** Whether this request forces its map facade style; a forced style must not replace the viewer's stored one. */
    public function isMapFacadeStyleForced(): bool;

    /** The current user's dungeon context, or a guest's from their cookie; not cached, a page may change it. */
    public function getCurrentDungeonContext(): Dungeon;

    /** The guest context cookies of this request; whatever a service changes in it is written back as cookies. */
    public function getGuestContext(): GuestContext;

    public function isUserAdmin(): bool;

    /** Whether the viewer sees what the linked Battle.net characters of others say about them. */
    public function isBattleNetCharactersActive(): bool;

    public function isAdFree(): bool;

    /** Whether the user agent of this request is a mobile device. */
    public function isMobile(): bool;

    /**
     * The number of user reports still awaiting an admin's attention.
     */
    public function getNumOpenUserReports(): int;

    /**
     * The number of notifications the current user has not read, or 0 for a guest. Rendered into
     * the navigation on every page, so this is memoized per request.
     */
    public function getNumUnreadNotifications(): int;

    /**
     * Whether the current route is only reachable by a guest, i.e. it is behind the `guest`
     * middleware and would bounce an authenticated user elsewhere.
     */
    public function isCurrentRouteGuestOnly(): bool;

    /**
     * Whether the line between pulls can follow the walk graph for the current user at all.
     */
    public function isKillZonePathWalkGraphAvailable(): bool;

    /**
     * Whether the current user wants the line between pulls drawn along how players walk, rather than straight.
     * Their stored preference, else the guest's cookie, else on.
     */
    public function isKillZonePathWalked(): bool;

    /**
     * Whether the line between pulls should follow the walk graph for the current user: it is available to them and
     * they have not switched it off.
     */
    public function shouldFollowKillZonePathWalkGraph(): bool;

    /**
     * Whether the line between pulls should also walk around the enemies still standing, for the current user: it
     * does whenever it follows the walk graph.
     */
    public function shouldKillZonePathAvoidAggro(): bool;
}
