import {MessageHandler} from '../../messagehandler.ts';
import type {EchoPayload} from '../../../../../types/echo.d.ts';

export class BaseModelHandler extends MessageHandler {

    /**
     * @protected
     */
    constructor(echo: EchoHandler, message: string) {
        super(echo, message);
    }

    /**
     * Basic checks for if a received echo event is applicable to this model handler.
     *
     * @protected
     */
    _shouldHandleEchoEvent(e: EchoPayload): boolean {
        console.assert(this instanceof BaseModelHandler, 'this is not a BaseModelHandler', this);

        // Do not process events that WE fired
        return e.user.public_key !== getState().getUser().public_key;
    }


    onReceive(e: EchoPayload): boolean {
        super.onReceive(e);

        return this._shouldHandleEchoEvent(e);
    }
}
