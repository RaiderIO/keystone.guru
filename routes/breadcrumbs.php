<?php

/** $trail->parent() has the wrong method signature */

/** @noinspection PhpParamsInspection */

use App\Models\Affix;
use App\Models\AffixGroup\AffixGroup;
use App\Models\CharacterClass;
use App\Models\Dungeon;
use App\Models\DungeonDifficulty;
use App\Models\DungeonRoute\DungeonRouteCollection;
use App\Models\Expansion;
use App\Models\Floor\Floor;
use App\Models\GameVersion\GameVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcEnemyForces;
use App\Models\Npc\NpcHealth;
use App\Models\Season;
use App\Models\Spell\Spell;
use App\Models\Team;
use App\Models\User;
use Diglactic\Breadcrumbs\Breadcrumbs;
use Diglactic\Breadcrumbs\Generator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Home page
 */
Breadcrumbs::for('home', static function (Generator $trail) {
    $trail->push(__('breadcrumbs.home.front_page'), route('home'));
});
Breadcrumbs::for('home.layout', static function (Generator $trail) {
    $trail->push(__('breadcrumbs.home.front_page'), route('home'));
});

/**
 * Site pages
 */

Breadcrumbs::for('dungeonroute.new', static function (Generator $trail) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.dungeonroute.new'), route('dungeonroute.new'));
});
Breadcrumbs::for('misc.affixes', static function (Generator $trail) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.affixes'), route('misc.affixes'));
});
Breadcrumbs::for('misc.about', static function (Generator $trail) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.about'), route('misc.about'));
});
Breadcrumbs::for('misc.credits', static function (Generator $trail) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.credits'), route('misc.credits'));
});

/**
 * Legal
 */
Breadcrumbs::for('legal.cookies', static function (Generator $trail) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.legal.cookies'), route('legal.cookies'));
});
Breadcrumbs::for('legal.privacy', static function (Generator $trail) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.legal.privacy'), route('legal.privacy'));
});
Breadcrumbs::for('legal.terms', static function (Generator $trail) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.legal.terms'), route('legal.terms'));
});

/**
 * Heatmaps page
 */
Breadcrumbs::for('dungeon.heatmap.gameversion', static function (Generator $trail, GameVersion $gameVersion) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.gameversion.update', ['gameVersion' => __($gameVersion->description)]), route('gameversion.update', ['gameVersion' => $gameVersion]));
    $trail->push(__('breadcrumbs.home.gameversion.dungeon.heatmap'), route('dungeon.heatmap.gameversion', ['gameVersion' => $gameVersion]));
});

/**
 * Explore page
 */
Breadcrumbs::for('dungeon.explore.gameversion', static function (Generator $trail, GameVersion $gameVersion) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.gameversion.update', ['gameVersion' => __($gameVersion->description)]), route('gameversion.update', ['gameVersion' => $gameVersion]));
    $trail->push(__('breadcrumbs.home.gameversion.dungeon.explore'), route('dungeon.explore.gameversion', ['gameVersion' => $gameVersion]));
});

/**
 * Routes page
 */
Breadcrumbs::for('dungeonroutes', static function (Generator $trail) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.routes'), route('dungeonroutes'));
});
Breadcrumbs::for('dungeonroutes.expansion', static function (Generator $trail, Expansion $expansion) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.routes_expansion', ['expansion' => __($expansion->name)]), route('dungeonroutes.expansion', ['expansion' => $expansion]));
});
Breadcrumbs::for('dungeonroutes.gameVersion', static function (Generator $trail, GameVersion $gameVersion) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.routes_game_version', ['gameVersion' => __($gameVersion->name)]), route('dungeonroutes.gameVersion', ['gameVersion' => $gameVersion]));
});
Breadcrumbs::for('dungeon.dungeonroute.search', static function (Generator $trail) {
    $trail->parent('dungeonroutes');
    $trail->push(__('breadcrumbs.home.dungeonroutes.search'), route('dungeon.dungeonroute.search'));
});

/**
 * Season for expansion
 */
Breadcrumbs::for('dungeonroutes.expansion.season', static function (Generator $trail, Expansion $expansion, Season $season) {
    $trail->parent('dungeonroutes.expansion', $expansion);
    $trail->push(__('breadcrumbs.home.dungeonroutes.routes_season', ['season' => $season->index]), route('dungeonroutes.expansion.season', ['expansion' => $expansion, 'season' => $season->index]));
});
Breadcrumbs::for('dungeonroutes.expansion.season.popular', static function (Generator $trail, Expansion $expansion, Season $season) {
    $trail->parent('dungeonroutes.expansion.season', $expansion, $season);
    $trail->push(__('breadcrumbs.home.dungeonroutes.season.popular'), route('dungeonroutes.season.popular', ['expansion' => $expansion, 'season' => $season->index]));
});

Breadcrumbs::for('dungeonroutes.expansion.season.new', static function (Generator $trail, Expansion $expansion, Season $season) {
    $trail->parent('dungeonroutes.expansion.season', $expansion, $season);
    $trail->push(__('breadcrumbs.home.dungeonroutes.season.new'), route('dungeonroutes.season.new', ['expansion' => $expansion, 'season' => $season->index]));
});

/**
 * Season
 */
Breadcrumbs::for('dungeonroutes.season', static function (Generator $trail, GameVersion $gameVersion, Season $season) {
    $trail->parent('dungeonroutes.gameVersion', $gameVersion);
    $trail->push(__('breadcrumbs.home.dungeonroutes.routes_season', ['season' => $season->index]), route('dungeonroutes.season', ['gameVersion' => $gameVersion, 'season' => $season->index]));
});
Breadcrumbs::for('dungeonroutes.season.popular', static function (Generator $trail, GameVersion $gameVersion, Season $season) {
    $trail->parent('dungeonroutes.season', $gameVersion, $season);
    $trail->push(__('breadcrumbs.home.dungeonroutes.season.popular'), route('dungeonroutes.season.popular', ['gameVersion' => $gameVersion, 'season' => $season->index]));
});

Breadcrumbs::for('dungeonroutes.season.new', static function (Generator $trail, GameVersion $gameVersion, Season $season) {
    $trail->parent('dungeonroutes.season', $gameVersion, $season);
    $trail->push(__('breadcrumbs.home.dungeonroutes.season.new'), route('dungeonroutes.season.new', ['gameVersion' => $gameVersion, 'season' => $season->index]));
});

/**
 * General categories
 */
Breadcrumbs::for('dungeonroutes.popular', static function (Generator $trail, GameVersion $gameVersion) {
    $trail->parent('dungeonroutes.gameVersion', $gameVersion);
    $trail->push(__('breadcrumbs.home.dungeonroutes.popular'), route('dungeonroutes.popular', ['gameVersion' => $gameVersion]));
});

Breadcrumbs::for('dungeonroutes.new', static function (Generator $trail, GameVersion $gameVersion) {
    $trail->parent('dungeonroutes.gameVersion', $gameVersion);
    $trail->push(__('breadcrumbs.home.dungeonroutes.new'), route('dungeonroutes.new', ['gameVersion' => $gameVersion]));
});

/**
 * General for a dungeon
 */
Breadcrumbs::for('dungeonroutes.discoverdungeon', static function (Generator $trail, GameVersion $gameVersion, Dungeon $dungeon) {
    $trail->parent('dungeonroutes.gameVersion', $gameVersion);
    $trail->push(__($dungeon->name), route('dungeonroutes.discoverdungeon', ['gameVersion' => $gameVersion, 'dungeon' => $dungeon]));
});

/**
 * User profile pages
 */
Breadcrumbs::for('profile.edit', static function (Generator $trail) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.account_settings'), route('profile.edit'));
});

Breadcrumbs::for('oauth.authorize', static function (Generator $trail) {
    $trail->parent('profile.edit');
    $trail->push(__('breadcrumbs.home.authorize_application'));
});

Breadcrumbs::for('profile.view', static function (Generator $trail, User $user) {
    $trail->parent('home');
    $trail->push(sprintf(__('view_profile.view.header'), $user->name), route('profile.view', $user));
});

Breadcrumbs::for('profile.sociallink.leave', static function (Generator $trail, User $user) {
    $trail->parent('profile.view', $user);
    $trail->push(__('view_profile.leave.title'));
});

Breadcrumbs::for('notification.index', static function (Generator $trail) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.my_notifications'), route('notifications.index'));
});

Breadcrumbs::for('profile.favorites', static function (Generator $trail) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.my_favorites'), route('profile.favorites'));
});

// ProfileController::routes() renders the `profile.overview` view (not a `profile.routes` view),
// and the breadcrumb key defaults to the rendered view's dotted name (GlobalComposer), not the
// route name - so this is the trail that actually shows on the `profile.routes`-named route.
Breadcrumbs::for('profile.overview', static function (Generator $trail) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.overview'), route('home'));
});

Breadcrumbs::for('profile.tags', static function (Generator $trail) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.my_tags'), route('profile.tags'));
});

/**
 * Route collection pages
 */
// Keyed by view name (see GlobalComposer::$viewName), not by route name
Breadcrumbs::for('collection.index', static function (Generator $trail) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.my_collections'), route('collections.index'));
});

Breadcrumbs::for('collection.new', static function (Generator $trail) {
    $trail->parent('collection.index');
    $trail->push(__('breadcrumbs.home.new_collection'), route('collection.new'));
});

Breadcrumbs::for('collection.edit', static function (Generator $trail, DungeonRouteCollection $dungeonRouteCollection) {
    $trail->parent('collection.index');
    $trail->push(__('breadcrumbs.home.edit_collection', ['name' => $dungeonRouteCollection->name]), route('collection.edit', $dungeonRouteCollection));
});

Breadcrumbs::for('collection.browse', static function (Generator $trail) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.collections'), route('collection.browse'));
});

Breadcrumbs::for('collection.view', static function (Generator $trail, DungeonRouteCollection $dungeonRouteCollection) {
    $trail->parent('home');
    $trail->push($dungeonRouteCollection->name, route('collection.view', $dungeonRouteCollection));
});

/**
 * Teams pages
 */
Breadcrumbs::for('team.list', static function (Generator $trail) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.my_teams'), route('team.list'));
});

Breadcrumbs::for('team.edit', static function (Generator $trail, Team $team) {
    $trail->parent('team.list');
    $trail->push(__('breadcrumbs.home.edit_team'), route('team.edit', $team));
});

Breadcrumbs::for('team.invite', static function (Generator $trail, Team $team) {
    $trail->parent('team.list');
    $trail->push(__('breadcrumbs.home.join_team'), route('team.invite', $team));
});

/**
 * Admin pages
 */
Breadcrumbs::for('admin', static function (Generator $trail) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.admin.tools.admin_tools'), route('admin.tools'));
});

// Tools
Breadcrumbs::for('admin.tools.list', static function (Generator $trail) {
    $trail->parent('admin');
});
Breadcrumbs::for('admin.tools.datadump.viewexporteddungeondata', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.view_exported_dungeondata'), route('admin.tools.datadump.exportdungeondata'));
});
Breadcrumbs::for('admin.tools.exception.select', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.select_exception'), route('admin.tools.exception.select'));
});
Breadcrumbs::for('admin.tools.mdt.diff', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.mdt_diff'), route('admin.tools.mdt.diff'));
});
Breadcrumbs::for('admin.tools.mdt.string', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.view_mdt_string_contents'), route('admin.tools.mdt.dungeonroute.viewasstring'));
});
Breadcrumbs::for('admin.tools.npc.import', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.import_npcs'), route('admin.tools.npc.import'));
});
Breadcrumbs::for('admin.tools.spells.showmissingspellinfo', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.spells_missing_info'), route('admin.tools.spells.showmissingspellinfo'));
});
Breadcrumbs::for('admin.tools.npc.showmissingdisplayid', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.npcs_missing_display_id'), route('admin.tools.npcs.showmissingdisplayid'));
});
Breadcrumbs::for('admin.tools.thumbnails.regenerate', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.thumbnails_regenerate'), route('admin.tools.thumbnails.regenerate.view'));
});
Breadcrumbs::for('admin.tools.combatlog.regenerate', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.combat_log_regenerate'), route('admin.tools.combatlog.regenerate.view'));
});
Breadcrumbs::for('admin.tools.combatlog.criteria', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.combat_log_criteria'), route('admin.tools.combatlog.criteria.view'));
});
Breadcrumbs::for('admin.tools.combatlog.rundata', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.combat_log_run_data'), route('admin.tools.combatlog.rundata'));
});
Breadcrumbs::for('admin.tools.database.orphanaudit', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.database_orphan_audit'), route('admin.tools.database.orphanaudit'));
});
Breadcrumbs::for('admin.tools.combatlog.route.coverage', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.combat_log_route_coverage'), route('admin.tools.combatlog.route.coverage.view'));
});
Breadcrumbs::for('admin.tools.notifications.list', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.notifications'), route('admin.tools.notifications.view'));
});

Breadcrumbs::for('admin.tools.telemetry', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.telemetry'), route('admin.tools.telemetry.view'));
});
Breadcrumbs::for('admin.tools.dungeonroute.view', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.dungeonroute_view'), route('admin.tools.dungeonroute.view'));
});
Breadcrumbs::for('admin.tools.dungeonroute.viewcontents', static function (Generator $trail) {
    $trail->parent('admin.tools.dungeonroute.view');
    $trail->push(__('breadcrumbs.home.admin.tools.dungeonroute_view_contents'), route('admin.tools.dungeonroute.view'));
});
Breadcrumbs::for('admin.tools.dungeonroute.mappingversions', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.dungeonroute_mapping_version_usage'), route('admin.tools.dungeonroute.mappingversionusage'));
});
Breadcrumbs::for('admin.tools.dungeonroute.generatetestroutes', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.dungeonroute_generate_test_routes'), route('admin.tools.dungeonroute.generatetestroutes'));
});
Breadcrumbs::for('admin.tools.enemyforces.recalculate', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.enemyforces_recalculate'), route('admin.tools.enemyforces.recalculate.view'));
});
Breadcrumbs::for('admin.tools.features.list', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.features_list'), route('admin.tools.features.list'));
});
Breadcrumbs::for('admin.tools.mdt.dungeonmappinghash', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.mdt_dungeon_mapping_hash'), route('admin.tools.mdt.dungeonmappinghash'));
});
Breadcrumbs::for('admin.tools.mdt.dungeonmappingversionaccuracy', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.mdt_dungeon_mapping_version_accuracy'), route('admin.tools.mdt.dungeon_mapping_version_accuracy'));
});
Breadcrumbs::for('admin.tools.mdt.dungeonmappingversiontomdtmapping', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.mdt_dungeon_mapping_version_to_mdt_mapping'), route('admin.tools.mdt.dungeonmappingversiontomdtmapping'));
});
Breadcrumbs::for('admin.tools.mdt.dungeonroute', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.mdt_dungeonroute'), route('admin.tools.mdt.string.viewasdungeonroute'));
});
Breadcrumbs::for('admin.tools.mdt.list', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.mdt_list'), route('admin.tools.mdt.string.list'));
});
Breadcrumbs::for('admin.tools.messagebanner.set', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.messagebanner_set'), route('admin.tools.messagebanner.set'));
});
Breadcrumbs::for('admin.tools.npc.managespellvisibility', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.npc_manage_spell_visibility'), route('admin.tools.npc.managespellvisibility'));
});
Breadcrumbs::for('admin.tools.wagogg.importingamecoordinates', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.wagogg_import_ingame_coordinates'), route('admin.tools.wagogg.import_ingame_coordinates'));
});
Breadcrumbs::for('admin.tools.artisancommands.backfillkillzoneenemyid', static function (Generator $trail) {
    $trail->parent('admin.tools.list');
    $trail->push(__('breadcrumbs.home.admin.tools.artisancommands_backfill_kill_zone_enemy_id'), route('admin.tools.artisancommands.backfillkillzoneenemyid.view'));
});

// Expansions
Breadcrumbs::for('admin.expansion.list', static function (Generator $trail) {
    $trail->parent('admin');
    $trail->push(__('breadcrumbs.home.admin.expansions.expansions'), route('admin.expansions'));
});
Breadcrumbs::for('admin.expansion.edit', static function (Generator $trail, ?Expansion $expansion) {
    $trail->parent('admin.expansion.list');
    if ($expansion === null) {
        $trail->push(__('breadcrumbs.home.admin.expansions.new_expansion'), route('admin.expansion.new'));
    } else {
        $trail->push(__('breadcrumbs.home.admin.expansions.edit_expansion'), route('admin.expansion.edit', $expansion));
    }
});

// Dungeons
Breadcrumbs::for('admin.dungeon.list', static function (Generator $trail) {
    $trail->parent('admin');
    $trail->push(__('breadcrumbs.home.admin.dungeons.dungeons'), route('admin.dungeons'));
});
Breadcrumbs::for('admin.dungeon.edit', static function (Generator $trail, ?Dungeon $dungeon) {
    $trail->parent('admin.dungeon.list');
    if ($dungeon === null) {
        $trail->push(__('breadcrumbs.home.admin.dungeons.new_dungeon'), route('admin.dungeon.new'));
    } else {
        $trail->push(__('breadcrumbs.home.admin.dungeons.edit_dungeon', ['dungeon' => __($dungeon->name)]), route('admin.dungeon.edit', $dungeon));
    }
});
Breadcrumbs::for('admin.floor.edit', static function (Generator $trail, Dungeon $dungeon, ?Floor $floor) {
    $trail->parent('admin.dungeon.edit', $dungeon);
    if ($floor === null) {
        $trail->push(__('breadcrumbs.home.admin.floors.new_floor'), route('admin.floor.new', ['dungeon' => $dungeon]));
    } else {
        $trail->push(__('breadcrumbs.home.admin.floors.edit_floor'), route('admin.floor.edit', ['dungeon' => $dungeon, 'floor' => $floor]));
    }
});
Breadcrumbs::for('admin.dungeonspeedrunrequirednpc.new', static function (Generator $trail, Dungeon $dungeon, Floor $floor, int $difficulty) {
    $trail->parent('admin.floor.edit', $dungeon, $floor);
    $trail->push(
        __('breadcrumbs.home.admin.dungeonspeedrunrequirednpc.new_dungeonspeedrunrequirednpc', [
            'difficulty' => DungeonDifficulty::from($difficulty)->translatedName(),
        ]),
        route('admin.dungeonspeedrunrequirednpc.new', ['dungeon' => $dungeon, 'floor' => $floor, 'difficulty' => $difficulty]),
    );
});

// Affixes
Breadcrumbs::for('admin.affix.list', static function (Generator $trail) {
    $trail->parent('admin');
    $trail->push(__('breadcrumbs.home.admin.affixes.affixes'), route('admin.affixes'));
});
Breadcrumbs::for('admin.affix.edit', static function (Generator $trail, ?Affix $affix) {
    $trail->parent('admin.affix.list');
    if ($affix === null) {
        $trail->push(__('breadcrumbs.home.admin.affixes.new_affix'), route('admin.affix.new'));
    } else {
        $trail->push(__('breadcrumbs.home.admin.affixes.edit_affix', ['affix' => __($affix->name)]), route('admin.affix.edit', $affix));
    }
});

// Seasons
Breadcrumbs::for('admin.season.list', static function (Generator $trail) {
    $trail->parent('admin');
    $trail->push(__('breadcrumbs.home.admin.seasons.seasons'), route('admin.seasons'));
});
Breadcrumbs::for('admin.season.edit', static function (Generator $trail, ?Season $season) {
    $trail->parent('admin.season.list');
    if ($season === null) {
        $trail->push(__('breadcrumbs.home.admin.seasons.new_season'), route('admin.season.new'));
    } else {
        $trail->push(__('breadcrumbs.home.admin.seasons.edit_season', ['season' => __($season->name_long)]), route('admin.season.edit', $season));
    }
});

// Affix groups (rotation weeks)
Breadcrumbs::for('admin.affixgroup.edit', static function (Generator $trail, Season $season, ?AffixGroup $affixGroup) {
    $trail->parent('admin.season.edit', $season);
    if ($affixGroup === null) {
        $trail->push(__('breadcrumbs.home.admin.affixgroups.new_affixgroup'), route('admin.affixgroup.new', ['season' => $season]));
    } else {
        $trail->push(__('breadcrumbs.home.admin.affixgroups.edit_affixgroup'), route('admin.affixgroup.edit', ['season' => $season, 'affixGroup' => $affixGroup]));
    }
});

// Npcs
Breadcrumbs::for('admin.npc.list', static function (Generator $trail) {
    $trail->parent('admin');
    $trail->push(__('breadcrumbs.home.admin.npcs.npcs'), route('admin.npcs'));
});
Breadcrumbs::for('admin.npc.edit', static function (Generator $trail, ?Npc $npc) {
    $trail->parent('admin.npc.list');
    if ($npc === null) {
        $trail->push(__('breadcrumbs.home.admin.npcs.new_npc'), route('admin.npc.new'));
    } else {
        $trail->push(__('breadcrumbs.home.admin.npcs.edit_npc', ['npc' => __($npc->name)]), route('admin.npc.edit', $npc));
    }
});

// Npc health
Breadcrumbs::for('admin.npchealth.edit', static function (Generator $trail, Npc $npc, ?NpcHealth $npcHealth) {
    $trail->parent('admin.npc.edit', $npc);
    if ($npcHealth === null) {
        $trail->push(
            __('breadcrumbs.home.admin.npchealth.new_npc_health'),
            route('admin.npc.npchealth.new', ['npc' => $npc]),
        );
    } else {
        $trail->push(
            __('breadcrumbs.home.admin.npchealth.edit_npc_health'),
            route('admin.npc.npchealth.edit', ['npc' => $npc, 'npcHealth' => $npcHealth]),
        );
    }
});

// Npc enemy forces
Breadcrumbs::for('admin.npcenemyforces.edit', static function (Generator $trail, Npc $npc, ?NpcEnemyForces $npcEnemyForces) {
    $trail->parent('admin.npc.edit', $npc);
    if ($npcEnemyForces === null) {
        $trail->push(
            __('breadcrumbs.home.admin.npcenemyforces.new_npc_enemy_forces'),
            route('admin.npc.npcenemyforces.new', ['npc' => $npc]),
        );
    } else {
        $trail->push(
            __('breadcrumbs.home.admin.npcenemyforces.edit_npc_enemy_forces'),
            route('admin.npc.npcenemyforces.edit', ['npc' => $npc, 'npcEnemyForces' => $npcEnemyForces]),
        );
    }
});

// Spells
Breadcrumbs::for('admin.spell.list', static function (Generator $trail) {
    $trail->parent('admin');
    $trail->push(__('breadcrumbs.home.admin.spells.spells'), route('admin.spells'));
});
Breadcrumbs::for('admin.spell.edit', static function (Generator $trail, ?Spell $spell) {
    $trail->parent('admin.spell.list');
    if ($spell === null) {
        $trail->push(__('breadcrumbs.home.admin.spells.new_spell'), route('admin.spell.new'));
    } else {
        $trail->push(__('breadcrumbs.home.admin.spells.edit_spell'), route('admin.spell.edit', $spell));
    }
});

// Users
Breadcrumbs::for('admin.user.list', static function (Generator $trail) {
    $trail->parent('admin');
    $trail->push(__('breadcrumbs.home.admin.users.users'), route('admin.users'));
});

// User reports
Breadcrumbs::for('admin.userreport.list', static function (Generator $trail) {
    $trail->parent('admin');
    $trail->push(__('breadcrumbs.home.admin.user_reports.user_reports'), route('admin.userreports'));
});

/**
 * Compendium
 */
Breadcrumbs::for('compendium.npc.index', static function (Generator $trail) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.compendium.npc'), route('npc.compendium.index.dungeon', ['dungeon' => Dungeon::getUserOrDefaultDungeon(Auth::user())]));
});

Breadcrumbs::for('compendium.npc.show', static function (Generator $trail, Npc $npc) {
    $trail->parent('compendium.npc.index');
    $trail->push(__('breadcrumbs.home.compendium.npc_show', ['name' => __($npc->name)]), route('npc.compendium.show', $npc));
});

Breadcrumbs::for('compendium.spell.index', static function (Generator $trail) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.compendium.spell'), route('spell.compendium.index.dungeon', ['dungeon' => Dungeon::getUserOrDefaultDungeon(Auth::user())]));
});

Breadcrumbs::for('compendium.spell.show', static function (Generator $trail, Spell $spell) {
    $trail->parent('compendium.spell.index');
    $trail->push(__('breadcrumbs.home.compendium.spell_show', ['name' => $spell->getTranslatedName()]), route('spell.compendium.show', $spell));
});

Breadcrumbs::for('compendium.activity.index', static function (Generator $trail, Dungeon $dungeon) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.compendium.activity'), route('compendium.activity.index'));
    $trail->push(__($dungeon->name), route('compendium.activity', $dungeon));
});

Breadcrumbs::for('compendium.activity.day', static function (Generator $trail, Dungeon $dungeon, Carbon $date) {
    $trail->parent('compendium.activity.index', $dungeon);
    $trail->push(__('breadcrumbs.home.compendium.activity_day', ['date' => $date->format('F j, Y')]), route('compendium.activity.day', ['dungeon' => $dungeon, 'date' => $date->format('Y-m-d')]));
});

Breadcrumbs::for('compendium.tuning.index', static function (Generator $trail) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.compendium.tuning'), route('compendium.tuning.index'));
});

Breadcrumbs::for('compendium.tuning', static function (Generator $trail, Dungeon $dungeon) {
    $trail->parent('compendium.tuning.index');
    $trail->push(__($dungeon->name), route('compendium.tuning', $dungeon));
});

Breadcrumbs::for('compendium.class.index', static function (Generator $trail) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.compendium.class'), route('compendium.class.index'));
});

Breadcrumbs::for('compendium.class.show', static function (Generator $trail, CharacterClass $characterClass, Dungeon $dungeon) {
    $trail->parent('compendium.class.index');
    $trail->push(__($characterClass->name), route('compendium.class.show.dungeon', [
        'characterClass' => $characterClass,
        'dungeon'        => $dungeon,
    ]));
    $trail->push(__($dungeon->name));
});

/**
 * Translation suggestions
 */
Breadcrumbs::for('translate.index', static function (Generator $trail) {
    $trail->parent('home');
    $trail->push(__('breadcrumbs.home.translate'), route('translate.index'));
});

Breadcrumbs::for('translate.locale', static function (Generator $trail, string $locale, string $localeName) {
    $trail->parent('translate.index');
    $trail->push($localeName, route('translate.locale', ['locale' => $locale]));
});

Breadcrumbs::for('translate.group', static function (Generator $trail, string $locale, string $localeName, string $group) {
    $trail->parent('translate.locale', $locale, $localeName);
    $trail->push($group, route('translate.group', ['locale' => $locale, 'group' => $group]));
});
