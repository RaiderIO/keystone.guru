<?php

namespace App\Events\Models\KillZone;

use App\Events\Models\ModelChangedEvent;
use App\Models\KillZone\KillZone;
use App\Models\User;
use App\Service\Coordinates\CoordinatesServiceInterface;
use Illuminate\Database\Eloquent\Model;
use Override;

class KillZoneChangedEvent extends ModelChangedEvent
{
    /** Not promoted: a job that was queued before a deploy lacks it, and only a declared default survives that */
    private ?int $orderRevision = null;

    /**
     * @param int $orderRevision KillZone::$order_revision, separately because a queue worker reads the model again
     */
    public function __construct(
        private readonly CoordinatesServiceInterface $coordinatesService,
        Model                                        $context,
        User                                         $user,
        protected KillZone|Model                     $model,
        int                                          $orderRevision,
    ) {
        parent::__construct($context, $user, $model);

        $this->orderRevision = $orderRevision;
    }

    public function broadcastAs(): string
    {
        return 'killzone-changed';
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function broadcastWith(): array
    {
        /** @var KillZone $model */
        $model   = $this->model;
        $payload = [
            ...parent::broadcastWith(),
            'order_revision' => $this->orderRevision,
        ];

        if ($model->floor_id === null) {
            return $payload;
        }

        return array_merge(
            $payload,
            [
                'model_data' => $model->getCoordinatesData($this->coordinatesService),
            ],
        );
    }
}
