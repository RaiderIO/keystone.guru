<?php

namespace App\Http\Controllers\Auth;

use App\Models\User;
use Laravel\Socialite\Two\User as SocialiteUser;

class GoogleLoginController extends OAuthLoginController
{
    /**
     * @param SocialiteUser $oauthUser
     * @param mixed         $oAuthId
     */
    protected function getUser($oauthUser, $oAuthId): User
    {
        return new User([
            'public_key' => User::generateRandomPublicKey(),
            'oauth_id'   => $oAuthId,
            // Prefer nickname over full name
            'name'         => $oauthUser->getNickname() ?? $oauthUser->getName(),
            'email'        => $oauthUser->email,
            'echo_color'   => randomHexColor(),
            'password'     => '',
            'legal_agreed' => 1,
        ]);
    }

    protected function getDriver(): string
    {
        return 'google';
    }
}
