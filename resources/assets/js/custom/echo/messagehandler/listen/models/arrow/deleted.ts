import {ArrowDeletedMessage} from '../../../../message/listen/models/arrow/deleted.ts';
import {PolylineDeletedHandler} from '../polylinedeletedhandler.ts';
import type {ArrowChangedHandler} from './changed.ts';

export class ArrowDeletedHandler extends PolylineDeletedHandler<Arrow> {

    constructor(echo: EchoHandler, changedHandler: ArrowChangedHandler) {
        super(echo, ArrowDeletedMessage.getName(), changedHandler);
    }
}
