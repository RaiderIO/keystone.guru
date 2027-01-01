<?php

namespace App\Http\Controllers\Dungeon;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\TracksPageViews;
use App\Http\Requests\Heatmap\HeatmapEmbedUrlFormRequest;
use App\Http\Requests\Heatmap\HeatmapUrlFormRequest;
use App\Models\Dungeon;
use App\Models\DungeonKey;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingVersion;
use App\Models\Season;
use App\Service\Cookies\GuestContext;
use App\Service\Dungeon\DungeonServiceInterface;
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

class DungeonHeatmapController extends Controller
{
    use TracksPageViews;

    public function get(
        Request                     $request,
        GameVersionServiceInterface $gameVersionService,
    ): RedirectResponse {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();

        return redirect()->route('dungeon.heatmap.gameversion', [
            'gameVersion' => $gameVersionService->getGameVersion($user, app(GuestContext::class)),
        ]);
    }

    public function select(
        Request                     $request,
        GameVersion                 $gameVersion,
        GameVersionServiceInterface $gameVersionService,
    ): View {
        return view('dungeon.heatmap.gameversion.list', [
            'gameVersion' => $gameVersion,
        ]);
    }

    public function getByGameVersion(
        Request                     $request,
        GameVersion                 $gameVersion,
        GameVersionServiceInterface $gameVersionService,
        DungeonServiceInterface     $dungeonService,
        SeasonServiceInterface      $seasonService,
    ): RedirectResponse {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();

        $userOrDefaultGameVersion = $gameVersionService->getGameVersion($user, app(GuestContext::class));
        $userOrDefaultRegion      = GameServerRegion::getUserOrDefaultRegion($user);
        if ($gameVersion->id !== $userOrDefaultGameVersion->id) {
            return redirect()->route('dungeon.heatmap.gameversion', [
                'gameVersion' => $userOrDefaultGameVersion,
            ]);
        }

        $contextDungeon = $dungeonService->getDungeonContextForGameVersion(
            $gameVersion,
            $user,
            app(GuestContext::class),
            static fn(Dungeon $dungeon): bool => $dungeon->heatmap_enabled && $seasonService->getActiveSeasonForDungeon($dungeon, $userOrDefaultRegion) !== null,
        );
        if ($contextDungeon === null) {
            return redirect()->route('dungeon.heatmap.gameversion.select', [
                'gameVersion' => $gameVersion,
            ]);
        }

        return redirect()->route('dungeon.heatmap.gameversion.view', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $contextDungeon,
        ]);
    }

    public function viewDungeon(
        SeasonServiceInterface          $seasonService,
        Request                         $request,
        FloorResolutionServiceInterface $floorResolutionService,
        GameVersion                     $gameVersion,
        Dungeon                         $dungeon,
    ): RedirectResponse {
        $currentMappingVersion = $dungeon->getCurrentMappingVersionForGameVersion($gameVersion);

        $redirect = $this->guardAgainstInvalidAccess($gameVersion, $dungeon, $currentMappingVersion, $seasonService->getActiveSeasonForDungeon($dungeon, GameServerRegion::getUserOrDefaultRegion($request->user())));
        if ($redirect instanceof RedirectResponse) {
            return $redirect;
        }

        /** @var MappingVersion $currentMappingVersion guardAgainstInvalidAccess() rejects a missing mapping version */
        $defaultFloor = $floorResolutionService->resolveDefaultFloor($dungeon, $currentMappingVersion, app(RequestViewContextInterface::class)->getMapFacadeStyle());

        return redirect()->route('dungeon.heatmap.gameversion.view.floor', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
            'floorIndex'  => $defaultFloor->index,
        ]);
    }

    public function viewDungeonFloorMechagonWorkshopCorrection(
        HeatmapUrlFormRequest $request,
        string                $floorIndex = '1',
    ): RedirectResponse {
        return redirect()->route('dungeon.heatmap.gameversion.view.floor', [
            'gameVersion' => GameVersion::GAME_VERSION_RETAIL,
            'dungeon'     => Dungeon::where('key', DungeonKey::MECHAGON_WORKSHOP->value)->firstOrFail(),
            'floorIndex'  => $floorIndex,
        ] + $request->validated());
    }

    public function viewDungeonFloor(
        HeatmapUrlFormRequest            $request,
        MapContextServiceInterface       $mapContextService,
        SeasonServiceInterface           $seasonService,
        SeasonAffixGroupServiceInterface $seasonAffixGroupService,
        DungeonServiceInterface          $dungeonService,
        FloorResolutionServiceInterface  $floorResolutionService,
        GameVersion                      $gameVersion,
        Dungeon                          $dungeon,
        string                           $floorIndex = '1',
    ): View|RedirectResponse {
        $currentMappingVersion = $dungeon->loadMappingVersions()->getCurrentMappingVersionForGameVersion($gameVersion);

        $seasonString     = $request->get('season');
        $mostRecentSeason = $seasonService->getSeasonFromShortString($seasonString) ??
            $seasonService->getActiveSeasonForDungeon($dungeon, GameServerRegion::getUserOrDefaultRegion($request->user()));

        $redirect = $this->guardAgainstInvalidAccess($gameVersion, $dungeon, $currentMappingVersion, $mostRecentSeason);
        if ($redirect instanceof RedirectResponse) {
            return $redirect;
        }

        /** @var MappingVersion $currentMappingVersion guardAgainstInvalidAccess() rejects a missing mapping version */
        $resolvedFloor = $floorResolutionService->resolveRequestedFloor($dungeon, $currentMappingVersion, $floorIndex, app(RequestViewContextInterface::class)->getMapFacadeStyle());

        if (!$resolvedFloor->isCanonical) {
            return redirect()->route('dungeon.heatmap.gameversion.view.floor', [
                'gameVersion' => $gameVersion,
                'dungeon'     => $dungeon,
                'floorIndex'  => $resolvedFloor->floor->index,
            ] + $request->validated());
        } else {
            $floor = $resolvedFloor->floor;

            $this->trackPageViewAfterResponse($request, $dungeon, Dungeon::PAGE_VIEW_SOURCE_VIEW_DUNGEON);

            /** @var \App\Models\User|null $user */
            $user = Auth::user();

            $dungeonService->setDungeonContext($dungeon, $user, app(GuestContext::class));

            return view('dungeon.heatmap.gameversion.view', array_merge($this->getFilterSettings($mostRecentSeason), [
                'gameVersion'             => $gameVersion,
                'mappingVersion'          => $currentMappingVersion,
                'season'                  => $mostRecentSeason,
                'dungeon'                 => $dungeon,
                'floor'                   => $floor,
                'title'                   => __($dungeon->name),
                'mapContext'              => $mapContextService->createMapContextDungeonExplore($dungeon, $currentMappingVersion, app(RequestViewContextInterface::class)->getMapFacadeStyle(), GameServerRegion::getUserOrDefaultRegion($request->user())),
                'seasonWeeklyAffixGroups' => $dungeon->hasMappingVersionWithSeasons() && $mostRecentSeason !== null ?
                    $seasonAffixGroupService->getWeeklyAffixGroupsSinceStart($mostRecentSeason, GameServerRegion::getUserOrDefaultRegion($request->user())) :
                    collect(),
                'gameVersionDungeons' => $dungeonService->getDungeonsForGameVersion($gameVersion, GameServerRegion::getUserOrDefaultRegion($request->user()))->filter(fn(Dungeon $dungeon) => $dungeon->heatmap_enabled),
            ]));
        }
    }

    public function embedMechagonWorkshopCorrection(
        HeatmapUrlFormRequest $request,
        string                $floorIndex = '1',
    ): RedirectResponse {
        return redirect()->route('dungeon.heatmap.gameversion.embed.floor', [
            'gameVersion' => GameVersion::GAME_VERSION_RETAIL,
            'dungeon'     => Dungeon::where('key', DungeonKey::MECHAGON_WORKSHOP->value)->firstOrFail(),
            'floorIndex'  => $floorIndex,
        ] + $request->validated());
    }

    public function embed(
        HeatmapEmbedUrlFormRequest       $request,
        MapContextServiceInterface       $mapContextService,
        SeasonServiceInterface           $seasonService,
        SeasonAffixGroupServiceInterface $seasonAffixGroupService,
        FloorResolutionServiceInterface  $floorResolutionService,
        GameVersion                      $gameVersion,
        Dungeon                          $dungeon,
        string                           $floorIndex = '1',
    ): View|RedirectResponse {
        $currentMappingVersion = $dungeon->loadMappingVersions()->getCurrentMappingVersionForGameVersion($gameVersion);

        // Applied before the guard so the "unsupported" view honors the embed's requested locale too
        $locale = $request->get('locale', App::getLocale());
        App::setLocale(
            config('language.short_to_long')[$locale] ?? $locale,
        );

        $unsupported = $this->guardAgainstInvalidAccess($gameVersion, $dungeon, $currentMappingVersion, $seasonService->getActiveSeasonForDungeon($dungeon, GameServerRegion::getUserOrDefaultRegion($request->user())), embed: true);
        if ($unsupported !== null) {
            return $unsupported;
        }

        /** @var MappingVersion $currentMappingVersion guardAgainstInvalidAccess() rejects a missing mapping version */
        // Ensure that app(RequestViewContextInterface::class)->getMapFacadeStyle() returns the wanted map facade style
        $mapFacadeStyle = $request->enum('mapFacadeStyle', MapFacadeStyle::class) ?? app(RequestViewContextInterface::class)->getMapFacadeStyle();
        app(RequestViewContextInterface::class)->forceMapFacadeStyle($mapFacadeStyle);

        $resolvedFloor = $floorResolutionService->resolveRequestedFloor($dungeon, $currentMappingVersion, $floorIndex, app(RequestViewContextInterface::class)->getMapFacadeStyle());

        $validated = $request->validated();

        if (!$resolvedFloor->isCanonical) {
            return redirect()->route('dungeon.heatmap.gameversion.embed.floor', [
                'gameVersion' => $gameVersion,
                'dungeon'     => $dungeon,
                'floorIndex'  => $resolvedFloor->floor->index,
            ] + $validated);
        }

        $floor = $resolvedFloor->floor;

        $style                  = $request->get('style', 'compact');
        $headerBackgroundColor  = $request->get('headerBackgroundColor');
        $mapBackgroundColor     = $request->get('mapBackgroundColor');
        $showEnemyInfo          = $request->get('showEnemyInfo', false);
        $showTitle              = $request->get('showTitle', true);
        $showSidebar            = $request->get('showSidebar', true);
        $showHeader             = $request->get('showHeader', true);
        $showDataSourceSnackbar = $request->get('showDataSourceSnackbar', true);
        $defaultZoom            = $request->get('defaultZoom', 1);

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

        $heatmapActive = $dungeon->heatmap_enabled || isset($validated['token']);

        $this->trackPageViewAfterResponse($request, $dungeon, Dungeon::PAGE_VIEW_SOURCE_VIEW_DUNGEON_HEATMAP_EMBED);

        return view('dungeon.heatmap.gameversion.embed', array_merge($this->getFilterSettings($mostRecentSeason), [
            'gameVersion'             => $gameVersion,
            'mappingVersion'          => $currentMappingVersion,
            'season'                  => $mostRecentSeason,
            'dungeon'                 => $dungeon,
            'floor'                   => $floor,
            'title'                   => __($dungeon->name),
            'mapFacadeStyle'          => $mapFacadeStyle,
            'mapContext'              => $mapContextService->createMapContextDungeonExplore($dungeon, $currentMappingVersion, $mapFacadeStyle, GameServerRegion::getUserOrDefaultRegion($request->user())),
            'showHeatmapSearch'       => $heatmapActive,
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
                    'title'              => (bool)$showTitle,
                    'sidebar'            => (bool)$showSidebar,
                    'header'             => (bool)$showHeader,
                    'floorSelection'     => true,
                    'dataSourceSnackbar' => (bool)$showDataSourceSnackbar,
                    // Always available but can be overridden later if there are no floors to select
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

    /**
     * Maybe this should go in a policy?
     *
     * Redirects to the dungeon selection page normally. Inside an embed, redirecting there would
     * break out of the embedding iframe onto the full site (nav + footer), so `$embed` renders a
     * minimal embed-appropriate "not supported" view instead.
     *
     * @param  Dungeon                    $dungeon
     * @param  GameVersion                $gameVersion
     * @param  MappingVersion|null        $currentMappingVersion
     * @return RedirectResponse|View|null
     */
    private function guardAgainstInvalidAccess(
        GameVersion     $gameVersion,
        Dungeon         $dungeon,
        ?MappingVersion $currentMappingVersion,
        ?Season         $mostRecentSeason = null,
        bool            $embed = false,
    ): RedirectResponse|View|null {
        if (
            !$dungeon->active ||
            !$dungeon->heatmap_enabled ||
            $currentMappingVersion === null ||
            !$dungeon->hasHeatmapData($mostRecentSeason)
        ) {
            if ($embed) {
                return view('dungeon.heatmap.gameversion.embedunsupported', [
                    'dungeon' => $dungeon,
                    'title'   => __($dungeon->name),
                ]);
            }

            return redirect()->route('dungeon.heatmap.gameversion', [
                'gameVersion' => $gameVersion,
            ]);
        }

        return null;
    }
}
