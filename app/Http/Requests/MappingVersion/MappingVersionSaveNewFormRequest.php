<?php

namespace App\Http\Requests\MappingVersion;

use App\Models\GameVersion\GameVersion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Adds a mapping version to the dungeon in the URL, for a game version. The submit button the admin pressed is the
 * action: a copy of the current mapping, or a bare one.
 */
class MappingVersionSaveNewFormRequest extends FormRequest
{
    public const string ACTION_ADD = 'Add mapping version';

    public const string ACTION_ADD_BARE = 'Add bare mapping version';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string|Rule>>
     */
    public function rules(): array
    {
        return [
            'game_version' => ['required', 'integer', Rule::exists(GameVersion::class, 'id')],
            'action'       => ['required', 'string', Rule::in([self::ACTION_ADD, self::ACTION_ADD_BARE])],
        ];
    }

    public function getGameVersion(): GameVersion
    {
        return once(fn(): GameVersion => GameVersion::query()->findOrFail((int)$this->validated('game_version')));
    }

    public function isBare(): bool
    {
        return $this->validated('action') === self::ACTION_ADD_BARE;
    }
}
