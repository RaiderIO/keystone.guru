import {ArrowChangedMessage} from '../../../../message/listen/models/arrow/changed.ts';
import {PolylineChangedHandler} from '../polylinechangedhandler.ts';

export class ArrowChangedHandler extends PolylineChangedHandler<Arrow> {

    constructor(echo: EchoHandler) {
        super(echo, ArrowChangedMessage.getName());
    }

    /**
     * @inheritDoc
     */
    _getModelName(): string {
        return 'arrow';
    }

    /**
     * @inheritDoc
     */
    _getMapObjectGroup(): ArrowMapObjectGroup {
        return this.echo.map.mapObjectGroupManager.getArrowMapObjectGroup()!;
    }
}
