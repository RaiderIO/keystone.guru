<?php

namespace App\Http\Requests\KillZone;

use App\Http\Requests\Traits\CastInputData;
use App\Models\Floor\Floor;
use App\Models\KillZone\KillZone;
use App\Models\Spell\Spell;
use App\Service\Coordinates\CoordinatesService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class APIKillZoneFormRequest extends FormRequest
{
    use CastInputData;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge($this->castInputData($this, KillZone::class));
    }

    /**
     * @return array<string, array<int, string|Rule>|string|Rule>
     */
    public function rules(): array
    {
        return [
            'id'       => 'nullable|int',
            'floor_id' => [
                'nullable',
                Rule::exists(Floor::class, 'id'),
            ],
            'color' => [
                'required',
                'string',
                'regex:/^#([a-f0-9]{6}|[a-f0-9]{3})$/i',
            ],
            'description' => sprintf('nullable|string|max:%d', KillZone::DESCRIPTION_MAX_LENGTH),
            'lat'         => 'nullable|numeric',
            'lng'         => 'nullable|numeric',
            'index'       => 'int',
            'enemies'     => 'array',
            // Do not validate here - it's slow and we validate ourselves against the accurate mapping version
            'enemies.*' => 'int',
            'spells'    => 'array',
            'spells.*'  => Rule::exists(Spell::class, 'id'),
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || !$this->isLocationOutsideMap()) {
                    return;
                }

                $validator->errors()->add('lat', __('controller.killzone.error.location_outside_map'));
            },
        ];
    }

    /**
     * A location outside the map image belongs to no floor. One the kill zone already holds is let
     * through all the same: the client echoes it back on every save, and refusing it would make
     * that pull uneditable.
     */
    private function isLocationOutsideMap(): bool
    {
        $floorId = $this->input('floor_id');
        $lat     = $this->input('lat');
        $lng     = $this->input('lng');

        if ($floorId === null || $lat === null || $lng === null) {
            return false;
        }

        $lat = (float)$lat;
        $lng = (float)$lng;

        $isInsideMap = $lat >= CoordinatesService::MAP_MAX_LAT && $lat <= 0 &&
            $lng >= 0 && $lng <= CoordinatesService::MAP_MAX_LNG;

        if ($isInsideMap) {
            return false;
        }

        $killZone = $this->route('killZone');

        return !($killZone instanceof KillZone) || !$killZone->isAtLocation((int)$floorId, $lat, $lng);
    }
}
