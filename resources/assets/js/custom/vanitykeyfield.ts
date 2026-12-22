/**
 * Inline validation of a custom URL (vanity key) input, mirroring App\Rules\VanityKeyRule. Whether a key is
 * already taken is only known to the server.
 *
 * The input carries its limits as data attributes:
 * - data-vanity-key-min-length / data-vanity-key-max-length
 * - data-vanity-key-reserved: JSON array of keys a static route shadows
 * Its error message goes into the `.invalid-feedback` sibling that follows it.
 */
export class VanityKeyField {
    static PATTERN = /^[a-z0-9]+(-[a-z0-9]+)*$/;

    declare input: HTMLInputElement;
    declare minLength: number;
    declare maxLength: number;
    declare reservedKeys: string[];

    constructor(input: HTMLInputElement) {
        this.input = input;
        this.minLength = parseInt(input.dataset.vanityKeyMinLength!);
        this.maxLength = parseInt(input.dataset.vanityKeyMaxLength!);
        this.reservedKeys = JSON.parse(input.dataset.vanityKeyReserved ?? '[]');
    }

    /**
     * Binds inline validation to every custom URL input inside the given root.
     */
    static bindAll(root: Document | HTMLElement = document): VanityKeyField[] {
        return Array.from(root.querySelectorAll<HTMLInputElement>('input[data-vanity-key-min-length]')).map(input => {
            let field = new VanityKeyField(input);
            field.bind();
            return field;
        });
    }

    /**
     * The server trims and lowercases the value before validating it, so the same input is accepted here.
     */
    static normalize(value: string): string {
        return (value ?? '').trim().toLowerCase();
    }

    /**
     * @param value The raw input value
     * @returns The error message, or null when the value is acceptable (an empty value clears the key)
     */
    static getError(value: string, minLength: number, maxLength: number, reservedKeys: string[] = []): string | null {
        let key = VanityKeyField.normalize(value);

        if (key === '') {
            return null;
        }

        if (!VanityKeyField.PATTERN.test(key)) {
            return lang.get('js.vanity_key_invalid');
        }

        if (key.length < minLength || key.length > maxLength) {
            return lang.get('js.vanity_key_length', {min: String(minLength), max: String(maxLength)});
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
     * @param oldRouteKeys Every key the current path may carry (public key, previous custom URL)
     * @returns The new path, or null when the path does not need to change
     */
    static replaceRouteKeyInPath(pathname: string, oldRouteKeys: string[], newRouteKey: string): string | null {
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
     * @returns True when the current value may be submitted
     */
    validate(): boolean {
        let error = VanityKeyField.getError(this.input.value, this.minLength, this.maxLength, this.reservedKeys);

        this.input.classList.toggle('is-invalid', error !== null);

        let feedback = this.input.parentElement!.querySelector('.invalid-feedback');
        if (feedback !== null) {
            feedback.textContent = error ?? '';
            // The theme bundle does not compile Bootstrap's `.is-invalid ~ .invalid-feedback` rule
            feedback.classList.toggle('d-block', error !== null);
        }

        return error === null;
    }
}
