<?php

namespace App\Http\Requests\DungeonRoute;

use App\Http\Requests\MDT\ImportStringFormRequest;
use App\Http\Requests\Traits\AuthorizesDungeonRoute;
use App\Models\DungeonRoute\DungeonRoute;
use App\Rules\ValidUtf8Rule;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class DungeonRouteReplaceByMdtStringFormRequest extends FormRequest
{
    use AuthorizesDungeonRoute;

    /**
     * The draft is a route of the original's author until it is applied, so it counts against their limit - unless
     * it replaces the original's pending draft, which leaves the author's route count unchanged. Runs before
     * validation: a draft id that is no positive integer is left for validation to reject.
     */
    public function authorize(): Response
    {
        $edit = $this->inspectDungeonRoute('edit');
        if ($edit->denied()) {
            return $edit;
        }

        $discardExistingDraftId = $this->input('discard_existing_draft_id');
        if ($discardExistingDraftId !== null
            && filter_var($discardExistingDraftId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            return Response::allow();
        }

        $dungeonRoute          = $this->getBoundDungeonRoute();
        $author                = $dungeonRoute->author;
        $replacesExistingDraft = $discardExistingDraftId !== null && DungeonRoute::query()
            ->whereKey((int)$discardExistingDraftId)
            ->where('upgrade_of_dungeon_route_id', $dungeonRoute->id)
            ->exists();

        if ($author === null || (!$replacesExistingDraft && Gate::forUser($author)->denies('create', DungeonRoute::class))) {
            return Response::deny(sprintf(
                __('view_dungeonroute.limitreached.limit_reached_description'),
                config('keystoneguru.registered_user_dungeonroute_limit'),
            ));
        }

        return Response::allow();
    }

    /**
     * @return array<string, array<int, string|Rule|ValidUtf8Rule>|string|Rule>
     */
    public function rules(): array
    {
        return [
            'import_string' => ['required', 'string', new ValidUtf8Rule(), sprintf('max:%d', ImportStringFormRequest::IMPORT_STRING_MAX_LENGTH)],
            // No exists rule: a draft deleted since the author confirmed is the stale case the service answers with a 409
            'discard_existing_draft_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'import_string.required' => __('validation.custom.mdt_import_string.required'),
            'import_string.max'      => __('validation.custom.mdt_import_string.max', ['max' => ImportStringFormRequest::IMPORT_STRING_MAX_LENGTH]),
        ];
    }

    /**
     * The id of the pending draft the author saw and confirmed may be discarded, if any. An id rather than a
     * model: a concurrent replacement may have deleted the draft it names.
     */
    public function getDiscardExistingDraftId(): ?int
    {
        $discardExistingDraftId = $this->validated('discard_existing_draft_id');

        return $discardExistingDraftId === null ? null : (int)$discardExistingDraftId;
    }
}
