<?php

namespace App\Http\Requests\BattleNet;

use App\Service\BattleNet\BattleNetProfileServiceInterface;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Starts linking a Battle.net account through the region the user picked.
 */
class BattleNetLinkFormRequest extends FormRequest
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
        return [
            'region' => ['required', 'string', Rule::in(BattleNetProfileServiceInterface::ACCOUNT_PROFILE_REGIONS)],
        ];
    }

    public function getRegion(): string
    {
        return $this->validated('region');
    }
}
