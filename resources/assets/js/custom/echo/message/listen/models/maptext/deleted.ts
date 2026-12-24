import {Message} from '../../../message.ts';

export class MapTextDeletedMessage extends Message {
    declare model_id: number;
    declare model_class: string;

    static getName() {
        return 'maptext-deleted';
    }
}
