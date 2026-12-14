<?php

namespace App\Http\Requests\DungeonRoute;

use App\Http\Requests\Traits\AuthorizesDungeonRoute;
use App\Models\DungeonRoute\DungeonRouteScheduledPublish;
use App\Models\Patreon\PatreonBenefit;
use App\Models\PublishedState;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ScheduledPublishFormRequest extends FormRequest
{
    use AuthorizesDungeonRoute;

    public function authorize(): Response
    {
        return $this->inspectDungeonRoute('schedule-publish');
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var User $user */
                $user = $this->user();

                if ($this->input('published_state') === PublishedState::WORLD_WITH_LINK
                    && !$user->hasPatreonBenefit(PatreonBenefit::UNLISTED_ROUTES)) {
                    $validator->errors()->add(
                        'published_state',
                        __('validation.custom.dungeon_route_published_state.world_with_link_requires_patreon'),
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
                'string',
                Rule::in(DungeonRouteScheduledPublish::SCHEDULABLE_PUBLISH_STATES),
            ],
            'publish_at' => ['required', 'date', 'after:now'],
        ];
    }
}
