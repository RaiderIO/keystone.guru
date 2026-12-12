<?php

namespace App\Http\Requests;

use App\Models\Dungeon;
use App\Models\Laratrust\Role;
use App\Models\PublishedState;
use App\Service\DungeonRoute\TestDungeonRouteGeneratorServiceInterface;
use Illuminate\Auth\Access\Response;
use Illuminate\Validation\Rule;
use Override;

class AdminToolsDungeonRouteGenerateTestRoutesRequest extends AdminToolsGenerateTestRoutesRequest
{
    #[Override]
    public function authorize(): Response
    {
        if (!($this->user()?->hasRole(Role::ROLE_ADMIN) ?? false)) {
            return Response::deny();
        }

        return parent::authorize();
    }

    /** @return array<string, array<int, mixed>> */
    #[Override]
    public function rules(): array
    {
        return [
            'dungeon_id'      => ['required', 'integer', Rule::exists(Dungeon::class, 'id')],
            'count'           => ['required', 'integer', 'min:1', sprintf('max:%d', TestDungeonRouteGeneratorServiceInterface::MAX_ROUTES_PER_DUNGEON)],
            'published_state' => ['required', 'string', Rule::in(array_keys(PublishedState::ALL))],
        ];
    }

    public function getDungeon(): Dungeon
    {
        return once(fn() => Dungeon::findOrFail((int)$this->validated('dungeon_id')));
    }
}
