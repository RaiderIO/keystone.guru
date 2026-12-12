<?php

namespace App\Http\Requests\Javascript;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The static map context for the locale in the URL. A locale the site does not offer is not found.
 */
class MapContextStaticDataFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        return language()->allowed($this->getLocale()) ? Response::allow() : Response::denyAsNotFound();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }

    public function getLocale(): string
    {
        return (string)$this->route('locale');
    }
}
