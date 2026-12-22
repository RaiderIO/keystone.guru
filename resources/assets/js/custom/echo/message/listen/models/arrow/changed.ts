import {ModelMessage} from '../../../modelmessage.ts';

/** @typedef {import('../../../modelmessage.ts').MessageCoordinatesPolyline} MessageCoordinatesPolyline */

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
