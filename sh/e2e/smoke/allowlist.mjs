/**
 * Errors the smoke test accepts. Every entry names what causes it; anything else on any page fails the run.
 *
 * @type {import('./monitor.mjs').AllowlistEntry[]}
 */
export const ALLOWLIST = [
    {
        kind: 'console',
        pattern: /^Wowhead tooltips failed to load entity (scaling )?data\./,
        pages: ['npc', 'spell'],
        reason: 'Wowhead\'s tooltip script fetches from nether.wowhead.com, which the smoke test blocks',
    },
    {
        kind: 'console',
        pattern: /^WebSocket connection to 'wss?:\/\/localhost(:\d+)?\/reverb\/app\//,
        pages: ['routeEdit', 'mapping', 'pull create and delete'],
        reason: 'CI runs no Reverb server; these pages work without live updates',
    },
];
