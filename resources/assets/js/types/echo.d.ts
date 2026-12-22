/**
 * Shapes of what custom/echo/ sends and receives: the broadcast payloads app/Events builds in
 * broadcastWith(), the presence channel members and the whispers clients send each other.
 */
import type Echo from 'laravel-echo';
import type {LatLngLiteral} from 'leaflet';
import type {LiveSessionStateData} from '../custom/mapcontext/livesessionstate.ts';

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

export interface MessageUser {
    public_key: string;
    name?: string | null;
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
    user: MessageUser;
}

/** The serialized model of a ContextModelEvent; the handlers only read these fields themselves. */
export interface EchoModel {
    id: number;
    floor_id?: number | null;
    [key: string]: any;
}

export interface EchoPolylineModel extends EchoModel {
    polyline: {vertices_json: string; [key: string]: any};
}

/** ContextModelEvent::broadcastWith(); model_data only when the model has coordinates. */
export interface ModelChangedPayload<TModel extends EchoModel = EchoModel, TCoordinates = MessageCoordinate> extends EchoPayload {
    model: TModel;
    model_class: string;
    model_data?: {coordinates?: MessageCoordinates<TCoordinates>};
}

/** Brushline, path and arrow changed events carry no model_data: the handler fetches it. */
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

/** A viewport whisper, after JSON transport: center is a plain object, not an L.LatLng. */
export interface ViewPortWhisper {
    center: LatLngLiteral;
    zoom: number;
}
