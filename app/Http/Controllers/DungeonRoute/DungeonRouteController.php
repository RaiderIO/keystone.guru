<?php

namespace App\Http\Controllers\DungeonRoute;

use App\Exceptions\Model\ModelNotPersistedException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\HandlesMDTStringExceptions;
use App\Http\Requests\DungeonRoute\DungeonRouteApplyUpgradeFormRequest;
use App\Http\Requests\DungeonRoute\DungeonRouteClaimFormRequest;
use App\Http\Requests\DungeonRoute\DungeonRouteCloneFormRequest;
use App\Http\Requests\DungeonRoute\DungeonRouteDiscardUpgradeFormRequest;
use App\Http\Requests\DungeonRoute\DungeonRouteEditUrlFormRequest;
use App\Http\Requests\DungeonRoute\DungeonRouteEmbedUrlFormRequest;
use App\Http\Requests\DungeonRoute\DungeonRoutePresentFloorUrlFormRequest;
use App\Http\Requests\DungeonRoute\DungeonRoutePresentUrlFormRequest;
use App\Http\Requests\DungeonRoute\DungeonRoutePreviewUrlFormRequest;
use App\Http\Requests\DungeonRoute\DungeonRouteReplaceByMdtStringFormRequest;
use App\Http\Requests\DungeonRoute\DungeonRouteSubmitFormRequest;
use App\Http\Requests\DungeonRoute\DungeonRouteSubmitTemporaryFormRequest;
use App\Http\Requests\DungeonRoute\DungeonRouteUpgradeFormRequest;
use App\Http\Requests\DungeonRoute\DungeonRouteViewUrlFormRequest;
use App\Http\Requests\DungeonRoute\MigrateToSeasonalTypeFormRequest;
use App\Logic\MDT\Exception\ImportWarning;
use App\Logic\MDT\Exception\InvalidMDTStringException;
use App\Logic\MDT\Exception\MDTImportFailedException;
use App\Logic\MDT\Exception\MDTStringParseException;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Floor\Floor;
use App\Models\GameServerRegion;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\User;
use App\Models\UserReport;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Service\DungeonRoute\DungeonRouteSaveServiceInterface;
use App\Service\DungeonRoute\DungeonRouteUpgradeDraftServiceInterface;
use App\Service\DungeonRoute\Exceptions\UpgradeDraftException;
use App\Service\DungeonRoute\ThumbnailServiceInterface;
use App\Service\Expansion\ExpansionServiceInterface;
use App\Service\Floor\FloorResolutionServiceInterface;
use App\Service\MapContext\MapContextServiceInterface;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use App\Service\View\RequestViewContextInterface;
use Exception;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Psr\SimpleCache\InvalidArgumentException;
use Session;
use Throwable;

class DungeonRouteController extends Controller
{
    use HandlesMDTStringExceptions;

    public function create(): View
    {
        return view('dungeonroute.new');
    }

    public function createTemporary(): View
    {
        return view('dungeonroute.newtemporary', ['dungeons' => Dungeon::all()]);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function view(
        DungeonRouteViewUrlFormRequest  $request,
        FloorResolutionServiceInterface $floorResolutionService,
        Dungeon                         $dungeon,
        DungeonRoute                    $dungeonroute,
        ?string                         $title = null,
    ): RedirectResponse {
        $this->useBoundDungeon($dungeonroute, $dungeon);

        $defaultFloor = $floorResolutionService->resolveDefaultFloor($dungeonroute->dungeon, $dungeonroute->getMappingVersionOrFail(), app(RequestViewContextInterface::class)->getMapFacadeStyle());

        return redirect()->route('dungeonroute.view.floor', [
            'dungeon'      => $dungeonroute->dungeon,
            'dungeonroute' => $dungeonroute,
            'title'        => $dungeonroute->getTitleSlug(),
            'floorIndex'   => $defaultFloor->index,
        ] + $request->validated());
    }

    /**
     * @return Factory|RedirectResponse|View
     */
    public function viewFloor(
        DungeonRouteViewUrlFormRequest  $request,
        MapContextServiceInterface      $mapContextService,
        RequestViewContextInterface     $requestViewContext,
        ThumbnailServiceInterface       $thumbnailService,
        FloorResolutionServiceInterface $floorResolutionService,
        Dungeon                         $dungeon,
        DungeonRoute                    $dungeonroute,
        string                          $title,
        string                          $floorIndex,
    ) {
        $this->useBoundDungeon($dungeonroute, $dungeon);

        // A route with a custom URL keeps resolving by its public key; that URL is not the canonical one
        if (($request->route()?->originalParameters()['dungeonroute'] ?? '') !== $dungeonroute->getRouteKey()) {
            return redirect(route('dungeonroute.view.floor', [
                'dungeon'      => $dungeon,
                'dungeonroute' => $dungeonroute,
                'title'        => $dungeonroute->getTitleSlug(),
                'floorIndex'   => $floorIndex,
            ] + $request->validated()), 301);
        }

        if ($dungeonroute->getTitleSlug() !== $title) {
            return redirect()->route('dungeonroute.view', [
                'dungeon'      => $dungeon,
                'dungeonroute' => $dungeonroute,
                'title'        => $dungeonroute->getTitleSlug(),
            ] + $request->validated());
        }

        $currentReport = null;
        $user          = $request->user();
        if ($user !== null) {
            // Find any currently active report the user has made
            $currentReport = UserReport::where('user_id', $user->id)
                ->where('model_id', $dungeonroute->id)
                ->where('model_class', $dungeonroute::class)
                ->where('category', 'dungeonroute')
                ->where('status', 0)
                ->first();
        }

        $dungeonroute->trackPageView($request->user(), $request->session()->getId(), DungeonRoute::PAGE_VIEW_SOURCE_VIEW_ROUTE);

        $resolvedFloor = $floorResolutionService->resolveRequestedFloor($dungeonroute->dungeon, $dungeonroute->getMappingVersionOrFail(), $floorIndex, app(RequestViewContextInterface::class)->getMapFacadeStyle());

        if (!$resolvedFloor->isCanonical) {
            return redirect()->route('dungeonroute.view.floor', [
                'dungeon'      => $dungeonroute->dungeon,
                'dungeonroute' => $dungeonroute,
                'title'        => $dungeonroute->getTitleSlug(),
                'floorIndex'   => $resolvedFloor->floor->index,
            ] + $request->validated());
        } else {
            $floor = $resolvedFloor->floor;

            // If we viewed a route, then there should also be a thumbnail for it
            $thumbnailService->dungeonRoutesDisplayed(collect([$dungeonroute]));

            return view('dungeonroute.view', [
                'dungeon'        => $dungeonroute->dungeon,
                'dungeonroute'   => $dungeonroute,
                'title'          => $dungeonroute->getTitleSlug(),
                'current_report' => $currentReport,
                'floor'          => $floor,
                'parameters'     => $request->validated(),
                'mapContext'     => $mapContextService->createMapContextDungeonRoute($dungeonroute, app(RequestViewContextInterface::class)->getMapFacadeStyle(), $requestViewContext->shouldFollowKillZonePathWalkGraph(), $requestViewContext->shouldKillZonePathAvoidAggro()),
            ]);
        }
    }

    /**
     * @throws InvalidArgumentException
     */
    public function present(
        DungeonRoutePresentUrlFormRequest $request,
        FloorResolutionServiceInterface   $floorResolutionService,
        Dungeon                           $dungeon,
        DungeonRoute                      $dungeonroute,
        ?string                           $title = null,
    ): RedirectResponse {
        $this->useBoundDungeon($dungeonroute, $dungeon);

        $defaultFloor = $floorResolutionService->resolveDefaultFloor($dungeonroute->dungeon, $dungeonroute->getMappingVersionOrFail(), app(RequestViewContextInterface::class)->getMapFacadeStyle());

        return redirect()->route('dungeonroute.present.floor', [
            'dungeon'      => $dungeonroute->dungeon,
            'dungeonroute' => $dungeonroute,
            'title'        => $dungeonroute->getTitleSlug(),
            'floorIndex'   => $defaultFloor->index,
        ] + $request->validated());
    }

    /**
     * @return Factory|RedirectResponse|View
     */
    public function presentFloor(
        DungeonRoutePresentFloorUrlFormRequest $request,
        MapContextServiceInterface             $mapContextService,
        RequestViewContextInterface            $requestViewContext,
        FloorResolutionServiceInterface        $floorResolutionService,
        Dungeon                                $dungeon,
        DungeonRoute                           $dungeonroute,
        string                                 $title,
        string                                 $floorIndex,
    ) {
        $this->useBoundDungeon($dungeonroute, $dungeon);

        if ($dungeonroute->getTitleSlug() !== $title) {
            return redirect()->route('dungeonroute.present', [
                'dungeon'      => $dungeon,
                'dungeonroute' => $dungeonroute,
                'title'        => $dungeonroute->getTitleSlug(),
            ] + $request->validated());
        }

        $dungeonroute->trackPageView($request->user(), $request->session()->getId(), DungeonRoute::PAGE_VIEW_SOURCE_PRESENT_ROUTE);

        $resolvedFloor = $floorResolutionService->resolveRequestedFloor($dungeonroute->dungeon, $dungeonroute->getMappingVersionOrFail(), $floorIndex, app(RequestViewContextInterface::class)->getMapFacadeStyle());

        if (!$resolvedFloor->isCanonical) {
            return redirect()->route('dungeonroute.present.floor', [
                'dungeon'      => $dungeonroute->dungeon,
                'dungeonroute' => $dungeonroute,
                'title'        => $dungeonroute->getTitleSlug(),
                'floorIndex'   => $resolvedFloor->floor->index,
            ] + $request->validated());
        } else {
            return view('dungeonroute.present', [
                'dungeon'      => $dungeonroute->dungeon,
                'dungeonroute' => $dungeonroute,
                'title'        => $dungeonroute->getTitleSlug(),
                'floor'        => $resolvedFloor->floor,
                'parameters'   => $request->validated(),
                'mapContext'   => $mapContextService->createMapContextDungeonRoute($dungeonroute, app(RequestViewContextInterface::class)->getMapFacadeStyle(), $requestViewContext->shouldFollowKillZonePathWalkGraph(), $requestViewContext->shouldKillZonePathAvoidAggro()),
            ]);
        }
    }

    /**
     * @return Factory|RedirectResponse|View
     */
    public function preview(
        DungeonRoutePreviewUrlFormRequest $request,
        MapContextServiceInterface        $mapContextService,
        RequestViewContextInterface       $requestViewContext,
        Dungeon                           $dungeon,
        DungeonRoute                      $dungeonroute,
        string                            $title,
        string                            $floorIndex,
    ) {
        if (!is_numeric($floorIndex)) {
            $floorIndex = '1';
        }

        $zoomLevel = $request->get('z');

        $titleSlug = $dungeonroute->getTitleSlug();
        if ($titleSlug !== $title) {
            return redirect()->route('dungeonroute.preview', [
                'dungeon'      => $dungeon,
                'dungeonroute' => $dungeonroute,
                'title'        => $titleSlug,
                'floorIndex'   => $floorIndex,
            ] + $request->validated());
        }

        /** @var FLoor $floor */
        $floor = Floor::where('dungeon_id', $dungeonroute->dungeon_id)
            // Force usage of facade if requested
            ->where('index', $floorIndex)
            ->first();

        $mapFacadeStyle = $floor->facade ? MapFacadeStyle::Facade : MapFacadeStyle::SplitFloors;

        // Override config value so puppeteer can access the assets
        if ($request->user() === null) {
            Config::set('keystoneguru.assets_base_url', config('keystoneguru.assets_base_url_internal'));
            Config::set('keystoneguru.tiles_base_url', config('keystoneguru.tiles_base_url_internal'));
        }

        return view('dungeonroute.preview', [
            'dungeonroute'   => $dungeonroute,
            'floor'          => $floor,
            'mapContext'     => $mapContextService->createMapContextDungeonRoute($dungeonroute, $mapFacadeStyle, $requestViewContext->shouldFollowKillZonePathWalkGraph(), $requestViewContext->shouldKillZonePathAvoidAggro()),
            'defaultZoom'    => $zoomLevel,
            'mapFacadeStyle' => $mapFacadeStyle,
            // The factor to multiply the killzone-path (pull-connection) line weight by so a small miniature
            // still reads as a route shape. Null (the default) keeps the map's normal line width.
            'killZonePathWeightMultiplier' => $request->has('killzonepathweight') ? (float)$request->input('killzonepathweight') : null,
            'parameters'                   => $request->validated(),
        ]);
    }

    public function migrateToSeasonalType(
        ExpansionServiceInterface        $expansionService,
        SeasonAffixGroupServiceInterface $seasonAffixGroupService,
        DungeonRouteRepositoryInterface  $dungeonRouteRepository,
        MigrateToSeasonalTypeFormRequest $request,
        Dungeon                          $dungeon,
        DungeonRoute                     $dungeonroute,
        string                           $title,
        string                           $seasonalType,
    ): RedirectResponse {
        $dungeonroute->migrateToSeasonalType($expansionService, $seasonAffixGroupService, GameServerRegion::getUserOrDefaultRegion($request->user()), $seasonalType);
        $dungeonRouteRepository->handOverToUser($dungeonroute);

        return redirect()->route('dungeonroute.edit', [
            'dungeon'      => $dungeonroute->dungeon,
            'dungeonroute' => $dungeonroute,
            'title'        => $title,
        ] + $request->validated());
    }

    /**
     * @throws Exception
     */
    public function store(
        DungeonRouteSubmitFormRequest    $request,
        DungeonRouteSaveServiceInterface $saveService,
    ): DungeonRoute {
        $dungeonroute = new DungeonRoute();

        /** @var User $user */
        $user = $request->user();

        // May fail
        if (!$saveService->save($dungeonroute, $request->validated(), $user)) {
            throw new ModelNotPersistedException(__('controller.dungeonroute.unable_to_save'));
        }

        return $dungeonroute;
    }

    /**
     * @throws Exception
     */
    public function storeTemporary(
        DungeonRouteSubmitTemporaryFormRequest $request,
        DungeonRouteSaveServiceInterface       $saveService,
    ): DungeonRoute {
        $dungeonroute = new DungeonRoute();

        // May fail
        if (!$saveService->saveTemporary($dungeonroute, $request->validated(), $request->user(), app(RequestViewContextInterface::class)->getCurrentUserGameVersion())) {
            throw new ModelNotPersistedException(__('controller.dungeonroute.unable_to_save'));
        }

        return $dungeonroute;
    }

    /**
     * @return Application|RedirectResponse|Redirector|View
     */
    public function copy(
        DungeonRouteCloneFormRequest     $request,
        Dungeon                          $dungeon,
        DungeonRoute                     $dungeonroute,
        string                           $title,
        DungeonRouteSaveServiceInterface $saveService,
    ) {
        if (Gate::allows('create', DungeonRoute::class)) {
            /** @var User $user */
            $user = $request->user();

            $newRoute = $saveService->cloneRoute($dungeonroute, $user);

            Session::flash('status', __('controller.dungeonroute.flash.route_cloned_successfully'));

            return redirect()->route('dungeonroute.edit', [
                'dungeon'      => $newRoute->dungeon,
                'dungeonroute' => $newRoute,
                'title'        => $newRoute->title,
            ]);
        } else {
            return view('dungeonroute.limitreached');
        }
    }

    public function claim(
        DungeonRouteClaimFormRequest $request,
        Dungeon                      $dungeon,
        DungeonRoute                 $dungeonroute,
        string                       $title,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $dungeonroute->claim($user->id);

        return redirect()->route('dungeonroute.edit', [
            'dungeon'      => $dungeonroute->dungeon,
            'dungeonroute' => $dungeonroute,
            'title'        => $dungeonroute->getTitleSlug(),
        ]);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function edit(
        DungeonRouteEditUrlFormRequest  $request,
        FloorResolutionServiceInterface $floorResolutionService,
        Dungeon                         $dungeon,
        DungeonRoute                    $dungeonroute,
        ?string                         $title = null,
    ): RedirectResponse {
        $this->useBoundDungeon($dungeonroute, $dungeon);

        $defaultFloor = $floorResolutionService->resolveDefaultFloor($dungeonroute->dungeon, $dungeonroute->getMappingVersionOrFail(), app(RequestViewContextInterface::class)->getMapFacadeStyle());

        // This action only ever redirects on to the floor URL, so flash data aimed at the editor - the status of
        // an upgrade, a warning - would expire here, one request short of the page that renders it
        $request->session()->reflash();

        return redirect()->route('dungeonroute.edit.floor', [
            'dungeon'      => $dungeonroute->dungeon,
            'dungeonroute' => $dungeonroute,
            'title'        => $dungeonroute->getTitleSlug(),
            'floorIndex'   => $defaultFloor->index,
        ] + $request->validated());
    }

    /**
     * @return Factory|RedirectResponse|View
     */
    public function editFloor(
        MapContextServiceInterface      $mapContextService,
        RequestViewContextInterface     $requestViewContext,
        SeasonServiceInterface          $seasonService,
        DungeonRouteEditUrlFormRequest  $request,
        FloorResolutionServiceInterface $floorResolutionService,
        Dungeon                         $dungeon,
        DungeonRoute                    $dungeonroute,
        ?string                         $title,
        ?string                         $floorIndex,
    ) {
        $this->useBoundDungeon($dungeonroute, $dungeon);

        if (!is_numeric($floorIndex)) {
            $floorIndex = '1';
        }

        $titleSlug = $dungeonroute->getTitleSlug();
        if (!isset($title) || $titleSlug !== $title) {
            return redirect()->route('dungeonroute.edit.floor', [
                'dungeon'      => $dungeon,
                'dungeonroute' => $dungeonroute,
                'title'        => $titleSlug,
                'floorIndex'   => $floorIndex,
            ] + $request->validated());
        }

        $resolvedFloor = $floorResolutionService->resolveRequestedFloor($dungeonroute->dungeon, $dungeonroute->getMappingVersionOrFail(), $floorIndex, app(RequestViewContextInterface::class)->getMapFacadeStyle());

        if (!$resolvedFloor->isCanonical) {
            return redirect()->route('dungeonroute.edit.floor', [
                'dungeon'      => $dungeonroute->dungeon,
                'dungeonroute' => $dungeonroute,
                'title'        => $dungeonroute->getTitleSlug(),
                'floorIndex'   => $resolvedFloor->floor->index,
            ] + $request->validated());
        } else {
            $floor = $resolvedFloor->floor;

            $userOrDefaultRegion = GameServerRegion::getUserOrDefaultRegion($request->user());

            $season = $seasonService->getSeasonAt(
                $dungeonroute->created_at,
                $userOrDefaultRegion,
                $dungeonroute->dungeon->expansion,
            ) ?? $seasonService->getCurrentSeason($userOrDefaultRegion, $dungeonroute->dungeon->expansion);

            return view('dungeonroute.edit', [
                'dungeon'      => $dungeonroute->dungeon,
                'dungeonroute' => $dungeonroute,
                'title'        => $dungeonroute->getTitleSlug(),
                'floor'        => $floor,
                'mapContext'   => $mapContextService->createMapContextDungeonRoute($dungeonroute, app(RequestViewContextInterface::class)->getMapFacadeStyle(), $requestViewContext->shouldFollowKillZonePathWalkGraph(), $requestViewContext->shouldKillZonePathAvoidAggro()),
                'floorIndex'   => $floorIndex,
                'keyLevelMin'  => $season?->key_level_min ?? config('keystoneguru.keystone.levels.default_min'), // @phpstan-ignore nullsafe.neverNull
                'keyLevelMax'  => $season?->key_level_max ?? config('keystoneguru.keystone.levels.default_max'), // @phpstan-ignore nullsafe.neverNull
                'parameters'   => $request->validated(),
            ]);
        }
    }

    /**
     * @return Application|Factory|View|Response
     */
    public function embed(
        DungeonRouteEmbedUrlFormRequest  $request,
        MapContextServiceInterface       $mapContextService,
        RequestViewContextInterface      $requestViewContext,
        FloorResolutionServiceInterface  $floorResolutionService,
        SeasonAffixGroupServiceInterface $seasonAffixGroupService,
        Dungeon                          $dungeon,
        DungeonRoute                     $dungeonroute,
        ?string                          $title = null,
        string                           $floorIndex = '1',
    ) {
        $this->useBoundDungeon($dungeonroute, $dungeon);

        $dungeonroute->trackPageView($request->user(), $request->session()->getId(), DungeonRoute::PAGE_VIEW_SOURCE_VIEW_EMBED);

        $locale = $request->get('locale', App::getLocale());
        App::setLocale(
            config('language.short_to_long')[$locale] ?? $locale,
        );

        // Ensure that app(RequestViewContextInterface::class)->getMapFacadeStyle() returns the wanted map facade style
        $mapFacadeStyle = $request->enum('mapFacadeStyle', MapFacadeStyle::class) ?? app(RequestViewContextInterface::class)->getMapFacadeStyle();
        app(RequestViewContextInterface::class)->forceMapFacadeStyle($mapFacadeStyle);

        $floor = $floorResolutionService->resolveRequestedFloor($dungeonroute->dungeon, $dungeonroute->getMappingVersionOrFail(), $floorIndex, app(RequestViewContextInterface::class)->getMapFacadeStyle())->floor;

        $validated = $request->validated();

        $style                 = $validated['style'] ?? 'regular';
        $pullsDefaultState     = $validated['pullsDefaultState'] ?? null;
        $pullsHideOnMove       = $validated['pullsHideOnMove'] ?? null;
        $headerBackgroundColor = $validated['headerBackgroundColor'] ?? null;
        $mapBackgroundColor    = $validated['mapBackgroundColor'] ?? null;

        $showEnemyInfo       = $validated['showEnemyInfo'] ?? false;
        $showPulls           = $validated['showPulls'] ?? true;
        $showEnemyForces     = $validated['showEnemyForces'] ?? true;
        $showAffixes         = $validated['showAffixes'] ?? true;
        $showTitle           = $validated['showTitle'] ?? true;
        $showPresenterButton = $validated['showPresenterButton'] ?? false;
        $showHeader          = $validated['showHeader'] ?? true;

        return view('dungeonroute.embed', [
            'dungeon' => $dungeonroute->dungeon->loadMissing([
                'expansion',
                'floors',
            ]),
            'dungeonroute'           => $dungeonroute,
            'title'                  => $dungeonroute->getTitleSlug(),
            'floor'                  => $floor,
            'mapFacadeStyle'         => $mapFacadeStyle,
            'mapContext'             => $mapContextService->createMapContextDungeonRoute($dungeonroute, app(RequestViewContextInterface::class)->getMapFacadeStyle(), $requestViewContext->shouldFollowKillZonePathWalkGraph(), $requestViewContext->shouldKillZonePathAvoidAggro()),
            'parameters'             => $validated,
            'mostRelevantAffixGroup' => $showHeader && $showAffixes ? $seasonAffixGroupService->getMostRelevantAffixGroup($dungeonroute, $requestViewContext->getUserOrDefaultRegion()) : null,
            'embedOptions'           => [
                'style' => $style,
                // Null if not set - but cast to a bool if it is ("0" or 0 both equal false, "1" or 1 both equal true
                'pullsDefaultState' => (int)$pullsDefaultState,
                // Default false - closed
                'pullsHideOnMove'       => $pullsHideOnMove === null ? null : (bool)$pullsHideOnMove,
                'headerBackgroundColor' => $headerBackgroundColor,
                'mapBackgroundColor'    => $mapBackgroundColor,
                'show'                  => [
                    // Default false - not available
                    'enemyInfo' => (bool)$showEnemyInfo,
                    // Default true - available
                    'pulls' => (bool)$showPulls,
                    // Default true - available
                    'enemyForces' => (bool)$showEnemyForces,
                    // Default true - available
                    'affixes' => (bool)$showAffixes,
                    // Default true - available
                    'title' => (bool)$showTitle,
                    // Default false, not available
                    'presenterButton' => (bool)$showPresenterButton,
                    // Always available, but can be overridden later if there's no floors to select
                    'floorSelection' => true,
                    // Default false, not documented, hides the entire embed header when false
                    'header' => (bool)$showHeader,
                ],
            ],
        ]);
    }

    /**
     * @throws Exception
     */
    public function saveNew(
        DungeonRouteSubmitFormRequest    $request,
        DungeonRouteSaveServiceInterface $saveService,
    ): RedirectResponse|View {
        if (!Gate::allows('create', DungeonRoute::class)) {
            return view('dungeonroute.limitreached');
        }

        // Store it and show the edit page
        $dungeonRoute = $this->store($request, $saveService);

        // Message to the user
        Session::flash('status', __('controller.dungeonroute.flash.route_created'));

        return redirect()->route('dungeonroute.edit', [
            'dungeon'      => $dungeonRoute->dungeon,
            'dungeonroute' => $dungeonRoute,
            'title'        => $dungeonRoute->getTitleSlug(),
        ]);
    }

    /**
     * @throws Exception
     */
    public function saveNewTemporary(
        DungeonRouteSubmitTemporaryFormRequest $request,
        DungeonRouteSaveServiceInterface       $saveService,
    ): RedirectResponse {
        // Store it and show the edit page
        $dungeonroute = $this->storeTemporary($request, $saveService);

        // Message to the user
        Session::flash('status', __('controller.dungeonroute.flash.route_created'));

        return redirect()->route('dungeonroute.edit', [
            'dungeon'      => $dungeonroute->dungeon,
            'dungeonroute' => $dungeonroute,
            'title'        => $dungeonroute->getTitleSlug(),
        ]);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function upgrade(
        DungeonRouteUpgradeFormRequest           $request,
        DungeonRouteUpgradeDraftServiceInterface $dungeonRouteUpgradeDraftService,
        Dungeon                                  $dungeon,
        DungeonRoute                             $dungeonroute,
        ?string                                  $title,
    ): RedirectResponse {
        // Upgrading no longer mutates the live route - the author repairs a draft while the original
        // keeps serving its old, intact content
        try {
            $draft = $dungeonRouteUpgradeDraftService->findOrCreateDraft($dungeonroute);
        } catch (UpgradeDraftException $upgradeDraftException) {
            // Nothing in the UI ever links here for a draft or a sandbox route - findOrCreateDraft()
            // refuses both - but the URL itself is not gated, so a stale link or a direct hit still
            // needs a graceful landing rather than a raw 500
            return redirect()->route('dungeonroute.edit', [
                'dungeon'      => $dungeonroute->dungeon,
                'dungeonroute' => $dungeonroute,
                'title'        => $dungeonroute->getTitleSlug(),
            ])->with('warning', $upgradeDraftException->getMessage());
        }

        return redirect()->route('dungeonroute.edit', [
            'dungeon'      => $draft->dungeon,
            'dungeonroute' => $draft,
            'title'        => $draft->getTitleSlug(),
        ])
            ->with('status', __('controller.dungeonroute.flash.upgrade_draft_created'))
            // Opens the diff of what the upgrade changed once, on this landing only
            ->with('upgrade_draft_created', true);
    }

    /**
     * Applies an upgrade draft onto the route it is a draft of, replacing that route's contents and
     * settings while preserving its identity.
     *
     * @param DungeonRoute $dungeonroute The DRAFT, not the route being replaced.
     *
     * @throws Throwable
     */
    public function applyUpgrade(
        DungeonRouteApplyUpgradeFormRequest      $request,
        DungeonRouteUpgradeDraftServiceInterface $dungeonRouteUpgradeDraftService,
        DungeonRouteRepositoryInterface          $dungeonRouteRepository,
        Dungeon                                  $dungeon,
        DungeonRoute                             $dungeonroute,
        ?string                                  $title,
    ): RedirectResponse|JsonResponse {
        try {
            $original = $dungeonRouteUpgradeDraftService->apply($dungeonroute, user: $request->user());
        } catch (UpgradeDraftException $upgradeDraftException) {
            // Apply can still fail here even though the request's authorization already checked the original
            // exists - either it was deleted in the race window between that check and this request's
            // transaction, or the draft fails the original's publish invariant (missing required
            // enemies the new mapping version added). Both are user-facing, not server errors: send
            // the author back to the draft they were editing, which - unlike the original - is
            // guaranteed to still exist.
            return $this->redirectAfterUpgradeDraftAction(
                $request,
                route('dungeonroute.edit', [
                    'dungeon'      => $dungeonroute->dungeon,
                    'dungeonroute' => $dungeonroute,
                    'title'        => $dungeonroute->getTitleSlug(),
                ]),
                $upgradeDraftException->getMessage(),
                warning: true,
            );
        }

        $dungeonRouteRepository->handOverToUser($original);

        return $this->redirectAfterUpgradeDraftAction(
            $request,
            route('dungeonroute.edit', [
                'dungeon'      => $original->dungeon,
                'dungeonroute' => $original,
                'title'        => $original->getTitleSlug(),
            ]),
            __('controller.dungeonroute.flash.draft_applied'),
        );
    }

    /**
     * Discards an upgrade draft, leaving the route it is a draft of untouched.
     *
     * @param DungeonRoute $dungeonroute The DRAFT, not the route it upgrades.
     *
     * @throws Throwable
     */
    public function discardUpgrade(
        DungeonRouteDiscardUpgradeFormRequest    $request,
        DungeonRouteUpgradeDraftServiceInterface $dungeonRouteUpgradeDraftService,
        Dungeon                                  $dungeon,
        DungeonRoute                             $dungeonroute,
        ?string                                  $title,
    ): RedirectResponse|JsonResponse {
        $original = $dungeonroute->upgradeOfDungeonRoute;
        $dungeonRouteUpgradeDraftService->discard($dungeonroute);

        // The original can be gone if it was deleted while the draft was open - deleting an original
        // deletes its draft, but the model handed to this request was resolved before that
        $redirectUrl = $original === null
            ? route('profile.routes')
            : route('dungeonroute.edit', [
                'dungeon'      => $original->dungeon,
                'dungeonroute' => $original,
                'title'        => $original->getTitleSlug(),
            ]);

        return $this->redirectAfterUpgradeDraftAction(
            $request,
            $redirectUrl,
            __('controller.dungeonroute.flash.draft_discarded'),
        );
    }

    /**
     * Imports an MDT string as a draft of the route, so that applying the draft replaces the route's contents
     * while it keeps its link, audience and metadata. Ajax only: answers with the draft's edit page.
     *
     * @throws Throwable
     */
    public function replaceByMdtString(
        DungeonRouteReplaceByMdtStringFormRequest $request,
        DungeonRouteUpgradeDraftServiceInterface  $dungeonRouteUpgradeDraftService,
        Dungeon                                   $dungeon,
        DungeonRoute                              $dungeonroute,
        ?string                                   $title,
    ): JsonResponse {
        $discardExistingDraftId = $request->getDiscardExistingDraftId();

        $importString = $request->validated('import_string');
        /** @var \Illuminate\Support\Collection<int, ImportWarning> $warnings */
        $warnings = collect();

        try {
            $draft = $dungeonRouteUpgradeDraftService->createDraftFromMdtString(
                $dungeonroute,
                $importString,
                $warnings,
                GameServerRegion::getUserOrDefaultRegion($request->user()),
                $discardExistingDraftId,
                $request->user(),
            );
        } catch (UpgradeDraftException|MDTStringParseException|InvalidMDTStringException $exception) {
            throw $exception;
        } catch (Exception $exception) {
            $this->reportMDTImportException($exception, $importString);

            Log::error($exception->getMessage());

            throw new MDTImportFailedException(sprintf(__('controller.mdtimport.error.invalid_mdt_string_exception'), $exception->getMessage()), $exception);
        }

        session()->flash('status', __('controller.dungeonroute.flash.mdt_import_draft_created'));
        if ($warnings->isNotEmpty()) {
            session()->flash('mdt_import_warnings', $warnings->map(static fn(ImportWarning $warning): string => $warning->getMessage())->values()->all());
        }

        return response()->json([
            'redirect_url' => route('dungeonroute.edit', [
                'dungeon'      => $draft->dungeon,
                'dungeonroute' => $draft,
                'title'        => $draft->getTitleSlug(),
            ]),
        ]);
    }

    /**
     * The apply/discard buttons post over ajax, so hand those requests the redirect target as JSON
     * rather than a 302 the caller cannot follow. The client always follows redirect_url on success -
     * $warning routes the message through session('warning') (styled as an alert-warning) instead of
     * session('status') (alert-success), so a rejected Apply still lands the author on a page that
     * explains why, rather than a raw exception.
     */
    private function redirectAfterUpgradeDraftAction(Request $request, string $redirectUrl, string $status, bool $warning = false): RedirectResponse|JsonResponse
    {
        $sessionKey = $warning ? 'warning' : 'status';

        if ($request->expectsJson()) {
            return response()->json([
                'redirect_url' => $redirectUrl,
                $sessionKey    => $status,
            ]);
        }

        return redirect()->to($redirectUrl)->with($sessionKey, $status);
    }

    /**
     * The URL's {dungeon} is bound separately from the route; reuse it as the route's dungeon when they match.
     */
    private function useBoundDungeon(DungeonRoute $dungeonRoute, Dungeon $dungeon): void
    {
        if ($dungeonRoute->dungeon_id === $dungeon->id) {
            $dungeonRoute->setRelation('dungeon', $dungeon);
        }
    }
}
