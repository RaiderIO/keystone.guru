<?php

namespace App\Http\Controllers;

use App\Email\EmailChangedEmail;
use App\Email\PasswordChangedEmail;
use App\Events\UserColorChangedEvent;
use App\Features\BattleNetCharacters;
use App\Features\CreatorProfiles;
use App\Features\Notifications;
use App\Http\Requests\CreatorProfileFormRequest;
use App\Http\Requests\NotificationPreferencesFormRequest;
use App\Http\Requests\Profile\ProfileDeleteFormRequest;
use App\Http\Requests\Profile\ProfileLeaveToSocialLinkFormRequest;
use App\Http\Requests\Profile\ProfileUpdatePrivacyFormRequest;
use App\Http\Requests\ProfileChangePasswordFormRequest;
use App\Http\Requests\ProfileFormRequest;
use App\Http\Requests\Tag\TagFormRequest;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteCollection;
use App\Models\GameServerRegion;
use App\Models\LiveSession\LiveSession;
use App\Models\Notification\Enums\NotificationChannel;
use App\Models\Tags\Tag;
use App\Models\Tags\TagCategory;
use App\Models\User;
use App\Models\UserBattleNetAccount;
use App\Models\UserCharacter;
use App\Models\UserPinnedDungeonRoute;
use App\Models\UserPinnedDungeonRouteCollection;
use App\Models\UserSocialLink;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\LiveSessionRepositoryInterface;
use App\Repositories\Interfaces\SeasonRepositoryInterface;
use App\Repositories\Interfaces\Tags\TagRepositoryInterface;
use App\Repositories\Interfaces\UserDungeonViewWeekRepositoryInterface;
use App\Repositories\Interfaces\UserPinnedDungeonRouteCollectionRepositoryInterface;
use App\Repositories\Interfaces\UserPinnedDungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Repositories\Interfaces\UserSocialLinkRepositoryInterface;
use App\Service\BattleNet\BattleNetAccountLinkServiceInterface;
use App\Service\Creator\CreatorDirectoryServiceInterface;
use App\Service\Creator\CreatorFollowServiceInterface;
use App\Service\DungeonRoute\CoverageServiceInterface;
use App\Service\DungeonRoute\DungeonRouteCollectionServiceInterface;
use App\Service\DungeonRoute\ThumbnailServiceInterface;
use App\Service\Notification\NotificationServiceInterface;
use App\Service\Reverb\ReverbHttpApiServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use App\Service\User\ApiTokenScope;
use App\Service\UserCharacter\UserCharacterScoreServiceInterface;
use App\Service\View\RequestViewContextInterface;
use Exception;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;
use Laravel\Pennant\Feature;
use RuntimeException;
use Session;

class ProfileController extends Controller
{
    /**
     * @return View
     */
    public function edit(
        Request                              $request,
        NotificationServiceInterface         $notificationService,
        CreatorFollowServiceInterface        $creatorFollowService,
        BattleNetAccountLinkServiceInterface $battleNetAccountLinkService,
    ): View {
        /** @var User $user */
        $user = Auth::user();

        return view('profile.edit', [
            ...$this->creatorProfileEditViewData(),
            'creatorFollows' => Feature::active(CreatorProfiles::class) ? $creatorFollowService->getFollows($user) : collect(),
            ...$this->apiTokensEditViewData(),
            ...$this->notificationPreferencesEditViewData($notificationService),
            ...$this->battleNetCharactersEditViewData($user, $battleNetAccountLinkService),
        ]);
    }

    public function view(
        Request                                $request,
        User                                   $user,
        ThumbnailServiceInterface              $thumbnailService,
        DungeonRouteCollectionServiceInterface $dungeonRouteCollectionService,
        CreatorDirectoryServiceInterface       $creatorDirectoryService,
        UserCharacterScoreServiceInterface     $userCharacterScoreService,
        CreatorFollowServiceInterface          $creatorFollowService,
        RequestViewContextInterface            $requestViewContext,
    ): View|RedirectResponse {
        // The slug column's collation matches /user/Wotuu to the stored `wotuu`; send those to the one canonical URL
        if ($request->route()?->originalParameter('user') !== $user->slug) {
            return $this->redirectToProfile($request, $user);
        }

        $creatorProfileActive = Feature::active(CreatorProfiles::class);

        /** @var Collection<int, UserSocialLink> $socialLinks */
        $socialLinks = collect();
        /** @var Collection<int, DungeonRoute> $pinnedDungeonRoutes */
        $pinnedDungeonRoutes = collect();
        /** @var Collection<int, DungeonRouteCollection> $pinnedDungeonRouteCollections */
        $pinnedDungeonRouteCollections = collect();
        /** @var Collection<int, Collection<int, DungeonRoute>> $pinnedDungeonRouteCollectionDungeonRoutes Keyed by collection id. */
        $pinnedDungeonRouteCollectionDungeonRoutes = collect();
        /** @var Collection<int, int> $pinnedDungeonRouteCollectionCoveredDungeonCounts Keyed by collection id. */
        $pinnedDungeonRouteCollectionCoveredDungeonCounts = collect();
        $creatorStats                                     = null;
        $timedKey                                         = null;
        $raiderIOScore                                    = null;
        $canFollowCreator                                 = false;
        $isFollowingCreator                               = false;

        if ($creatorProfileActive) {
            if ($requestViewContext->isBattleNetCharactersActive()) {
                $timedKey = $creatorDirectoryService->getHighestTimedKeys(
                    collect([$user]),
                    GameServerRegion::getUserOrDefaultRegion($request->user()),
                )->get($user->id);
                $raiderIOScore = $userCharacterScoreService->getPublicCharacterScores(collect([$user->id]))[$user->id] ?? null;
            }

            $creatorStats = $creatorDirectoryService->getCreatorStats(
                $user,
                $requestViewContext->getCurrentUserGameVersion(),
                GameServerRegion::getUserOrDefaultRegion($request->user()),
            );

            $user->load([
                'socialLinks',
                'pinnedDungeonRoutes.dungeonRoute'                     => static fn($query) => $query->withCardRelations(),
                'pinnedDungeonRouteCollections.dungeonRouteCollection' => static fn($query) => $query->withTileRelations(),
            ]);

            $socialLinks = $user->socialLinks;

            $viewer = Auth::user();

            $canFollowCreator   = Gate::allows('follow', $user);
            $isFollowingCreator = $creatorFollowService->isFollowing($viewer, $user);

            // A pin only records intent - the viewer's own visibility rules still decide what is
            // actually shown, so pinning an unpublished route does not expose it
            $pinnedDungeonRoutes = $user->pinnedDungeonRoutes
                ->map(static fn(UserPinnedDungeonRoute $pin): ?DungeonRoute => $pin->dungeonRoute)
                ->filter(static fn(?DungeonRoute $dungeonRoute): bool => $dungeonRoute?->mayUserView($viewer) ?? false)
                ->values();

            $thumbnailService->dungeonRoutesDisplayed($pinnedDungeonRoutes);

            // Same rule for collections: pinning one that is not shared does not share it
            $pinnedDungeonRouteCollections = $user->pinnedDungeonRouteCollections
                ->map(static fn(UserPinnedDungeonRouteCollection $pin): ?DungeonRouteCollection => $pin->dungeonRouteCollection)
                ->filter(static fn(?DungeonRouteCollection $dungeonRouteCollection): bool => $dungeonRouteCollection?->mayUserView($viewer) ?? false)
                ->values();

            $pinnedDungeonRouteCollectionTileContents         = $dungeonRouteCollectionService->getTileContents($pinnedDungeonRouteCollections, $viewer);
            $pinnedDungeonRouteCollectionDungeonRoutes        = $pinnedDungeonRouteCollectionTileContents['dungeonRoutes'];
            $pinnedDungeonRouteCollectionCoveredDungeonCounts = $pinnedDungeonRouteCollectionTileContents['coveredDungeonCounts'];
        }

        return view('profile.view', [
            'user'                                             => $user,
            'creatorProfileActive'                             => $creatorProfileActive,
            'socialLinks'                                      => $socialLinks,
            'pinnedDungeonRoutes'                              => $pinnedDungeonRoutes,
            'pinnedDungeonRouteCollections'                    => $pinnedDungeonRouteCollections,
            'pinnedDungeonRouteCollectionDungeonRoutes'        => $pinnedDungeonRouteCollectionDungeonRoutes,
            'pinnedDungeonRouteCollectionCoveredDungeonCounts' => $pinnedDungeonRouteCollectionCoveredDungeonCounts,
            'creatorStats'                                     => $creatorStats,
            'timedKey'                                         => $timedKey,
            'raiderIOScore'                                    => $raiderIOScore,
            'canFollowCreator'                                 => $canFollowCreator,
            'isFollowingCreator'                               => $isFollowingCreator,
        ]);
    }

    /**
     * The page between a creator's link and the site it points at, naming the destination before the visitor goes there.
     */
    public function leaveToSocialLink(ProfileLeaveToSocialLinkFormRequest $request, User $user, UserSocialLink $socialLink): View
    {
        return view('profile.leave', [
            'user'       => $user,
            'socialLink' => $socialLink,
        ]);
    }

    public function viewLegacy(Request $request, User $user): RedirectResponse
    {
        return $this->redirectToProfile($request, $user);
    }

    public function routes(
        CoverageServiceInterface        $coverageService,
        SeasonServiceInterface          $seasonService,
        DungeonRouteRepositoryInterface $dungeonRouteRepository,
        SeasonRepositoryInterface       $seasonRepository,
    ): View {
        $season = null;
        if (isset($_COOKIE['dungeonroute_coverage_season_id'])) {
            $season = $seasonRepository->find((int)$_COOKIE['dungeonroute_coverage_season_id']);
        }

        /** @var User $user */
        $user = Auth::user();

        $season ??= $seasonService->getCurrentSeason(GameServerRegion::getUserOrDefaultRegion($user));

        return view('profile.overview', [
            'dungeonRoutes' => $season !== null ? $coverageService->getForUser($user, $season) : collect(),
            'hasOwnRoutes'  => $dungeonRouteRepository->hasNonSandboxRoutesByAuthor($user),
        ]);
    }

    /**
     * @return View
     */
    public function favorites(Request $request): View
    {
        return view('profile.favorites');
    }

    /**
     * @return View
     */
    public function tags(Request $request): View
    {
        return view('profile.tags');
    }

    /**
     * @throws Exception
     */
    public function update(
        ProfileFormRequest              $request,
        User                            $user,
        ReverbHttpApiServiceInterface   $reverbHttpApiService,
        DungeonRouteRepositoryInterface $dungeonRouteRepository,
        LiveSessionRepositoryInterface  $liveSessionRepository,
    ): RedirectResponse {
        $validated     = $request->validated();
        $previousEmail = $user->email;

        // Allow username change once!
        if ($user->isOAuth()) {
            // When the user may change the username
            if (isset($validated['name']) && !$user->changed_username) {
                // Only when the user's name has actually changed
                if ($user->name !== $validated['name']) {
                    $user->name             = $validated['name'];
                    $user->changed_username = true;
                }
            }
        } // May not change e-mail when OAuth
        else {
            $user->email = $validated['email'] ?? $user->email;
        }

        $user->echo_color            = $validated['echo_color'] ?? randomHexColor();
        $user->echo_anonymous        = $validated['echo_anonymous'] ?? false;
        $user->game_server_region_id = $validated['game_server_region_id'] ?? $user->game_server_region_id;
        $user->timezone              = $validated['timezone'];

        // A failed queue push rolls the change back, so an e-mail address never changes without its alert
        $saved = DB::transaction(static function () use ($user, $previousEmail): bool {
            if (!$user->save()) {
                return false;
            }

            if ($user->email !== $previousEmail) {
                Notification::route('mail', $previousEmail)->notify(new EmailChangedEmail()->locale($user->locale));
            }

            return true;
        });

        // Only when no duplicates are found!
        if ($saved) {
            // Handle changing of avatar if the user did so
            if (isset($validated['avatar'])) {
                $user->saveUploadedFile($validated['avatar']);
            }

            Session::flash('status', __('controller.profile.flash.profile_updated'));

            // Drop the caches for all of their routes since their profile name/icon may have changed
            foreach ($user->dungeonRoutes as $dungeonroute) {
                $dungeonroute->dropCaches($dungeonroute->id);
            }

            // Send an event that the user's color has changed
            try {
                // Propagate changes to any channel the user may be in
                foreach ($reverbHttpApiService->getChannels() as $name => $channel) {
                    $context = null;

                    // If it's a route edit page
                    if (str_contains((string)$name, 'route-edit')) {
                        $routeKey = str_replace(sprintf('presence-%s-route-edit.', config('app.type')), '', (string)$name);
                        /** @var DungeonRoute $context */
                        $context = $dungeonRouteRepository->findByPublicKey($routeKey);
                    } elseif (str_contains((string)$name, 'live-session')) {
                        $routeKey = str_replace(sprintf('presence-%s-live-session.', config('app.type')), '', (string)$name);
                        /** @var LiveSession $context */
                        $context = $liveSessionRepository->findByPublicKey($routeKey);
                    }

                    // Only if we could find a route
                    if ($context instanceof Model) {
                        // Check if the user is in this channel..
                        try {
                            foreach ($reverbHttpApiService->getChannelUsers($name) as $reverbChannelUser) {
                                if ((int)$reverbChannelUser['id'] === $user->id) {
                                    // Broadcast that channel that our user's color has changed
                                    try {
                                        broadcast(new UserColorChangedEvent($context, $user));
                                    } catch (BroadcastException $exception) {
                                        // Ignore broadcast failures, but keep the visibility the outer catch below used to give this
                                        report($exception);
                                    }

                                    break;
                                }
                            }
                        } catch (Exception) {
                            Log::warning(sprintf('Unable to find users for channel %s', $name));
                        }
                    }
                }
            } catch (Exception $exception) {
                report($exception);

                Log::warning('Reverb server is probably not running!');
            }
        } else {
            throw new RuntimeException(__('controller.profile.flash.unexpected_error_when_saving'));
        }

        return redirect()->route('profile.edit');
    }

    public function updatePrivacy(
        ProfileUpdatePrivacyFormRequest        $request,
        User                                   $user,
        UserDungeonViewWeekRepositoryInterface $userDungeonViewWeekRepository,
    ): RedirectResponse {
        $user->analytics_cookie_opt_out   = $request->boolean('analytics_cookie_opt_out');
        $user->dungeon_view_weeks_opt_out = $request->boolean('dungeon_view_weeks_opt_out');

        if (!$user->save()) {
            throw new RuntimeException(__('controller.profile.flash.unexpected_error_when_saving'));
        } else {
            if ($user->dungeon_view_weeks_opt_out) {
                $userDungeonViewWeekRepository->deleteForUser($user);
            }

            Session::flash('status', __('controller.profile.flash.privacy_settings_updated'));
        }

        return redirect()->route('profile.edit');
    }

    public function updateNotificationPreferences(
        NotificationPreferencesFormRequest $request,
        User                               $user,
        NotificationServiceInterface       $notificationService,
    ): RedirectResponse {
        $notificationService->updatePreferences(
            $user,
            $request->boolean('notifications_enabled'),
            $request->preferences(),
        );

        Session::flash('status', __('controller.profile.flash.notification_preferences_updated'));

        return redirect()->to(sprintf('%s#notifications', route('profile.edit')));
    }

    /**
     * Persist the creator podium settings: bio, social links, pinned routes and the directory
     * opt-out.
     */
    public function updateCreatorProfile(
        CreatorProfileFormRequest                           $request,
        UserSocialLinkRepositoryInterface                   $userSocialLinkRepository,
        UserPinnedDungeonRouteRepositoryInterface           $userPinnedDungeonRouteRepository,
        UserPinnedDungeonRouteCollectionRepositoryInterface $userPinnedDungeonRouteCollectionRepository,
    ): RedirectResponse {
        /** @var User $user */
        $user = Auth::user();

        $validated = $request->validated();

        $user->bio                         = $validated['bio'] ?? null;
        $user->hide_from_creator_directory = (bool)($validated['hide_from_creator_directory'] ?? false);

        // The user row and its links are saved together: a failure partway through would otherwise
        // leave the bio updated while the links and pins still describe the previous state.
        // Replace rather than diff - both sets are capped at a handful of rows, and replacing keeps
        // the pin ordering trivially correct without reconciling against what was already stored
        DB::transaction(function () use (
            $user,
            $request,
            $userSocialLinkRepository,
            $userPinnedDungeonRouteRepository,
            $userPinnedDungeonRouteCollectionRepository,
        ): void {
            if (!$user->save()) {
                throw new RuntimeException(__('controller.profile.flash.unexpected_error_when_saving'));
            }

            $user->socialLinks()->delete();

            foreach ($request->socialLinks() as $platform => $url) {
                $userSocialLinkRepository->create([
                    'user_id'  => $user->id,
                    'platform' => $platform,
                    'url'      => $url,
                ]);
            }

            $user->pinnedDungeonRoutes()->delete();

            foreach ($request->pinnedDungeonRoutes() as $order => $dungeonRoute) {
                $userPinnedDungeonRouteRepository->create([
                    'user_id'          => $user->id,
                    'dungeon_route_id' => $dungeonRoute->id,
                    'order'            => $order,
                ]);
            }

            $user->pinnedDungeonRouteCollections()->delete();

            foreach ($request->pinnedDungeonRouteCollections() as $order => $dungeonRouteCollection) {
                $userPinnedDungeonRouteCollectionRepository->create([
                    'user_id'                     => $user->id,
                    'dungeon_route_collection_id' => $dungeonRouteCollection->id,
                    'order'                       => $order,
                ]);
            }
        });

        Session::flash('status', __('controller.profile.flash.creator_profile_updated'));

        return redirect()->to(sprintf('%s#creator', route('profile.edit')));
    }

    public function changepassword(ProfileChangePasswordFormRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = Auth::getUser();

        // A failed queue push rolls the change back, so a password never changes without its alert
        DB::transaction(static function () use ($user, $request): void {
            // A remember-me cookie is checked against the token alone, so without a new one it outlives the password
            $user->setRememberToken(Str::random(60));
            $user->update([
                'password' => Hash::make($request->validated('new_password')),
            ]);
            Notification::route('mail', $user->email)->notify(new PasswordChangedEmail()->locale($user->locale));
        });
        Session::flash('status', __('controller.profile.flash.password_changed'));

        return redirect()->to(sprintf('%s#change-password', route('profile.edit')));
    }

    /**
     * Creates a tag from the tag manager
     *
     * @return RedirectResponse
     */
    public function createTag(TagFormRequest $request, TagRepositoryInterface $tagRepository): RedirectResponse
    {
        $error = [];

        /** @var User $user */
        $user = Auth::user();

        $tagCategoryId = TagCategory::ALL[TagCategory::DUNGEON_ROUTE_PERSONAL];

        if (!$tagRepository->existsPersonalRouteTagNamed($user, $request->get('tag_name_new'))) {
            Tag::saveFromRequest($request, $user, $tagCategoryId);

            Session::flash('status', __('controller.profile.flash.tag_created_successfully'));
        } else {
            $error = ['tag_name_new' => __('controller.profile.flash.tag_already_exists')];
        }

        return redirect()->route('profile.tags')->withErrors($error);
    }

    /**
     * @throws Exception
     */
    public function delete(ProfileDeleteFormRequest $request, UserRepositoryInterface $userRepository): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $userRepository->findOrFail($user->id)->delete();
            Auth::logout();
            Session::flash('status', __('controller.profile.flash.account_deleted_successfully'));
        } catch (Exception) {
            Session::flash('warning', __('controller.profile.flash.error_deleting_account'));
        }

        return redirect()->route('home');
    }

    /**
     * @return array{battleNetCharactersActive: bool, userBattleNetAccount: UserBattleNetAccount|null, userCharacters: Collection<int, UserCharacter>}
     */
    private function battleNetCharactersEditViewData(User $user, BattleNetAccountLinkServiceInterface $battleNetAccountLinkService): array
    {
        $battleNetCharactersActive = Feature::active(BattleNetCharacters::class);

        return [
            'battleNetCharactersActive' => $battleNetCharactersActive,
            'userBattleNetAccount'      => $battleNetCharactersActive ? $user->battleNetAccount : null,
            'userCharacters'            => $battleNetCharactersActive ? $battleNetAccountLinkService->getListedCharacters($user) : collect(),
        ];
    }

    /**
     * @return array{notificationsActive: bool, notificationPreferences: array<string, array<string, bool>>, availableNotificationChannels: array<int, NotificationChannel>}
     */
    private function notificationPreferencesEditViewData(NotificationServiceInterface $notificationService): array
    {
        $notificationsActive = Feature::active(Notifications::class);

        if (!$notificationsActive) {
            return [
                'notificationsActive'           => false,
                'notificationPreferences'       => [],
                'availableNotificationChannels' => [],
            ];
        }

        /** @var User $user */
        $user = Auth::user();

        return [
            'notificationsActive'           => true,
            'notificationPreferences'       => $notificationService->getPreferences($user),
            'availableNotificationChannels' => array_values(array_filter(
                NotificationChannel::cases(),
                static fn(NotificationChannel $channel): bool => $notificationService->isChannelAvailable($channel),
            )),
        ];
    }

    /**
     * @return array{apiTokens: Collection<int, Token>, selectableApiTokenScopes: array<int, string>}
     */
    private function apiTokensEditViewData(): array
    {
        /** @var User $user */
        $user = Auth::user();

        /** @var Collection<int, Token> $apiTokens */
        $apiTokens = Passport::token()->newQuery()
            ->with('client')
            ->where('user_id', $user->id)
            ->where('revoked', false)
            // An expired access token whose refresh token still lives can mint new ones, so it stays revocable
            ->where(static function (Builder $query): void {
                $query->where('expires_at', '>', now())
                    ->orWhereHas('refreshToken', static function (Builder $refreshTokenQuery): void {
                        $refreshTokenQuery->where('revoked', false)->where('expires_at', '>', now());
                    });
            })
            ->orderByDesc('created_at')
            ->get();

        return [
            'apiTokens'                => $apiTokens,
            'selectableApiTokenScopes' => ApiTokenScope::availableTo($user),
        ];
    }

    /**
     * @return array{creatorProfileActive: bool, ownDungeonRoutes: Collection<int, DungeonRoute>, pinnedDungeonRouteIds: array<int, int>, ownDungeonRouteCollections: Collection<int, DungeonRouteCollection>, pinnedDungeonRouteCollectionIds: array<int, int>}
     */
    private function creatorProfileEditViewData(): array
    {
        $creatorProfileActive = Feature::active(CreatorProfiles::class);

        /** @var Collection<int, DungeonRoute> $ownDungeonRoutes */
        $ownDungeonRoutes = collect();
        /** @var array<int, int> $pinnedDungeonRouteIds */
        $pinnedDungeonRouteIds = [];
        /** @var Collection<int, DungeonRouteCollection> $ownDungeonRouteCollections */
        $ownDungeonRouteCollections = collect();
        /** @var array<int, int> $pinnedDungeonRouteCollectionIds */
        $pinnedDungeonRouteCollectionIds = [];

        if ($creatorProfileActive) {
            /** @var User $user */
            $user = Auth::user();

            // Sandbox routes expire, so they are deliberately not offered as pinnable. The column is 0 on some
            // rows and NULL on others, the same pair the route picker's listing matches on
            $ownDungeonRoutes = $user->dungeonRoutes()
                ->where(static fn(Builder $query) => $query->where('expires_at', 0)->orWhereNull('expires_at'))
                ->with(['dungeon'])
                ->orderBy('title')
                ->get();

            $pinnedDungeonRouteIds = $user->pinnedDungeonRoutes
                ->pluck('dungeon_route_id')
                ->all();

            $ownDungeonRouteCollections = $user->dungeonRouteCollections()
                ->with(['dungeonRouteCollectionCategory'])
                ->get();

            $pinnedDungeonRouteCollectionIds = $user->pinnedDungeonRouteCollections
                ->pluck('dungeon_route_collection_id')
                ->all();
        }

        return [
            'creatorProfileActive'            => $creatorProfileActive,
            'ownDungeonRoutes'                => $ownDungeonRoutes,
            'pinnedDungeonRouteIds'           => $pinnedDungeonRouteIds,
            'ownDungeonRouteCollections'      => $ownDungeonRouteCollections,
            'pinnedDungeonRouteCollectionIds' => $pinnedDungeonRouteCollectionIds,
        ];
    }

    private function redirectToProfile(Request $request, User $user): RedirectResponse
    {
        $url = route('profile.view', ['user' => $user]);

        $queryString = $request->getQueryString();
        if ($queryString !== null) {
            $url = sprintf('%s?%s', $url, $queryString);
        }

        return redirect()->to($url, 301);
    }
}
