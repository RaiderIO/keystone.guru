import {ModelMessage} from '../../../modelmessage.js';

/** @typedef {import('../../../modelmessage.js').MessageCoordinates} MessageCoordinates */

/**
 * @typedef {Object} MapIconChangedData
 * @property {MessageCoordinates} coordinates
 */

/**
 * @property {String} model_class
 * @property {Object} model
 * @property {MapIconChangedData} model_data
 */
export class MapIconChangedMessage extends ModelMessage {
    static getName() {
        return 'mapicon-changed';
    }
}
