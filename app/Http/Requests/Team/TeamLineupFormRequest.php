<?php

namespace App\Http\Requests\Team;

use App\Models\CharacterClass;
use App\Models\CharacterClassSpecialization;
use App\Models\Team\TeamLineup;
use App\Models\Team\TeamLineupSlot;
use App\Service\Team\Dtos\TeamLineupSlotAssignment;
use App\Service\Team\TeamLineupServiceInterface;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;
use Override;

/**
 * Creates a lineup, or replaces the name and every slot of an existing one.
 */
class TeamLineupFormRequest extends TeamManageAssignedRoutesFormRequest
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return [
            'name'                                      => ['required', 'string', sprintf('max:%d', TeamLineup::NAME_MAX_LENGTH)],
            'slots'                                     => ['required', 'list', sprintf('max:%d', TeamLineupSlot::POSITION_LAST)],
            'slots.*'                                   => ['required', 'array'],
            'slots.*.position'                          => ['required', 'integer', sprintf('between:%d,%d', TeamLineupSlot::POSITION_TANK, TeamLineupSlot::POSITION_LAST), 'distinct'],
            'slots.*.character_class_id'                => ['required', 'integer', Rule::exists(CharacterClass::class, 'id')],
            'slots.*.character_class_specialization_id' => ['required', 'integer', Rule::exists(CharacterClassSpecialization::class, 'id')],
            'slots.*.user_id'                           => ['nullable', 'integer'],
            // What the moderator started from: a change somebody else made since is refused instead of overwritten
            'version' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(TeamLineupServiceInterface $teamLineupService): array
    {
        return [
            function (Validator $validator) use ($teamLineupService): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $slots         = $this->getSlots();
                $slotPositions = array_map(static fn(TeamLineupSlotAssignment $slot): int => $slot->position, $slots);
                foreach ($teamLineupService->getSlotRefusals($this->getTeam(), $slots) as $position => $refusal) {
                    $index = array_search($position, $slotPositions, true);

                    $validator->errors()->add($index === false ? 'slots' : sprintf('slots.%d', $index), $refusal->getMessage());
                }
            },
        ];
    }

    /**
     * @return array<int, TeamLineupSlotAssignment>
     */
    public function getSlots(): array
    {
        return once(fn(): array => array_map(static fn(array $slot): TeamLineupSlotAssignment => new TeamLineupSlotAssignment(
            (int)$slot['position'],
            (int)$slot['character_class_id'],
            (int)$slot['character_class_specialization_id'],
            isset($slot['user_id']) ? (int)$slot['user_id'] : null,
        ), $this->input('slots')));
    }

    /**
     * @return string|null Null when the client did not tell
     */
    public function getVersion(): ?string
    {
        return $this->validated('version');
    }
}
