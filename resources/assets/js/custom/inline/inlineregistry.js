import {AdminNpchealthEdit} from './admin/npchealth/edit.js';
import {AdminToolsCombatlogRundata} from './admin/tools/combatlog/rundata.js';
import {AdminToolsDatabaseOrphanaudit} from './admin/tools/database/orphanaudit.js';
import {AdminToolsDungeonrouteGeneratetestroutes} from './admin/tools/dungeonroute/generatetestroutes.js';
import {AdminToolsNotificationsList} from './admin/tools/notifications/list.js';
import {AdminToolsTelemetry} from './admin/tools/telemetry.js';
import {CollectionView} from './collection/view.js';
import {CommonCollectionAddtocollection} from './common/collection/addtocollection.js';
import {CommonCollectionDetails} from './common/collection/details.js';
import {CommonCollectionPublishroutesconfirm} from './common/collection/publishroutesconfirm.js';
import {CommonCollectionRoutes} from './common/collection/routes.js';
import {CommonDungeonrouteCoverageAffixgroup} from './common/dungeonroute/coverage/affixgroup.js';
import {CommonDungeonrouteCreateDungeondifficultyselect} from './common/dungeonroute/create/dungeondifficultyselect.js';
import {CommonDungeonrouteCreateDungeonstartselect} from './common/dungeonroute/create/dungeonstartselect.js';
import {CommonDungeonroutePicker} from './common/dungeonroute/picker.js';
import {CommonDungeonroutePublish} from './common/dungeonroute/publish.js';
import {CommonDungeonrouteReport} from './common/dungeonroute/report.js';
import {CommonDungeonrouteShare} from './common/dungeonroute/share.js';
import {CommonDungeonrouteSimulate} from './common/dungeonroute/simulate.js';
import {CommonFormsAuthform} from './common/forms/authform.js';
import {CommonFormsCreateroute} from './common/forms/createroute.js';
import {CommonFormsCreateroutetemporary} from './common/forms/createroutetemporary.js';
import {CommonFormsMdtimport} from './common/forms/mdtimport.js';
import {CommonFormsModalswap} from './common/forms/modalswap.js';
import {CommonFormsOrderedselect} from './common/forms/orderedselect.js';
import {CommonFormsPasswordinput} from './common/forms/passwordinput.js';
import {CommonGeneralMenuitemsanchor} from './common/general/menuitemsanchor.js';
import {CommonGeneralSiteheader} from './common/general/siteheader.js';
import {CommonGroupAffixes} from './common/group/affixes.js';
import {CommonGroupComposition} from './common/group/composition.js';
import {CommonMapsCombatlogrouteenemyfailures} from './common/maps/combatlogrouteenemyfailures.js';
import {CommonMapsCombatlogrouteenemyresolutions} from './common/maps/combatlogrouteenemyresolutions.js';
import {CommonMapsCopymdtstring} from './common/maps/copymdtstring.js';
import {CommonMapsDungeonroutecompare} from './common/maps/dungeonroutecompare.js';
import {CommonMapsDungeonroutesearchsidebar} from './common/maps/dungeonroutesearchsidebar.js';
import {CommonMapsEmbedmessageapi} from './common/maps/embedmessageapi.js';
import {CommonMapsEmbedtopbar} from './common/maps/embedtopbar.js';
import {CommonMapsHeatmapsearchsidebar} from './common/maps/heatmapsearchsidebar.js';
import {CommonMapsKillzonessidebar} from './common/maps/killzonessidebar.js';
import {CommonMapsMap} from './common/maps/map.js';
import {CommonMapsRoutelegend} from './common/maps/routelegend.js';
import {CommonModalMappingversion} from './common/modal/mappingversion.js';
import {CommonModalMdtimportoverwrite} from './common/modal/mdtimportoverwrite.js';
import {CommonTagTagmanager} from './common/tag/tagmanager.js';
import {DungeonrouteDiscoverDiscover} from './dungeonroute/discover/discover.js';
import {DungeonrouteDiscoverSearchloadmore} from './dungeonroute/discover/searchloadmore.js';
import {DungeonrouteEdit} from './dungeonroute/edit.js';
import {DungeonrouteLivesession} from './dungeonroute/livesession.js';
import {DungeonrouteTable} from './dungeonroute/table.js';
import {HomeLayout} from './home/layout.js';
import {LayoutsApp} from './layouts/app.js';
import {ModalActive} from './modal/active.js';
import {ModalLazy} from './modal/lazy.js';
import {ProfileEdit} from './profile/edit.js';
import {ProfileEdittabsCreator} from './profile/edittabs/creator.js';
import {ProfileView} from './profile/view.js';
import {TeamEdit} from './team/edit.js';
import {TeamList} from './team/list.js';

/**
 * Every inline code class a Blade template instantiates through `common.general.inline`, keyed by
 * the `path` it passes. scripts/build/inline-registry.mjs fails the build when a Blade path has no
 * entry here, an entry names no inline class, or no Blade file uses an entry any more.
 *
 * @type {Readonly<Record<string, typeof InlineCode>>}
 */
export const INLINE_CODE_CLASSES = Object.freeze({
    'admin/npchealth/edit': AdminNpchealthEdit,
    'admin/tools/combatlog/rundata': AdminToolsCombatlogRundata,
    'admin/tools/database/orphanaudit': AdminToolsDatabaseOrphanaudit,
    'admin/tools/dungeonroute/generatetestroutes': AdminToolsDungeonrouteGeneratetestroutes,
    'admin/tools/notifications/list': AdminToolsNotificationsList,
    'admin/tools/telemetry': AdminToolsTelemetry,
    'collection/view': CollectionView,
    'common/collection/addtocollection': CommonCollectionAddToCollection,
    'common/collection/details': CommonCollectionDetails,
    'common/collection/publishroutesconfirm': CommonCollectionPublishRoutesConfirm,
    'common/collection/routes': CommonCollectionRoutes,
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
    'team/list': TeamList,
});
