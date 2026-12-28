<?php

namespace App\Mcp\Support;

use App\Logic\Structs\LatLng;
use App\Models\Affix;
use App\Models\AffixGroup\AffixGroup;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Faction;
use App\Models\KillZone\KillZone;
use App\Models\PublishedState;
use App\Models\Spell\Spell;
use App\Models\User;
use App\Service\Coordinates\CoordinatesServiceInterface;
use Illuminate\Support\Collection;

/**
 * Formats one of the caller's own routes for MCP tool output. Kill areas are returned in in-game coordinates.
 */
readonly class DungeonRouteFormatter
{
    public function __construct(
        private CoordinatesServiceInterface $coordinatesService,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function formatSummary(DungeonRoute $dungeonRoute): array
    {
        return [
            'public_key'      => $dungeonRoute->public_key,
            'title'           => $dungeonRoute->title,
            'dungeon'         => $dungeonRoute->dungeon->key,
            'published_state' => array_search($dungeonRoute->published_state_id, PublishedState::ALL, true) ?: null,
            'ai_provider'     => $dungeonRoute->ai_provider?->value,
            'ai_model'        => $dungeonRoute->ai_model,
            'url'             => route('dungeonroute.view', [
                'dungeon'      => $dungeonRoute->dungeon,
                'dungeonroute' => $dungeonRoute,
                'title'        => $dungeonRoute->getTitleSlug(),
            ]),
            'updated_at' => $dungeonRoute->updated_at->toIso8601String(),
        ];
    }

    /**
     * @param  User                 $user The user the route is formatted for; their game version decides which mapping version counts as current.
     * @return array<string, mixed>
     */
    public function formatRoute(DungeonRoute $dungeonRoute, User $user): array
    {
        $dungeonRoute->load([
            'dungeon',
            'mappingVersion',
            'affixes.affixes',
            'routeAttributesRaw',
            'classes',
            'specializations',
            'races',
            'killZones.killZoneEnemies',
            'killZones.spells',
            'killZones.floor',
        ]);

        $mappingVersion = $dungeonRoute->getMappingVersionOrFail();
        $partySlots     = $dungeonRoute->getPartySlots();

        return array_merge($this->formatSummary($dungeonRoute), [
            'description'                => $dungeonRoute->description,
            'mapping_version'            => $mappingVersion->version,
            'mapping_version_is_current' => $dungeonRoute->dungeon->getCurrentMappingVersion(null, $user)?->id === $mappingVersion->id,
            'level_min'                  => $dungeonRoute->level_min,
            'level_max'                  => $dungeonRoute->level_max,
            'teeming'                    => $dungeonRoute->teeming,
            'seasonal_index'             => $dungeonRoute->seasonal_index,
            'faction'                    => array_search($dungeonRoute->faction_id, Faction::ALL, true) ?: null,
            'affix_groups'               => $dungeonRoute->affixes->map(static fn(AffixGroup $affixGroup) => [
                'id'      => $affixGroup->id,
                'affixes' => $affixGroup->affixes->map(static fn(Affix $affix) => $affix->key)->values()->all(),
            ])->values()->all(),
            'attribute_ids' => $dungeonRoute->routeAttributesRaw->pluck('route_attribute_id')->map(static fn($id) => (int)$id)->values()->all(),
            // One entry per party member in each list, null for what is not set
            'party' => [
                'class_ids'          => $partySlots->map(static fn(array $slot): ?int => $slot['class']?->id)->all(),
                'specialization_ids' => $partySlots->map(static fn(array $slot): ?int => $slot['specialization']?->id)->all(),
                'race_ids'           => $partySlots->map(static fn(array $slot): ?int => $slot['race']?->id)->all(),
            ],
            'dungeon_start_id'              => $dungeonRoute->dungeon_start_id,
            'dungeon_difficulty'            => $dungeonRoute->dungeon_difficulty,
            'pull_gradient'                 => $dungeonRoute->pull_gradient,
            'pull_gradient_apply_always'    => $dungeonRoute->pull_gradient_apply_always,
            'enemy_forces'                  => $dungeonRoute->getEnemyForces(),
            'enemy_forces_required'         => $mappingVersion->enemy_forces_required,
            'enemy_forces_required_teeming' => $mappingVersion->enemy_forces_required_teeming,
            'pulls'                         => $dungeonRoute->killZones->map(fn(KillZone $killZone) => $this->formatPull($killZone, $dungeonRoute->killZones))->values()->all(),
        ]);
    }

    /**
     * @param  Collection<int, KillZone> $killZones Every pull of the route.
     * @return array<string, mixed>
     */
    public function formatPull(KillZone $killZone, Collection $killZones): array
    {
        $killArea = null;
        if ($killZone->hasKillArea()) {
            $ingameXY = $this->coordinatesService->calculateIngameLocationForMapLocation(
                new LatLng($killZone->lat, $killZone->lng, $killZone->floor),
            );

            $killArea = [
                'floor_id' => $killZone->floor_id,
                'x'        => round($ingameXY->getX(), 1),
                'y'        => round($ingameXY->getY(), 1),
            ];
        }

        return [
            'id'          => $killZone->id,
            'index'       => $killZone->index,
            'color'       => $killZone->color,
            'description' => $killZone->description,
            'chained'     => $killZone->chained,
            // Apart from the flag itself, which the first pull keeps without it having an effect
            'effectively_chained' => $killZone->isEffectivelyChained($killZones),
            'enemy_ids'           => $killZone->killZoneEnemies->pluck('enemy_id')->map(static fn($id) => (int)$id)->sort()->values()->all(),
            'spells'              => $killZone->spells->map(static fn(Spell $spell) => [
                'id'   => $spell->id,
                'name' => __($spell->name ?? ''),
            ])->values()->all(),
            'kill_area' => $killArea,
        ];
    }
}
