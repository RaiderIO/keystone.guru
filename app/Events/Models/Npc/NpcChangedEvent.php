<?php

namespace App\Events\Models\Npc;

use App\Events\Models\ModelChangedEvent;
use App\Models\Npc\Npc;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @property Npc $model
 */
class NpcChangedEvent extends ModelChangedEvent
{
    public function __construct(
        Model                 $context,
        User                  $user,
        Model                 $model,
        private readonly bool $removedFromDungeon = false,
        private readonly ?int $oldNpcId = null,
    ) {
        parent::__construct($context, $user, $model);
    }

    public function broadcastAs(): string
    {
        return 'npc-changed';
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function broadcastWith(): array
    {
        $model = $this->model->toArray();
        // The map context names an NPC's spells by id only, and a handful of whole spells exceeds Reverb's request limit
        unset($model['spells']);
        $model['spell_ids'] = $this->model->spells->pluck('id')->values()->all();

        return array_merge(parent::broadcastWith(), [
            'model'                => $model,
            'removed_from_dungeon' => $this->removedFromDungeon,
            'old_npc_id'           => $this->oldNpcId,
        ]);
    }
}
