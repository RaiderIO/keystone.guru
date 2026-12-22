<?php

namespace App\Http\Controllers\Auth;

use App\Http\Requests\Auth\BattleNetLoginRedirectFormRequest;
use App\Models\GameServerRegion;
use App\Models\User;
use App\Service\ReadOnlyMode\ReadOnlyModeServiceInterface;
use Illuminate\Http\RedirectResponse;
use Laravel\Socialite\Two\User as SocialiteUser;
use Override;
use Session;
use SocialiteProviders\Battlenet\Provider;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

class BattleNetLoginController extends OAuthLoginController
{
    public const string SESSION_KEY_REGION = 'battlenet_login_region';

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
        $region = $request->getRegion();

        Session::put(self::SESSION_KEY_REGION, $region);
        Provider::setRegion($region);

        return $this->redirectToProvider($request, $readOnlyModeService);
    }

    /**
     * The provider's region is a static, which Octane keeps between requests: every request sets it,
     * also when the session holds none.
     */
    #[Override]
    protected function fetchUser(): \Laravel\Socialite\Contracts\User
    {
        Provider::setRegion(Session::pull(self::SESSION_KEY_REGION, GameServerRegion::DEFAULT_REGION));

        return parent::fetchUser();
    }
}
