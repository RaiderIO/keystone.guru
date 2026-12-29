import {BrushlineDeletedMessage} from '../../../../message/listen/models/brushline/deleted.ts';
import {PolylineDeletedHandler} from '../polylinedeletedhandler.ts';
import type {BrushlineChangedHandler} from './changed.ts';

export class BrushlineDeletedHandler extends PolylineDeletedHandler<Brushline> {

    constructor(echo: EchoHandler, changedHandler: BrushlineChangedHandler) {
        super(echo, BrushlineDeletedMessage.getName(), changedHandler);
    }
}
