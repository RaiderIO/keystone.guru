<?php

namespace App\Http\Requests\BattleNet;

use App\Features\BattleNetCharacters;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Laravel\Pennant\Feature;
use Override;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Unlinking stays possible with the feature turned off, for a user who linked an account before.
 */
class BattleNetUnlinkFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User $user */
        $user = $this->user();

        return Feature::active(BattleNetCharacters::class) || $user->battleNetAccount()->exists();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [];
    }

    #[Override]
    protected function failedAuthorization(): never
    {
        throw new NotFoundHttpException();
    }
}
