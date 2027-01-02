<?php

namespace App\Http\Requests\DungeonRoute;

use App\Models\Expansion;
use App\Models\GameVersion\GameVersion;
use App\Models\Season;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use LogicException;

/**
 * A discover page for the season of the expansion in the URL, named by its index within that expansion. A retired
 * game version, expansion or season, and an unknown season index, are not found.
 */
class DungeonRouteDiscoverExpansionSeasonFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        $gate = Gate::forUser($this->user());

        foreach ([
            $gate->inspect('view', $this->getGameVersion()),
            $gate->inspect('view', $this->getExpansion()),
            $gate->inspect('view', [Season::class, $this->findSeason()]),
        ] as $response) {
            if ($response->denied()) {
                return $response;
            }
        }

        return Response::allow();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }

    public function getExpansion(): Expansion
    {
        /** @var Expansion */
        return $this->route('expansion');
    }

    /**
     * The expansion's active game version, or the default one when it has none.
     */
    public function getGameVersion(): GameVersion
    {
        return once(fn(): GameVersion => GameVersion::active()->firstWhere('expansion_id', $this->getExpansion()->id)
            ?? GameVersion::getDefaultGameVersion());
    }

    public function getSeason(): Season
    {
        return $this->findSeason() ?? throw new LogicException('authorize() lets no request through without a season');
    }

    private function findSeason(): ?Season
    {
        return once(fn(): ?Season => Season::query()
            ->where('expansion_id', $this->getExpansion()->id)
            ->where('index', (string)$this->route('season'))
            ->first()
            ?->setRelation('expansion', $this->getExpansion()));
    }
}
