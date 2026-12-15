import {ArrowChangedMessage} from './listen/models/arrow/changed.js';
import {ArrowDeletedMessage} from './listen/models/arrow/deleted.js';
import {BrushlineChangedMessage} from './listen/models/brushline/changed.js';
import {BrushlineDeletedMessage} from './listen/models/brushline/deleted.js';
import {KillZoneChangedMessage} from './listen/models/killzone/changed.js';
import {KillZoneDeletedMessage} from './listen/models/killzone/deleted.js';
import {LiveSessionInviteMessage} from './listen/livesession/invite.js';
import {LiveSessionRouteReplacedMessage} from './listen/livesession/routereplaced.js';
import {LiveSessionStateMessage} from './listen/livesession/state.js';
import {LiveSessionStopMessage} from './listen/livesession/stop.js';
import {MapIconChangedMessage} from './listen/models/mapicon/changed.js';
import {MapIconDeletedMessage} from './listen/models/mapicon/deleted.js';
import {MousePositionMessage} from './whisper/mouseposition.js';
import {NpcChangedMessage} from './listen/models/npc/changed.js';
import {NpcDeletedMessage} from './listen/models/npc/deleted.js';
import {PathChangedMessage} from './listen/models/path/changed.js';
import {PathDeletedMessage} from './listen/models/path/deleted.js';
import {UserColorChangedMessage} from './listen/usercolorchanged.js';
import {ViewPortMessage} from './whisper/viewport.js';

export class MessageFactory {

    /**
     *
     * @param {string} name
     * @param {Object} props
     * @returns {Message|null}
     */
    create(name, props) {
        let result = null;
        switch (name) {
            // Brushline
            case BrushlineChangedMessage.getName():
                result = new BrushlineChangedMessage(props);
                break;
            case BrushlineDeletedMessage.getName():
                result = new BrushlineDeletedMessage(props);
                break;
            // Arrow
            case ArrowChangedMessage.getName():
                result = new ArrowChangedMessage(props);
                break;
            case ArrowDeletedMessage.getName():
                result = new ArrowDeletedMessage(props);
                break;
            // KillZone
            case KillZoneChangedMessage.getName():
                result = new KillZoneChangedMessage(props);
                break;
            case KillZoneDeletedMessage.getName():
                result = new KillZoneDeletedMessage(props);
                break;
            // MapIcon
            case MapIconChangedMessage.getName():
                result = new MapIconChangedMessage(props);
                break;
            case MapIconDeletedMessage.getName():
                result = new MapIconDeletedMessage(props);
                break;
            // Npc
            case NpcChangedMessage.getName():
                result = new NpcChangedMessage(props);
                break;
            case NpcDeletedMessage.getName():
                result = new NpcDeletedMessage(props);
                break;
            // Path
            case PathChangedMessage.getName():
                result = new PathChangedMessage(props);
                break;
            case PathDeletedMessage.getName():
                result = new PathDeletedMessage(props);
                break;

            // Color changed
            case UserColorChangedMessage.getName():
                result = new UserColorChangedMessage(props);
                break;

            // LiveSession
            case LiveSessionInviteMessage.getName():
                result = new LiveSessionInviteMessage(props);
                break;
            case LiveSessionStopMessage.getName():
                result = new LiveSessionStopMessage(props);
                break;
            case LiveSessionRouteReplacedMessage.getName():
                result = new LiveSessionRouteReplacedMessage(props);
                break;
            case LiveSessionStateMessage.getName():
                result = new LiveSessionStateMessage(props);
                break;

            // Whisper
            case MousePositionMessage.getName():
                result = new MousePositionMessage(props);
                break;
            case ViewPortMessage.getName():
                result = new ViewPortMessage(props);
                break;
            default:
                console.error(`Unable to create Message from factory '${name}'`, props);
        }

        return result;
    }
}
