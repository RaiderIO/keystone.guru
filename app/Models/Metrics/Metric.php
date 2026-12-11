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
 * @property MetricCategory      $category
 * @property MetricTag|null      $tag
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

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => MetricCategory::class,
            'tag'      => MetricTag::class,
        ];
    }
}
