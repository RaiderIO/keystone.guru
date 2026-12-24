<?php

namespace App\Http\View\Composers;

use App\Service\View\ViewServiceInterface;
use Illuminate\View\View;

readonly class HeatmapSearchComposer implements ViewComposerInterface
{
    public function __construct(
        private ViewServiceInterface $viewService,
    ) {
    }

    public function compose(View $view): void
    {
        $view->with('showAllEnabled', $_COOKIE['dungeon_speedrun_required_npcs_show_all'] ?? '0');
        $view->with('characterClassSpecializations', $this->viewService->getCharacterClassSpecializations());
        $view->with('characterClasses', $this->viewService->getCharacterClasses());
        $view->with('selectableSpellsByCategory', $this->viewService->getSelectableSpellsByCategory());
        $view->with('allRegions', $this->viewService->getAllRegions());
    }
}
