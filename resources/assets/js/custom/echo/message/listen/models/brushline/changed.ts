import {ModelMessage} from '../../../modelmessage.ts';

/** @typedef {import('../../../modelmessage.ts').MessageCoordinatesPolyline} MessageCoordinatesPolyline */

/**
 * @typedef {Object} BrushlineChangedData
 * @property {MessageCoordinatesPolyline} coordinates
 */

/**
 * @property {String} model_class
 * @property {Object} model
 * @property {BrushlineChangedData} model_data
 */
export class BrushlineChangedMessage extends ModelMessage {
    static getName() {
        return 'brushline-changed';
    }
}
