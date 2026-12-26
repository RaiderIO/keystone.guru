<?php

namespace App\Http\View\Composers;

use App\Features\BattleNetCharacters;
use App\Models\User;
use App\Models\UserCharacter;
use App\Service\BattleNet\BattleNetAccountLinkServiceInterface;
use App\Service\View\ViewServiceInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Laravel\Pennant\Feature;

readonly class CompositionComposer implements ViewComposerInterface
{
    public function __construct(
        private ViewServiceInterface                 $viewService,
        private BattleNetAccountLinkServiceInterface $battleNetAccountLinkService,
    ) {
    }

    public function compose(View $view): void
    {
        $view->with('specializations', $this->viewService->getCharacterClassSpecializations());
        $view->with('classes', $this->viewService->getCharacterClasses());
        $view->with('racesClasses', $this->viewService->getCharacterRacesClasses());
        $view->with('allFactions', $this->viewService->getAllFactions());
        $view->with('userCharacters', $this->getUserCharacters());
    }

    /**
     * @return Collection<int, UserCharacter> The characters the user can put in the party.
     */
    private function getUserCharacters(): Collection
    {
        /** @var User|null $user */
        $user = Auth::user();
        if ($user === null || !Feature::for($user)->active(BattleNetCharacters::class)) {
            return collect();
        }

        return $this->battleNetAccountLinkService->getListedCharacters($user);
    }
}
