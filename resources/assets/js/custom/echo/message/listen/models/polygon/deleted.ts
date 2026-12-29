import {Message} from '../../../message.ts';

export class PolygonDeletedMessage extends Message {
    declare model_id: number;
    declare model_class: string;

    static getName() {
        return 'polygon-deleted';
    }
}
