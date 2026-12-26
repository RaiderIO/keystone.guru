<?php

namespace App\Http\Requests\KillZone;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;

class APIKillZoneMassFormRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool|Response
    {
        return true;
    }

    /** @return array<string, array<int, string>|string> */
    public function rules(): array
    {
        return [
            'killzones' => sprintf('nullable|array|max:%d', config('keystoneguru.dungeon_route_limits.kill_zones')),
            // Not required to exist: the save skips a kill zone that was deleted in the meantime, and failing here
            // would throw away the changes to all the others
            'killzones.*.id'    => 'nullable|integer',
            'killzones.*.color' => [
                'required',
                'regex:/^#([a-f0-9]{6}|[a-f0-9]{3})$/i',
            ],
            'killzones.*.index'     => 'int',
            'killzones.*.chained'   => 'boolean',
            'killzones.*.enemies'   => 'nullable|array',
            'killzones.*.enemies.*' => 'integer',
        ];
    }
}
