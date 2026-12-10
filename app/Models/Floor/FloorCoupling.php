<?php

namespace App\Models\Floor;

use App\Models\Traits\SeederModel;
use Eloquent;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int                    $id
 * @property int                    $floor1_id
 * @property int                    $floor2_id
 * @property FloorCouplingDirection $direction
 *
 * @mixin Eloquent
 */
class FloorCoupling extends Model
{
    use SeederModel;

    public $timestamps = false;

    protected $fillable = [
        'floor1_id',
        'floor2_id',
        'direction',
    ];

    protected $attributes = [
        'direction' => 'up',
    ];

    protected function casts(): array
    {
        return [
            'direction' => FloorCouplingDirection::class,
        ];
    }
}
