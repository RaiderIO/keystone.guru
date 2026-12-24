window._ = require('lodash');

/**
 * We'll load jQuery and the Bootstrap jQuery plugin which provides support
 * for JavaScript based Bootstrap features such as modals and tabs. This
 * code may be modified to fit the specific needs of your application.
 */

window.$ = window.jQuery = require('jquery');

window.offsetPolygon = require('offset-polygon').default;

// Bootstrap 5 no longer registers jQuery plugins; expose the API globally because the
// custom/ modules rely on globals (window.bootstrap.Modal etc.).
window.bootstrap = require('bootstrap');

/**
 * Vue is a modern JavaScript library for building interactive web interfaces
 * using reactive data binding and reusable components. Vue's API is clean
 * and simple, leaving you to focus on building your next great project.
 */

// window.Vue = require('vue');

import Echo from 'laravel-echo'
/**
 * Translations coupling from server to client.
 */

import Pusher from 'pusher-js';

// Imported as ESM rather than require()d (#3669): since 1.10.0 the package declares
// "type": "module", so its `require` export condition (dist/pickr.min.js) is parsed as ESM even
// though it contains UMD code - the resulting module has no exports at all and Pickr.create is
// undefined. Only the `import` condition (dist/pickr.min.mjs) exports the class.
import Pickr from '@simonwep/pickr';
import {registerTranslationHelper} from './handlebars-translation-helper.ts';
import {applyLeafletDrawFlatFix} from './leaflet-draw-flat-fix.ts';
import {applyLeafletPatherTouchFix} from './leaflet-pather-touch-fix.ts';
import {applyLeafletTooltipFocusFix} from './leaflet-tooltip-focus-fix.ts';
import {registerLeavingLinks} from './leaving-link.ts';
import {registerNotificationBell} from './notification-bell.ts';
import {withPickrDefaultColorFix} from './pickr-default-color-fix.ts';

window.Pusher = Pusher;

function startLaravelEcho() {
    if (window.LaravelEcho) {
        return window.LaravelEcho;
    }

    if ((getState() as StateManager | false) === false) {
        console.error(`Unable to start Laravel Echo outside of map context!`);
        return null;
    }

    window.LaravelEcho = new Echo({
        broadcaster: 'reverb',
        key: getState().getLaravelEchoAppKey(),
        wsHost: window.location.hostname,
        // Null and the page's port, a string, are both outside laravel-echo's typings
        wsPort: (window.location.protocol === 'https:' ? null : (window.location.port ?? 80)) as any,
        wssPort: 443,
        forceTLS: window.location.protocol === 'https:',
        wsPath: '/reverb',
        enabledTransports: ['ws', 'wss'],
        // disableStats: true,
        // cluster: 'mt1', // Required by pusher-js, even if unused by Reverb
    });

    return window.LaravelEcho;
}

function stopLaravelEcho() {
    if (!window.LaravelEcho) return;
    try {
        window.LaravelEcho.disconnect();
    } catch (e) {
    }
    window.LaravelEcho = null;
    delete (window as {LaravelEcho?: unknown}).LaravelEcho;
}

window.startLaravelEcho = startLaravelEcho;
window.stopLaravelEcho = stopLaravelEcho;

/**
 * We'll load the axios HTTP library which allows us to easily issue requests
 * to our Laravel back-end. This library automatically handles sending the
 * CSRF token as a header based on the value of the "XSRF" token cookie.
 */

window.axios = require('axios');

window.datatables = require('datatables.net');
window.leaflet = require('leaflet');
// Null-guards the raw DOM 'focus' listener leaflet leaks on every unbindTooltip() (#128)
applyLeafletTooltipFocusFix(window.leaflet);
window.leafletdraw = require('leaflet-draw');
applyLeafletDrawFlatFix(window.leaflet);
// window.leafleteditable = require('leaflet-editable');
window.leafletcontextmenu = require('leaflet-contextmenu');
window.edgeBuffer = require('leaflet-edgebuffer');
window.GestureHandling = require('leaflet-gesture-handling');
// window.interpolate = require('color-interpolate');
window.gju = require('geojson-utils');
window.TomSelect = require('tom-select').default;

// Tom Select drives the project's `.selectpicker` selects (#3420); inline scripts call this global
window.refreshSelectPickers = require('./selectpicker.ts').refreshSelectPickers;

window.Handlebars = require('handlebars');
// Self-owned star-rating widget (#3593); replaces the unmaintained jquery-bar-rating plugin
require('./star-rating.ts');
window.polylinedecorator = require('leaflet-polylinedecorator');
// Self-owned thumbnail-carousel widget (#3595); replaces the unmaintained lightslider plugin
require('./thumbnail-carousel.ts');
window.introjs = require('intro.js');
// Self-owned password-strength widget (#3597); replaces the unmaintained password-strength-meter plugin
require('./password-strength.ts');
window.Cookies = require('js-cookie');
window.concaveman = require('concaveman').default; // Concave hull around a set of points
const offsetPolygon = require("offset-polygon");
window.Lang = require('lang.js'); // Javascript translations
window.d3 = require('d3'); // v3.5.14 since Pather uses an out-of-date version
window.Pather = require('leaflet-pather');
applyLeafletPatherTouchFix(window.leaflet);
window.circleMenu = require('zikes-circlemenu');
window.Noty = require('noty');
window.Pickr = withPickrDefaultColorFix(Pickr); // See the ESM import above (#3669)
window.AntPath = require('leaflet-ant-path');
window.Grapick = require('grapick');
window.simplebar = require('simplebar');
window.Draggable = require('@shopify/draggable');
require('bootstrap5-toggle/js/bootstrap5-toggle.jquery.min.js');
// Self-owned noUiSlider-backed range slider (#3596); replaces the unmaintained ion-rangeslider plugin
require('./range-slider.ts');
// Links with a data-leaving-href open keystone.guru's leaving page instead of their destination
registerLeavingLinks(document);
// The header bell fetches its notifications into its dropdown each time it opens
registerNotificationBell(document);

window.axios.defaults.headers.common = {
    'X-Requested-With': 'XMLHttpRequest'
};
// Initialize with empty messages; language bundles (public/js/lang-<locale>-<version>.js)
// will populate messages at runtime via window.lang.setMessages(...)
window.lang = new Lang({messages: {}}) as typeof lang;

registerTranslationHelper(window.Handlebars);

// https://stackoverflow.com/questions/13046401/how-to-set-selected-select-option-in-handlebars-template
window.Handlebars.registerHelper('select', function (this: unknown, value: string, options: Handlebars.HelperOptions) {
    var $el = $('<select />').html(options.fn(this));
    $el.find('[value="' + value + '"]').attr({'selected': 'selected'});
    return $el.html();
});

// https://stackoverflow.com/questions/8853396/logical-operator-in-a-handlebars-js-if-conditional
window.Handlebars.registerHelper('ifCond', function (this: unknown, v1: any, operator: string, v2: any, options: Handlebars.HelperOptions) {
    switch (operator) {
        case '==':
            return (v1 == v2) ? options.fn(this) : options.inverse(this);
        case '===':
            return (v1 === v2) ? options.fn(this) : options.inverse(this);
        case '!=':
            return (v1 != v2) ? options.fn(this) : options.inverse(this);
        case '!==':
            return (v1 !== v2) ? options.fn(this) : options.inverse(this);
        case '<':
            return (v1 < v2) ? options.fn(this) : options.inverse(this);
        case '<=':
            return (v1 <= v2) ? options.fn(this) : options.inverse(this);
        case '>':
            return (v1 > v2) ? options.fn(this) : options.inverse(this);
        case '>=':
            return (v1 >= v2) ? options.fn(this) : options.inverse(this);
        case '&&':
            return (v1 && v2) ? options.fn(this) : options.inverse(this);
        case '||':
            return (v1 || v2) ? options.fn(this) : options.inverse(this);
        default:
            return options.inverse(this);
    }
});
