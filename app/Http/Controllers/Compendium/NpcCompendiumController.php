<?php

namespace App\Http\Controllers\Compendium;

use App\Http\Controllers\Controller;
use App\Http\Requests\Compendium\CompendiumDungeonFormRequest;
use App\Http\Requests\Compendium\NpcCompendiumActivityDayFormRequest;
use App\Http\Requests\Compendium\NpcCompendiumRequest;
use App\Logic\Datatables\ColumnHandler\Compendium\DungeonColumnHandler;
use App\Logic\Datatables\ColumnHandler\Npc\NameColumnHandler;
use App\Logic\Datatables\NpcsDatatablesHandler;
use App\Models\Characteristic;
use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\Npc\Npc;
use App\Models\Spell\KnownSpell;
use App\Models\Spell\Spell;
use App\Service\Compendium\NpcCompendiumServiceInterface;
use App\Service\Cookies\GuestContext;
use App\Service\Dungeon\DungeonServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use App\Service\View\RequestViewContextInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class NpcCompendiumController extends Controller
{
    use ResolvesCompendiumContextDungeon;

    /**
     * The NPC index without a dungeon in the URL - bounces to the canonical URL of the visitor's
     * context dungeon.
     *
     * Deliberately a 302: the target depends on the visitor's own context dungeon, so a permanent
     * redirect would get cached and pin one dungeon into every later visit.
     */
    public function index(GameVersion $gameVersion, DungeonServiceInterface $dungeonService): RedirectResponse
    {
        return redirect()->route('npc.compendium.index.dungeon', [
            'dungeon' => $this->getContextDungeonForGameVersion($gameVersion, $dungeonService),
        ]);
    }

    public function indexDungeon(CompendiumDungeonFormRequest $request, GameVersion $gameVersion, Dungeon $dungeon, DungeonServiceInterface $dungeonService): View
    {
        // The URL is the source of truth for which dungeon is being viewed - make it the context
        // dungeon as well, so the header's dungeon selection follows along (as on explore/heatmap)
        $dungeonService->setDungeonContext($dungeon, Auth::user(), app(GuestContext::class));

        return view('compendium.npc.index', [
            'contextDungeon' => $dungeon,
            // HeaderComposer only injects this into the header view itself - the dungeon context
            // links this page overrides are built in the view, so it needs its own copy
            'gameVersionDungeons' => $dungeonService->getDungeonsForGameVersion($gameVersion, GameServerRegion::getUserOrDefaultRegion(Auth::user())),
            // The dungeon filter's options are dungeon ids; navigating to another dungeon's page
            // needs their slugs
            'dungeonSlugsById' => Dungeon::query()->pluck('slug', 'id'),
        ]);
    }

    public function show(GameVersion $gameVersion, Npc $npc, NpcCompendiumServiceInterface $npcCompendiumService, Request $request): View|RedirectResponse
    {
        if (($request->route()?->originalParameters()['npc'] ?? '') !== $npc->getRouteKey()) {
            return redirect(route('npc.compendium.show', $npc), 301);
        }

        $npc->load([
            'classification',
            'type',
            // The page shows no expansion, which a dungeon loads by default
            'dungeons' => static fn(BelongsToMany $query) => $query->without('expansion'),
            'npcSpells',
            'npcHealths',
            'characteristics',
            'spells' => static fn(BelongsToMany $query) => $query
                ->with(Spell::getTooltipRelations())
                ->whereNotIn('spells.id', KnownSpell::combatLogBlockedSpellIds()),
        ]);

        $currentNpcHealth = $npc->getHealthByGameVersion($gameVersion);

        return view('compendium.npc.show', [
            'npc'                => $npc,
            'currentNpcHealth'   => $currentNpcHealth,
            'allCharacteristics' => Characteristic::orderBy('id')->get(),
            'eventFeed'          => $npcCompendiumService->buildEventFeed($npc, $gameVersion),
            'encounterMechanics' => $npcCompendiumService->getEncounterMechanics($npc),
            'worthScores'        => $npcCompendiumService->getWorthScores($npc),
        ]);
    }

    public function activityIndex(
        SeasonServiceInterface $seasonService,
    ): RedirectResponse {
        $dungeon = $this->getContextDungeonOrDefault($seasonService);

        if ($dungeon === null) {
            return redirect()->route('home');
        }

        return redirect()->route('compendium.activity', ['dungeon' => $dungeon]);
    }

    public function activity(
        CompendiumDungeonFormRequest  $request,
        GameVersion                   $gameVersion,
        Dungeon                       $dungeon,
        SeasonServiceInterface        $seasonService,
        NpcCompendiumServiceInterface $npcCompendiumService,
        DungeonServiceInterface       $dungeonService,
    ): View|RedirectResponse {
        $contextDungeon = $this->getContextDungeonOrDefault($seasonService, $dungeon);
        if ($contextDungeon === null) {
            return redirect()->route('home');
        } elseif ($contextDungeon->id !== $dungeon->id) {
            return redirect()->route('compendium.activity', ['dungeon' => $contextDungeon]);
        }

        // The URL is the source of truth for which dungeon is being viewed - make it the context
        // dungeon as well, so the header's dungeon selection follows along (as on explore/heatmap)
        $dungeonService->setDungeonContext($dungeon, Auth::user(), app(GuestContext::class));

        $dates       = $npcCompendiumService->getActivityDates(10, $dungeon, $gameVersion);
        $eventsByDay = $npcCompendiumService->getEventsForDates(collect($dates->items()), $dungeon, $gameVersion)->all();

        return view('compendium.activity.index', [
            'contextDungeon'      => $dungeon,
            'dates'               => $dates,
            'eventsByDay'         => $eventsByDay,
            'gameVersionDungeons' => $dungeonService->getDungeonsForGameVersion($gameVersion, GameServerRegion::getUserOrDefaultRegion(Auth::user())),
        ]);
    }

    public function activityDay(
        NpcCompendiumActivityDayFormRequest $request,
        GameVersion                         $gameVersion,
        Dungeon                             $dungeon,
        NpcCompendiumServiceInterface       $npcCompendiumService,
        DungeonServiceInterface             $dungeonService,
    ): View {
        $carbon = $request->getDate();

        // Deliberately no setDungeonContext() here, unlike every other dungeon-in-the-URL page: only
        // pages that validate their dungeon write the site-wide context, and this one does not.
        // activity() one route up rejects any dungeon outside the current season, so persisting one
        // from here would leave the visitor with a context its own overview refuses to show.

        return view('compendium.activity.day', [
            'contextDungeon'      => $dungeon,
            'date'                => $carbon,
            'events'              => $npcCompendiumService->getEventsForDate($carbon, $dungeon, $gameVersion),
            'gameVersionDungeons' => $dungeonService->getDungeonsForGameVersion($gameVersion, GameServerRegion::getUserOrDefaultRegion(Auth::user())),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function get(NpcCompendiumRequest $request, GameVersion $gameVersion): array
    {
        $mappingVersion = $request->dungeon()->getCurrentMappingVersion($gameVersion, $request->user());

        $locale         = app()->getLocale();
        $fallbackLocale = config('app.fallback_locale');
        $dungeonName    = "COALESCE(NULLIF(dungeon_translations.translation, ''), dungeon_fallback_translations.translation)";

        $npcs = Npc::query()
            // The datatable renders the spells column off the serialized spells relation, and the
            // hover tooltip off the four relations behind tooltip_data (#4096)
            ->with(['spells', 'spells.descriptionTranslation', 'classification', 'type', 'characteristics', 'npcHealths'])
            // tooltip_data is not appended by default - it would land in the map context as well,
            // which renders no tooltips and would carry the text for nothing (see Npc::$appends)
            ->afterQuery(static function (EloquentCollection $npcs) use ($gameVersion): EloquentCollection {
                foreach ($npcs as $npc) {
                    /** @var Npc $npc */
                    $npc->setAttribute('tooltip_data', $npc->getTooltipData($gameVersion));
                }

                return $npcs;
            })
            ->selectRaw(sprintf(
                'npcs.*, %s as name, GROUP_CONCAT(DISTINCT %s SEPARATOR ", ") AS dungeon_names',
                NameColumnHandler::GROUPED_NAME_EXPRESSION,
                $dungeonName,
            ))
            ->join('enemies', 'enemies.npc_id', '=', 'npcs.id')
            ->join('mapping_versions', 'enemies.mapping_version_id', '=', 'mapping_versions.id')
            ->join('dungeons', 'mapping_versions.dungeon_id', '=', 'dungeons.id')
            ->leftJoin('translations as dungeon_translations', static function (JoinClause $clause) use ($locale) {
                $clause->on('dungeon_translations.key', '=', 'dungeons.name')
                    ->where('dungeon_translations.locale', '=', $locale);
            })
            ->leftJoin('translations as dungeon_fallback_translations', static function (JoinClause $clause) use ($fallbackLocale) {
                $clause->on('dungeon_fallback_translations.key', '=', 'dungeons.name')
                    ->where('dungeon_fallback_translations.locale', '=', $fallbackLocale);
            });

        NameColumnHandler::joinNameTranslations($npcs, $locale, $fallbackLocale)
            ->groupBy('npcs.id')
            ->orderBy('npcs.classification_id', 'desc')
            ->orderByRaw(NameColumnHandler::GROUPED_NAME_EXPRESSION);

        if ($mappingVersion !== null) {
            $npcs->where('enemies.mapping_version_id', $mappingVersion->id);
        }

        $datatablesHandler = new NpcsDatatablesHandler($request);

        return $datatablesHandler->setBuilder($npcs)
            ->addColumnHandler([
                new NameColumnHandler($datatablesHandler),
                new DungeonColumnHandler($datatablesHandler, $dungeonName),
            ])
            ->applyRequestToBuilder()
            ->getResult();
    }

    private function getContextDungeonOrDefault(
        SeasonServiceInterface $seasonService,
        ?Dungeon               $dungeon = null,
    ): ?Dungeon {
        $result = null;

        $currentSeason = $seasonService->getCurrentSeason(GameServerRegion::getUserOrDefaultRegion(Auth::user()));

        if ($currentSeason !== null) {
            if ($dungeon !== null && $currentSeason->hasDungeon($dungeon)) {
                $result = $dungeon;
            } else {
                // Fall back on the context dungeon if the requested dungeon is not valid
                $contextDungeon = app(RequestViewContextInterface::class)->getCurrentDungeonContext();
                if ($currentSeason->hasDungeon($contextDungeon)) {
                    $result = $contextDungeon;
                } else {
                    /** @var Dungeon $dungeon */
                    $result = $currentSeason->dungeons()->first();
                }
            }
        }

        return $result;
    }
}
