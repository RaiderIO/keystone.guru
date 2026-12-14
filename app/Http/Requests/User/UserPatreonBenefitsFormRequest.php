<?php

namespace App\Http\Requests\User;

use App\Models\Patreon\PatreonUserLink;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class UserPatreonBenefitsFormRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * The route already sits behind the admin middleware group.
     */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            // jQuery leaves the key out entirely when no benefit is selected
            'patreonBenefits' => [
                'nullable',
                'array',
            ],
            'patreonBenefits.*' => [
                'integer',
                'distinct',
                'exists:patreon_benefits,id',
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'patreonBenefits.*.exists' => __('validation.custom.patreon_benefits.exists'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->getTargetUser()->patreonUserLink === null) {
                    $validator->errors()->add('user', __('controller.user.flash.user_is_not_a_patron'));
                }
            },
        ];
    }

    public function getPatreonUserLink(): PatreonUserLink
    {
        /** @var PatreonUserLink */
        return $this->getTargetUser()->patreonUserLink;
    }

    /**
     * @return array<int, int>
     */
    public function patreonBenefitIds(): array
    {
        return array_map(intval(...), $this->validated('patreonBenefits') ?? []);
    }

    private function getTargetUser(): User
    {
        /** @var User */
        return $this->route('user');
    }
}
