import {PathDeletedMessage} from '../../../../message/listen/models/path/deleted.ts';
import {PolylineDeletedHandler} from '../polylinedeletedhandler.ts';
import type {PathChangedHandler} from './changed.ts';

export class PathDeletedHandler extends PolylineDeletedHandler<Path> {

    constructor(echo: EchoHandler, changedHandler: PathChangedHandler) {
        super(echo, PathDeletedMessage.getName(), changedHandler);
    }
}
