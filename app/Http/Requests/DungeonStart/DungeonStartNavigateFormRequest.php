<?php

namespace App\Http\Requests\DungeonStart;

use App\Models\DungeonStart;
use App\Models\GameVersion\GameVersion;
use App\Service\DungeonStart\Dtos\DungeonStartNavigation;
use App\Service\DungeonStart\DungeonStartNavigationServiceInterface;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

/**
 * Follows the dungeon start in the URL to where it leads in the URL's game version. A start that leads nowhere is not
 * found.
 */
class DungeonStartNavigateFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        return $this->findNavigation() === null ? Response::denyAsNotFound() : Response::allow();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }

    public function getNavigation(): DungeonStartNavigation
    {
        return $this->findNavigation() ?? throw new LogicException('authorize() lets no request through without a navigation');
    }

    private function findNavigation(): ?DungeonStartNavigation
    {
        /** @var DungeonStart $dungeonStart */
        $dungeonStart = $this->route('dungeonStart');
        /** @var GameVersion $gameVersion */
        $gameVersion = $this->route('gameVersion');

        return once(fn(): ?DungeonStartNavigation => app(DungeonStartNavigationServiceInterface::class)
            ->resolveNavigation($dungeonStart, $gameVersion));
    }
}
