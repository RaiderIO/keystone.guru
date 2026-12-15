<?php

namespace App\Http\Controllers\Compendium;

use App\Http\Controllers\Controller;
use App\Models\CharacterClass;
use App\Models\GameVersion\GameVersion;
use App\Models\Npc\Npc;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellTuningBuild;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class CompendiumController extends Controller
{
    /**
     * @return array{npc: int, spell: int, class: int, tuning_builds: int}
     */
    private function getStats(): array
    {
        return Cache::remember('compendium.index.stats', now()->addHour(), static fn(): array => [
            'npc'           => Npc::count(),
            'spell'         => Spell::count(),
            'class'         => CharacterClass::count(),
            'tuning_builds' => SpellTuningBuild::query()->count(),
        ]);
    }

    public function index(): View
    {
        return view('compendium.index', [
            'stats' => $this->getStats(),
        ]);
    }

    /**
     * Sends a Compendium URL without a game version to the same page of the Retail Compendium, query string intact.
     */
    public function redirectToRetail(Request $request, ?string $path = null): RedirectResponse
    {
        $url   = rtrim(url(sprintf('compendium/%s/%s', GameVersion::GAME_VERSION_RETAIL, $path ?? '')), '/');
        $query = $request->getQueryString();

        return redirect()->to($query === null ? $url : sprintf('%s?%s', $url, $query), 301);
    }
}
