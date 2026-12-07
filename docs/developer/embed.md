# Route embedding options

If you're embedding a route on your website, you have a few options available to customize the appearance/behavior of
Keystone.guru.

## Usage

https://keystone.guru/abcd1234/embed?showPulls=1&pullsDefaultState=0 etc.

You can also test out the embed options by visiting https://keystone.guru/embed/abcd1234, where `abcd1234` is the
route's public key.

## Reference

| Name                  | Type                 | Default              | Description                                                                                                                                                                                                                                                                                                                                                                             |
|-----------------------|----------------------|----------------------|-----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| locale                | **string**           | `en_US`              | One of `en_US`, `de_DE`, `es_ES`, `es_MX`, `fr_FR`, `it_IT`, `ko_KR`, `pt_BR`, `ru_RU`, `uk_UA`.                                                                                                                                                                                                                                                                                        |
| style                 | **string**           | `regular`            | `compact` or `regular`. `compact` aims to keep the header one row thick, `regular` keeps it two rows thick.                                                                                                                                                                                                                                                                             |
| pullsDefaultState     | **boolean\|integer** | `0`                  | `0` or `1`. When `1`, the pulls sidebar will be shown upon page load. When `0`, the pulls sidebar will be hidden upon page load. If not passed, the pulls sidebar will be hidden from view. If a value greater than 1 is passed, the pulls sidebar will be hidden by default, unless the width of the map is greater than this value, after which the sidebar will be shown by default. |
| pullsHideOnMove       | **boolean**          | `0`                  | `0` or `1`. When `1`, the pulls sidebar will automatically hide if the user moves the map around. When `0`, the pulls sidebar will always remain open. By default the pulls sidebar will remain open on desktop, and automatically hide when a mobile device is detected.                                                                                                               |
| headerBackgroundColor | **string\|null**     | `null`               | Header background color (such as `#FF0000`). If not passed, a background image for the dungeon itself will be loaded instead.                                                                                                                                                                                                                                                           |
| mapFacadeStyle        | **string\|null**     | `null`               | Map facade style. Can be `split_floors` (Blizzard floor style) or `facade` (for MDT-style combined floors, if the dungeon supports it).                                                                                                                                                                                                                                                 |
| mapBackgroundColor    | **string\|null**     | Color based on theme | Map background color (such as `#FF0000`).                                                                                                                                                                                                                                                                                                                                               |
| showEnemyInfo         | **boolean**          | `0`                  | `0` or `1`. When `1`, when the user performs a mouseover on an enemy, the enemy info pane will be shown. When `0`, the enemy info pane will not be shown.                                                                                                                                                                                                                               |
| showPulls             | **boolean**          | `1`                  | `0` or `1`. When `1`, will allow the display of the pulls sidebar. If not passed, the pulls sidebar will be available.                                                                                                                                                                                                                                                                  |
| showEnemyForces       | **boolean**          | `1`                  | `0` or `1`. When `1`, shows enemy forces of the current route.                                                                                                                                                                                                                                                                                                                          |
| showAffixes           | **boolean**          | `0`                  | `0` or `1`. When `1`, the most relevant affixes for the dungeon will be shown (based on the current affix week for the route's dungeon).                                                                                                                                                                                                                                                |
| lat                   | **float**            | `null`               | Any floating point number. When passed, the map will pan to this latitude on page load (find the latitude/longitude from the Share dialog when viewing a route).                                                                                                                                                                                                                        |
| lng                   | **float**            | `null`               | Any floating point number. When passed, the map will pan to this longitude on page load (find the latitude/longitude from the Share dialog when viewing a route).                                                                                                                                                                                                                       |
| z                     | **float**            | `null`               | Any floating point number between `1` and `5`. When passed, the map will zoom to this magnification on page load (find the zoom from the Share dialog when viewing a route).                                                                                                                                                                                                            |

### Regular embed reference

| Name      | Type        | Default | Description                                        |
|-----------|-------------|---------|----------------------------------------------------|
| showTitle | **boolean** | `1`     | `1` to show the title of the route, `0` to hide it |

### Compact embed reference

No additional properties for compact embeds.

## Comparing several routes

Several routes of one dungeon can be embedded on one map. Each route is drawn in its own colour, with a legend to
switch routes on and off:

https://keystone.guru/compare/tazavesh-streets-of-wonder/abcd1234,efgh5678/embed?style=compact&showLegend=1

`abcd1234,efgh5678` are the public keys of 2 to 5 distinct routes, separated by commas. They must all exist, be on the
dungeon in the URL and on the same mapping version, else the embed answers `422` with a page naming the offending route
by its position in the URL. Every route must be embeddable: a route that is not published, or a temporary (sandbox)
route, gets a `403`, checked before anything else. Append `/{floorIndex}` after
`embed` to open the embed on a floor other than the dungeon's default one.

### Compare embed reference

| Name                  | Type             | Default              | Description                                                                                                                                                                  |
|-----------------------|------------------|----------------------|------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| locale                | **string**       | `en_US`              | As for the route embed.                                                                                                                                                      |
| style                 | **string**       | `regular`            | `compact` or `regular`. `compact` keeps the header one row thick and shows the legend as a strip of chips; `regular` shows a two-row header and a legend with a row per route. |
| headerBackgroundColor | **string\|null** | `null`               | As for the route embed.                                                                                                                                                      |
| mapFacadeStyle        | **string\|null** | `null`               | As for the route embed.                                                                                                                                                      |
| mapBackgroundColor    | **string\|null** | Color based on theme | As for the route embed.                                                                                                                                                      |
| showEnemyInfo         | **boolean**      | `0`                  | As for the route embed.                                                                                                                                                      |
| showLegend            | **boolean**      | `1`                  | `0` or `1`. When `0`, the embed shows no legend; switch routes on and off with the postMessage API below.                                                                   |
| showDifferences       | **boolean**      | `0`                  | `0` or `1`. When `1`, enemies that every shown route pulls get a grey ring, so the ones only some routes pull stand out.                                                     |
| hidden                | **string\|null** | `null`               | Public keys of routes that start switched off, separated by commas.                                                                                                          |
| lat, lng, z           | **float**        | `null`               | As for the route embed.                                                                                                                                                      |

## postMessage API

The page that embeds a route can talk to it with `window.postMessage`. Messages are only processed when they come from
a page on `localhost`, `keystone.guru`, `raider.io` or `raiderio.dev` (or a subdomain of one of those); messages from
any other origin are ignored and get no reply.

Every message is an object with a `function` key naming what to do, and an optional `requestId` of your choosing that
the reply echoes unchanged. Replies go to the sending window, targeted at its origin. A `function` the embed does not
know is answered with `{function: 'error', requestId, error: 'Unknown function'}`.

```js
window.addEventListener('message', (event) => {
    if (event.origin !== 'https://keystone.guru') {
        return;
    }

    console.log(event.data.function, event.data);
});

iframe.contentWindow.postMessage({function: 'getRoutes', requestId: 1}, 'https://keystone.guru');
```

`getMdtString` works on every route embed, see the [heatmap embed](./embed_heatmap.md#getmdtstring) for its reply. The
functions below only exist on the compare embed.

### getMdtString on the compare embed

Takes the `publicKey` of the route whose MDT import string you want. The reply is as on a route embed, plus the route's
`publicKey`. A missing or unknown `publicKey` gets `{function: 'error', requestId, error: 'Unknown route'}`.

```js
iframe.contentWindow.postMessage({function: 'getMdtString', requestId: 2, publicKey: 'abcd1234'}, 'https://keystone.guru');
// -> {function: 'mdtString', requestId: 2, publicKey: 'abcd1234', mdtString: '...'}
```

### getRoutes

Replies `routes` with every route on the map, in the legend's order:

```js
iframe.contentWindow.postMessage({function: 'getRoutes', requestId: 3}, 'https://keystone.guru');
// -> {
//     function: 'routes',
//     requestId: 3,
//     routes: [
//         {publicKey: 'abcd1234', title: 'Fast route', author: 'Wotuu', color: '#56B4E9', visible: true, pulls: 14, enemyForces: 326},
//         {publicKey: 'efgh5678', title: 'Safe route', author: null, color: '#F0E442', visible: false, pulls: 18, enemyForces: 331},
//     ],
//     differences: false,
//     emphasis: null,
// }
```

| Key         | Type             | Description                                                                   |
|-------------|------------------|-------------------------------------------------------------------------------|
| routes      | **object[]**     | One per route, see below.                                                     |
| differences | **boolean**      | Whether the differences were asked for, see `setDifferences`.                 |
| emphasis    | **string\|null** | The public key of the emphasised route, see `setRouteEmphasis`.               |

| Route key   | Type             | Description                                                                   |
|-------------|------------------|-------------------------------------------------------------------------------|
| publicKey   | **string**       | The route's public key.                                                       |
| title       | **string**       | The route's title.                                                            |
| author      | **string\|null** | The name of the route's author, `null` when it has none.                      |
| color       | **string**       | The colour the route is drawn in, as `#rrggbb`. It does not change.           |
| visible     | **boolean**      | Whether the route is switched on.                                             |
| pulls       | **integer**      | The number of pulls in the route.                                             |
| enemyForces | **integer**      | The route's enemy forces.                                                     |

### setRouteVisibility

Switches one route on or off, then replies `routes` as `getRoutes` does.

```js
iframe.contentWindow.postMessage({function: 'setRouteVisibility', requestId: 4, publicKey: 'efgh5678', visible: true}, 'https://keystone.guru');
```

An unknown `publicKey` gets the error `Unknown route`; a `visible` that is not a boolean gets `visible must be a boolean`.

### setRouteEmphasis

Emphasises one route, so the others recede, or none with `publicKey: null`. Then replies `routes` as `getRoutes` does.
Hovering a route in the embed's own legend changes the emphasis too.

```js
iframe.contentWindow.postMessage({function: 'setRouteEmphasis', requestId: 5, publicKey: 'abcd1234'}, 'https://keystone.guru');
```

An unknown `publicKey` gets the error `Unknown route`.

### setDifferences

Gives the enemies every shown route pulls a grey ring, or stops doing so, as `showDifferences` does. Then replies
`routes` as `getRoutes` does. The rings only change while two or more routes are switched on.

```js
iframe.contentWindow.postMessage({function: 'setDifferences', requestId: 6, enabled: true}, 'https://keystone.guru');
```

An `enabled` that is not a boolean gets the error `enabled must be a boolean`.

### routeVisibilityChanged

Posted by the embed, unasked, when the user switches a route on or off inside it, so a legend on your page can follow:

```js
// -> {function: 'routeVisibilityChanged', publicKey: 'efgh5678', visible: true}
```

It goes to the origin of the last valid message the embed received. Before your page has sent one, it goes to your
page's origin when the browser passes it on as the referrer and it is one of the origins above; otherwise it is not
sent. Send `getRoutes` once the embed has loaded to be sure to receive it. Switching a route with `setRouteVisibility`
does not post it: the `routes` reply already says so.
