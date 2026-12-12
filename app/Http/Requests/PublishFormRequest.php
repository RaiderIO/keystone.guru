<?php

namespace App\Http\Requests;

use App\Http\Requests\Traits\AuthorizesDungeonRoute;
use App\Models\PublishedState;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * User wants to publish their route
 */
class PublishFormRequest extends FormRequest
{
    use AuthorizesDungeonRoute;

    /**
     * Runs before validation: a state that is no published state at all is left for validation to reject.
     */
    public function authorize(): Response
    {
        $publishedState = $this->input('published_state');
        if (!is_string($publishedState) || !isset(PublishedState::ALL[$publishedState])) {
            return Response::allow();
        }

        return $this->inspectDungeonRoute('publish', $publishedState);
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $available = PublishedState::getAvailablePublishedStates($this->getBoundDungeonRoute(), $this->user());
                if (!$available->contains($this->input('published_state'))) {
                    $validator->errors()->add(
                        'published_state',
                        __('validation.custom.dungeon_route_published_state.not_available'),
                    );
                }
            },
        ];
    }

    /**
     * @return array<string, array<int, string|Rule>|string|Rule>
     */
    public function rules(): array
    {
        return [
            'published_state' => [
                'required',
                Rule::in(array_keys(PublishedState::ALL)),
            ],
        ];
    }
}
