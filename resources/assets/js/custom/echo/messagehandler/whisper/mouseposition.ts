import {DungeonMap} from '../../../dungeonmap.js';
import {MessageHandler} from '../messagehandler.ts';
import {MousePositionMessage} from '../../message/whisper/mouseposition.ts';
import {WhisperMessageHandler} from './whispermessagehandler.ts';
import {c} from '../../../constants.ts';
import type {MousePositionPoint} from '../../../../types/echo.d.ts';
import type {SignalEvent} from '../../../signalable.ts';

export class MousePositionHandler extends WhisperMessageHandler {

    declare previousPollTime: number;
    declare mousePositions: MousePositionPoint[];
    declare previousSyncTime: number;

    constructor(echo: EchoHandler) {
        super(echo, MousePositionMessage.getName());

        this.previousPollTime = (new Date()).getTime();

        this.mousePositions = [];
        this.previousSyncTime = this.previousPollTime;

        this._setup();
    }

    /**
     *
     * @private
     */
    _setup() {
        if (!this.echo.map.options.edit) {
            console.info('Not in edit mode - not sending/receiving mouse positions');
            return;
        }

        let self = this;

        // Mobile does not have a mouse so we can't send anything
        if (!isMobile()) {
            this.echo.map.register(DungeonMap.SIGNALS.MAP_MAPOBJECTGROUPSLOADED, this, function () {
                self.echo.map.leafletMap.on('mousemove', function (mouseMoveEvent: L.LeafletMouseEvent) {
                    let currTime = (new Date()).getTime();

                    // If we should save the mouse location - this event is fired a LOT, we should throttle and interpolate
                    if (currTime - self.previousPollTime > c.map.echo.mousePollFrequencyMs && typeof mouseMoveEvent.latlng !== 'undefined') {
                        self.mousePositions.push({
                            time: currTime - self.previousSyncTime,
                            lat: mouseMoveEvent.latlng.lat,
                            lng: mouseMoveEvent.latlng.lng
                        });
                        self.previousPollTime = currTime;
                    }
                })
            });

            // Periodically send new mouse locations
            setInterval(this._sendMousePositions.bind(this), c.map.echo.mouseSendFrequencyMs);
        } else {
            console.info('Mobile detected - not sending mouse positions since we do not have a mouse');
        }

        // Mobile can receive mouse positions though
        this.register(MessageHandler.SIGNALS.MESSAGE_RECEIVED, this, this._onReceive.bind(this));
    }

    /**
     *
     * @private
     */
    _sendMousePositions() {
        if (this.mousePositions.length > 0) {
            this.send(new MousePositionMessage({
                points: this.mousePositions
            }));

            // Clear
            this.mousePositions = [];
        }

        // Always save this - even if we don't send anything
        this.previousSyncTime = (new Date()).getTime();
    }

    _onReceive(mousePositionReceivedEvent: SignalEvent) {
        let message: MousePositionMessage = mousePositionReceivedEvent.data.message;
        let echoUser: EchoUser = mousePositionReceivedEvent.data.echoUser;

        echoUser.mapobject.onPositionsReceived(message);
        echoUser.mapobject.setSynced(true);

        this.echo.onMousePositionReceived(mousePositionReceivedEvent);
    }
}
