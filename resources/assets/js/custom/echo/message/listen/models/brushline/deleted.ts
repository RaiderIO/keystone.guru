import {Message} from '../../../message.ts';

export class BrushlineDeletedMessage extends Message {
    declare model_id: number;
    declare model_class: string;

    static getName() {
        return 'brushline-deleted';
    }
}
