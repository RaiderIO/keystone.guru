<?php

namespace App\Http\Controllers\Auth;

use App\Http\Requests\Auth\BattleNetLoginRedirectFormRequest;
use App\Models\User;
use App\Service\ReadOnlyMode\ReadOnlyModeServiceInterface;
use Illuminate\Http\RedirectResponse;
use Laravel\Socialite\Two\User as SocialiteUser;
use SocialiteProviders\Battlenet\Provider;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

class BattleNetLoginController extends OAuthLoginController
{
    /**
     * @param SocialiteUser $oauthUser
     * @param mixed         $oAuthId
     */
    protected function getUser($oauthUser, $oAuthId)
    {
        return new User([
            'public_key' => User::generateRandomPublicKey(),
            'oauth_id'   => $oAuthId,
            // Prefer nickname over full name
            'name' => $oauthUser->nickname,
            // Email is likely null in Battle.net's case, so make up one to make the database happy
            'email'        => sprintf('%s@battle.net', $oauthUser->id),
            'echo_color'   => randomHexColor(),
            'password'     => '',
            'legal_agreed' => 1,
        ]);
    }

    protected function getDriver(): string
    {
        return 'battlenet';
    }

    /**
     * Redirect the user to the Battle.net authentication page of the region they picked.
     */
    public function redirectToRegionProvider(
        BattleNetLoginRedirectFormRequest $request,
        ReadOnlyModeServiceInterface      $readOnlyModeService,
    ): RedirectResponse|SymfonyRedirectResponse {
        Provider::setRegion($request->getRegion());

        return $this->redirectToProvider($request, $readOnlyModeService);
    }
}
