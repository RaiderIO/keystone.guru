import {DungeonMap} from '../../../dungeonmap.js';
import {MessageHandler} from '../messagehandler.ts';
import {ViewPortMessage} from '../../message/whisper/viewport.ts';
import {WhisperMessageHandler} from './whispermessagehandler.ts';
import type {SignalEvent} from '../../../signalable.ts';

export class ViewPortHandler extends WhisperMessageHandler {

    declare _sendViewPortListener: () => void;

    constructor(echo: EchoHandler) {
        super(echo, ViewPortMessage.getName());

        let self = this;

        // Leaflet's off() only removes the very function that on() was given
        this._sendViewPortListener = this._sendViewPort.bind(this);

        this.echo.map.register(DungeonMap.SIGNALS.MAP_MAPOBJECTGROUPSLOADED, this, function () {
            self.echo.map.leafletMap.on('moveend', self._sendViewPortListener);
            self.echo.map.leafletMap.on('zoomlevelschange', self._sendViewPortListener);
        });

        this.register(MessageHandler.SIGNALS.MESSAGE_RECEIVED, this, this._onReceive.bind(this));
    }

    /**
     *
     * @private
     */
    _sendViewPort() {
        this.send(new ViewPortMessage({
            center: this.echo.map.leafletMap.getCenter(),
            zoom: this.echo.map.leafletMap.getZoom()
        }));
    }

    /**
     * @private
     */
    _onReceive(viewPortReceivedEvent: SignalEvent) {
        let message: ViewPortMessage = viewPortReceivedEvent.data.message;
        let echoUser: EchoUser = viewPortReceivedEvent.data.echoUser;

        // Keep track of all user's most recent zoom location
        echoUser.setCenter(message.center);
        echoUser.setZoom(message.zoom);

        // If we are following this user, adjust our viewport to match theirs
        if (this.echo.isFollowingUser()) {
            this.echo.getFollowingUser()!.adjustViewportToThisUser();
        }
    }

    cleanup() {
        super.cleanup();

        this.echo.map.leafletMap.off('moveend', this._sendViewPortListener);
        this.echo.map.leafletMap.off('zoomlevelschange', this._sendViewPortListener);
    }
}
