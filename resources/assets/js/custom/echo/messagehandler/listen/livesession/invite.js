import {LiveSessionInviteMessage} from '../../../message/listen/livesession/invite.js';
import {MessageHandler} from '../../messagehandler.js';
import {getHandlebarsDefaultVariables} from '../../../../util.ts';

/** @typedef {import('../../../../../types/echo.d.ts').LiveSessionInvitePayload} LiveSessionInvitePayload */

export class InviteHandler extends MessageHandler {

    constructor(echo) {
        super(echo, LiveSessionInviteMessage.getName());
    }

    /**
     *
     * @param {LiveSessionInvitePayload} e
     */
    onReceive(e) {
        super.onReceive(e);

        // Only if we're invited!
        if (e.invitees.includes(getState().getUser().public_key)) {
            let template = Handlebars.templates['livesession_invite_received_template'];

            showConfirmYesCancel(template($.extend({}, getHandlebarsDefaultVariables(), e)), function () {
                // If confirmed, redirect the user
                window.location.href = e.url;
            }, null, {closeWith: ['button']});
        }
    }
}
