import {Signalable} from '../../signalable.ts';

/** @typedef {import('../../../types/echo.d.ts').MessageUser} MessageUser */
/** @typedef {import('../../../types/mapping.d.ts').Floor} Floor */

/**
 * @property {MessageUser} user
 * @property {string} context_route_key
 * @property {string} context_class
 *
 * ?? Are these properties needed at all?
 * @property {Number} floor_id
 * @property {string} __name
 */
export class Message extends Signalable {

    /**
     *
     * @param props Object
     */
    constructor(props) {
        super();

        let state = getState();
        // Default values
        this.user = {
            public_key: state.getUser().public_key
        };
        this.floor_id = /** @type {Floor} */ (state.getCurrentFloor()).id;

        // This calls the implementing class' static getName() function
        this.__name = /** @type {{getName(): string}} */ (/** @type {unknown} */ (this.constructor)).getName();

        // Assign the properties to the current object
        for (let index in props) {
            if (!index.startsWith('__') && props.hasOwnProperty(index)) {
                this[index] = props[index];
            }
        }
    }

    /**
     * @returns {Object}
     */
    toObject() {
        /** @type {Object<string, *>} */
        let result = {};

        for (let index in this) {
            // Include double underscores, but exclude single underscores (private properties)
            if (this.hasOwnProperty(index) && (index.startsWith('__') || !index.startsWith('_'))) {
                result[index] = this[index];
            }
        }

        return result;
    }
}
