import {ModelMessage} from '../../../modelmessage.ts';

/**
 * @property {String} model_class
 * @property {Object} model
 * @property {Object} killzone_paths
 */
export class KillZoneChangedMessage extends ModelMessage {
    static getName() {
        return 'killzone-changed';
    }
}
