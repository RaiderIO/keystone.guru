<?php

namespace App\Http\Requests\DungeonRoute;

use App\Logic\Utils\HtmlSanitizer;
use App\Models\Dungeon;
use App\Models\DungeonDifficulty;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Models\Patreon\PatreonBenefit;
use App\Models\User;
use App\Rules\DungeonRouteLevelRule;
use App\Rules\FactionSelectionRequiredRule;
use App\Rules\ValidUtf8Rule;
use App\Rules\VanityKeyRule;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class DungeonRouteSubmitFormRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool|Response
    {
        return true; // Auth::user()->hasRole(["user", "admin"]);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('dungeon_route_vanity_key')) {
            $vanityKey = strtolower(trim((string)$this->get('dungeon_route_vanity_key')));

            $this->merge(['dungeon_route_vanity_key' => $vanityKey === '' ? null : $vanityKey]);
        }

        if ($this->has('dungeon_route_description')) {
            $this->merge([
                'dungeon_route_description' => new HtmlSanitizer()->sanitize($this->get('dungeon_route_description')),
            ]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var User|null $user */
        $user = Auth::check() ? Auth::user() : null;

        /** @var DungeonRoute|null $dungeonRoute */
        $dungeonRoute = $this->route()?->parameter('dungeonRoute');

        $rules = [
            'dungeon_route_title'      => ['nullable', 'string', new ValidUtf8Rule(), sprintf('max:%d', DungeonRoute::TITLE_MAX_LENGTH)],
            'dungeon_route_vanity_key' => $user !== null && $user->hasPatreonBenefit(PatreonBenefit::CUSTOM_URLS)
                ? ['nullable', 'string', new VanityKeyRule(DungeonRoute::class, $dungeonRoute)]
                : ['prohibited'],
            'dungeon_route_description' => 'nullable|string|max:1000',
            'dungeon_route_sandbox'     => 'int',
            'dungeon_route_level'       => new DungeonRouteLevelRule(),
            // Only active dungeons are allowed
            'dungeon_id' => [
                'required',
                Rule::in(
                    Dungeon::select('dungeons.id')
                        ->join('expansions', 'dungeons.expansion_id', '=', 'expansions.id')
                        ->where('expansions.active', true)
                        ->where('dungeons.active', true)
                        ->get()
                        ->pluck('id')
                        ->toArray(),
                ),
            ],
            // May be -1 (unset) or must be part of the user's teams
            'team_id' => [
                Rule::in(
                    array_merge($user?->teams->pluck('id')->toArray() ?? [], [
                        null,
                        -1,
                    ]),
                ),
            ],
            'teeming'  => 'nullable|int',
            'template' => 'nullable|int',

            'pull_gradient'              => 'nullable|string|max:2000',
            'pull_gradient_apply_always' => 'nullable|boolean',

            // Array since there's potentially a seasonal index per expansion
            'seasonal_index'   => 'nullable|array',
            'seasonal_index.*' => 'nullable|numeric',

            'faction_id' => [
                Rule::exists('factions', 'id'),
                new FactionSelectionRequiredRule($this->request),
            ],

            'race'           => 'nullable|array',
            'class'          => 'nullable|array',
            'specialization' => 'nullable|array',

            'race.*'           => 'nullable|numeric',
            'class.*'          => 'nullable|numeric',
            'specialization.*' => 'nullable|numeric',

            'route_select_affixes'   => 'array',
            'route_select_affixes.*' => 'string',
            'attributes.*'           => 'nullable|numeric',

            'unlisted' => 'nullable|int',

            // Nullable: the difficulty select is empty for non-speedrun dungeons, and Tom Select submits an empty value for it
            'dungeon_difficulty' => ['nullable', Rule::in(DungeonDifficulty::values())],

            // Verified against the dungeon's mapping version in DungeonRouteSaveService
            'dungeon_start_id' => 'nullable|integer',
        ];

        // Validate demo state, optional or numeric
        if ($user?->hasRole(Role::ROLE_ADMIN)) {
            $rules['demo'] = 'numeric';
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'dungeon_route_vanity_key.prohibited' => __('validation.custom.vanity_key.prohibited'),
        ];
    }
}
