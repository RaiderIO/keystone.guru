<?php

namespace App\Models\Metrics;

use App\Models\Traits\HasGenericModelRelation;
use Eloquent;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int                 $model_id
 * @property class-string<Model> $model_class
 * @property int                 $category
 * @property string              $tag
 * @property int                 $value
 * @property string              $updated_at
 * @property string              $created_at
 *
 * @author Wouter
 *
 * @since 16/02/2023
 *
 * @mixin Eloquent
 */
class MetricAggregation extends Model
{
    use HasGenericModelRelation;

    protected $visible = [
        'category',
        'tag',
        'value',
    ];

    protected $fillable = [
        'model_id',
        'model_class',
        'category',
        'tag',
        'value',
    ];
}
