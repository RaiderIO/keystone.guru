<?php

namespace App\Http\Requests\Profile;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Deletes the logged-in user's own account. The policy's denial message (admins may not delete themselves) is what
 * the user sees.
 */
class ProfileDeleteFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        /** @var User $user */
        $user = $this->user();

        return Gate::forUser($user)->inspect('delete', $user);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
