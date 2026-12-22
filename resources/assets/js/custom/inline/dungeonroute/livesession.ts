import {InlineCode} from '../inlinecode.ts';

/**
 * @typedef {Object} DungeonRouteLiveSessionOptions
 * @property {string} stopLiveSessionSelector
 * @property {string} stoppedContainerSelector
 * @property {string} countdownSelector
 */

/**
 * @property {DungeonRouteLiveSessionOptions} options
 */
export class DungeonRouteLiveSession extends InlineCode {

    activate() {

        this.stopLiveSessionInterval = null;

        let mapContext = /** @type {MapContextLiveSession} */ (getState().getMapContext());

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
            let minutesRemaining = Math.floor(/** @type {MapContextLiveSession} */ (getState().getMapContext()).getExpiresInSeconds() / 60);

            $(self.options.countdownSelector).html(
                `Expires in ${minutesRemaining === 0 ? '<1' : minutesRemaining}m`
            );

            // Subtract a second
            /** @type {MapContextLiveSession} */ (getState().getMapContext()).setExpiresInSeconds(/** @type {MapContextLiveSession} */ (getState().getMapContext()).getExpiresInSeconds() - 1);
        };

        tick();
        this.stopLiveSessionInterval = setInterval(tick, 1000);
    }

    /**
     * @private
     */
    _stopLiveSession() {
        let self = this;
        let mapContext = /** @type {MapContextLiveSession} */ (getState().getMapContext());

        $.ajax({
            type: 'DELETE',
            url: `/ajax/${mapContext.getPublicKey()}/live/${mapContext.getLiveSessionPublicKey()}`,
            dataType: 'json',
            success: function (json) {
                /** @type {MapContextLiveSession} */ (getState().getMapContext()).setExpiresInSeconds(parseInt(json.expires_in));
                self.startExpiresCountdown();
            }
        });
    }

    cleanup() {

    }
}
