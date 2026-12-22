<?php

namespace App\Http\Requests\Tag;

use App\Models\Tags\Tag;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Takes one tag off the model it is on.
 */
class APITagDeleteFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user())->allows('delete', $this->getTag());
    }

    /** @return array<string, array<int, string>|string> */
    public function rules(): array
    {
        return [];
    }

    /**
     * @return bool Whether the user may also delete every tag with this name in its context
     */
    public function mayDeleteAll(): bool
    {
        return Gate::forUser($this->user())->allows('delete-all', $this->getTag());
    }

    private function getTag(): Tag
    {
        /** @var Tag */
        return $this->route('tag');
    }
}
