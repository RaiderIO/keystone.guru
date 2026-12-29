<?php

namespace App\Models;

use App\Models\Interfaces\ConvertsVerticesInterface;
use App\Models\Interfaces\HasVerticesInterface;
use App\Models\Mapping\MappingModelCloneableInterface;
use App\Models\Mapping\MappingModelInterface;
use App\Models\Mapping\MappingVersion;
use App\Models\Traits\HasGenericModelRelation;
use App\Models\Traits\HasVertices;
use Eloquent;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int                 $id
 * @property int                 $model_id
 * @property class-string<Model> $model_class
 * @property string              $color
 * @property string|null         $color_animated
 * @property int                 $weight
 * @property string              $vertices_json  JSON encoded vertices
 *
 * @property Model $model
 *
 * @mixin Eloquent
 */
class Polyline extends Model implements HasVerticesInterface, ConvertsVerticesInterface, MappingModelCloneableInterface
{
    use HasGenericModelRelation;
    use HasVertices;

    /** The vertices_json TEXT column holds 65,535 bytes, and the JSON of coordinates is plain ASCII. */
    public const int VERTICES_JSON_MAX_LENGTH = 65535;

    /** Must match minWeight and maxWeight of c.map.polyline */
    public const int WEIGHT_MIN = 1;
    public const int WEIGHT_MAX = 5;

    public $timestamps = false;

    public $visible = [
        'color',
        'color_animated',
        'weight',
        'vertices_json',
    ];

    public $fillable = [
        'id',
        'model_id',
        'model_class',
        'color',
        'color_animated',
        'weight',
        'vertices_json',
    ];

    protected function casts(): array
    {
        return [
            'id'            => 'int',
            'model_id'      => 'int',
            'weight'        => 'int',
            'vertices_json' => 'string',
        ];
    }

    public function cloneForNewMappingVersion(
        MappingVersion         $mappingVersion,
        ?MappingModelInterface $newParent = null,
    ): Polyline {
        /** @var static $clone */
        $clone         = clone $this;
        $clone->exists = false;
        unset($clone->id);
        $clone->model_id = $newParent?->getKey();
        $clone->save();

        return $clone;
    }
}
