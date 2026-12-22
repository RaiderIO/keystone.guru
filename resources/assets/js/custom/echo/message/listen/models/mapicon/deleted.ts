import {Message} from '../../../message.ts';

export class MapIconDeletedMessage extends Message {
    declare model_id: number;
    declare model_class: string;

    static getName() {
        return 'mapicon-deleted';
    }
}
