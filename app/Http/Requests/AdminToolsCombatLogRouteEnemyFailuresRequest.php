<?php

namespace App\Http\Requests;

use App\Http\Requests\Traits\ResolvesCombatLogRouteMappingVersion;
use App\Models\Dungeon;
use App\Models\Laratrust\Role;
use App\Models\Mapping\MappingVersion;
use Auth;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminToolsCombatLogRouteEnemyFailuresRequest extends FormRequest
{
    use ResolvesCombatLogRouteMappingVersion;

    public function authorize(): bool
    {
        return Auth::user()?->hasRole(Role::ROLE_ADMIN) ?? false;
    }

    /**
     * @return array<string, array<int, string|Rule>>
     */
    public function rules(): array
    {
        return [
            'dungeon_id'         => ['nullable', 'integer', Rule::exists(Dungeon::class, 'id')],
            'mapping_version_id' => ['nullable', 'integer', Rule::exists(MappingVersion::class, 'id')],
        ];
    }
}
