import {ModelMessage} from '../../../modelmessage.ts';
import type {EchoModel, MessageCoordinates} from '../../../../../../types/echo.d.ts';

export class KillZoneChangedMessage extends ModelMessage {
    declare model: EchoModel;
    declare model_class: string;
    declare model_data?: {coordinates?: MessageCoordinates};

    static getName() {
        return 'killzone-changed';
    }
}
