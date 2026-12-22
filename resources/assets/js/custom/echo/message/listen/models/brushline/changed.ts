import {ModelMessage} from '../../../modelmessage.ts';
import type {EchoPolylineModel} from '../../../../../../types/echo.d.ts';

export class BrushlineChangedMessage extends ModelMessage {
    declare model: EchoPolylineModel;
    declare model_class: string;

    static getName() {
        return 'brushline-changed';
    }
}
