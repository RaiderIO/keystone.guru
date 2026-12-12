<?php

namespace App\Http\Requests\Enemy;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\RaidMarker;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

class APIEnemyRaidMarkerFormRequest extends FormRequest
{
    /**
     * Raid markers are part of the route, so only someone who may edit the route in the URL may set them.
     */
    public function authorize(): bool
    {
        /** @var DungeonRoute $dungeonRoute */
        $dungeonRoute = $this->route('dungeonRoute');

        return Gate::forUser($this->user())->allows('edit', $dungeonRoute);
    }

    /**
     * @return array<string, array<int, string|In>>
     */
    public function rules(): array
    {
        return [
            // Present but empty clears the marker; a request without it must not touch any marker
            'raid_marker_key' => [
                'present',
                'nullable',
                'string',
                Rule::in(array_keys(RaidMarker::ALL)),
            ],
        ];
    }
}
