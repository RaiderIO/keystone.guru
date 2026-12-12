<?php

namespace App\Http\Requests\Speedrun;

use App\Models\Floor\Floor;
use App\Models\Speedrun\DungeonSpeedrunRequiredNpc;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Deletes a required npc of the floor in the URL. The difficulty segment sits between the floor and the required
 * npc, so the route cannot scope the binding: a required npc of another floor is not found here.
 */
class DungeonSpeedrunRequiredNpcDeleteFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        /** @var Floor $floor */
        $floor = $this->route('floor');

        return $this->getDungeonSpeedrunRequiredNpc()->floor_id === $floor->id ? Response::allow() : Response::denyAsNotFound();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }

    public function getDungeonSpeedrunRequiredNpc(): DungeonSpeedrunRequiredNpc
    {
        /** @var DungeonSpeedrunRequiredNpc */
        return $this->route('dungeonspeedrunrequirednpc');
    }
}
