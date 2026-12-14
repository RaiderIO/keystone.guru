// @ts-nocheck
/**
 * Inline validation of a custom URL (vanity key) input, mirroring App\Rules\VanityKeyRule. Whether a key is
 * already taken is only known to the server.
 *
 * The input carries its limits as data attributes:
 * - data-vanity-key-min-length / data-vanity-key-max-length
 * - data-vanity-key-reserved: JSON array of keys a static route shadows
 * Its error message goes into the `.invalid-feedback` sibling that follows it.
 */
class VanityKeyField {
    static PATTERN = /^[a-z0-9]+(-[a-z0-9]+)*$/;

    /**
     * @param {HTMLInputElement} input
     */
    constructor(input) {
        this.input = input;
        this.minLength = parseInt(input.dataset.vanityKeyMinLength);
        this.maxLength = parseInt(input.dataset.vanityKeyMaxLength);
        this.reservedKeys = JSON.parse(input.dataset.vanityKeyReserved ?? '[]');
    }

    /**
     * Binds inline validation to every custom URL input inside the given root.
     *
     * @param {Document|HTMLElement} root
     * @returns {VanityKeyField[]}
     */
    static bindAll(root = document) {
        return Array.from(root.querySelectorAll('input[data-vanity-key-min-length]')).map(input => {
            let field = new VanityKeyField(input);
            field.bind();
            return field;
        });
    }

    /**
     * The server trims and lowercases the value before validating it, so the same input is accepted here.
     *
     * @param {string} value
     * @returns {string}
     */
    static normalize(value) {
        return (value ?? '').trim().toLowerCase();
    }

    /**
     * @param {string} value The raw input value
     * @param {number} minLength
     * @param {number} maxLength
     * @param {string[]} reservedKeys
     * @returns {string|null} The error message, or null when the value is acceptable (an empty value clears the key)
     */
    static getError(value, minLength, maxLength, reservedKeys = []) {
        let key = VanityKeyField.normalize(value);

        if (key === '') {
            return null;
        }

        if (!VanityKeyField.PATTERN.test(key)) {
            return lang.get('js.vanity_key_invalid');
        }

        if (key.length < minLength || key.length > maxLength) {
            return lang.get('js.vanity_key_length', {min: minLength, max: maxLength});
        }

        if (reservedKeys.includes(key)) {
            return lang.get('js.vanity_key_reserved');
        }

        return null;
    }

    /**
     * Swaps the route key in a `/route/{dungeon}/{route key}/...` path for a new one. Only that position is
     * considered: a custom URL may equal the dungeon slug or the title slug.
     *
     * @param {string} pathname
     * @param {string[]} oldRouteKeys Every key the current path may carry (public key, previous custom URL)
     * @param {string} newRouteKey
     * @returns {string|null} The new path, or null when the path does not need to change
     */
    static replaceRouteKeyInPath(pathname, oldRouteKeys, newRouteKey) {
        let segments = pathname.split('/');
        let index = 3;

        if (segments[1] !== 'route' || !oldRouteKeys.includes(segments[index] ?? '') || segments[index] === newRouteKey) {
            return null;
        }

        segments[index] = newRouteKey;

        return segments.join('/');
    }

    bind() {
        let self = this;

        this.input.addEventListener('input', function () {
            self.validate();
        });

        let form = this.input.closest('form');
        if (form !== null) {
            form.addEventListener('submit', function (submitEvent) {
                if (!self.validate()) {
                    submitEvent.preventDefault();
                    self.input.focus();
                }
            });
        }
    }

    /**
     * @returns {boolean} True when the current value may be submitted
     */
    validate() {
        let error = VanityKeyField.getError(this.input.value, this.minLength, this.maxLength, this.reservedKeys);

        this.input.classList.toggle('is-invalid', error !== null);

        let feedback = this.input.parentElement.querySelector('.invalid-feedback');
        if (feedback !== null) {
            feedback.textContent = error ?? '';
            // The theme bundle does not compile Bootstrap's `.is-invalid ~ .invalid-feedback` rule
            feedback.classList.toggle('d-block', error !== null);
        }

        return error === null;
    }
}

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {
        VanityKeyField,
    });
}
