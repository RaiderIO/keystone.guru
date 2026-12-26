<?php

namespace App\Http\Requests\Spell;

use App\Models\Laratrust\Role;
use App\Models\Spell\Spell;
use App\Service\Spell\DuplicateSpellServiceInterface;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Which spells of one name to show and which to hide. An NPC keeps at least one visible spell of that name.
 */
class AjaxDuplicateSpellChoiceFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(Role::ROLE_ADMIN) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'shown'    => ['required', 'array'],
            'shown.*'  => ['integer', 'distinct', Rule::exists(Spell::class, 'id')],
            'hidden'   => ['array'],
            'hidden.*' => ['integer', 'distinct', Rule::notIn((array)$this->input('shown')), Rule::exists(Spell::class, 'id')],
        ];
    }

    /** @return array<int, callable> */
    public function after(DuplicateSpellServiceInterface $duplicateSpellService): array
    {
        return [
            function (Validator $validator) use ($duplicateSpellService): void {
                if ($validator->errors()->isNotEmpty() || $this->hiddenSpellIds()->isEmpty()) {
                    return;
                }

                $npcIds = $duplicateSpellService->getNpcIdsLeftWithout($this->shownSpellIds(), $this->hiddenSpellIds());
                if ($npcIds !== []) {
                    $validator->errors()->add('hidden', __('view_admin.tools.npc.duplicatespells.npc_left_without', ['npcs' => implode(', ', $npcIds)]));
                }
            },
        ];
    }

    /** @return Collection<int, int> */
    public function shownSpellIds(): Collection
    {
        return $this->collect('shown')->map(static fn(mixed $id): int => (int)$id)->values();
    }

    /** @return Collection<int, int> */
    public function hiddenSpellIds(): Collection
    {
        return $this->collect('hidden')->map(static fn(mixed $id): int => (int)$id)->values();
    }
}
