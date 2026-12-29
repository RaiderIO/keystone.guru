import {AdminDungeonRouteList} from './admin/dungeonroute/list.ts';
import {AdminNpcList} from './admin/npc/list.ts';
import {AdminNpcHealthEdit} from './admin/npchealth/edit.ts';
import {AdminToolsCombatLogRunData} from './admin/tools/combatlog/rundata.ts';
import {AdminToolsDatabaseOrphanAudit} from './admin/tools/database/orphanaudit.ts';
import {AdminToolsDungeonRouteGenerateTestRoutes} from './admin/tools/dungeonroute/generatetestroutes.ts';
import {AdminToolsNotificationsList} from './admin/tools/notifications/list.ts';
import {AdminToolsNpcDuplicateSpells} from './admin/tools/npc/duplicatespells.ts';
import {AdminToolsTelemetry} from './admin/tools/telemetry.ts';
import {AdminUserList} from './admin/user/list.ts';
import {AdminUserReportList} from './admin/userreport/list.ts';
import {CollectionView} from './collection/view.ts';
import {CommonCollectionAddToCollection} from './common/collection/addtocollection.ts';
import {CommonCollectionDetails} from './common/collection/details.ts';
import {CommonCollectionPublishRoutesConfirm} from './common/collection/publishroutesconfirm.ts';
import {CommonCollectionRoutes} from './common/collection/routes.ts';
import {CommonCompendiumTable} from './common/compendium/table.ts';
import {CommonDungeonRouteCoverageAffixGroup} from './common/dungeonroute/coverage/affixgroup.ts';
import {CommonDungeonRouteCreateDungeonDifficultySelect} from './common/dungeonroute/create/dungeondifficultyselect.ts';
import {CommonDungeonRouteCreateDungeonStartSelect} from './common/dungeonroute/create/dungeonstartselect.ts';
import {CommonDungeonRoutePicker} from './common/dungeonroute/picker.ts';
import {CommonDungeonRoutePublish} from './common/dungeonroute/publish.ts';
import {CommonDungeonRouteReport} from './common/dungeonroute/report.ts';
import {CommonDungeonRouteShare} from './common/dungeonroute/share.ts';
import {CommonDungeonRouteSimulate} from './common/dungeonroute/simulate.ts';
import {CommonFormsAuthForm} from './common/forms/authform.ts';
import {CommonFormsCreateRoute} from './common/forms/createroute.ts';
import {CommonFormsCreateRouteTemporary} from './common/forms/createroutetemporary.ts';
import {CommonFormsMdtImport} from './common/forms/mdtimport.ts';
import {CommonFormsModalSwap} from './common/forms/modalswap.ts';
import {CommonFormsOrderedSelect} from './common/forms/orderedselect.ts';
import {CommonFormsPasswordInput} from './common/forms/passwordinput.ts';
import {CommonGeneralMenuItemsAnchor} from './common/general/menuitemsanchor.js';
import {CommonGeneralSiteHeader} from './common/general/siteheader.ts';
import {CommonGroupAffixes} from './common/group/affixes.ts';
import {CommonGroupComposition} from './common/group/composition.ts';
import {CommonHandlebarsAffixGroupsSelect} from './common/handlebars/affixgroupsselect.ts';
import {CommonHandlebarsAffixWeekSelect} from './common/handlebars/affixweekselect.ts';
import {CommonMapsCombatLogRouteEnemyFailures} from './common/maps/combatlogrouteenemyfailures.ts';
import {CommonMapsCombatLogRouteEnemyResolutions} from './common/maps/combatlogrouteenemyresolutions.ts';
import {CommonMapsCopyMdtString} from './common/maps/copymdtstring.ts';
import {CommonMapsDungeonRouteCompare} from './common/maps/dungeonroutecompare.ts';
import {CommonMapsDungeonRouteSearchSidebar} from './common/maps/dungeonroutesearchsidebar.ts';
import {CommonMapsEmbedMessageApi} from './common/maps/embedmessageapi.ts';
import {CommonMapsEmbedTopBar} from './common/maps/embedtopbar.ts';
import {CommonMapsHeatmapSearchSidebar} from './common/maps/heatmapsearchsidebar.ts';
import {CommonMapsKillZonesSidebar} from './common/maps/killzonessidebar.ts';
import {CommonMapsMap} from './common/maps/map.ts';
import {CommonMapsRouteLegend} from './common/maps/routelegend.ts';
import {CommonModalLegal} from './common/modal/legal.ts';
import {CommonModalMappingVersion} from './common/modal/mappingversion.ts';
import {CommonModalMdtImportOverwrite} from './common/modal/mdtimportoverwrite.ts';
import {CommonTagTagManager} from './common/tag/tagmanager.ts';
import {DungeonRouteDiscoverDiscover} from './dungeonroute/discover/discover.ts';
import {DungeonRouteDiscoverSearchLoadMore} from './dungeonroute/discover/searchloadmore.ts';
import {DungeonRouteEdit} from './dungeonroute/edit.ts';
import {DungeonRouteLiveSession} from './dungeonroute/livesession.ts';
import {DungeonRouteTable} from './dungeonroute/table.ts';
import {HomeLayout} from './home/layout.ts';
import {LayoutsApp} from './layouts/app.ts';
import {ModalActive} from './modal/active.ts';
import {ModalLazy} from './modal/lazy.ts';
import {ProfileEdit} from './profile/edit.ts';
import {ProfileEditTabsCreator} from './profile/edittabs/creator.ts';
import {ProfileView} from './profile/view.ts';
import {TeamEdit} from './team/edit.ts';
import {TeamEditTabsLineups} from './team/edittabs/lineups.ts';
import {TeamEditTabsOverview} from './team/edittabs/overview.ts';
import {TeamEditTabsRunSheet} from './team/edittabs/runsheet.ts';
import {TeamList} from './team/list.ts';

/**
 * Every inline code class a Blade template instantiates through `common.general.inline`, keyed by
 * the `path` it passes. scripts/build/inline-registry.mjs fails the build when a Blade path has no
 * entry here, an entry names no inline class, or no Blade file uses an entry any more.
 *
 * @type {Readonly<Record<string, typeof InlineCode>>}
 */
export const INLINE_CODE_CLASSES = Object.freeze({
    'admin/dungeonroute/list': AdminDungeonRouteList,
    'admin/npc/list': AdminNpcList,
    'admin/npchealth/edit': AdminNpcHealthEdit,
    'admin/tools/combatlog/rundata': AdminToolsCombatLogRunData,
    'admin/tools/database/orphanaudit': AdminToolsDatabaseOrphanAudit,
    'admin/tools/dungeonroute/generatetestroutes': AdminToolsDungeonRouteGenerateTestRoutes,
    'admin/tools/notifications/list': AdminToolsNotificationsList,
    'admin/tools/npc/duplicatespells': AdminToolsNpcDuplicateSpells,
    'admin/tools/telemetry': AdminToolsTelemetry,
    'admin/user/list': AdminUserList,
    'admin/userreport/list': AdminUserReportList,
    'collection/view': CollectionView,
    'common/collection/addtocollection': CommonCollectionAddToCollection,
    'common/collection/details': CommonCollectionDetails,
    'common/collection/publishroutesconfirm': CommonCollectionPublishRoutesConfirm,
    'common/collection/routes': CommonCollectionRoutes,
    'common/compendium/table': CommonCompendiumTable,
    'common/dungeonroute/coverage/affixgroup': CommonDungeonRouteCoverageAffixGroup,
    'common/dungeonroute/create/dungeondifficultyselect': CommonDungeonRouteCreateDungeonDifficultySelect,
    'common/dungeonroute/create/dungeonstartselect': CommonDungeonRouteCreateDungeonStartSelect,
    'common/dungeonroute/picker': CommonDungeonRoutePicker,
    'common/dungeonroute/publish': CommonDungeonRoutePublish,
    'common/dungeonroute/report': CommonDungeonRouteReport,
    'common/dungeonroute/share': CommonDungeonRouteShare,
    'common/dungeonroute/simulate': CommonDungeonRouteSimulate,
    'common/forms/authform': CommonFormsAuthForm,
    'common/forms/createroute': CommonFormsCreateRoute,
    'common/forms/createroutetemporary': CommonFormsCreateRouteTemporary,
    'common/forms/mdtimport': CommonFormsMdtImport,
    'common/forms/modalswap': CommonFormsModalSwap,
    'common/forms/orderedselect': CommonFormsOrderedSelect,
    'common/forms/passwordinput': CommonFormsPasswordInput,
    'common/general/menuitemsanchor': CommonGeneralMenuItemsAnchor,
    'common/general/siteheader': CommonGeneralSiteHeader,
    'common/group/affixes': CommonGroupAffixes,
    'common/group/composition': CommonGroupComposition,
    'common/handlebars/affixgroupsselect': CommonHandlebarsAffixGroupsSelect,
    'common/handlebars/affixweekselect': CommonHandlebarsAffixWeekSelect,
    'common/maps/combatlogrouteenemyfailures': CommonMapsCombatLogRouteEnemyFailures,
    'common/maps/combatlogrouteenemyresolutions': CommonMapsCombatLogRouteEnemyResolutions,
    'common/maps/copymdtstring': CommonMapsCopyMdtString,
    'common/maps/dungeonroutecompare': CommonMapsDungeonRouteCompare,
    'common/maps/dungeonroutesearchsidebar': CommonMapsDungeonRouteSearchSidebar,
    'common/maps/embedmessageapi': CommonMapsEmbedMessageApi,
    'common/maps/embedtopbar': CommonMapsEmbedTopBar,
    'common/maps/heatmapsearchsidebar': CommonMapsHeatmapSearchSidebar,
    'common/maps/killzonessidebar': CommonMapsKillZonesSidebar,
    'common/maps/map': CommonMapsMap,
    'common/maps/routelegend': CommonMapsRouteLegend,
    'common/modal/legal': CommonModalLegal,
    'common/modal/mappingversion': CommonModalMappingVersion,
    'common/modal/mdtimportoverwrite': CommonModalMdtImportOverwrite,
    'common/tag/tagmanager': CommonTagTagManager,
    'dungeonroute/discover/discover': DungeonRouteDiscoverDiscover,
    'dungeonroute/discover/searchloadmore': DungeonRouteDiscoverSearchLoadMore,
    'dungeonroute/edit': DungeonRouteEdit,
    'dungeonroute/livesession': DungeonRouteLiveSession,
    'dungeonroute/table': DungeonRouteTable,
    'home/layout': HomeLayout,
    'layouts/app': LayoutsApp,
    'modal/active': ModalActive,
    'modal/lazy': ModalLazy,
    'profile/edit': ProfileEdit,
    'profile/edittabs/creator': ProfileEditTabsCreator,
    'profile/view': ProfileView,
    'team/edit': TeamEdit,
    'team/edittabs/lineups': TeamEditTabsLineups,
    'team/edittabs/overview': TeamEditTabsOverview,
    'team/edittabs/runsheet': TeamEditTabsRunSheet,
    'team/list': TeamList,
});
