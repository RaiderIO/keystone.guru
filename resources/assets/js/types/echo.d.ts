/**
 * Shapes of what custom/echo/ sends and receives: the broadcast payloads app/Events builds in
 * broadcastWith(), the presence channel members and the whispers clients send each other.
 */
import type Echo from 'laravel-echo';
import type {LiveSessionStateData} from '../custom/mapcontext/livesessionstate.ts';
import type {EchoMessageUser} from '../custom/mapobjectgroups/mapobjectgroup.ts';

export type EchoPresenceChannel = ReturnType<Echo<'reverb'>['join']>;

/** A presence channel member's info, as routes/channels.php returns it. */
export interface EchoMember {
    public_key: string;
    name: string;
    initials: string;
    color: string;
    avatar_url: string | null;
    anonymous: boolean;
    /** Absent on the mapping version edit channel. */
    url?: string;
}

/** Who a Message is from: the sender of a broadcast, or only the public key for a whisper or an own message. */
export interface MessageUser {
    public_key: string;
    name?: string;
    color?: string;
}

export interface MessageCoordinate {
    lat: number;
    lng: number;
    floor_id: number;
}

export interface MessageCoordinates<T = MessageCoordinate> {
    split_floors: T;
    facade: T;
}

export type MessageCoordinatesPolyline = MessageCoordinates<MessageCoordinate[]>;

/** ContextEvent::broadcastWith() */
export interface EchoPayload {
    __name: string;
    context_route_key: string;
    context_class: string;
    user: EchoMessageUser;
}

/** The serialized model of a ContextModelEvent; the handlers only read these fields themselves. */
export interface EchoModel {
    id: number;
    floor_id?: number | null;
    [key: string]: any;
}

/** The broadcast leaves vertices_json out; the handler fills it from the coordinates it fetches. */
export interface EchoPolylineModel extends EchoModel {
    polyline: {vertices_json?: string; [key: string]: any};
}

/** ContextModelEvent::broadcastWith(); model_data only when the model has coordinates. */
export interface ModelChangedPayload<TModel extends EchoModel = EchoModel, TCoordinates = MessageCoordinate> extends EchoPayload {
    model: TModel;
    model_class: string;
    model_data?: {coordinates?: MessageCoordinates<TCoordinates>};
}

export interface KillZoneChangedPayload extends ModelChangedPayload {
    /** The number of this write of the pull, a later write has a higher one. Missing when the job is from before it. */
    order_revision?: number | null;
}

/** Brushline, path, arrow and polygon changed events carry no model_data: the handler fetches it. */
export type PolylineChangedPayload = ModelChangedPayload<EchoPolylineModel, MessageCoordinate[]>;

/** ModelDeletedEvent::broadcastWith() */
export interface ModelDeletedPayload extends EchoPayload {
    model_id: number;
    model_class: string;
}

export interface NpcChangedPayload extends ModelChangedPayload {
    removed_from_dungeon: boolean;
    old_npc_id: number | null;
}

export interface LiveSessionInvitePayload extends EchoPayload {
    invitees: string[];
    url: string;
}

export interface LiveSessionStopPayload extends EchoPayload {
    expires_in: number;
}

export interface LiveSessionStatePayload extends EchoPayload {
    state: LiveSessionStateData;
}

/** UserColorChangedEvent::broadcastWith() */
export interface UserColorChangedPayload extends EchoPayload {
    color: string;
}

/** A cursor position in a mouse position whisper; time is in ms since the sender's last send interval. */
export interface MousePositionPoint {
    time: number;
    lat: number;
    lng: number;
}

/** What pusher-js passes along with a client event. */
export interface WhisperMetadata {
    user_id?: string | null;
}
