<?php

namespace App\Http\Controllers\Dungeon;

use App\Http\Controllers\Controller;
use App\Http\Requests\Heatmap\ExploreEmbedUrlFormRequest;
use App\Http\Requests\Heatmap\ExploreUrlFormRequest;
use App\Models\Dungeon;
use App\Models\DungeonKey;
use App\Models\DungeonStart;
use App\Models\DungeonTransport;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Season;
use App\Repositories\Interfaces\EnemyRepositoryInterface;
use App\Service\Cookies\GuestContext;
use App\Service\Dungeon\DungeonServiceInterface;
use App\Service\DungeonStart\DungeonStartNavigationServiceInterface;
use App\Service\DungeonTransport\DungeonTransportNavigationServiceInterface;
use App\Service\Floor\FloorResolutionServiceInterface;
use App\Service\GameVersion\GameVersionServiceInterface;
use App\Service\MapContext\MapContextServiceInterface;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use App\Service\View\RequestViewContextInterface;
use Auth;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Teapot\StatusCode;

class DungeonExploreController extends Controller
{
    public function get(
        Request                     $request,
        GameVersionServiceInterface $gameVersionService,
    ): RedirectResponse {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();

        return redirect()->route('dungeon.explore.gameversion', [
            'gameVersion' => $gameVersionService->getGameVersion($user, app(GuestContext::class)),
        ]);
    }

    public function select(
        Request                     $request,
        GameVersion                 $gameVersion,
        GameVersionServiceInterface $gameVersionService,
    ): View {
        return view('dungeon.explore.gameversion.list', [
            'gameVersion' => $gameVersion,
        ]);
    }

    public function getByGameVersion(
        GameVersion                 $gameVersion,
        GameVersionServiceInterface $gameVersionService,
        DungeonServiceInterface     $dungeonService,
    ): View|RedirectResponse {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();

        $userOrDefaultGameVersion = $gameVersionService->getGameVersion($user, app(GuestContext::class));
        if ($gameVersion->id !== $userOrDefaultGameVersion->id) {
            return redirect()->route('dungeon.explore.gameversion', [
                'gameVersion' => $userOrDefaultGameVersion,
            ]);
        }

        $contextDungeon = $dungeonService->getDungeonContextForGameVersion($gameVersion, $user, app(GuestContext::class));
        if ($contextDungeon === null) {
            return redirect()->route('dungeon.explore.gameversion.select', [
                'gameVersion' => $gameVersion,
            ]);
        }

        return redirect()->route('dungeon.explore.gameversion.view', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $contextDungeon,
        ]);
    }

    public function viewDungeon(
        Request                         $request,
        GameVersion                     $gameVersion,
        Dungeon                         $dungeon,
        FloorResolutionServiceInterface $floorResolutionService,
    ): RedirectResponse {
        $currentMappingVersion = $dungeon->getCurrentMappingVersionForGameVersion($gameVersion);

        if (!$dungeon->active || $currentMappingVersion === null) {
            return redirect()->route('dungeon.explore.gameversion', [
                'gameVersion' => $gameVersion,
            ]);
        }

        $defaultFloor = $floorResolutionService->resolveDefaultFloor($dungeon, $currentMappingVersion, app(RequestViewContextInterface::class)->getMapFacadeStyle());

        return redirect()->route('dungeon.explore.gameversion.view.floor', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
            'floorIndex'  => $defaultFloor->index,
        ]);
    }

    public function viewDungeonFloorMechagonWorkshopCorrection(
        ExploreUrlFormRequest $request,
        string                $floorIndex = '1',
    ): RedirectResponse {
        return redirect()->route('dungeon.explore.gameversion.view.floor', [
            'gameVersion' => GameVersion::GAME_VERSION_RETAIL,
            'dungeon'     => Dungeon::where('key', DungeonKey::MECHAGON_WORKSHOP->value)->firstOrFail(),
            'floorIndex'  => $floorIndex,
        ] + $request->validated());
    }

    public function viewDungeonFloor(
        ExploreUrlFormRequest            $request,
        MapContextServiceInterface       $mapContextService,
        SeasonServiceInterface           $seasonService,
        SeasonAffixGroupServiceInterface $seasonAffixGroupService,
        DungeonServiceInterface          $dungeonService,
        FloorResolutionServiceInterface  $floorResolutionService,
        EnemyRepositoryInterface         $enemyRepository,
        GameVersion                      $gameVersion,
        Dungeon                          $dungeon,
        string                           $floorIndex = '1',
    ): View|RedirectResponse {
        $currentMappingVersion = $dungeon->loadMappingVersions()->getCurrentMappingVersionForGameVersion($gameVersion);

        if (!$dungeon->active || $currentMappingVersion === null) {
            return redirect()->route('dungeon.explore.gameversion', [
                'gameVersion' => $gameVersion,
            ]);
        }

        $resolvedFloor = $floorResolutionService->resolveRequestedFloor($dungeon, $currentMappingVersion, $floorIndex, app(RequestViewContextInterface::class)->getMapFacadeStyle());

        if (!$resolvedFloor->isCanonical) {
            return redirect()->route('dungeon.explore.gameversion.view.floor', [
                'gameVersion' => $gameVersion,
                'dungeon'     => $dungeon,
                'floorIndex'  => $resolvedFloor->floor->index,
            ] + $request->validated());
        } else {
            $floor = $resolvedFloor->floor;

            $mostRecentSeason = $seasonService->getActiveSeasonForDungeon($dungeon, GameServerRegion::getUserOrDefaultRegion($request->user()));

            $dungeon->trackPageView($request->user(), $request->session()->getId(), Dungeon::PAGE_VIEW_SOURCE_VIEW_DUNGEON);

            /** @var \App\Models\User|null $user */
            $user = Auth::user();

            $dungeonService->setDungeonContext($dungeon, $user, app(GuestContext::class));

            $dungeonDifficulties = $dungeon->loadMissing('dungeonSpeedrunDifficulties')->getEnabledDungeonDifficulties();

            return view('dungeon.explore.gameversion.view', array_merge($this->getFilterSettings($mostRecentSeason), [
                'gameVersion'    => $gameVersion,
                'mappingVersion' => $currentMappingVersion,
                'season'         => $mostRecentSeason,
                'dungeon'        => $dungeon,
                'floor'          => $floor,
                'title'          => __($dungeon->name),
                'mapContext'     => $mapContextService->createMapContextDungeonExplore(
                    $dungeon,
                    $currentMappingVersion,
                    app(RequestViewContextInterface::class)->getMapFacadeStyle(),
                    GameServerRegion::getUserOrDefaultRegion($request->user()),
                    $gameVersion,
                    $request->validated('transport') !== null ? (int)$request->validated('transport') : null,
                ),
                'seasonWeeklyAffixGroups' => $dungeon->hasMappingVersionWithSeasons() && $mostRecentSeason !== null ?
                    $seasonAffixGroupService->getWeeklyAffixGroupsSinceStart($mostRecentSeason, GameServerRegion::getUserOrDefaultRegion($request->user())) :
                    collect(),
                'gameVersionDungeons' => $dungeonService->getDungeonsForGameVersion($gameVersion, GameServerRegion::getUserOrDefaultRegion($request->user())),
                'dungeonDifficulties' => count($dungeonDifficulties) > 1 && $enemyRepository->hasDungeonDifficultyEnemies($currentMappingVersion) ?
                    $dungeonDifficulties :
                    [],
            ]));
        }
    }

    public function navigateDungeonStart(
        DungeonStartNavigationServiceInterface $dungeonStartNavigationService,
        GameVersion                            $gameVersion,
        DungeonStart                           $dungeonStart,
    ): RedirectResponse {
        $navigation = $dungeonStartNavigationService->resolveNavigation($dungeonStart, $gameVersion);

        if ($navigation === null) {
            abort(StatusCode::NOT_FOUND);
        }

        return redirect()->to($navigation->getUrl());
    }

    public function navigateDungeonTransport(
        DungeonTransportNavigationServiceInterface $dungeonTransportNavigationService,
        GameVersion                                $gameVersion,
        DungeonTransport                           $dungeonTransport,
    ): RedirectResponse {
        $navigation = $dungeonTransportNavigationService->resolveNavigation($dungeonTransport, $gameVersion);

        if ($navigation === null) {
            abort(StatusCode::NOT_FOUND);
        }

        return redirect()->to($navigation->getUrl());
    }

    public function embedMechagonWorkshopCorrection(
        ExploreUrlFormRequest $request,
        string                $floorIndex = '1',
    ): RedirectResponse {
        return redirect()->route('dungeon.explore.gameversion.embed.floor', [
            'gameVersion' => GameVersion::GAME_VERSION_RETAIL,
            'dungeon'     => Dungeon::where('key', DungeonKey::MECHAGON_WORKSHOP->value)->firstOrFail(),
            'floorIndex'  => $floorIndex,
        ] + $request->validated());
    }

    public function embed(
        ExploreEmbedUrlFormRequest       $request,
        MapContextServiceInterface       $mapContextService,
        SeasonServiceInterface           $seasonService,
        SeasonAffixGroupServiceInterface $seasonAffixGroupService,
        FloorResolutionServiceInterface  $floorResolutionService,
        GameVersion                      $gameVersion,
        Dungeon                          $dungeon,
        string                           $floorIndex = '1',
    ): View|RedirectResponse {
        $currentMappingVersion = $dungeon->loadMappingVersions()->getCurrentMappingVersionForGameVersion($gameVersion);

        if (!$dungeon->active || $currentMappingVersion === null) {
            return redirect()->route('dungeon.explore.gameversion.select', [
                'gameVersion' => $gameVersion,
            ]);
        }

        $locale = $request->get('locale', App::getLocale());
        App::setLocale(
            config('language.short_to_long')[$locale] ?? $locale,
        );

        // Ensure that app(RequestViewContextInterface::class)->getMapFacadeStyle() returns the wanted map facade style
        $mapFacadeStyle = $request->enum('mapFacadeStyle', MapFacadeStyle::class) ?? app(RequestViewContextInterface::class)->getMapFacadeStyle();
        app(RequestViewContextInterface::class)->forceMapFacadeStyle($mapFacadeStyle);

        $resolvedFloor = $floorResolutionService->resolveRequestedFloor($dungeon, $currentMappingVersion, $floorIndex, app(RequestViewContextInterface::class)->getMapFacadeStyle());

        $validated = $request->validated();

        if (!$resolvedFloor->isCanonical) {
            return redirect()->route('dungeon.explore.gameversion.embed.floor', [
                'gameVersion' => $gameVersion,
                'dungeon'     => $dungeon,
                'floorIndex'  => $resolvedFloor->floor->index,
            ] + $validated);
        }

        $floor = $resolvedFloor->floor;

        $style                 = $request->get('style', 'compact');
        $headerBackgroundColor = $request->get('headerBackgroundColor');
        $mapBackgroundColor    = $request->get('mapBackgroundColor');
        $showEnemyInfo         = $request->get('showEnemyInfo', false);
        $showTitle             = $request->get('showTitle', true);
        $showSidebar           = $request->get('showSidebar', true);
        $showHeader            = $request->get('showHeader', true);
        $defaultZoom           = $request->get('defaultZoom', 1);

        unset(
            $validated['style'],
            $validated['headerBackgroundColor'],
            $validated['mapFacadeStyle'],
            $validated['mapBackgroundColor'],
            $validated['showEnemyInfo'],
            $validated['showTitle'],
            $validated['showSidebar'],
            $validated['showHeader'],
            $validated['defaultZoom'],
        );

        $mostRecentSeason = $seasonService->getActiveSeasonForDungeon($dungeon, GameServerRegion::getUserOrDefaultRegion($request->user()));

        $dungeon->trackPageView($request->user(), $request->session()->getId(), Dungeon::PAGE_VIEW_SOURCE_VIEW_DUNGEON_EMBED);

        return view('dungeon.explore.gameversion.embed', array_merge($this->getFilterSettings($mostRecentSeason), [
            'gameVersion'             => $gameVersion,
            'mappingVersion'          => $currentMappingVersion,
            'season'                  => $mostRecentSeason,
            'dungeon'                 => $dungeon,
            'floor'                   => $floor,
            'title'                   => __($dungeon->name),
            'mapFacadeStyle'          => $mapFacadeStyle,
            'mapContext'              => $mapContextService->createMapContextDungeonExplore($dungeon, $currentMappingVersion, $mapFacadeStyle, GameServerRegion::getUserOrDefaultRegion($request->user())),
            'seasonWeeklyAffixGroups' => $dungeon->hasMappingVersionWithSeasons() && $mostRecentSeason !== null ?
                $seasonAffixGroupService->getWeeklyAffixGroupsSinceStart($mostRecentSeason, GameServerRegion::getUserOrDefaultRegion($request->user())) :
                collect(),
            'parameters'   => $validated,
            'defaultZoom'  => $defaultZoom,
            'embedOptions' => [
                'style'                 => $style,
                'headerBackgroundColor' => $headerBackgroundColor,
                'mapBackgroundColor'    => $mapBackgroundColor,
                'show'                  => [
                    'enemyInfo' => (bool)$showEnemyInfo,
                    // Default false - not available
                    'title'          => (bool)$showTitle,
                    'sidebar'        => (bool)$showSidebar,
                    'header'         => (bool)$showHeader,
                    'floorSelection' => true,
                    // Always available, but can be overridden later if there's no floors to select
                ],
            ],
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    private function getFilterSettings(?Season $season): array
    {
        return [
            'keyLevelMin'           => $season?->key_level_min ?? config('keystoneguru.keystone.levels.default_min'), // @phpstan-ignore nullsafe.neverNull
            'keyLevelMax'           => $season?->key_level_max ?? config('keystoneguru.keystone.levels.default_max'), // @phpstan-ignore nullsafe.neverNull
            'itemLevelMin'          => $season?->item_level_min ?? 0, // @phpstan-ignore nullsafe.neverNull
            'itemLevelMax'          => $season?->item_level_max ?? 0, // @phpstan-ignore nullsafe.neverNull
            'playerDeathsMin'       => 0,
            'playerDeathsMax'       => 99,
            'minSamplesRequiredMin' => 1,
            'minSamplesRequiredMax' => 100,
        ];
    }
}
