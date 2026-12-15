<?php

namespace App\Http\Requests\Compendium;

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A Compendium page about the dungeon in its URL. A dungeon the URL's game version does not show is not found.
 */
class CompendiumDungeonFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        $gameVersion = $this->route('gameVersion');
        $dungeon     = $this->route('dungeon');

        return $gameVersion instanceof GameVersion && $dungeon instanceof Dungeon && $dungeon->isShownInGameVersion($gameVersion)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
