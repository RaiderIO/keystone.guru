import {Message} from '../message.js';

/**
 * @property {L.latLng} center
 * @property {Number} zoom
 **/
export class ViewPortMessage extends Message {
    static getName() {
        return 'viewport';
    }
}
