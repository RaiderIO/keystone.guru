// @ts-nocheck
/**
 * @typedef {Object} MessageUser
 * @property {string} color
 * @property {string} name
 * @property {string} public_key
 */

/**
 * @property {MessageUser} user
 * @property {string} context_route_key
 * @property {string} context_class
 *
 * ?? Are these properties needed at all?
 * @property {Number} floor_id
 * @property {string} __name
 */
class Message extends Signalable {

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
        this.floor_id = state.getCurrentFloor().id;

        // This calls the implementing class' static getName() function
        this.__name = this.constructor.getName();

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

if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module, {exports: Message});
}
