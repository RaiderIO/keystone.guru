<?php

namespace App\Http\Requests\MapText;

use App\Http\Requests\Traits\StoresDungeonRouteMapObject;
use App\Models\DungeonRoute\DungeonRouteLimitType;
use App\Models\MapText;
use App\Models\MapTextAlign;
use App\Rules\ValidUtf8Rule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MapTextFormRequest extends FormRequest
{
    use StoresDungeonRouteMapObject;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'floor_id' => [
                'required',
                'integer',
                $this->getDungeonRouteFloorExistsRule(),
            ],
            // Generous: the map is 256 by 384, and nothing stops a text from starting next to it
            'lat'  => 'required|numeric|between:-1024,1024',
            'lng'  => 'required|numeric|between:-1024,1024',
            'text' => [
                'required',
                'string',
                new ValidUtf8Rule(),
                sprintf('max:%d', MapText::TEXT_MAX_LENGTH),
            ],
            'color' => [
                'required',
                'string',
                'regex:/^#[a-f0-9]{6}$/i',
            ],
            'font_size' => [
                'required',
                'integer',
                Rule::in(MapText::FONT_SIZES),
            ],
            'align' => [
                'required',
                Rule::enum(MapTextAlign::class),
            ],
            'background' => 'required|boolean',
            'rotation'   => 'nullable|integer|between:-360,360',
        ];
    }

    protected function getDungeonRouteLimitType(): DungeonRouteLimitType
    {
        return DungeonRouteLimitType::MapTexts;
    }

    protected function getMapObjectRouteParameter(): string
    {
        return 'mapText';
    }
}
