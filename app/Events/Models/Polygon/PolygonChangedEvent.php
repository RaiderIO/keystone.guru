<?php

namespace App\Events\Models\Polygon;

use App\Events\Models\ModelChangedEvent;
use App\Models\Polygon;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @property Polygon $model
 */
class PolygonChangedEvent extends ModelChangedEvent
{
    public function __construct(
        Model                   $context,
        User                    $user,
        protected Polygon|Model $model,
    ) {
        parent::__construct($context, $user, $model);
    }

    public function broadcastAs(): string
    {
        return 'polygon-changed';
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function broadcastWith(): array
    {
        /** @var Polygon $model */
        $model = $this->model;

        $broadcast = parent::broadcastWith();

        // The vertices of a large polygon exceed Reverb's message size cap: clients fetch the
        // coordinates through AjaxPolygonController::show()
        $modelArray = $model->toArray();
        unset($modelArray['polyline']['vertices_json']);
        $broadcast['model'] = $modelArray;

        return $broadcast;
    }
}
