import {ModelMessage} from '../../../modelmessage.ts';

/** @typedef {import('../../../modelmessage.ts').MessageCoordinates} MessageCoordinates */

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
