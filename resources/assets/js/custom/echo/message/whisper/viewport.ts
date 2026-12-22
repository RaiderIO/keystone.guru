import {Message} from '../message.ts';
import type {LatLngLiteral} from 'leaflet';

export class ViewPortMessage extends Message {
    /** An L.LatLng when sent, a plain object when received. */
    declare center: LatLngLiteral;
    declare zoom: number;

    static getName() {
        return 'viewport';
    }
}
