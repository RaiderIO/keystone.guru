<?php

namespace App\Http\Requests;

use App\Models\Feature\Feature;
use App\Models\Feature\FeatureAudience;
use App\Models\Laratrust\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminToolsFeatureAudienceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(Role::ROLE_ADMIN) ?? false;
    }

    /** @return array<string, array<int, object|string>|string> */
    public function rules(): array
    {
        return [
            'feature'  => ['required', 'string', Rule::in(Feature::getFeatureClasses())],
            'audience' => ['required', Rule::enum(FeatureAudience::class)],
        ];
    }

    public function getFeature(): string
    {
        return (string)$this->string('feature');
    }

    public function getAudience(): FeatureAudience
    {
        return FeatureAudience::from((string)$this->string('audience'));
    }
}
