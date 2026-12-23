<?php

namespace App\Http\Controllers;

use App\Http\Requests\BattleNet\BattleNetLinkCallbackFormRequest;
use App\Http\Requests\BattleNet\BattleNetLinkFormRequest;
use App\Http\Requests\BattleNet\BattleNetPublicCharacterFormRequest;
use App\Http\Requests\BattleNet\BattleNetUnlinkFormRequest;
use App\Http\Requests\BattleNet\PendingBattleNetLink;
use App\Models\GameServerRegion;
use App\Models\User;
use App\Service\BattleNet\BattleNetAccountLinkServiceInterface;
use App\Service\BattleNet\BattleNetOAuthServiceInterface;
use App\Service\BattleNet\Dtos\AccountLinkOutcome;
use App\Service\BattleNet\Dtos\AccountLinkResult;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

/**
 * Linking a Battle.net account to the logged in user, to read their World of Warcraft characters. Logging in with
 * Battle.net is {@see Auth\BattleNetLoginController}.
 */
class BattleNetController extends Controller
{
    public function link(
        BattleNetLinkFormRequest       $request,
        BattleNetOAuthServiceInterface $battleNetOAuthService,
    ): SymfonyRedirectResponse {
        /** @var User $user */
        $user        = $request->user();
        $pendingLink = PendingBattleNetLink::start($request->session(), $user, $request->getRegion());

        return $battleNetOAuthService->redirectToConsent($pendingLink->region, $pendingLink->state);
    }

    public function callback(
        BattleNetLinkCallbackFormRequest     $request,
        BattleNetOAuthServiceInterface       $battleNetOAuthService,
        BattleNetAccountLinkServiceInterface $battleNetAccountLinkService,
    ): RedirectResponse {
        /** @var User $user */
        $user  = $request->user();
        $grant = $battleNetOAuthService->getGrant($request->getRegion(), $request->getCode());

        if ($grant === null) {
            return $this->redirectToTab()->with('warning', __('controller.battlenet.flash.battlenet_error_occurred'));
        }

        $result = $battleNetAccountLinkService->link($user, $request->getRegion(), $grant);

        return $this->redirectToTab()->with(
            $result->outcome === AccountLinkOutcome::Linked ? 'status' : 'warning',
            $this->getLinkMessage($result),
        );
    }

    public function unlink(
        BattleNetUnlinkFormRequest           $request,
        BattleNetAccountLinkServiceInterface $battleNetAccountLinkService,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $battleNetAccountLinkService->unlink($user);

        return $this->redirectToTab()->with('status', __('controller.battlenet.flash.unlink_successful'));
    }

    public function updatePublicCharacter(
        BattleNetPublicCharacterFormRequest  $request,
        BattleNetAccountLinkServiceInterface $battleNetAccountLinkService,
    ): RedirectResponse {
        /** @var User $user */
        $user          = $request->user();
        $userCharacter = $request->getUserCharacter();

        $battleNetAccountLinkService->setPublicCharacter($user, $userCharacter);

        return $this->redirectToTab()->with('status', $userCharacter === null ?
            __('controller.battlenet.flash.public_character_cleared') :
            __('controller.battlenet.flash.public_character_saved', ['character' => $userCharacter->name]));
    }

    private function getLinkMessage(AccountLinkResult $result): string
    {
        return match ($result->outcome) {
            AccountLinkOutcome::Linked => trim(sprintf(
                '%s %s',
                trans_choice('controller.battlenet.flash.link_successful', $result->characterCount),
                $result->isIncomplete ? __('controller.battlenet.flash.characters_skipped') : '',
            )),
            AccountLinkOutcome::CharactersUnreadable => __('controller.battlenet.flash.characters_unreadable'),
            AccountLinkOutcome::ScopeMissing         => __('controller.battlenet.flash.scope_missing'),
            AccountLinkOutcome::NeedsRelog           => __('controller.battlenet.flash.needs_relog'),
            AccountLinkOutcome::RegionFailed         => __('controller.battlenet.flash.region_failed', [
                'regions' => GameServerRegion::query()
                    ->whereIn('key', $result->failedRegions)
                    ->orderBy('id')
                    ->get()
                    ->map(static fn(GameServerRegion $region): string => __($region->name))
                    ->implode(', '),
            ]),
        };
    }

    private function redirectToTab(): RedirectResponse
    {
        return redirect()->route('profile.edit')->withFragment('battlenet');
    }
}
