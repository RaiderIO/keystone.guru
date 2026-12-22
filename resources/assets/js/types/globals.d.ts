/**
 * Window globals the custom/ modules rely on. jQuery ($, jQuery) and Leaflet (L)
 * come from @types/jquery and @types/leaflet; everything else is declared here.
 */

// Assigned on window by resources/assets/js/bootstrap.js
declare var _: any;
declare var offsetPolygon: typeof import('offset-polygon').default;
declare var bootstrap: any;
declare var Pusher: any;
declare var LaravelEcho: import('laravel-echo').default<any> | null;
declare function startLaravelEcho(): import('laravel-echo').default<any> | null;
declare function stopLaravelEcho(): void;
declare var axios: typeof import('axios').default;
declare var datatables: any;
declare var leaflet: typeof L;
declare var leafletdraw: any;
declare var leafletcontextmenu: any;
declare var edgeBuffer: any;
declare var GestureHandling: any;
declare var gju: any;
declare var TomSelect: any;
declare var refreshSelectPickers: typeof import('../selectpicker').refreshSelectPickers;
declare var Handlebars: typeof import('handlebars');
declare var polylinedecorator: any;
declare var introjs: any;
declare var Cookies: any;
declare var concaveman: (points: [number, number][], concavity?: number, lengthThreshold?: number) => [number, number][];
declare var Lang: typeof import('lang.js').default;
declare var d3: any;
declare var Pather: any;
declare var circleMenu: any;
declare var Noty: typeof import('noty');
declare var Pickr: typeof import('@simonwep/pickr').default;
declare var AntPath: any;
declare var Grapick: any;
declare var simplebar: any;
declare var Draggable: typeof import('@shopify/draggable');
// lang.js keeps its messages and locale as public fields, which its own typings leave out.
// It also turns a number replacement into text, as long as its placeholder is not capitalised.
declare var lang: import('lang.js').default & {
    messages: Record<string, any>;
    locale: string;
    get(key: string, replacements?: Record<string, string | number>, locale?: string): string;
};

// @types/jquery and noty's typings declare these without putting them on window
interface Window {
    $: JQueryStatic;
    jQuery: JQueryStatic;
    Noty: typeof import('noty');
}

// The Tom Select instance on a select that resources/assets/js/selectpicker.js initialised
interface HTMLSelectElement {
    tomselect?: any;
}

// Google AdSense's command queue; an array until its script loads and replaces it
interface Window {
    adsbygoogle?: object[];
}

// Copied to public/js/lib by scripts/build/copy.mjs and loaded with a <script> tag
declare var Chart: typeof import('chart.js').Chart;

// Defined by inline <script> blocks in resources/views/common/general/*.blade.php
declare function getState(): StateManager;
declare function isMobile(): boolean;
declare var _inlineManager: InlineManager;
declare var csrfToken: string;
declare var appDebug: boolean;
declare var isUserAdmin: boolean;

// Defined by resources/views/common/handlebars/*.blade.php
declare function handlebarsAffixGroupsParse(data: any): any;
declare function handlebarsBiglistFeaturesParse(data: any): any;
declare function handlebarsGroupSetupParse(data: any): any;
declare function handlebarsRouteAttributesParse(data: any): any;
declare function handlebarsThumbnailCarouselParse(data: any): any;

// Added by resources/assets/js/custom/util.js
interface ObjectConstructor {
    id(o: object): number;
}

interface JQuery<TElement = HTMLElement> {
    insertIndex(i: number): this;
    isInViewport(): boolean;
}

// Added by resources/assets/js/custom/signaldispatchmonitor.js, for use from the browser console
interface Window {
    signalTrace: {
        start(): void;
        stop(): object;
        lastRoots: object[] | null;
        lastSummary: object | null;
    };
}

// The guarded Vitest export footers check for a CommonJS `module`; undefined in the browser
declare var module: {exports: any} | undefined;

// resources/assets/js/messages.js imports the lang/*.php files through an esbuild plugin
declare module '*.php' {
    const messages: Record<string, any>;
    export default messages;
}
