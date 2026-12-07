<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Models\Patreon\PatreonAdFreeGiveaway;
use App\Models\User;
use App\Service\Creator\CreatorFollowServiceInterface;
use App\Service\Patreon\PatreonServiceInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class AjaxProfileController extends Controller
{
    public function legalAgree(): Response
    {
        /** @var User $user */
        $user = Auth::user();
        $user->update([
            'legal_agreed' => 1,
        ]);

        return response()->noContent();
    }

    public function addAdFreeGiveaway(Request $request, User $user, PatreonServiceInterface $patreonService): PatreonAdFreeGiveaway
    {
        /** @var User $currentUser */
        $currentUser = Auth::user();

        return $patreonService->grantAdFreeGiveaway($currentUser, $user);
    }

    /**
     * @throws AuthorizationException
     */
    public function removeAdFreeGiveaway(Request $request, User $user): Response
    {
        if ($user->patreonAdFreeGiveaway === null) {
            abort(422, __('controller.profile.error.remove_ad_free_giveaway_not_found'));
        }

        // Only the giver may take their own giveaway back
        Gate::authorize('revokeAdFreeGiveaway', $user);

        $user->patreonAdFreeGiveaway->delete();

        return response()->noContent();
    }

    /**
     * @throws AuthorizationException
     */
    public function follow(Request $request, User $user, CreatorFollowServiceInterface $creatorFollowService): Response
    {
        Gate::authorize('follow', $user);

        /** @var User $follower */
        $follower = Auth::user();

        $creatorFollowService->follow($follower, $user);

        return response()->noContent();
    }

    public function followDelete(Request $request, User $user, CreatorFollowServiceInterface $creatorFollowService): Response
    {
        // Deliberately not gated like follow() is: a creator profile may stop being viewable after it was
        // followed, and the user must still be able to stop following it afterwards
        /** @var User $follower */
        $follower = Auth::user();

        $creatorFollowService->unfollow($follower, $user);

        return response()->noContent();
    }
}
