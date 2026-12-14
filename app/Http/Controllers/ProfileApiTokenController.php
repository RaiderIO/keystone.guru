<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileApiTokenDestroyFormRequest;
use App\Http\Requests\ProfileApiTokenFormRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Session;
use Laravel\Passport\Passport;

/**
 * The profile's API tokens tab: personal access tokens a user creates for their own scripts, and every token they
 * granted an OAuth client - both revocable from the same list.
 */
class ProfileApiTokenController extends Controller
{
    public function store(ProfileApiTokenFormRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validated();

        $result = $user->createToken($validated['name'], $validated['scopes']);

        // Only the hash of a token is stored, so this flash is the one and only time the user gets to see it
        Session::flash('api_token_plain_text', $result->accessToken);
        Session::flash('status', __('controller.profile.flash.api_token_created'));

        return redirect()->to(sprintf('%s#api-tokens', route('profile.edit')));
    }

    public function destroy(ProfileApiTokenDestroyFormRequest $request, string $tokenId): RedirectResponse
    {
        // A refresh token left live after its access token is revoked could keep minting tokens, unlisted on the profile
        Passport::token()->getConnection()->transaction(static function () use ($tokenId): void {
            Passport::token()->newQuery()->whereKey($tokenId)->update(['revoked' => true]);
            Passport::refreshToken()->newQuery()->where('access_token_id', $tokenId)->update(['revoked' => true]);
        });

        Session::flash('status', __('controller.profile.flash.api_token_revoked'));

        return redirect()->to(sprintf('%s#api-tokens', route('profile.edit')));
    }
}
