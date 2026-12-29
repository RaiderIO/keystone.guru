import {PolygonChangedMessage} from '../../../../message/listen/models/polygon/changed.ts';
import {PolylineChangedHandler} from '../polylinechangedhandler.ts';

export class PolygonChangedHandler extends PolylineChangedHandler<Polygon> {

    constructor(echo: EchoHandler) {
        super(echo, PolygonChangedMessage.getName());
    }

    /**
     * @inheritDoc
     */
    _getModelName(): string {
        return 'polygon';
    }

    /**
     * @inheritDoc
     */
    _getMapObjectGroup(): PolygonRouteMapObjectGroup {
        return this.echo.map.mapObjectGroupManager.getPolygonRouteMapObjectGroup()!;
    }
}
