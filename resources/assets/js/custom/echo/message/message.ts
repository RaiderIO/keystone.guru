import {Signalable} from '../../signalable.ts';
import type {MessageUser} from '../../../types/echo.d.ts';
import type {Floor} from '../../../types/mapping.d.ts';

export class Message extends Signalable {

    declare user: MessageUser;
    /** Only on a message that the server broadcast. */
    declare context_route_key?: string;
    /** Only on a message that the server broadcast. */
    declare context_class?: string;
    declare floor_id: number;
    declare __name: string;

    constructor(props: Record<string, any>) {
        super();

        let state = getState();
        // Default values
        this.user = {
            public_key: state.getUser().public_key
        };
        this.floor_id = (state.getCurrentFloor() as Floor).id;

        // This calls the implementing class' static getName() function
        this.__name = (this.constructor as unknown as {getName(): string}).getName();

        // Assign the properties to the current object
        for (let index in props) {
            if (!index.startsWith('__') && props.hasOwnProperty(index)) {
                (this as Record<string, any>)[index] = props[index];
            }
        }
    }

    toObject(): Record<string, any> {
        let result: Record<string, any> = {};

        for (let index in this) {
            // Include double underscores, but exclude single underscores (private properties)
            if (this.hasOwnProperty(index) && (index.startsWith('__') || !index.startsWith('_'))) {
                result[index] = this[index];
            }
        }

        return result;
    }
}
