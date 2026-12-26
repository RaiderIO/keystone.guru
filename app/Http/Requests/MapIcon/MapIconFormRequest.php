<?php

namespace App\Http\Requests\MapIcon;

use App\Http\Requests\Traits\CastInputData;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteLimitType;
use App\Models\Floor\Floor;
use App\Models\MapIcon;
use App\Models\MapIconType;
use App\Models\Mapping\MappingVersion;
use App\Models\Team;
use App\Rules\MapIconTypeRoleCheckRule;
use App\Rules\ValidUtf8Rule;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class MapIconFormRequest extends FormRequest
{
    use CastInputData;

    /**
     * Without a dungeon route the icon is part of the mapping itself, which only an admin may change; otherwise the
     * user must be able to edit the route. An existing icon reached through a route's URL must be that route's own,
     * or a team icon the user may update.
     */
    public function authorize(): Response
    {
        $gate            = Gate::forUser($this->user());
        $mapIcon         = $this->getMapIcon();
        $urlDungeonRoute = $this->getUrlDungeonRoute();

        if ($mapIcon !== null && $urlDungeonRoute !== null) {
            if ($mapIcon->dungeon_route_id !== null && $mapIcon->dungeon_route_id !== $urlDungeonRoute->id) {
                return Response::denyAsNotFound();
            }

            $updateResponse = $gate->inspect('update', $mapIcon);
            if ($updateResponse->denied()) {
                return $updateResponse;
            }
        }

        $dungeonRoute = $this->getDungeonRoute();

        return $dungeonRoute === null ?
            $gate->inspect('createGlobal', MapIcon::class) :
            $gate->inspect('edit', $dungeonRoute);
    }

    protected function prepareForValidation(): void
    {
        $this->merge($this->castInputData($this, MapIcon::class));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'id'                 => 'int',
            'mapping_version_id' => [
                'nullable',
                Rule::exists(MappingVersion::class, 'id'),
            ],
            'floor_id' => [
                'required',
                Rule::exists(Floor::class, 'id'),
            ],
            'dungeon_route_id' => [
                'nullable',
                Rule::exists(DungeonRoute::class, 'id'),
            ],
            'team_id' => [
                'nullable',
                Rule::exists(Team::class, 'id'),
            ],
            'map_icon_type_id' => [
                'nullable',
                Rule::exists(MapIconType::class, 'id'),
                new MapIconTypeRoleCheckRule($this->user()),
            ],
            'linked_awakened_obelisk_id' => 'nullable|int',
            'lat'                        => 'numeric',
            'lng'                        => 'numeric',
            'comment'                    => ['nullable', 'string', new ValidUtf8Rule(), sprintf('max:%d', MapIcon::COMMENT_MAX_LENGTH)],
            'permanent_tooltip'          => 'boolean',
            'seasonal_index'             => 'nullable|int',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                // Only a new icon counts against the cap; editing one on a route at its cap must still work
                $dungeonRoute = $this->getDungeonRoute();
                if ($validator->errors()->isNotEmpty() || $dungeonRoute === null || $this->getMapIcon() !== null) {
                    return;
                }

                if (DungeonRouteLimitType::MapIcons->isReachedFor($dungeonRoute)) {
                    $validator->errors()->add('limit', DungeonRouteLimitType::MapIcons->getLimitReachedMessage());
                }
            },
        ];
    }

    /**
     * The route the icon is stored on: the existing icon's own, else the one in the URL. Null for a mapping icon.
     */
    public function getDungeonRoute(): ?DungeonRoute
    {
        return once(fn(): ?DungeonRoute => $this->getMapIcon()?->dungeonRoute ?? $this->getUrlDungeonRoute()); // @phpstan-ignore nullsafe.neverNull
    }

    /**
     * The team the icon is to be put on - only when one was posted and the user may share icons with it.
     */
    public function getAssignableTeam(): ?Team
    {
        return once(function (): ?Team {
            $teamId = $this->validated('team_id');
            if ($teamId === null) {
                return null;
            }

            $team = Team::find((int)$teamId);

            return Gate::forUser($this->user())->allows('assignToTeam', [$this->getMapIcon() ?? new MapIcon(), $team]) ? $team : null;
        });
    }

    private function getMapIcon(): ?MapIcon
    {
        /** @var MapIcon|null $mapIcon */
        $mapIcon = $this->route('mapIcon');

        return $mapIcon;
    }

    private function getUrlDungeonRoute(): ?DungeonRoute
    {
        /** @var DungeonRoute|null $dungeonRoute */
        $dungeonRoute = $this->route('dungeonRoute');

        return $dungeonRoute;
    }
}
