<?php

namespace App\Http\Requests\Auth;

use App\Models\GameServerRegion;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Override;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Starts a Battle.net login against the region the user picked.
 */
class BattleNetLoginRedirectFormRequest extends FormRequest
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
            // An explicit allowlist rather than a table-existence check: `world` is a region row that
            // Battle.net cannot authenticate against, and any future non-OAuth region row would
            // otherwise pass the check and build an OAuth URL nobody can log in through
            'region' => ['sometimes', 'string', Rule::in(GameServerRegion::BATTLE_NET_REGIONS)],
        ];
    }

    public function getRegion(): string
    {
        return $this->validated('region') ?? GameServerRegion::DEFAULT_REGION;
    }

    /**
     * A region Battle.net does not serve is a login page that does not exist.
     */
    #[Override]
    protected function failedValidation(Validator $validator): never
    {
        throw new NotFoundHttpException();
    }
}
