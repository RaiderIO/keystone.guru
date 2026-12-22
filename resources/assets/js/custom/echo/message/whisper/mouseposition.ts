import {Message} from '../message.ts';
import type {MousePositionPoint} from '../../../../types/echo.d.ts';

export class MousePositionMessage extends Message {
    declare points: MousePositionPoint[];

    static getName() {
        return 'mouse-position';
    }
}
