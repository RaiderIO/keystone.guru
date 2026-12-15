import {ModelMessage} from '../../../modelmessage.js';

/** @typedef {import('../../../modelmessage.js').MessageCoordinatesPolyline} MessageCoordinatesPolyline */

/**
 * @typedef {Object} PathChangedData
 * @property {MessageCoordinatesPolyline} coordinates
 */

/**
 * @property {String} model_class
 * @property {Object} model
 * @property {PathChangedData} model_data
 */
export class PathChangedMessage extends ModelMessage {
    static getName() {
        return 'path-changed';
    }
}
