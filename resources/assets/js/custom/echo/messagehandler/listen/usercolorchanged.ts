import {MessageHandler} from '../messagehandler.ts';
import type {UserColorChangedPayload} from '../../../../types/echo.d.ts';

export class UserColorChangedHandler extends MessageHandler {

    constructor(echo: EchoHandler) {
        super(echo, '.user-color-changed');
    }


    onReceive(e: UserColorChangedPayload) {
        super.onReceive(e);

        this.echo.setUserColorByPublicKey(e.user.public_key, e.color);
    }
}
