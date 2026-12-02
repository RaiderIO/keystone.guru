<?php

namespace App\Http\Requests\Api\V1\Translation;

use App\Http\Requests\Api\V1\APIFormRequest;
use Override;

class APITranslationSuggestionIndexRequest extends APIFormRequest
{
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
            'project'  => ['nullable', 'string', 'max:64'],
            'after_id' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function getProject(): ?string
    {
        $project = $this->validated('project');

        return $project === null ? null : (string)$project;
    }

    public function getAfterId(): int
    {
        return (int)($this->validated('after_id') ?? 0);
    }

    #[Override]
    protected function getRequestDtoClass(): ?string
    {
        return null;
    }
}
