import {ajaxRequest} from '../../ajaxrequest.ts';
import {InlineCode} from '../inlinecode.ts';

export interface DungeonRouteLiveSessionOptions {
    stopLiveSessionSelector: string;
    stoppedContainerSelector: string;
    countdownSelector: string;
    stopUrl: string;
}

export class DungeonRouteLiveSession extends InlineCode {
    declare options: DungeonRouteLiveSessionOptions;
    declare stopLiveSessionInterval: ReturnType<typeof setInterval> | null;

    activate() {

        this.stopLiveSessionInterval = null;

        let mapContext = (getState().getMapContext() as MapContextLiveSession);

        // If this session is soon expiring..
        if (mapContext.getExpiresInSeconds() !== null) {
            this.startExpiresCountdown();
        }

        $(this.options.stopLiveSessionSelector).unbind('click').bind('click', this._stopLiveSession.bind(this));
    }

    /**
     * Starts the expires countdown, making the UI element count down
     */
    startExpiresCountdown() {
        if (this.stopLiveSessionInterval !== null) {
            clearInterval(this.stopLiveSessionInterval);
        }

        // Toggle UI state
        $(this.options.stopLiveSessionSelector).hide();
        $(this.options.stoppedContainerSelector).css('display', 'inherit');

        let self = this;
        let tick = function () {
            let minutesRemaining = Math.floor((getState().getMapContext() as MapContextLiveSession).getExpiresInSeconds()! / 60);

            $(self.options.countdownSelector).html(
                `Expires in ${minutesRemaining === 0 ? '<1' : minutesRemaining}m`
            );

            // Subtract a second
            (getState().getMapContext() as MapContextLiveSession).setExpiresInSeconds((getState().getMapContext() as MapContextLiveSession).getExpiresInSeconds()! - 1);
        };

        tick();
        this.stopLiveSessionInterval = setInterval(tick, 1000);
    }

    /**
     * @private
     */
    _stopLiveSession() {
        let self = this;
        let mapContext = (getState().getMapContext() as MapContextLiveSession);

        ajaxRequest<{expires_in: string}>({
            type: 'DELETE',
            url: this.options.stopUrl,
            dataType: 'json',
            success: function (json) {
                (getState().getMapContext() as MapContextLiveSession).setExpiresInSeconds(parseInt(json.expires_in));
                self.startExpiresCountdown();
            }
        });
    }

    cleanup() {

    }
}
