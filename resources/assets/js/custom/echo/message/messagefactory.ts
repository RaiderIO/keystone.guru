import {ArrowChangedMessage} from './listen/models/arrow/changed.ts';
import {ArrowDeletedMessage} from './listen/models/arrow/deleted.ts';
import {PolygonChangedMessage} from './listen/models/polygon/changed.ts';
import {PolygonDeletedMessage} from './listen/models/polygon/deleted.ts';
import {MapTextChangedMessage} from './listen/models/maptext/changed.ts';
import {MapTextDeletedMessage} from './listen/models/maptext/deleted.ts';
import {BrushlineChangedMessage} from './listen/models/brushline/changed.ts';
import {BrushlineDeletedMessage} from './listen/models/brushline/deleted.ts';
import {KillZoneChangedMessage} from './listen/models/killzone/changed.ts';
import {KillZoneDeletedMessage} from './listen/models/killzone/deleted.ts';
import {LiveSessionInviteMessage} from './listen/livesession/invite.ts';
import {LiveSessionRouteReplacedMessage} from './listen/livesession/routereplaced.ts';
import {LiveSessionStateMessage} from './listen/livesession/state.ts';
import {LiveSessionStopMessage} from './listen/livesession/stop.ts';
import {MapIconChangedMessage} from './listen/models/mapicon/changed.ts';
import {MapIconDeletedMessage} from './listen/models/mapicon/deleted.ts';
import {MousePositionMessage} from './whisper/mouseposition.ts';
import {NpcChangedMessage} from './listen/models/npc/changed.ts';
import {PathChangedMessage} from './listen/models/path/changed.ts';
import {PathDeletedMessage} from './listen/models/path/deleted.ts';
import {UserColorChangedMessage} from './listen/usercolorchanged.ts';
import {ViewPortMessage} from './whisper/viewport.ts';

export class MessageFactory {

    create(name: string, props: Record<string, any>): Message | null {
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
            // Polygon
            case PolygonChangedMessage.getName():
                result = new PolygonChangedMessage(props);
                break;
            case PolygonDeletedMessage.getName():
                result = new PolygonDeletedMessage(props);
                break;
            // MapText
            case MapTextChangedMessage.getName():
                result = new MapTextChangedMessage(props);
                break;
            case MapTextDeletedMessage.getName():
                result = new MapTextDeletedMessage(props);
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
