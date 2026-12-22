import {LiveSessionInviteMessage} from '../../../message/listen/livesession/invite.ts';
import {MessageHandler} from '../../messagehandler.ts';
import {getHandlebarsDefaultVariables} from '../../../../util.ts';
import type {LiveSessionInvitePayload} from '../../../../../types/echo.d.ts';

export class InviteHandler extends MessageHandler {

    constructor(echo: EchoHandler) {
        super(echo, LiveSessionInviteMessage.getName());
    }

    onReceive(e: LiveSessionInvitePayload) {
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
