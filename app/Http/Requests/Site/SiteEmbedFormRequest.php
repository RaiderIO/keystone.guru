<?php

namespace App\Http\Requests\Site;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The page that demonstrates embedding the route in the URL. The route must be embeddable by the viewer.
 */
class SiteEmbedFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::forUser($this->user())->inspect('embed', $this->route('dungeonRoute'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
