<?php

namespace App\Http\Requests\KillZone;

use App\Http\Requests\Traits\CastInputData;
use App\Models\Floor\Floor;
use App\Models\KillZone\KillZone;
use App\Models\Spell\Spell;
use App\Rules\ValidUtf8Rule;
use App\Service\Coordinates\CoordinatesService;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class APIKillZoneFormRequest extends FormRequest
{
    use CastInputData;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool|Response
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge($this->castInputData($this, KillZone::class));
    }

    /**
     * @return array<string, array<int, string|Rule|ValidUtf8Rule>|string|Rule>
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
                // An existing pull keeps the color it has
                ...($this->isExistingKillZone() ? ['sometimes'] : []),
                'required',
                'string',
                'regex:/^#([a-f0-9]{6}|[a-f0-9]{3})$/i',
            ],
            'description' => ['nullable', 'string', new ValidUtf8Rule(), sprintf('max:%d', KillZone::DESCRIPTION_MAX_LENGTH)],
            'lat'         => 'nullable|numeric',
            'lng'         => 'nullable|numeric',
            'index'       => 'int',
            'chained'     => 'boolean',
            'enemies'     => 'array',
            // Do not validate here - it's slow and we validate ourselves against the accurate mapping version
            'enemies.*' => 'int',
            'spells'    => 'array',
            'spells.*'  => Rule::exists(Spell::class, 'id'),
        ];
    }

    protected function isExistingKillZone(): bool
    {
        return $this->filled('id');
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
     * A location outside the map image belongs to no floor. Judged on the location the save would
     * leave behind - an update writes only the attributes it submits, so one that names a single
     * coordinate pairs it with the floor and the other coordinate the kill zone already holds.
     * A location the kill zone already holds is let through all the same: the client echoes it back
     * on every save, and refusing it would make that pull uneditable.
     */
    private function isLocationOutsideMap(): bool
    {
        if (!$this->hasAny(['floor_id', 'lat', 'lng'])) {
            return false;
        }

        $killZone = $this->route('killZone');
        $killZone = $killZone instanceof KillZone ? $killZone : null;

        $floorId = $this->has('floor_id') ? $this->input('floor_id') : $killZone?->floor_id;
        $lat     = $this->has('lat') ? $this->input('lat') : $killZone?->lat;
        $lng     = $this->has('lng') ? $this->input('lng') : $killZone?->lng;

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

        return $killZone === null || !$killZone->isAtLocation((int)$floorId, $lat, $lng);
    }
}
