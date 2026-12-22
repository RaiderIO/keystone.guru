<?php

namespace App\Http\Requests\Profile;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The privacy settings of the user in the URL, which only that user may change. The opt-out checkboxes are read with
 * boolean(), so an unchecked box (absent) turns its opt-out off.
 */
class ProfileUpdatePrivacyFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::forUser($this->user())->inspect('update', $this->getProfileUser());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function getProfileUser(): User
    {
        /** @var User */
        return $this->route('user');
    }
}
