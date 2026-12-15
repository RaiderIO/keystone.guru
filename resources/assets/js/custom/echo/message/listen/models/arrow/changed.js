import {ModelMessage} from '../../../modelmessage.js';

/** @typedef {import('../../../modelmessage.js').MessageCoordinatesPolyline} MessageCoordinatesPolyline */

/**
 * @typedef {Object} ArrowChangedData
 * @property {MessageCoordinatesPolyline} coordinates
 */

/**
 * @property {String} model_class
 * @property {Object} model
 * @property {ArrowChangedData} model_data
 */
export class ArrowChangedMessage extends ModelMessage {
    static getName() {
        return 'arrow-changed';
    }
}
