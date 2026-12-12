<?php

namespace App\Http\Requests\DungeonTransport;

use App\Models\DungeonTransport;
use App\Models\GameVersion\GameVersion;
use App\Service\DungeonTransport\Dtos\DungeonTransportNavigation;
use App\Service\DungeonTransport\DungeonTransportNavigationServiceInterface;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

/**
 * Follows the dungeon transport in the URL to where it leads in the URL's game version. A transport that leads
 * nowhere is not found.
 */
class DungeonTransportNavigateFormRequest extends FormRequest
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

    public function getNavigation(): DungeonTransportNavigation
    {
        return $this->findNavigation() ?? throw new LogicException('authorize() lets no request through without a navigation');
    }

    private function findNavigation(): ?DungeonTransportNavigation
    {
        /** @var DungeonTransport $dungeonTransport */
        $dungeonTransport = $this->route('dungeonTransport');
        /** @var GameVersion $gameVersion */
        $gameVersion = $this->route('gameVersion');

        return once(fn(): ?DungeonTransportNavigation => app(DungeonTransportNavigationServiceInterface::class)
            ->resolveNavigation($dungeonTransport, $gameVersion));
    }
}
