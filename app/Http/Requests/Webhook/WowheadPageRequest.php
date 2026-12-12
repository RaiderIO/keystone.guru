<?php

namespace App\Http\Requests\Webhook;

use Illuminate\Foundation\Http\FormRequest;

class WowheadPageRequest extends FormRequest
{
    /**
     * Writes to spells and npcs without authentication, so it only exists where debugging is on.
     */
    public function authorize(): bool
    {
        return (bool)config('app.debug', false);
    }

    /** @return array<string, array<int, string>|string> */
    public function rules(): array
    {
        return [
            'html' => 'string',
            'url'  => 'url',
        ];
    }
}
