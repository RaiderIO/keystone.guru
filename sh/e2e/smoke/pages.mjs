/** The map appends this once its map objects are loaded and its controls are up */
const MAP_LOADED = '#finished_loading';

/**
 * The heatmap's numbers come from Raider.IO; the browser answers the request itself so no run depends on it.
 *
 * @type {import('./monitor.mjs').Stub[]}
 */
export const STUBS = [{
    path: '/ajax/heatmap/data',
    body: {data: [], data_type: 'player_position', weight_max: 0, run_count: 0, grid_size_x: 300, grid_size_y: 200},
}];

/**
 * `name` is the key of the page's path in the fixtures (tests/Browser/SmokeFixtures.php). `selectors` identify the
 * intended page and, where its scripts create any markup, include some of that. The scripts of home, discoverDungeon,
 * npc and spell create none, so on those four only an error shows that a script did not do its work.
 *
 * @type {{name: string, signedIn: boolean, selectors: string[]}[]}
 */
export const PAGES = [
    {name: 'home', signedIn: false, selectors: ['#site_header', '#category_route_list']},
    {name: 'newRoute', signedIn: true, selectors: ['#create_route_tab', '#dungeon_id_select ~ .ts-wrapper']},
    {name: 'discoverDungeon', signedIn: false, selectors: ['.discover']},
    {name: 'search', signedIn: false, selectors: ['#dungeonroute_search_sidebar', MAP_LOADED]},
    {name: 'explore', signedIn: false, selectors: [MAP_LOADED]},
    {name: 'heatmap', signedIn: false, selectors: ['#heatmap_search_sidebar', MAP_LOADED]},
    {name: 'npc', signedIn: false, selectors: ['.compendium_identity_title']},
    {name: 'spell', signedIn: false, selectors: ['.compendium_identity_title']},
    {name: 'routeView', signedIn: false, selectors: ['.map_killzonessidebar_killzone', MAP_LOADED]},
    {name: 'routeEmbed', signedIn: false, selectors: [MAP_LOADED]},
    {name: 'routeEdit', signedIn: true, selectors: ['#killzones_new_pull', '.map_killzonessidebar_killzone', MAP_LOADED]},
    {name: 'compare', signedIn: true, selectors: [MAP_LOADED]},
    {name: 'team', signedIn: true, selectors: ['#team_members_table tbody tr']},
    {name: 'profile', signedIn: true, selectors: ['#profile', '.password-strength__text']},
    {name: 'mapping', signedIn: true, selectors: [MAP_LOADED]},
];
