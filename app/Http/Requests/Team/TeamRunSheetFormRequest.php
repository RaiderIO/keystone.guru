<?php

namespace App\Http\Requests\Team;

use App\Logic\Structs\KeyLevelRange;
use App\Service\Team\Dtos\TeamOverviewChoice;

/**
 * The run sheet of a team by itself. Takes the same address as the page, and which row of the sheet is open.
 */
class TeamRunSheetFormRequest extends TeamEditFormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $season = $this->getSeason();

        return [
            'open'     => ['nullable', 'string'],
            'open_min' => ['nullable', 'integer', 'required_with:open_max', sprintf('min:%d', $season->key_level_min ?? 0)],
            'open_max' => ['nullable', 'integer', 'required_with:open_min', 'gte:open_min', sprintf('max:%d', $season->key_level_max ?? 0)],
        ];
    }

    /**
     * The slug of the dungeon whose routes are shown, null when every row is closed.
     */
    public function getOpenDungeon(): ?string
    {
        return $this->validated('open');
    }

    /**
     * The levels a moderator is looking for a route for.
     */
    public function getWantedLevels(): ?KeyLevelRange
    {
        return $this->validated('open_min') === null ? null : new KeyLevelRange($this->integer('open_min'), $this->integer('open_max'));
    }

    /**
     * The lineup of the address with the open row's dungeon: only that dungeon's routes are needed.
     */
    public function getRunSheetChoice(): TeamOverviewChoice
    {
        $choice = $this->getOverviewChoice();

        return new TeamOverviewChoice($choice->lineup, $this->getOpenDungeon() ?? $choice->dungeon, $choice->level);
    }
}
