<?php

namespace App\Models\DungeonRoute;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The types of objects that are capped per dungeon route, configured in keystoneguru.dungeon_route_limits.
 */
enum DungeonRouteLimitType: string
{
    case KillZones  = 'kill_zones';
    case Brushlines = 'brushlines';
    case Paths      = 'paths';
    case Arrows     = 'arrows';
    case Polygons   = 'polygons';
    case MapTexts   = 'map_texts';
    case MapIcons   = 'map_icons';

    public function getLimit(): int
    {
        return (int)config(sprintf('keystoneguru.dungeon_route_limits.%s', $this->value));
    }

    /**
     * Whether the route already holds the configured maximum of this type, so it may not get another one.
     */
    public function isReachedFor(DungeonRoute $dungeonRoute): bool
    {
        return $this->getCountedRelation($dungeonRoute)->count() >= $this->getLimit();
    }

    public function getLimitReachedMessage(): string
    {
        $messageKey = match ($this) {
            self::KillZones  => 'add_kill_zone_limit_reached',
            self::Brushlines => 'add_brushline_limit_reached',
            self::Paths      => 'add_path_limit_reached',
            self::Arrows     => 'add_arrow_limit_reached',
            self::Polygons   => 'add_polygon_limit_reached',
            self::MapTexts   => 'add_map_text_limit_reached',
            self::MapIcons   => 'add_map_icon_limit_reached',
        };

        return __(sprintf('policy.%s', $messageKey), ['limit' => $this->getLimit()]);
    }

    /**
     * @return HasMany<covariant Model, DungeonRoute>
     */
    private function getCountedRelation(DungeonRoute $dungeonRoute): HasMany
    {
        return match ($this) {
            self::KillZones  => $dungeonRoute->killZones(),
            self::Brushlines => $dungeonRoute->brushLines(),
            self::Paths      => $dungeonRoute->paths(),
            self::Arrows     => $dungeonRoute->arrows(),
            self::Polygons   => $dungeonRoute->polygons(),
            self::MapTexts   => $dungeonRoute->mapTexts(),
            self::MapIcons   => $dungeonRoute->mapIcons(),
        };
    }
}
