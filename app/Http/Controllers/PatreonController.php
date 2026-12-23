<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Service\Patreon\Dtos\LinkToUserIdResult;
use App\Service\Patreon\PatreonApiServiceInterface;
use App\Service\Patreon\PatreonServiceInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Session;

class PatreonController extends Controller
{
    /**
     * Unlinks the user from Patreon.
     */
    public function unlink(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        // If it was linked, delete it
        $user->patreonUserLink?->delete();

        Session::flash('status', __('controller.patreon.flash.unlink_successful'));

        return redirect()->route('profile.edit')->withFragment('patreon');
    }

    /**
     * Checks if the incoming request is a save as new request or not.
     */
    public function link(
        Request                    $request,
        PatreonApiServiceInterface $patreonApiService,
        PatreonServiceInterface    $patreonService,
    ): RedirectResponse {
        $state = $request->get('state');
        $code  = $request->get('code');

        // If session was not expired
        if (hash_equals((string)csrf_token(), (string)$state)) {
            // Patreon omits `code` when the user denies the authorization prompt or otherwise cancels the flow
            if (empty($code)) {
                Session::flash('warning', __('controller.patreon.flash.link_cancelled'));

                return redirect()->route('profile.edit')->withFragment('patreon');
            }

            // Replace http://localhost:5000/oauth/redirect with your own uri
            $redirectUri = route('patreon.link');

            /** @var User $user */
            $user = $request->user();

            $linkResult = $patreonService->linkToUserAccount($user, $code, $redirectUri);

            match ($linkResult) {
                LinkToUserIdResult::LinkSuccessful        => Session::flash('status', __('controller.patreon.flash.link_successful')),
                LinkToUserIdResult::PatreonErrorOccurred  => Session::flash('warning', __('controller.patreon.flash.patreon_error_occurred')),
                LinkToUserIdResult::InternalErrorOccurred => Session::flash('warning', __('controller.patreon.flash.internal_error_occurred')),
                LinkToUserIdResult::PatreonSessionExpired => Session::flash('warning', __('controller.patreon.flash.patreon_session_expired')),
                LinkToUserIdResult::EmailNotVerified      => Session::flash('warning', __('controller.patreon.flash.email_not_verified')),
            };
        } else {
            Session::flash('warning', __('controller.patreon.flash.session_expired'));
        }

        return redirect()->route('profile.edit')->withFragment('patreon');
    }

    /**
     * This route is called after a) the user has clicked the link button, b) given the app permission to read their Patron data
     * c) this route is called to give me their info
     */
    public function oauthRedirect(Request $request): void
    {
    }
}
