<?php

namespace App\Models\Traits;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\MapIcon;
use App\Models\MapObjectToAwakenedObeliskLink;
use Eloquent;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int|null                                                $linked_awakened_obelisk_id
 * @property EloquentCollection<int, MapObjectToAwakenedObeliskLink> $linkedAwakenedObelisks
 *
 * @mixin Eloquent
 */
trait HasLinkedAwakenedObelisk
{
    /** @return HasMany<MapObjectToAwakenedObeliskLink, $this> */
    public function linkedAwakenedObelisks(): HasMany
    {
        return $this->hasMany(MapObjectToAwakenedObeliskLink::class, 'source_map_object_id')
            ->where('source_map_object_class_name', $this::class);
    }

    /**
     * Gets the ID of the awakened obelisk that this model is linked to.
     *
     * @return int|null Null if not linked to any awakened obelisk.
     */
    public function getLinkedAwakenedObeliskIdAttribute(): ?int
    {
        $result = null;

        $linkedAwakenedObelisks = $this->linkedAwakenedObelisks;
        /** @var null|MapObjectToAwakenedObeliskLink $linkedAwakenedObelisk */
        $linkedAwakenedObelisk = $linkedAwakenedObelisks->first();

        if ($linkedAwakenedObelisk !== null) {
            // Every mapping version has its own copy of the obelisk
            $mapIcon = MapIcon::where('mapping_version_id', $this->getObeliskMappingVersionId())
                ->where('map_icon_type_id', $linkedAwakenedObelisk->target_map_icon_type_id)
                ->where('seasonal_index', $linkedAwakenedObelisk->target_map_icon_seasonal_index)
                ->first();
            if ($mapIcon !== null) {
                $result = $mapIcon->id;
            }
        }

        return $result;
    }

    /**
     * Adds a link to an awakened obelisk by its map icon ID.
     *
     * @param  int|null $mapIconId Null to unset any previous relation.
     * @return bool     True if a new relation was added successfully, false otherwise
     */
    public function setLinkedAwakenedObeliskByMapIconId(?int $mapIconId): bool
    {
        $result  = false;
        $mapIcon = MapIcon::find($mapIconId);
        // Delete any existing links
        MapObjectToAwakenedObeliskLink::where('source_map_object_id', $this->id)
            ->where('source_map_object_class_name', $this::class)
            ->delete();

        // Insert new link
        if ($mapIcon !== null && $mapIcon->isAwakenedObelisk()) {
            $result = MapObjectToAwakenedObeliskLink::create([
                'source_map_object_id'           => $this->id,
                'source_map_object_class_name'   => $this::class,
                'target_map_icon_type_id'        => $mapIcon->map_icon_type_id,
                'target_map_icon_seasonal_index' => $mapIcon->seasonal_index,
            ]);
        }

        // The relation may have been loaded before the link above changed
        $this->unsetRelation('linkedAwakenedObelisks');

        return $result || $mapIcon === null;
    }

    /**
     * The mapping version holding the obelisks this model can be linked to: its own when it is part of the mapping,
     * otherwise that of the route it is placed on.
     */
    private function getObeliskMappingVersionId(): ?int
    {
        /** @var int|null $mappingVersionId */
        $mappingVersionId = $this->getAttribute('mapping_version_id') ??
            DungeonRoute::query()->whereKey($this->dungeon_route_id)->value('mapping_version_id');

        return $mappingVersionId;
    }

    public static function boot(): void
    {
        parent::boot();

        // Delete Path properly if it gets deleted
        static::deleting(static function ($item) {
            /** @var $item HasLinkedAwakenedObelisk */
            $item->linkedAwakenedObelisks()->delete();
        });
    }
}
