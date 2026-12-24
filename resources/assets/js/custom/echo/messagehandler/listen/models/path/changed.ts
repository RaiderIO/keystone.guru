import {PathChangedMessage} from '../../../../message/listen/models/path/changed.ts';
import {PolylineChangedHandler} from '../polylinechangedhandler.ts';

export class PathChangedHandler extends PolylineChangedHandler<Path> {

    constructor(echo: EchoHandler) {
        super(echo, PathChangedMessage.getName());
    }

    /**
     * @inheritDoc
     */
    _getModelName(): string {
        return 'path';
    }

    /**
     * @inheritDoc
     */
    _getMapObjectGroup(): PathMapObjectGroup {
        return this.echo.map.mapObjectGroupManager.getPathMapObjectGroup()!;
    }
}
