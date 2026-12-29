import {ArrowChangedHandler} from './messagehandler/listen/models/arrow/changed.ts';
import {ArrowDeletedHandler} from './messagehandler/listen/models/arrow/deleted.ts';
import {PolygonChangedHandler} from './messagehandler/listen/models/polygon/changed.ts';
import {PolygonDeletedHandler} from './messagehandler/listen/models/polygon/deleted.ts';
import {MapTextChangedHandler} from './messagehandler/listen/models/maptext/changed.ts';
import {MapTextDeletedHandler} from './messagehandler/listen/models/maptext/deleted.ts';
import {BrushlineChangedHandler} from './messagehandler/listen/models/brushline/changed.ts';
import {BrushlineDeletedHandler} from './messagehandler/listen/models/brushline/deleted.ts';
import {DungeonMap} from '../dungeonmap.ts';
import {EchoUser} from './echouser.ts';
import {InviteHandler} from './messagehandler/listen/livesession/invite.ts';
import {KillZoneChangedHandler} from './messagehandler/listen/models/killzone/changed.ts';
import {KillZoneDeletedHandler} from './messagehandler/listen/models/killzone/deleted.ts';
import {LiveSessionStateHandler} from './messagehandler/listen/livesession/state.ts';
import {MapIconChangedHandler} from './messagehandler/listen/models/mapicon/changed.ts';
import {MapIconDeletedHandler} from './messagehandler/listen/models/mapicon/deleted.ts';
import {MousePositionHandler} from './messagehandler/whisper/mouseposition.ts';
import {NpcChangedHandler} from './messagehandler/listen/models/npc/changed.ts';
import {PathChangedHandler} from './messagehandler/listen/models/path/changed.ts';
import {PathDeletedHandler} from './messagehandler/listen/models/path/deleted.ts';
import {RouteReplacedHandler} from './messagehandler/listen/livesession/routereplaced.ts';
import {Signalable} from '../signalable.ts';
import {StopHandler} from './messagehandler/listen/livesession/stop.ts';
import {UserColorChangedHandler} from './messagehandler/listen/usercolorchanged.ts';
import {ViewPortHandler} from './messagehandler/whisper/viewport.ts';
import {sanitizeHexColor} from '../colorutil.ts';
import type {EchoMember, EchoPresenceChannel} from '../../types/echo.d.ts';
import type {MessageHandler} from './messagehandler/messagehandler.ts';
import type {SignalEvent} from '../signalable.ts';

export class EchoHandler extends Signalable {
    static SIGNALS = Object.freeze({
        ...Signalable.SIGNALS,
        PRESENCE_SUBSCRIBED: 'presence:subscribed',
        USER_COLORCHANGED: 'user:colorchanged',
        USER_FOLLOW: 'user:follow',
        USER_UNFOLLOW: 'user:unfollow',
        MOUSEPOSITION_RECEIVED: 'mouseposition:received',
        USER_REMOVE: 'user:remove',
        USER_ADD: 'user:add',
    });

    declare map: DungeonMap;
    declare _echoUsers: EchoUser[];
    declare _echoUserFollow: EchoUser | null;
    declare _echoUserRefollow: EchoUser | null;
    declare _handlers: MessageHandler[];
    declare _unfollowUserListener: () => void;

    constructor(map: DungeonMap) {
        super();
        console.assert(map instanceof DungeonMap, 'map is not a DungeonMap', map);

        this.map = map;

        /** List of usernames currently connected */
        this._echoUsers = [];
        /** The user that we're currently following, if any */
        this._echoUserFollow = null;
        /** The user that we've most recently followed, even if we stopped following */
        this._echoUserRefollow = null;
        this._unfollowUserListener = this.unfollowUser.bind(this);

        let brushlineChangedHandler = new BrushlineChangedHandler(this);
        let arrowChangedHandler = new ArrowChangedHandler(this);
        let pathChangedHandler = new PathChangedHandler(this);
        let polygonChangedHandler = new PolygonChangedHandler(this);
        let mapTextChangedHandler = new MapTextChangedHandler(this);

        this._handlers = [
            // Live Session
            new InviteHandler(this),
            new StopHandler(this),
            new RouteReplacedHandler(this),
            new LiveSessionStateHandler(this),

            // Brushline
            brushlineChangedHandler,
            new BrushlineDeletedHandler(this, brushlineChangedHandler),
            // Arrow
            arrowChangedHandler,
            new ArrowDeletedHandler(this, arrowChangedHandler),
            // Polygon
            polygonChangedHandler,
            new PolygonDeletedHandler(this, polygonChangedHandler),
            // MapText
            mapTextChangedHandler,
            new MapTextDeletedHandler(this, mapTextChangedHandler),
            // KillZone
            new KillZoneChangedHandler(this),
            new KillZoneDeletedHandler(this),
            // MapIcon
            new MapIconChangedHandler(this),
            new MapIconDeletedHandler(this),
            // NPC
            new NpcChangedHandler(this),
            // Path
            pathChangedHandler,
            new PathDeletedHandler(this, pathChangedHandler),

            // Color changed
            new UserColorChangedHandler(this),

            // Whisper handlers
            new MousePositionHandler(this),
            new ViewPortHandler(this)
        ];
    }

    connect() {
        console.assert(this instanceof EchoHandler, 'this is not an Echohandler', this);

        let self = this;

        window.startLaravelEcho();

        // A dropped connection goes from connected to connecting; Pusher only reports disconnected when we close it
        window.LaravelEcho!.connector.pusher.connection.bind('state_change', function (states: {previous: string, current: string}) {
            if (states.previous === 'connected') {
                // We are not told who leaves while disconnected; the presence channel lists everyone again once we're back
                self._clearUsers();
            }
        });

        // Keep track of the current users in this channel
        let presenceChannel: EchoPresenceChannel = window.LaravelEcho!.join(getState().getMapContext().getEchoChannelName())
            .here((rawUsers: EchoMember[]) => {
                // Join any existing users already
                for (let index in rawUsers) {
                    if (rawUsers.hasOwnProperty(index)) {
                        self._addUser(rawUsers[index]);
                    }
                }
                // Pusher repeats the subscription after every reconnect; whatever was broadcast in between is lost
                self.signal(EchoHandler.SIGNALS.PRESENCE_SUBSCRIBED);
            })
            .joining((rawUser: EchoMember) => {
                self._addUser(rawUser);
            })
            .leaving((rawUser: EchoMember) => {
                self._removeUser(rawUser);
            })
            .error((error: unknown) => {
                console.error('Error in presence channel', error);
            });

        // Attach all our handlers to the presence channel
        for (let index in this._handlers) {
            if (this._handlers.hasOwnProperty(index)) {
                let handler = this._handlers[index];

                handler.setup(presenceChannel);
            }
        }
    }

    /**
     * Gets the list of currently connected users.
     */
    getUsers(): EchoUser[] {
        console.assert(this instanceof EchoHandler, 'this is not an Echohandler', this);

        return this._echoUsers;
    }

    /**
     * Gets a user by its name.
     * @param publicKey The public key of the user.
     */
    getUserByPublicKey(publicKey: string): EchoUser | null {
        console.assert(this instanceof EchoHandler, 'this is not an Echohandler', this);
        let result = null;

        for (let i = 0; i < this._echoUsers.length; i++) {
            if (this._echoUsers[i].getPublicKey() === publicKey) {
                result = this._echoUsers[i];
                break;
            }
        }

        return result;
    }

    /**
     * Gets the color of a specific user.
     */
    getUserColor(publicKey: string): string {
        console.assert(this instanceof EchoHandler, 'this is not an Echohandler', this);

        let user = this.getUserByPublicKey(publicKey);
        return sanitizeHexColor(user === null ? null : user.getColor());
    }

    /**
     * Sets a user's color.
     * @param publicKey The user's public key.
     * @param color The new color of the user.
     */
    setUserColorByPublicKey(publicKey: string, color: string) {
        console.assert(this instanceof EchoHandler, 'this is not an Echohandler', this);

        let echoUser = this.getUserByPublicKey(publicKey);
        echoUser!.setColor(color);

        this.signal(EchoHandler.SIGNALS.USER_COLORCHANGED, {user: echoUser});
    }

    /**
     * Starts following the user around so that you're hands free (or turn it off).
     */
    followUserByPublicKey(publicKey: string) {
        console.assert(this instanceof EchoHandler, 'this is not an Echohandler', this);

        // The user to refollow may have left since
        let echoUser = this.getUserByPublicKey(publicKey);
        if (echoUser === null) {
            return;
        }

        // Unfollow the current user
        this.unfollowUser();

        this._echoUserFollow = echoUser;
        this._echoUserFollow.setFollowing(true);
        // Adjust the initial view port
        this._echoUserFollow.adjustViewportToThisUser();

        this._echoUserRefollow = this._echoUserFollow;

        // A finger drag fires no mousedown; leaflet-draw's TouchExtend forwards touchstart to the map
        this.map.leafletMap.on('mousedown touchstart', this._unfollowUserListener);

        this.signal(EchoHandler.SIGNALS.USER_FOLLOW, {user: this._echoUserFollow});
    }

    /**
     *
     */
    unfollowUser() {
        console.assert(this instanceof EchoHandler, 'this is not an Echohandler', this);

        let previousEchoUserFollow = this._echoUserFollow;

        if (this._echoUserFollow !== null) {
            this._echoUserFollow.setFollowing(false);
            this._echoUserFollow = null;

            this.map.leafletMap.off('mousedown touchstart', this._unfollowUserListener);

            this.signal(EchoHandler.SIGNALS.USER_UNFOLLOW, {user: previousEchoUserFollow});
        }
    }

    /**
     * Refollows the user we were previously following.
     */
    refollowUser() {
        console.assert(this instanceof EchoHandler, 'this is not an Echohandler', this);

        if (this._echoUserRefollow !== null) {
            this.followUserByPublicKey(this._echoUserRefollow.getPublicKey());
        }
    }

    /**
     * @returns True if we're currently following a user, false if we're not.
     */
    isFollowingUser(): boolean {
        console.assert(this instanceof EchoHandler, 'this is not an Echohandler', this);

        return this._echoUserFollow !== null;
    }

    /**
     * @returns An EchoUser if we're following that person, or null if we're not following anyone at this moment.
     */
    getFollowingUser(): EchoUser | null {
        return this._echoUserFollow;
    }

    onMousePositionReceived(mousePositionReceivedEvent: SignalEvent) {
        console.assert(this instanceof EchoHandler, 'this is not an Echohandler', this);

        this.signal(EchoHandler.SIGNALS.MOUSEPOSITION_RECEIVED, mousePositionReceivedEvent.data.message);
    }

    /**
     * Removes all users from the list.
     * @private
     */
    _clearUsers() {
        console.assert(this instanceof EchoHandler, 'this is not an Echohandler', this);

        let echoUsers = this._echoUsers;
        this._echoUsers = [];

        // Let everyone know we removed all users
        for (let i = 0; i < echoUsers.length; i++) {
            echoUsers[i].cleanup();
            this.signal(EchoHandler.SIGNALS.USER_REMOVE, {user: echoUsers[i]});
        }
    }

    /**
     * Adds a user to the internal list
     * @private
     */
    _addUser(rawUser: EchoMember) {
        console.assert(this instanceof EchoHandler, 'this is not an Echohandler', this);

        let existingEchoUser = this.getUserByPublicKey(rawUser.public_key);
        if (existingEchoUser === null) {
            let echoUser = new EchoUser(this.map, rawUser);
            this._echoUsers.push(echoUser);
            // Whoever we follow comes back as a new user after either connection dropped
            if (this._echoUserFollow !== null && this._echoUserFollow.getPublicKey() === echoUser.getPublicKey()) {
                echoUser.setFollowing(true);
                this._echoUserFollow = echoUser;
            }
            this.signal(EchoHandler.SIGNALS.USER_ADD, {user: echoUser});
        }
    }


    /**
     * Removes a user from the internal list
     * @private
     */
    _removeUser(rawUser: EchoMember) {
        console.assert(this instanceof EchoHandler, 'this is not an Echohandler', this);

        for (let i = 0; i < this._echoUsers.length; i++) {
            let echoUserCandidate = this._echoUsers[i];
            if (echoUserCandidate.getPublicKey() === rawUser.public_key) {
                this._echoUsers.splice(i, 1);
                echoUserCandidate.cleanup();
                this.signal(EchoHandler.SIGNALS.USER_REMOVE, {user: echoUserCandidate});
                // Remove all by the same user name
                i--;
            }
        }
    }
}
