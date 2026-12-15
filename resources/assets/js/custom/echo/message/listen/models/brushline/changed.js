import {ModelMessage} from '../../../modelmessage.js';

/** @typedef {import('../../../modelmessage.js').MessageCoordinatesPolyline} MessageCoordinatesPolyline */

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
