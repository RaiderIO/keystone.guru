import {Message} from '../message.ts';

/**
 * @property {L.latLng} center
 * @property {Number} zoom
 **/
export class ViewPortMessage extends Message {
    static getName() {
        return 'viewport';
    }
}
