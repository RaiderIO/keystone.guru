<?php

namespace App\Http\Requests;

use App\Models\Laratrust\Role;
use Auth;
use Illuminate\Foundation\Http\FormRequest;

class AdminToolsCombatLogCriteriaThresholdsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::user()?->hasRole(Role::ROLE_ADMIN) ?? false;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'thresholds'   => ['required', 'array'],
            'thresholds.*' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<int|string, int>
     */
    public function getThresholds(): array
    {
        /** @var array<int|string, int|string> $thresholds */
        $thresholds = $this->validated('thresholds');

        return array_map(intval(...), $thresholds);
    }
}
