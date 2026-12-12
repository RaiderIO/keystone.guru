<?php

namespace App\Http\Requests\DungeonRoute;

use App\Models\Mapping\MapFacadeStyle;
use Illuminate\Validation\Rule;
use Override;

/**
 * The compare page in an iframe on another site, with the options of the route embed that still apply to several
 * routes. Documented in docs/developer/embed.md.
 */
class DungeonRouteCompareEmbedFormRequest extends DungeonRouteCompareFormRequest
{
    public const string STYLE_COMPACT = 'compact';
    public const string STYLE_REGULAR = 'regular';

    /**
     * The options that only the compare embed knows, which a single-route embed would not accept.
     */
    public const array COMPARE_ONLY_PARAMETERS = [
        self::HIDDEN_QUERY_PARAMETER,
        'showLegend',
        'showDifferences',
    ];

    /**
     * @return array<string, array<int, string|Rule>|string|Rule>
     */
    #[Override]
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'style' => [
                'nullable',
                Rule::in([
                    self::STYLE_COMPACT,
                    self::STYLE_REGULAR,
                ]),
            ],
            'headerBackgroundColor' => [
                'nullable',
                'regex:/^#([a-f0-9]{6}|[a-f0-9]{3})$/i',
            ],
            'mapFacadeStyle' => [
                'nullable',
                Rule::enum(MapFacadeStyle::class),
            ],
            'mapBackgroundColor' => [
                'nullable',
                'regex:/^#([a-f0-9]{6}|[a-f0-9]{3})$/i',
            ],
            'showEnemyInfo'   => 'nullable|bool',
            'showLegend'      => 'nullable|bool',
            'showDifferences' => 'nullable|bool',
        ]);
    }

    public function getStyle(): string
    {
        return $this->validated('style') ?? self::STYLE_REGULAR;
    }

    public function getHeaderBackgroundColor(): ?string
    {
        return $this->validated('headerBackgroundColor');
    }

    public function getMapBackgroundColor(): ?string
    {
        return $this->validated('mapBackgroundColor');
    }

    public function getMapFacadeStyle(): ?MapFacadeStyle
    {
        return MapFacadeStyle::tryFrom((string)$this->validated('mapFacadeStyle'));
    }

    public function isShowEnemyInfo(): bool
    {
        return (bool)($this->validated('showEnemyInfo') ?? false);
    }

    public function isShowLegend(): bool
    {
        return (bool)($this->validated('showLegend') ?? true);
    }

    public function isShowDifferences(): bool
    {
        return (bool)($this->validated('showDifferences') ?? false);
    }

    #[Override]
    protected function getAbility(): string
    {
        return 'embed';
    }
}
