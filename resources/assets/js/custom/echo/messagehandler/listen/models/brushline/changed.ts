import {BrushlineChangedMessage} from '../../../../message/listen/models/brushline/changed.ts';
import {PolylineChangedHandler} from '../polylinechangedhandler.ts';

export class BrushlineChangedHandler extends PolylineChangedHandler<Brushline> {

    constructor(echo: EchoHandler) {
        super(echo, BrushlineChangedMessage.getName());
    }

    /**
     * @inheritDoc
     */
    _getModelName(): string {
        return 'brushline';
    }

    /**
     * @inheritDoc
     */
    _getMapObjectGroup(): BrushlineMapObjectGroup {
        return this.echo.map.mapObjectGroupManager.getBrushlineMapObjectGroup()!;
    }
}
