<?php

namespace App\Http\Requests\MapText;

use App\Http\Requests\Traits\StoresDungeonRouteMapObject;
use App\Logic\Utils\HtmlSanitizer;
use App\Models\DungeonRoute\DungeonRouteLimitType;
use App\Models\MapText;
use App\Models\MapTextAlign;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MapTextFormRequest extends FormRequest
{
    use StoresDungeonRouteMapObject;

    /**
     * A text that consists of tags only has nothing left once it is stored, so the rules must see it without them.
     */
    protected function prepareForValidation(): void
    {
        $text = $this->input('text');
        if (is_string($text)) {
            $this->merge(['text' => trim(new HtmlSanitizer()->stripAllTags($text) ?? '')]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'floor_id' => [
                'required',
                $this->getDungeonRouteFloorExistsRule(),
            ],
            'lat'  => 'required|numeric',
            'lng'  => 'required|numeric',
            'text' => [
                'required',
                'string',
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
