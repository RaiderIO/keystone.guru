<?php

namespace App\Http\Requests\Enemy;

use App\Models\RaidMarker;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

class APIEnemyRaidMarkerFormRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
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
