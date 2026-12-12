<?php

namespace App\Http\Requests\Auth;

use App\Rules\UserSlugAvailableRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * A guest registers an account with a name, e-mail address and password.
 */
class RegisterFormRequest extends FormRequest
{
    public const int NAME_MAX_LENGTH = 32;

    /**
     * The character and length rules every new account's name must pass, whichever way it signs up.
     *
     * @var list<string>
     */
    public const array NAME_FORMAT_RULES = ['required', 'alpha_dash', 'max:' . self::NAME_MAX_LENGTH];

    /**
     * Always back to the register page, even when the modal on any other page submitted the form.
     *
     * @var string
     */
    protected $redirect = '/register';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name'         => [...self::NAME_FORMAT_RULES, 'unique:users', new UserSlugAvailableRule()],
            'email'        => 'required|email|max:255|unique:users',
            'region'       => 'nullable|integer|exists:game_server_regions,id',
            'password'     => ['required', 'confirmed', Password::defaults()],
            'legal_agreed' => 'required|accepted',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'legal_agreed.required' => __('controller.register.legal_agreed_required'),
            'legal_agreed.accepted' => __('controller.register.legal_agreed_accepted'),
        ];
    }

    /**
     * A double-submitted form can race two requests past validation before either has created its row (only
     * `email` has a DB-level unique index today, but `name` is also `unique:users`): validates again against the
     * now-existing row rather than hardcoding which field to blame.
     *
     * @throws ValidationException
     */
    public function failForConcurrentRegistration(): never
    {
        $validator = $this->getValidatorInstance();

        $validationException = $validator->fails()
            ? new ValidationException($validator)
            : ValidationException::withMessages([
                'email' => __('validation.unique', ['attribute' => 'email']),
            ]);

        throw $validationException->redirectTo($this->getRedirectUrl());
    }

    public static function passesNameFormatRules(string $name): bool
    {
        return Validator::make(['name' => $name], ['name' => self::NAME_FORMAT_RULES])->passes();
    }
}
