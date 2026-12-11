<?php

namespace App\Models;

use App\Models\Traits\SerializesLegacyRelationKeys;
use Eloquent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int                 $id
 * @property int                 $source_map_object_id
 * @property class-string<Model> $source_map_object_class_name
 * @property int                 $target_map_icon_type_id
 * @property int                 $target_map_icon_seasonal_index
 * @property Model               $sourceMapObject
 * @property MapIcon             $targetMapIcon
 *
 * @mixin Eloquent
 */
class MapObjectToAwakenedObeliskLink extends Model
{
    use SerializesLegacyRelationKeys;

    protected const array LEGACY_RELATION_KEYS = [
        'sourceMapObject' => 'sourcemapobject',
        'targetMapIcon'   => 'targetmapicon',
    ];

    public $timestamps = false;

    public $visible = [
        'target_map_icon_type_id',
        'target_map_icon_seasonal_index',
    ];

    public $fillable = [
        'source_map_object_id',
        'source_map_object_class_name',
        'target_map_icon_type_id',
        'target_map_icon_seasonal_index',
    ];

    /** @return HasOne<Model, $this> */
    public function sourceMapObject(): HasOne
    {
        return $this->hasOne($this->source_map_object_class_name, 'id', (string)$this->source_map_object_id);
    }

    /** @return HasOne<MapIcon, $this> */
    public function targetMapIcon(): HasOne
    {
        return $this->hasOne(MapIcon::class)
            ->where('floor_id', $this->sourceMapObject->getAttribute('floor_id'))
            ->where('map_icon_type_id', $this->target_map_icon_type_id)
            ->where('seasonal_index', $this->target_map_icon_seasonal_index);
    }
}
