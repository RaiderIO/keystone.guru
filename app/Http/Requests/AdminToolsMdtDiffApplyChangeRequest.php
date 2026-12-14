<?php

namespace App\Http\Requests;

use App\Models\Dungeon;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Applies one difference the MDT diff page found to an npc. Admin-only through the route group.
 */
class AdminToolsMdtDiffApplyChangeRequest extends FormRequest
{
    public const string CATEGORY_MISMATCHED_HEALTH       = 'mismatched_health';
    public const string CATEGORY_MISMATCHED_ENEMY_FORCES = 'mismatched_enemy_forces';
    public const string CATEGORY_MISMATCHED_ENEMY_TYPE   = 'mismatched_enemy_type';

    public const array CATEGORIES = [
        self::CATEGORY_MISMATCHED_HEALTH,
        self::CATEGORY_MISMATCHED_ENEMY_FORCES,
        self::CATEGORY_MISMATCHED_ENEMY_TYPE,
    ];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string|Rule|object>>
     */
    public function rules(): array
    {
        return [
            'category'   => ['required', Rule::in(self::CATEGORIES)],
            'npc_id'     => ['required', 'integer', Rule::exists(Npc::class, 'id')],
            'dungeon_id' => ['required', 'integer', Rule::exists(Dungeon::class, 'id')],
            'value'      => [
                'required',
                Rule::when(
                    $this->input('category') === self::CATEGORY_MISMATCHED_ENEMY_TYPE,
                    ['string', Rule::exists(NpcType::class, 'type')],
                ),
            ],
        ];
    }
}
