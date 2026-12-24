import {PolygonDeletedMessage} from '../../../../message/listen/models/polygon/deleted.ts';
import {PolylineDeletedHandler} from '../polylinedeletedhandler.ts';
import type {PolygonChangedHandler} from './changed.ts';

export class PolygonDeletedHandler extends PolylineDeletedHandler<Polygon> {

    constructor(echo: EchoHandler, changedHandler: PolygonChangedHandler) {
        super(echo, PolygonDeletedMessage.getName(), changedHandler);
    }
}
