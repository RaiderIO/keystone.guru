<?php

namespace App\Models\Metrics;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Traits\HasGenericModelRelation;
use Eloquent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int                 $id
 * @property int                 $model_id
 * @property class-string<Model> $model_class
 * @property int                 $category
 * @property string              $tag
 * @property int                 $value
 *
 * @property Carbon $updated_at
 * @property Carbon $created_at
 *
 * @author Wouter
 *
 * @since 14/02/2023
 *
 * @mixin Eloquent
 */
class Metric extends Model
{
    use HasGenericModelRelation;

    public const CATEGORY_DUNGEON_ROUTE_MDT_COPY = 1;
    public const CATEGORY_API_CALL               = 10;

    public const ALL_CATEGORIES = [
        self::CATEGORY_DUNGEON_ROUTE_MDT_COPY,
        self::CATEGORY_API_CALL,
    ];

    public const TAG_MDT_COPY_VIEW  = 'view';
    public const TAG_MDT_COPY_EMBED = 'embed';

    public const ALL_TAGS = [
        self::TAG_MDT_COPY_VIEW,
        self::TAG_MDT_COPY_EMBED,
    ];

    /**
     * The models a metric may be recorded against - the only model the front-end ever reports.
     *
     * @var array<int, class-string>
     */
    public const ALL_MODEL_CLASSES = [
        DungeonRoute::class,
    ];

    protected $fillable = [
        'model_id',
        'model_class',
        'category',
        'tag',
        'value',
    ];
}
