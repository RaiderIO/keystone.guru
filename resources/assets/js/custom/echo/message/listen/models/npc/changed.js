import {ModelMessage} from '../../../modelmessage.js';

/**
 * @property {String} model_class
 * @property {Object} model
 */
export class NpcChangedMessage extends ModelMessage {
    static getName() {
        return 'npc-changed';
    }
}
