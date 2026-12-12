<?php

namespace App\Http\Requests;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Laravel\Passport\Passport;

/**
 * A user revokes one of their own API tokens. Somebody else's token answers as if it did not exist.
 */
class ProfileApiTokenDestroyFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        $tokenExists = Passport::token()->newQuery()
            ->where('user_id', $this->user()?->id)
            ->whereKey((string)$this->route('tokenId'))
            ->exists();

        return $tokenExists ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
