<?php

namespace App\Http\Requests\BattleNet;

use App\Models\User;
use App\Models\UserCharacter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The user choosing which one of their characters others may see, or none.
 */
class BattleNetPublicCharacterFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return [
            'user_character_id' => [
                'present',
                'nullable',
                'integer',
                Rule::exists(UserCharacter::class, 'id')->where('user_id', $user->id),
            ],
        ];
    }

    public function getUserCharacter(): ?UserCharacter
    {
        return once(fn(): ?UserCharacter => $this->validated('user_character_id') === null ?
            null :
            UserCharacter::query()->findOrFail((int)$this->validated('user_character_id')));
    }
}
