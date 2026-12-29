import {ModelMessage} from '../../../modelmessage.ts';
import type {EchoModel} from '../../../../../../types/echo.d.ts';

export class MapTextChangedMessage extends ModelMessage {
    declare model: EchoModel;
    declare model_class: string;

    static getName() {
        return 'maptext-changed';
    }
}
