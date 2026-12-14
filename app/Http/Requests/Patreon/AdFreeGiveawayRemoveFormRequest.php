<?php

namespace App\Http\Requests\Patreon;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The giver of an ad-free giveaway takes it back from the user in the route.
 */
class AdFreeGiveawayRemoveFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        // Validation reports a user without a giveaway; there is nothing of anyone's to authorize then
        if ($this->getReceiver()->patreonAdFreeGiveaway === null) {
            return Response::allow();
        }

        // Only the giver may take their own giveaway back
        return Gate::forUser($this->user())->inspect('revokeAdFreeGiveaway', $this->getReceiver());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->getReceiver()->patreonAdFreeGiveaway === null) {
                    $validator->errors()->add('user', $this->getNoGiveawayMessage());
                }
            },
        ];
    }

    public function getReceiver(): User
    {
        /** @var User */
        return $this->route('user');
    }

    protected function getNoGiveawayMessage(): string
    {
        return __('controller.profile.error.remove_ad_free_giveaway_not_found');
    }
}
