# The map JavaScript

This page explains how the dungeon map works in the browser. It is written for someone who has to add a new kind of map object or a new page with a map on it. It covers the architecture and how an object gets from the server onto the map and back. The step-by-step checklists live in skills under `.claude/skills/`, and this page links to them instead of repeating them.

All paths are relative to the repository root. Most of the code lives in `resources/assets/js/custom/`.

| Skill | Use it for |
|---|---|
| `new-map-view` | Building a page that shows a map: Blade structure, `$show` controls, `hiddenMapObjectGroups`, facade floor pitfalls |
| `javascript-in-blade-files` | Inline Code classes (`resources/assets/js/custom/inline/`) |
| `ajax-map-editor-crud` | Server-side save and delete endpoints, FormRequests, broadcast events, presence channels |
| `mapping-versioned-models` | Models that carry a `mapping_version_id` |
| `seeder-load` / `seeder-save` | Getting mapping data into and out of `database/seeders/dungeondata/` |
| `echo-development` | Laravel Reverb and Echo in general |
| `heatmap-javascript` / `heatmap-functionality` | The heatmap plugin and heatmap-style overlays |

## The big picture

```
Blade page (e.g. dungeonroute/edit.blade.php)
 └── common/maps/map.blade.php
      ├── <script> mapContextStaticData / mapContextDungeonData / mapContextMappingVersionData
      ├── common/general/statemanager.blade.php    → StateManager, getState(), the map context
      └── inline 'common/maps/map'                 → CommonMapsMap
                                                       └── DungeonMap (or AdminDungeonMap)
                                                            ├── L.map (Leaflet)
                                                            ├── MapObjectGroupManager
                                                            │    └── one MapObjectGroup per MAP_OBJECT_GROUP_* name
                                                            │         └── MapObjects (models) ── each has a *Visual
                                                            ├── MapState (null, or what a click currently does)
                                                            ├── MapControls (UI drawn on the map)
                                                            ├── MapPlugins (pather, heat, facade floor navigation)
                                                            ├── EnemyVisualManager, EnemyForcesManager
                                                            └── LiveSessionStateManager (live sessions only)
StateManager ── EchoHandler (when Echo is on) ── presence channel of the map context
```

There is a single `DungeonMap` on a page. Code reaches it, and almost everything else, through `getState()`. That function returns the page's `StateManager`. Its getters include `getDungeonMap()`, `getMapContext()`, `getCurrentFloor()` and `getEchoHandler()`.

## Booting a map page

### Bundles and script tags

`resources/views/layouts/app.blade.php` loads the bundles in this order:

1. `js/app-{version}.js` is an esbuild bundle of `resources/assets/js/app.ts`. It puts jQuery, Leaflet, leaflet-draw, Handlebars and the other npm libraries on `window`.
2. `js/lang-{locale}-{version}.js` holds the translations that `lang.get('js.…')` reads.
3. `js/custom-modules-{version}.js` is our own code: the ES modules under `resources/assets/js/custom/`, bundled by esbuild from `custom/modules.ts` (see [Modules](#modules)).
4. `js/handlebars-{version}.js` holds the precompiled Handlebars templates on `Handlebars.templates`.
5. `js/lib-{version}.js` holds the vendored scripts under `resources/assets/lib/` (leaflet-heat and the Wowhead tooltips).
6. The page's `@yield('scripts')`.

`npm run development` builds the bundles through `scripts/build/build.mjs`. The project does not use Vite.

### The map context

`resources/views/common/maps/map.blade.php` adds three data scripts. They define the globals `mapContextStaticData`, `mapContextDungeonData` and `mapContextMappingVersionData`. Locally they are served from the `js.mapcontext.*` routes (`App\Http\Controllers\Javascript\JavascriptController`). Everywhere else they are precompiled assets under `mapcontext/`. `resources/views/common/general/statemanager.blade.php` then merges these three with the page's own `MapContext*::toArray()` and passes the result to `StateManager.setMapContext()`. That method picks the JavaScript map context class from the `type` field:

| JavaScript class (`mapcontext/`) | PHP class (`app/Logic/MapContext/Map/`) | Pages |
|---|---|---|
| `MapContextDungeonRoute` | `MapContextDungeonRoute` | Route edit, view, embed, preview, present |
| `MapContextLiveSession` (extends `MapContextDungeonRoute`) | `MapContextLiveSession` | Live session |
| `MapContextMappingVersionEdit` (extends `MapContextMappingVersion`) | `MapContextMappingVersionEdit` | Mapping editor (`admin/floor/mapping.blade.php`) |
| `MapContextDungeonExplore` (extends `MapContextMappingVersion`) | `MapContextDungeonExplore` | Explore, heatmap, admin tool maps |
| `MapContextDungeonRouteSearch` (extends `MapContextDungeonExplore`) | `MapContextDungeonRouteSearch` | Route search |
| `MapContextDungeonRouteCompare` (extends `MapContextDungeonExplore`) | `MapContextDungeonRouteCompare` | Compare and compare embed |

The map context is read-only data: the dungeon and its floors, the mapping (enemies, packs, patrols, map icons, ...), static lists (map icon types, spells, classes) and, for a route, its pulls, paths, brushlines, arrows and map icons. A `MapObjectGroup` reads its raw objects from the map context, for example `getState().getMapContext().getEnemyPacks()`.

`StateManager.isMapAdmin()` is true only for `MapContextMappingVersionEdit`. Code uses it to decide between the admin and the normal classes.

### From inline code to a drawn map

The map is started by the Inline Code system (`javascript-in-blade-files` skill):

1. `common/maps/map.blade.php` includes the inline path `common/maps/map` and passes the map options (`edit`, `embed`, `hiddenMapObjectGroups`, `showControls`, `canvasEnemyRenderer`, `floorId`, ...). `InlineManager` turns the path into the class name `CommonMapsMap` (`inline/common/maps/map.ts`), creates it on `DOMContentLoaded` and calls `activate()`.
2. `CommonMapsMap._initDungeonMap()` creates an `AdminDungeonMap` when `isMapAdmin()`, and a `DungeonMap` otherwise. The constructor registers itself with `StateManager.setDungeonMap()`. That call applies the defaults from the options, sets the floor and, when Echo is on, creates and connects the `EchoHandler`. The constructor then creates the `MapObjectGroupManager`, the managers and the plugins, and the Leaflet map.
3. `_initDungeonMap()` calls `DungeonMap.refreshLeafletMap()`. That adds the floor's tile layer, signals `map:refresh` (the groups load their objects on the first refresh, see below) and adds the map controls.
4. Sidebar and control inline classes list `common/maps/map` in their `dependencies`, so they are activated only once the map exists.

A floor change goes through the same path. `StateManager.setFloorId()` signals `floorid:changed`, and `DungeonMap` calls `refreshLeafletMap(false, center, zoom)`.

## Modules

Every file under `resources/assets/js/custom/` is an ES module. `scripts/build/modules.mjs` bundles them with esbuild, starting from `custom/modules.ts`, into one IIFE script, so the bundle runs synchronously in document order. A new file is in the bundle once another file imports it; `scripts/build/modules.test.mjs` fails when a file under `custom/` is not reached from `modules.ts`.

- jQuery, Leaflet and Handlebars stay window globals from `app.js`. Never `import` them: a second copy would register its plugins on the wrong instance, and the build fails on any input outside `custom/`.
- A file imports what it uses at load time: the class it `extends` and anything its top-level statements touch, such as `L.Draw.MapIcon = L.Draw.Marker.extend({options: {icon: LeafletIconUnknown}})` in `models/mapicon.ts`. Names used only inside methods may stay bare: `custom/legacyglobals.ts` puts every export on `window`, and `types/legacy-globals.d.ts` declares them for `tsc`. A new module is listed in both; `modules.test.mjs` checks that they match.
- Blade reaches `custom/` only through `custom/windowexports.ts` and the inline registry (`custom/inline/inlineregistry.ts`). `scripts/build/inline-registry.mjs` fails the build when a Blade file includes an inline path that is missing from the registry, and `inline-registry.test.mjs` fails when Blade script code uses a `custom/` name that is missing from `windowexports.ts`.
- Every inline class names the option keys it reads in its `declare options: ...` type. `scripts/build/inline-options.test.mjs` compares those types with the `options` array of every `@include('common.general.inline', ...)`: it fails on a needed key that a view does not send, a key that no view sends, and a key that the class does not name. It reads the keys from the Blade source, so build the array in the same view, as an array literal, `array_merge()` or a ternary of those. Keys inside nested arrays and the types of the values are not checked.

There is a second order that matters at run time: `MAP_OBJECT_GROUP_NAMES` in `constants.ts`. The manager creates the groups in that order, and a group's constructor can only find groups that come before it through `getByName()` (the comments in the list say which groups depend on which). The page's `hiddenMapObjectGroups` option removes names from this list. `MAP_OBJECT_GROUP_WALK_GRAPH` is also removed when the page has no `walkGraphLayerStyle`.

## Building blocks

### Signalable

Almost every class extends `Signalable` (`signalable.ts`). Listeners call `register(name, listener, fn)` and `unregister(name, listener)`. The class itself calls `signal(name, data)`. A listener receives `{name, context, data}`, where `context` is the object that sent the signal. Signal names are plain strings like `object:changed` or `map:refresh`. You can find every listener of a signal by grepping for its name.

Always unregister in `cleanup()`. A signal sent to a listener that has been cleaned up logs a console error.

### DungeonMap

`dungeonmap.ts`, plus `admin/admindungeonmap.ts` for the mapping editor. It owns:

- `leafletMap` (`L.map` with `L.CRS.Simple`) and `mapTileLayer` (`MapTileLayer`).
- `drawnLayers` and `editableLayers`, two `L.FeatureGroup`s that are rebuilt on every refresh. leaflet-draw's edit and delete toolbar works on `editableLayers`.
- `mapObjectGroupManager`, `mapObjects` (a flat list of every loaded `MapObject`), `mapControls`, `mapPlugins` (`pluginPather`, `pluginHeat` and `pluginFacadeFloorNavigation`), `mapState`, `hotkeys` (`Hotkeys`), `enemyVisualManager`, `enemyForcesManager`, `liveSessionStateManager` and `routeOverlayManager`. A page that draws other routes over the map (search, compare) sets `routeOverlayManager`.

Signals it sends:

| Signal | When |
|---|---|
| `map:beforerefresh` | At the start of `refreshLeafletMap()`. Groups hide their objects. |
| `map:refresh` | From `redrawMapContents()`. The manager loads the groups the first time, then calls `update()` on each. |
| `map:mapobjectgroupsloaded` | Once, after every group has loaded. Code that needs objects waits for this. |
| `map:mapstatechanged` | `{previousMapState, newMapState}` from `setMapState()` |

It also turns leaflet-draw events into model calls. `draw:created` looks up the group by `event.layerType` and calls `onNewLayerCreated(layer)` and then `save()`. A new pull is the exception and goes through `AddKillZoneMapState`. `draw:edited` calls `setSynced(false)` and then `save()` on every edited object. `draw:deleted` calls `delete()`. The edit and delete toolbars put the map into `EditMapState` and `DeleteMapState`.

### MapObjectGroupManager and MapObjectGroup

`MapObjectGroupManager` (`mapobjectgroups/mapobjectgroupmanager.ts`) creates one group per name in the filtered `MAP_OBJECT_GROUP_NAMES`. It also passes each group its `editable` flag: mapping groups are editable for admins, route groups for everyone except admins, and map icons always. Use the named getters (`getEnemyMapObjectGroup()`, `getKillZoneMapObjectGroup()`, ...) when you know the group, and `getByName()` when you do not. All of them return `null` when the page hid the group.

A `MapObjectGroup` (`mapobjectgroups/mapobjectgroup.ts`) holds the objects of one or more names (`MAP_OBJECT_GROUP_MAPICON_AWAKENED_OBELISK` shares the map icon group). It also holds a Leaflet `layerGroup` on the pane from `_getMapPane()`. A subclass implements:

- `_getRawObjects()`: the server JSON for this group, read from the map context.
- `_createLayer(remoteMapObject)`: the Leaflet layer for one object. `PolylineMapObjectGroup` and `PolygonMapObjectGroup` already do this for shapes.
- `_createMapObject(layer, options)`: the model. This is where `getState().isMapAdmin()` picks the `Admin*` subclass (`admin/`) over the normal model, and where the context picks `LiveSessionEnemy` or `SearchEnemy` over `Enemy`.
- Optionally `_getOptions(remoteMapObject)` (for example the `mapIconType` of a map icon), `_updateMapObject()` and `isCanvasRendered()`.

The group passes on the signals of its objects as `object:add`, `object:changed`, `object:deleted`, `save:beforesend`, `save:success`, `delete:success`, `object:layerchanged` and `mapobject:shown`/`mapobject:hidden`. Its own visibility is signalled as `visibility:changed`. `DungeonMap` listens to these to keep `drawnLayers`, `editableLayers` and `mapObjects` correct.

Two groups do not hold editable objects in the usual way. `WalkGraphMapObjectGroup` holds no map objects and draws a fetched walk graph on one canvas. `PlayerPositionMapObjectGroup` and `UserMousePositionMapObjectGroup` hold transient markers.

### MapObject and Attribute

`MapObject` (`models/mapobject.js`) is the base model. `VersionableMapObject` adds `mapping_version_id` and the `mappingVersion/{id}/` URL prefix. The two important members:

- `_getAttributes()` returns `Attribute`s (`models/attribute.js`). This one list drives everything about the object's data. `loadRemoteMapObject()` copies only the declared attributes from the server JSON. The edit popup (`_getPopupHtml()` and `_popupSubmitClicked()`) shows the attributes that can be edited. `getSaveData()` sends the attributes that can be saved. A field that is not declared as an attribute never reaches the model and is never saved.
- `options` passed to the constructor: `name` (popup ids and translation keys), `route_suffix` (the URL segment, defaults to `name`), `has_route_model_binding` (PUT to `/{id}` for an update instead of POST), `ignore_mapping_version_suffix`, and optional `save_url` and `delete_url`.

Signals an object sends: `object:initialized` (after the first `loadRemoteMapObject()`), `object:changed` (from `setSynced(true)`), `object:deleted`, `shown`/`hidden`, `save:beforesend`/`save:success`/`save:error`/`save:complete`, `delete:success` and `property:changed`.

`shouldBeVisible()` decides whether an object belongs on the map right now. It checks the floor, and for non-admins also teeming, the seasonal index and faction. Override it rather than hiding layers yourself.

## Models and visuals

Each map model has a separate visual class that draws it. The model (`models/`) keeps the state and the behaviour: attributes, save and delete, selection, what a click means. Its `visual` draws it: styling, icons, tooltips and labels, extra layers. The visual also binds the layer's clicks and hovers to named methods on the model. `KillZoneVisual` was split out of `KillZone` in #3585. #6049 (PR #6113) did the same for every other model, and `enemyvisuals/` was already separate.

A visual is a plain class that takes `(map, owner, options)`. It reads its model only through an *owner contract*, a short list of methods documented as a `@typedef` at the top of the visual's file. Examples are `PolylineVisualOwner`, `IconVisualOwner` and `KillZoneVisualOwner`. That contract is what lets the route overlay draw pulls with `KillZoneVisual` without a `KillZone` behind them. Most models create their visual in the constructor through an overridable `_createVisual(map)`. `Enemy` is the exception: it creates its `EnemyVisual` in `loadRemoteMapObject()`, once it has its layer and data.

| Model | Visual | Folder |
|---|---|---|
| `Polyline`, `Path`, `Arrow`, `Brushline`, `KillZonePath` | `PolylineVisual` (`Path` and `Arrow` pass a `decorator` option) | `polylinevisuals/` |
| `HullPolyline`, `MountableArea` | `HullPolylineVisual` | `polylinevisuals/` |
| `EnemyPack` | `EnemyPackVisual` | `polylinevisuals/` |
| `EnemyPatrol` | `EnemyPatrolVisual` | `polylinevisuals/` |
| `Icon`, `MapIcon` | `IconVisual` | `iconvisuals/` |
| `MapIconAwakenedObelisk` | `MapIconAwakenedObeliskVisual` | `iconvisuals/` |
| `DungeonFloorSwitchMarker` | `DungeonFloorSwitchMarkerVisual` | `iconvisuals/` |
| `DungeonTransport` | `DungeonTransportVisual` | `iconvisuals/` |
| `DungeonStart` | `DungeonStartVisual` | `iconvisuals/` |
| `PlayerPosition`, `UserMousePosition` | `PlayerPositionVisual`, `UserMousePositionVisual` | `iconvisuals/` |
| `KillZone` | `KillZoneVisual` (geometry from `KillZoneGeometry.getPoints()`) | `killzonevisuals/` |
| `LiveSessionKillZone` | `LiveSessionKillZoneVisual` | `killzonevisuals/` |
| `EnemyForcesCheckpoint` | `EnemyForcesCheckpointVisual` | `enemyvisuals/` |
| `Enemy` | `EnemyVisual` | `enemyvisuals/` |

A few things stay in `models/`. These are the `L.Draw.*` handlers (the tools that place a new object), the `L.drawLocal` strings, and the marker constants at the top of `enemy.js`.

When a model needs new drawing, add it to the visual and, if the visual needs more from the model, add a method to the owner contract. Do not draw from the model.

### The enemy's two renderers

Enemies are drawn in one of two ways. This is intentional and both are kept.

- **DOM markers.** Each enemy is an `L.Marker` with a `divIcon`. `EnemyVisual` fills the icon from the Handlebars template `map_enemy_visual_template`, with an `EnemyVisualMain*` class for the chosen display type and `EnemyVisualModifier*` badges (raid marker, truesight, teeming). This mode is used on edit pages and in the mapping editor, because dragging and the edit toolbar need real markers. `EnemyMarkerCuller` takes markers far outside the view out of layout once a map has at least `ENEMY_CULL_MIN_ENEMIES` enemies.
- **Canvas.** All enemies are drawn on one canvas. `EnemyMapObjectGroup` swaps its layer group for an `EnemyCanvasLayerGroup`. The markers still exist (so `hasLayer()`, visibility and the existing callers keep working), but each marker's `EnemyPath` is what goes on the map. `EnemyVisual` passes an appearance to the path with `setAppearance()` instead of rendering HTML. `EnemyCanvasStyleProbe` reads colours and images from the same CSS the DOM icon uses, and `EnemyCanvasSpriteCache` pre-renders them. When UI has to attach to the enemy's DOM (the raid marker radial menu), `EnemyVisual` promotes the enemy to a DOM marker through `EnemyMapObjectGroup.promoteToDomMarker()` and later demotes it with `demoteToCanvas()`.

`EnemyMapObjectGroup.isCanvasRendered()` decides which renderer is used. It is true only when the page passed `canvasEnemyRenderer` and the page is neither in edit mode nor the mapping editor. `map.blade.php` sets `canvasEnemyRenderer` from `canvasEnemyRendererAllowed`. Today the route view, explore view, compare and compare embed pages pass that flag. Any change to how an enemy looks or behaves has to be made in both renderers and checked in the browser on a view page and on an edit page. `RouteOverlayRing` is shared on purpose so that both renderers draw the overlay ring the same way.

### Route overlays

`routeoverlay/` draws other routes read-only over the map (route search, compare). `RouteOverlayManager` gives each route a slot with a colour and dash pattern. `RouteOverlay` draws one route from its map context. Each pull is drawn by a `KillZoneVisual` whose owner is a `RouteOverlayPull` (it implements `KillZoneVisualOwner`). Lines are `RouteOverlayPolyline`s, offset sideways so routes along the same corridor lie side by side. The manager keeps an index of which routes pull each enemy, and each `EnemyVisual` draws the matching `RouteOverlayRing` from it (`refreshRouteOverlayRing()`). An overlay holds no map objects, so it never collides with the ids of the map's own objects and can never be saved. Its paths, brushlines, arrows and map icons still use their own drawing code and not the visuals above.

## Map states

A `MapState` (`mapstate/`) is the current answer to "what does a click do". There is at most one, `DungeonMap.mapState`, and it is changed only through `setMapState()`. That method stops the old state, signals `map:mapstatechanged` and starts the new one. Objects and visuals check `getMapState()` before they react to a click. For example, an enemy click while an `EnemySelection` is active selects the enemy instead of opening it.

| State | Started by |
|---|---|
| `EditMapState`, `DeleteMapState` | leaflet-draw's edit and delete toolbar |
| `AddKillZoneMapState` | Creating a new pull |
| `EditKillZoneEnemySelection` / `ViewKillZoneEnemySelection` | Clicking a pull or an enemy (edit or view) |
| `SelectKillZoneEnemySelectionOverpull` | Marking overpulled enemies in a live session |
| `EnemyPatrolEnemySelection`, `EnemyForcesCheckpointEnemySelection`, `EnemyMultiEditEnemySelection`, `MDTEnemySelection` | Mapping editor tools |
| `DungeonRouteSearchEnemySelection` | Route search enemy filter |
| `RaidMarkerSelectMapState` | The enemy's raid marker menu |
| `AddAwakenedObeliskGatewayMapState` | The Awakened obelisk gateway click |
| `PatherMapState` | `PatherPlugin` |

A state can override `disablesTooltips()`, `shouldWarnUnsavedChanges()` and `shouldRebuildEnemyVisuals()`. A state that shows a transient message uses `getState().addSnackbar()` in `start()` and `removeSnackbar()` in `stop()` (see `ajax-map-editor-crud`).

## Controls, plugins and the sidebar

- **Map controls** (`mapcontrols/`, base class `MapControl`) are UI inside the Leaflet map. `DungeonMap._getMapControls()` decides which ones a page gets, and `_addMapControls()` recreates them on every refresh. Examples are `DrawControls` (the draw toolbar, `AdminDrawControls` in the mapping editor), `EnemyForcesControls`, `EchoControls` and `AdminPanelControls`. `DrawControls._getTools()` lists the draw tools. Each tool names an `L.Draw.*` handler, and that handler's `TYPE` must equal the group name, because `draw:created` finds the group through `event.layerType`.
- **Map plugins** (`mapplugins/`, base class `MapPlugin` with `addToMap()`, `removeFromMap()` and `toggle()`) are third-party layers. Examples are `PatherPlugin`, `HeatPlugin` (explore-type contexts only, see `heatmap-javascript`) and `FacadeFloorNavigationPlugin`. They are added again once the map has a size, after every refresh.
- **The sidebar and page controls** are Blade partials in `resources/views/common/maps/controls/`, enabled through `$show['controls'][...]` in `map.blade.php`. Each has an Inline Code class under `inline/common/maps/`. Examples are `CommonMapsKillZonesSidebar` (the pulls list, with `RowElementKillZone` and `RowElementFloorSwitch`), `CommonMapsDungeonRouteSearchSidebar`, `CommonMapsDungeonRouteCompare` and `CommonMapsHeatmapSearchSidebar`. They talk to the map through `getState().getDungeonMap()` and its group signals. They are not part of the map object tree. The `new-map-view` skill shows how to add one.

## The lifecycle of a map object

1. **Server JSON.** Mapping objects come from `MapContextMappingVersionData` and the `MappingVersion::mapContext*()` methods, with coordinates already converted for the user's facade style. Route objects come from the route's map context. Both end up in the map context described above.
2. **Load.** On the first `map:refresh`, each group's `load()` calls `loadMapObject(raw)` for every entry of `_getRawObjects()`. For an unknown id, `loadMapObject()` calls `_createLayer()`, then `_createMapObject()` (whose constructor creates the visual), then `onLayerInit()`, and registers for the object's signals. For a known id it calls `_updateMapObject()`. In both cases it then calls `loadRemoteMapObject(raw)` (which sends `object:initialized` the first time) and `setSynced(true)` when the id is greater than 0 (which sends `object:changed`).
3. **On the map.** `object:add` reaches `DungeonMap`, which adds the object to `mapObjects`. Each refresh, and each change of teeming, faction, seasonal index or floor, runs `setMapObjectVisibility(object, object.shouldBeVisible())`. That adds the layer to the group's `layerGroup` or removes it, and `DungeonMap` adds it to `drawnLayers` and `editableLayers` (only when the object and group are editable and the page is in edit mode). Canvas-rendered groups skip the two feature groups.
4. **Create.** A draw tool sends `draw:created`, and `DungeonMap` calls `group.onNewLayerCreated(layer)`. That loads `{id: -1}` with the drawn layer. Then `DungeonMap` calls `save()`.
5. **Edit.** You can edit an object three ways: through its popup (`_popupSubmitClicked()` sets the values and calls `save()`), by moving vertices with the edit toolbar (`draw:edited`, then `setSynced(false)` and `save()`), or through code that changes a property and calls `save()` (pull changes from the sidebar, for example).
6. **Save.** `MapObject.save()` sends the AJAX request to `/ajax/{publicKey}/{route_suffix}`. `publicKey` is the route's public key, or `admin` in the mapping editor, so a versioned admin object goes to `/ajax/admin/mappingVersion/{id}/{name}`. The request is a PUT to `/{id}` when the object has an id and `has_route_model_binding` is set, and a POST otherwise. The response goes back through `loadRemoteMapObject()` (a newly created object gets its id this way), then `setSynced(true)` and `save:success`. Responses that arrive out of order are handled by `_saveSequence`, `_getSaveRevision()` and `_getOutdatedSaveResponseToApply()`. The server side is in `ajax-map-editor-crud`.
7. **Broadcast.** When the user is logged in, the controller broadcasts `<type>-changed` on the map context's presence channel. The payload carries the model, `model_data.coordinates` (`facade` and `split_floors`) and the `user`. The server sends the event to the sender too. Each client's handler skips events with its own `user.public_key`, picks the coordinates for its own facade style, and calls `group.loadMapObject(e.model, null, e.user)`. That updates or creates the object and briefly shows the other user's name on it (`_showReceivedFromEcho()`).
8. **Delete.** `MapObject.delete()` POSTs `_method: DELETE` to `/ajax/{publicKey}/{route_suffix}/{id}`. On success, `localDelete()` sends `object:deleted`. The group removes the layer and forgets the object, and `DungeonMap` removes it from its layers and from `mapObjects`. Other clients receive `<type>-deleted` and do the same.

## Echo: who sends what

The `EchoHandler` (`echo/echohandler.ts`) exists only when the page enabled Echo. By default (`map.blade.php`) that is a logged-in user outside sandbox mode. It joins the presence channel from `MapContext.getEchoChannelName()`: `{app.type}-route-edit.{publicKey}`, `{app.type}-live-session.{liveSession}` or `{app.type}-mapping-version-edit.{dungeon}`. It keeps an `EchoUser` per member and registers one handler per message.

| Message | Sent by | Received by |
|---|---|---|
| `path-`, `brushline-`, `arrow-`, `mapicon-`, `killzone-` `changed`/`deleted` | Server, after an AJAX save or delete by a logged-in user | `*ChangedHandler`/`*DeletedHandler` in `echo/messagehandler/listen/models/` |
| `npc-changed` | Server (NPC edits) | `NpcChangedHandler` |
| `user-color-changed` | Server (`ProfileController`) | `UserColorChangedHandler` |
| `livesession-invite`, `-stop`, `-routereplaced`, `-state` | Server (live session controllers and services) | `InviteHandler`, `StopHandler`, `RouteReplacedHandler`, `LiveSessionStateHandler` |
| `mouse-position` | Client whisper, on edit pages only, throttled | `MousePositionHandler` draws the other users' cursors |
| `viewport` | Client whisper, on every `moveend` | `ViewPortHandler`, used to follow another user |

The server also broadcasts changed and deleted events for the mapping models (enemies, packs, patrols, floor switch markers, ...), but no JavaScript handler listens for them. Other admins see those changes only after a reload. To make a type sync live, you need a message class in `echo/message/listen/models/<type>/`, a case in `MessageFactory.create()`, a handler in `echo/messagehandler/listen/models/<type>/` and an entry in the `EchoHandler` constructor's `_handlers`, which imports the handler. The name returned by the PHP `broadcastAs()` and the JavaScript `getName()` is the only link between the server and the client.

### Live sessions

A live session is a route being played. `MapContextLiveSession` brings `LiveSessionEnemy`, `LiveSessionKillZone` (with `LiveSessionKillZoneVisual`, which draws lines to overpulled enemies), `LiveSessionEnemyForcesManager` and `LiveSessionStateManager`. The server broadcasts the session's whole state as `livesession-state`. `LiveSessionStateManager` applies the latest state idempotently: after the groups load, on every broadcast, and on every `presence:subscribed` (a reconnect), because broadcasts sent while disconnected are lost. It does not apply a state while the user is picking overpulled enemies.

## Testing the map JavaScript

Tests are Vitest files next to the source (`*.test.js`), run with `npm test`. `vitest.config.js` uses jsdom and `resources/assets/js/test/setup.js`, which stubs the globals the source expects (`$`, `L`, `lang`, `getState`, `Cookies`) and then imports `custom/legacyglobals.js`, so the bare names resolve the way they do in the browser. A test `import`s the module under test; replace its collaborators with `vi.mock`, a `vi.spyOn` on the imported class, or a seam the class offers (a `_create*()` method). Never `require()` a module under `custom/`: that loads a second copy of it and everything it imports, next to the one the setup put on `globalThis`.

Unit tests cannot show what the map looks like, so check a change to it in a browser (`headless-browser-verify` skill).

## Checklist: adding a map object type

Server side (each item points to its skill):

1. Model, migration, factory and repository (`repository-pattern`). If it is mapping data, also mapping versioning (`mapping-versioned-models`) and seeder load and save (`seeder-load`, `seeder-save`).
2. Put it in the map context payload. For mapping data that is a `MappingVersion::mapContext*()` method, a key in `MapContextMappingVersionData::toArray()`, a `DATA_VERSION` bump (the payload is cached) and facade conversion (see `new-map-view`, "facade conversion rewrites `floor_id`"). For route data it is the route's map context.
3. AJAX controller, FormRequest, routes and broadcast events (`ajax-map-editor-crud`).

Client side:

1. Add a `MAP_OBJECT_GROUP_*` constant in `constants.ts`, and add it to `MAP_OBJECT_GROUP_NAMES` after the groups it depends on. If users can toggle the group, add the `js.<name>_map_object_group_label` translation (`constants.mapobjectgrouplabels.test.js` checks it).
2. Add a getter for the raw objects on the right `MapContext*` class.
3. Add the model in `models/`. Extend `VersionableMapObject` for mapping data, or `Polyline`, `HullPolyline` or `Icon` when the shape fits. Declare every field in `_getAttributes()`, and pass `name`, `route_suffix` and `has_route_model_binding`. Add the `L.Draw.*` handler there if users draw it. Add an `Admin*` subclass under `admin/` if the mapping editor treats it differently.
4. Add the visual. Reuse `PolylineVisual`, `HullPolylineVisual` or `IconVisual` when they fit. Otherwise add a `*Visual` class with an owner `@typedef` and create it in `_createVisual(map)`.
5. Add the group in `mapobjectgroups/` with `_getRawObjects()`, `_createLayer()` and `_createMapObject()`. Register it in `MapObjectGroupManager._createMapObjectGroup()` and add a named getter.
6. Add a draw tool to `DrawControls._getTools()` or `AdminDrawControls`, with a handler `TYPE` equal to the group name.
7. Add translations for every popup attribute (`js.<name>_<attribute>_label`, see `ajax-map-editor-crud`), and for the tool's `js.<name>` and `js.<name>_title`.
8. Import every new file where it is used, and list it in `custom/legacyglobals.ts` and `types/legacy-globals.d.ts` (see [Modules](#modules)).
9. Optionally make it sync live (see [Echo](#echo-who-sends-what)).
10. Add Vitest tests for the model, the visual and the group. Run `npm run development` and check the result in a browser, on each page type that shows the object.

## Checklist: adding a map page

Follow the `new-map-view` skill. In short:

1. Build the PHP map context through `MapContextServiceInterface::createMapContext*()`.
2. Include `common.maps.map` with `$show`, `edit` and `hiddenMapObjectGroups`. Pass `canvasEnemyRendererAllowed` only if the page never edits enemies.
3. Put the page's own UI in a control partial plus an Inline Code class that lists `common/maps/map` in its `dependencies`.
4. Hide the groups the page does not need rather than leaving them empty. A hidden group is never created, so code has to handle `null` from the manager's getters.
5. A new map context type needs a PHP class, a JavaScript class in `mapcontext/` added to the script list after its parent, a branch in `StateManager.setMapContext()`, and a `MAP_CONTEXT_TYPE_*` constant.

## Pitfalls

- A map object's `lat` and `lng` are display coordinates on a fixed 256×384 image. Never measure distances with them. Use `CoordinatesService` (`coordinates/coordinatesservice.js`) to convert to in-game coordinates first.
- On a facade, `floor_id` in the JSON is the facade floor, not the real floor. Use `source_floor_id` where the model registers it (`new-map-view`).
- A field the server adds is invisible on the client until the model declares it in `_getAttributes()`.
- Map state, not ad-hoc flags, decides what a click does. Check `getMapState()` and add a `MapState` for a new mode.
- Never keep a reference to a layer across `map:beforerefresh`. The layer groups are rebuilt on every refresh.
