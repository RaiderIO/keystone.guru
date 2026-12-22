import {ModelMessage} from '../modelmessage.ts';

export class UserColorChangedMessage extends ModelMessage {
    declare color: string;

    static getName() {
        return 'user-color-changed';
    }
}
