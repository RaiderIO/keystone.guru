import {Message} from '../../../message.ts';

export class PathDeletedMessage extends Message {
    declare model_id: number;
    declare model_class: string;

    static getName() {
        return 'path-deleted';
    }
}
