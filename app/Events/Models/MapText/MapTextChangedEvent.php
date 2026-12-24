<?php

namespace App\Events\Models\MapText;

use App\Events\Models\ModelChangedEvent;
use App\Models\MapText;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @property MapText $model
 */
class MapTextChangedEvent extends ModelChangedEvent
{
    public function __construct(
        Model                   $context,
        User                    $user,
        protected MapText|Model $model,
    ) {
        parent::__construct($context, $user, $model);
    }

    public function broadcastAs(): string
    {
        return 'maptext-changed';
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function broadcastWith(): array
    {
        /** @var MapText $model */
        $model = $this->model;

        $broadcast = parent::broadcastWith();

        // A long text in, say, Chinese exceeds Reverb's message size cap once it is encoded: clients fetch
        // the text and its coordinates through AjaxMapTextController::show()
        $modelArray = $model->toArray();
        unset($modelArray['text']);
        $broadcast['model'] = $modelArray;

        return $broadcast;
    }
}
