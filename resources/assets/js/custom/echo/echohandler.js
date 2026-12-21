import {ArrowChangedHandler} from './messagehandler/listen/models/arrow/changed.js';
import {ArrowDeletedHandler} from './messagehandler/listen/models/arrow/deleted.js';
import {BrushlineChangedHandler} from './messagehandler/listen/models/brushline/changed.js';
import {BrushlineDeletedHandler} from './messagehandler/listen/models/brushline/deleted.js';
import {DungeonMap} from '../dungeonmap.js';
import {EchoUser} from './echouser.js';
import {InviteHandler} from './messagehandler/listen/livesession/invite.js';
import {KillZoneChangedHandler} from './messagehandler/listen/models/killzone/changed.js';
import {KillZoneDeletedHandler} from './messagehandler/listen/models/killzone/deleted.js';
import {LiveSessionStateHandler} from './messagehandler/listen/livesession/state.js';
import {MapIconChangedHandler} from './messagehandler/listen/models/mapicon/changed.js';
import {MapIconDeletedHandler} from './messagehandler/listen/models/mapicon/deleted.js';
import {MousePositionHandler} from './messagehandler/whisper/mouseposition.js';
import {NpcChangedHandler} from './messagehandler/listen/models/npc/changed.js';
import {NpcDeletedHandler} from './messagehandler/listen/models/npc/deleted.js';
import {PathChangedHandler} from './messagehandler/listen/models/path/changed.js';
import {PathDeletedHandler} from './messagehandler/listen/models/path/deleted.js';
import {RouteReplacedHandler} from './messagehandler/listen/livesession/routereplaced.js';
import {Signalable} from '../signalable.ts';
import {StopHandler} from './messagehandler/listen/livesession/stop.js';
import {UserColorChangedHandler} from './messagehandler/listen/usercolorchanged.js';
import {ViewPortHandler} from './messagehandler/whisper/viewport.js';
import {sanitizeHexColor} from '../colorutil.ts';

/** @typedef {import('../../types/echo.d.ts').EchoMember} EchoMember */
/** @typedef {import('../../types/echo.d.ts').EchoPresenceChannel} EchoPresenceChannel */

export const ECHO_STATUS_CONNECTED = 'connected';
export const ECHO_STATUS_DISCONNECTED = 'connecting';

/**
 * @property {DungeonMap} map
 */
export class EchoHandler extends Signalable {
    static SIGNALS = Object.freeze({
        ...Signalable.SIGNALS,
        STATUS_CHANGED: 'status:changed',
        PRESENCE_SUBSCRIBED: 'presence:subscribed',
        USER_COLORCHANGED: 'user:colorchanged',
        USER_FOLLOW: 'user:follow',
        USER_UNFOLLOW: 'user:unfollow',
        MOUSEPOSITION_RECEIVED: 'mouseposition:received',
        USER_REMOVE: 'user:remove',
        USER_ADD: 'user:add',
    });

    constructor(map) {
        super();
        console.assert(map instanceof DungeonMap, 'map is not a DungeonMap', map);

        this.map = map;

        /** @type {EchoUser[]} List of usernames currently connected */
        this._echoUsers = [];
        /** @type {EchoUser|null} The user that we're currently following, if any */
        this._echoUserFollow = null;
        /** @type {EchoUser|null} The user that we've most recently followed, even if we stopped following */
        this._echoUserRefollow = null;
        this._status = ECHO_STATUS_DISCONNECTED;

        this._handlers = [
            // Live Session
            new InviteHandler(this),
            new StopHandler(this),
            new RouteReplacedHandler(this),
            new LiveSessionStateHandler(this),

            // Brushline
            new BrushlineChangedHandler(this),
            new BrushlineDeletedHandler(this),
            // Arrow
            new ArrowChangedHandler(this),
            new ArrowDeletedHandler(this),
            // KillZone
            new KillZoneChangedHandler(this),
            new KillZoneDeletedHandler(this),
            // MapIcon
            new MapIconChangedHandler(this),
            new MapIconDeletedHandler(this),
            // NPC
            new NpcChangedHandler(this),
            new NpcDeletedHandler(this),
            // Path
            new PathChangedHandler(this),
            new PathDeletedHandler(this),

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

        // This will probably not trigger the first time around, but it will trigger upon reconnect
        window.LaravelEcho.connector.pusher.connection.bind('connect', function () {
            self._status = ECHO_STATUS_CONNECTED;
            self.signal(EchoHandler.SIGNALS.STATUS_CHANGED, {newStatus: self._status});
        });

        // Whenever disconnected..
        window.LaravelEcho.connector.pusher.connection.bind('disconnect', function () {
            self._status = ECHO_STATUS_DISCONNECTED;
            self.signal(EchoHandler.SIGNALS.STATUS_CHANGED, {newStatus: self._status});

            // Reset the users that we have to prevent double users from showing up
            self._clearUsers();
        });

        // Keep track of the current users in this channel
        /** @type {EchoPresenceChannel} */
        let presenceChannel = window.LaravelEcho.join(getState().getMapContext().getEchoChannelName())
            .here(rawUsers => {
                // Join any existing users already
                for (let index in rawUsers) {
                    if (rawUsers.hasOwnProperty(index)) {
                        self._addUser(rawUsers[index]);
                    }
                }
                self.signal(EchoHandler.SIGNALS.STATUS_CHANGED, {newStatus: ECHO_STATUS_CONNECTED});
                // Pusher repeats the subscription after every reconnect; whatever was broadcast in between is lost
                self.signal(EchoHandler.SIGNALS.PRESENCE_SUBSCRIBED);
            })
            .joining(rawUser => {
                self._addUser(rawUser);
            })
            .leaving(rawUser => {
                self._removeUser(rawUser);
            })
            .error(error => {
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
     * Get the current status.
     * @returns {string}
     */
    getStatus() {
        console.assert(this instanceof EchoHandler, 'this is not an Echohandler', this);

        return this._status;
    }

    /**
     * Gets the list of currently connected users.
     * @returns {object[]}
     */
    getUsers() {
        console.assert(this instanceof EchoHandler, 'this is not an Echohandler', this);

        return this._echoUsers;
    }

    /**
     * Gets a user by its name.
     * @param {String} publicKey The public key of the user.
     * @returns {EchoUser}
     */
    getUserByPublicKey(publicKey) {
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
     * @param {String} publicKey
     * @returns {string}
     */
    getUserColor(publicKey) {
        console.assert(this instanceof EchoHandler, 'this is not an Echohandler', this);

        let user = this.getUserByPublicKey(publicKey);
        return sanitizeHexColor(user === null ? null : user.getColor());
    }

    /**
     * Sets a user's color.
     * @param {String} publicKey The user's public key.
     * @param {string} color The new color of the user.
     */
    setUserColorByPublicKey(publicKey, color) {
        console.assert(this instanceof EchoHandler, 'this is not an Echohandler', this);

        let echoUser = this.getUserByPublicKey(publicKey);
        echoUser.setColor(color);

        this.signal(EchoHandler.SIGNALS.USER_COLORCHANGED, {user: echoUser});
    }

    /**
     * Starts following the user around so that you're hands free (or turn it off).
     *
     * @param {String} publicKey
     */
    followUserByPublicKey(publicKey) {
        console.assert(this instanceof EchoHandler, 'this is not an Echohandler', this);

        // Unfollow the current user
        this.unfollowUser();

        this._echoUserFollow = this.getUserByPublicKey(publicKey);
        this._echoUserFollow.setFollowing(true);
        // Adjust the initial view port
        this._echoUserFollow.adjustViewportToThisUser();

        this._echoUserRefollow = this._echoUserFollow;

        this.map.leafletMap.on('mousedown', this.unfollowUser.bind(this));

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

            this.map.leafletMap.off('mousedown', this.unfollowUser);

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
     * @returns {boolean} True if we're currently following a user, false if we're not.
     */
    isFollowingUser() {
        console.assert(this instanceof EchoHandler, 'this is not an Echohandler', this);

        return this._echoUserFollow !== null;
    }

    /**
     * @returns {EchoUser|null} An EchoUser if we're following that person, or null if we're not following anyone at this moment.
     */
    getFollowingUser() {
        return this._echoUserFollow;
    }

    /**
     *
     * @param {Object} mousePositionReceivedEvent
     */
    onMousePositionReceived(mousePositionReceivedEvent) {
        console.assert(this instanceof EchoHandler, 'this is not an Echohandler', this);

        this.signal(EchoHandler.SIGNALS.MOUSEPOSITION_RECEIVED, mousePositionReceivedEvent.data.message);
    }

    /**
     * Removes all users from the list.
     * @private
     */
    _clearUsers() {
        console.assert(this instanceof EchoHandler, 'this is not an Echohandler', this);

        // Let everyone know we removed all users
        for (let i = 0; i < this._echoUsers.length; i++) {
            this.signal(EchoHandler.SIGNALS.USER_REMOVE, {user: this._echoUsers[i]});
        }

        this._echoUsers = [];
    }

    /**
     * Adds a user to the internal list
     * @param {EchoMember} rawUser
     * @private
     */
    _addUser(rawUser) {
        console.assert(this instanceof EchoHandler, 'this is not an Echohandler', this);

        let existingEchoUser = this.getUserByPublicKey(rawUser.public_key);
        if (existingEchoUser === null) {
            let echoUser = new EchoUser(this.map, rawUser);
            this._echoUsers.push(echoUser);
            this.signal(EchoHandler.SIGNALS.USER_ADD, {user: echoUser});
        }
    }


    /**
     * Removes a user from the internal list
     * @param {EchoMember} rawUser
     * @private
     */
    _removeUser(rawUser) {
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
