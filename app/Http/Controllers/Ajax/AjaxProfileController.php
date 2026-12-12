<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\Patreon\AdFreeGiveawayRemoveFormRequest;
use App\Models\Patreon\PatreonAdFreeGiveaway;
use App\Models\User;
use App\Service\Creator\CreatorFollowServiceInterface;
use App\Service\Patreon\PatreonServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AjaxProfileController extends Controller
{
    public function legalAgree(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $user->update([
            'legal_agreed' => 1,
        ]);

        return response()->noContent();
    }

    public function addAdFreeGiveaway(Request $request, User $user, PatreonServiceInterface $patreonService): PatreonAdFreeGiveaway
    {
        /** @var User $currentUser */
        $currentUser = $request->user();

        return $patreonService->grantAdFreeGiveaway($currentUser, $user);
    }

    public function removeAdFreeGiveaway(AdFreeGiveawayRemoveFormRequest $request, User $user): Response
    {
        $user->patreonAdFreeGiveaway?->delete();

        return response()->noContent();
    }

    public function follow(Request $request, User $user, CreatorFollowServiceInterface $creatorFollowService): Response
    {
        /** @var User $follower */
        $follower = $request->user();

        $creatorFollowService->follow($follower, $user);

        return response()->noContent();
    }

    public function followDelete(Request $request, User $user, CreatorFollowServiceInterface $creatorFollowService): Response
    {
        // Deliberately not gated like follow() is: a creator profile may stop being viewable after it was
        // followed, and the user must still be able to stop following it afterwards
        /** @var User $follower */
        $follower = $request->user();

        $creatorFollowService->unfollow($follower, $user);

        return response()->noContent();
    }
}
