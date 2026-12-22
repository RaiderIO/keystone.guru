// The shared Vitest setup stubs `lang.get` to return the key, so an error reads as its js.* key.
import {VanityKeyField} from './vanitykeyfield.ts';

const MIN_LENGTH = 3;
const MAX_LENGTH = 48;

/**
 * @param {string} value
 * @param {string[]} reservedKeys
 * @returns {{form: HTMLFormElement, input: HTMLInputElement, feedback: HTMLDivElement}}
 */
function renderField(value, reservedKeys = []) {
    document.body.innerHTML = `
        <form>
            <div class="input-group has-validation">
                <input type="text" name="vanity_key"
                       data-vanity-key-min-length="${MIN_LENGTH}"
                       data-vanity-key-max-length="${MAX_LENGTH}"
                       data-vanity-key-reserved='${JSON.stringify(reservedKeys)}'>
                <div class="invalid-feedback"></div>
            </div>
        </form>`;

    let input = document.querySelector('input');
    input.value = value;

    return {form: document.querySelector('form'), input, feedback: document.querySelector('.invalid-feedback')};
}

describe('VanityKeyField.getError', () => {
    it.each([
        ['my-route'],
        ['abc'],
        ['a'.repeat(MAX_LENGTH)],
        [''],
        ['  My-Route  '],
    ])('getError_givenAcceptedValue_returnsNull (%s)', (value) => {
        // Act
        const error = VanityKeyField.getError(value, MIN_LENGTH, MAX_LENGTH);

        // Assert
        expect(error).toBeNull();
    });

    it.each([
        ['my_route'],
        ['my route'],
        ['-myroute'],
        ['myroute-'],
        ['my--route'],
        ['ünïcode'],
    ])('getError_givenDisallowedCharacters_returnsInvalidError (%s)', (value) => {
        // Act
        const error = VanityKeyField.getError(value, MIN_LENGTH, MAX_LENGTH);

        // Assert
        expect(error).toBe('js.vanity_key_invalid');
    });

    it.each([
        ['ab'],
        ['a'.repeat(MAX_LENGTH + 1)],
    ])('getError_givenValueOutsideLengthLimits_returnsLengthError (%s)', (value) => {
        // Arrange
        const getSpy = vi.spyOn(lang, 'get');

        // Act
        const error = VanityKeyField.getError(value, MIN_LENGTH, MAX_LENGTH);

        // Assert
        expect(error).toBe('js.vanity_key_length');
        expect(getSpy).toHaveBeenCalledWith('js.vanity_key_length', {min: String(MIN_LENGTH), max: String(MAX_LENGTH)});
    });

    it('getError_givenReservedKey_returnsReservedError', () => {
        // Act
        const error = VanityKeyField.getError('invite', MIN_LENGTH, MAX_LENGTH, ['invite', 'new']);

        // Assert
        expect(error).toBe('js.vanity_key_reserved');
    });
});

describe('VanityKeyField.replaceRouteKeyInPath', () => {
    it('replaceRouteKeyInPath_givenPathOnPreviousCustomUrl_returnsPathOnNewKey', () => {
        // Act
        const path = VanityKeyField.replaceRouteKeyInPath(
            '/route/kings-rest/abcd/my-route/edit/2',
            ['AbC1234', 'abcd'],
            'abcdef',
        );

        // Assert
        expect(path).toBe('/route/kings-rest/abcdef/my-route/edit/2');
    });

    it('replaceRouteKeyInPath_givenPathOnPublicKey_returnsPathOnNewKey', () => {
        // Act
        const path = VanityKeyField.replaceRouteKeyInPath('/route/kings-rest/AbC1234/my-route/edit', ['AbC1234', ''], 'abcd');

        // Assert
        expect(path).toBe('/route/kings-rest/abcd/my-route/edit');
    });

    it.each([
        ['/route/route/route/my-route/edit', 'route', '/route/route/abcdef/my-route/edit'],
        ['/route/kings-rest/kings-rest/my-route/edit', 'kings-rest', '/route/kings-rest/abcdef/my-route/edit'],
        ['/route/kings-rest/my-route/my-route/edit', 'my-route', '/route/kings-rest/abcdef/my-route/edit'],
    ])('replaceRouteKeyInPath_givenOldKeyAlsoUsedByAnotherSegment_replacesOnlyTheRouteKey (%s)', (pathname, oldKey, expected) => {
        // Act
        const path = VanityKeyField.replaceRouteKeyInPath(pathname, ['AbC1234', oldKey], 'abcdef');

        // Assert
        expect(path).toBe(expected);
    });

    it('replaceRouteKeyInPath_givenPathOutsideTheRoutePages_returnsNull', () => {
        // Act
        const path = VanityKeyField.replaceRouteKeyInPath('/explore/kings-rest/abcd/1', ['AbC1234', 'abcd'], 'abcdef');

        // Assert
        expect(path).toBeNull();
    });

    it('replaceRouteKeyInPath_givenPathAlreadyOnNewKey_returnsNull', () => {
        // Act
        const path = VanityKeyField.replaceRouteKeyInPath('/route/kings-rest/abcd/my-route/edit', ['AbC1234', 'abcd'], 'abcd');

        // Assert
        expect(path).toBeNull();
    });
});

describe('VanityKeyField.validate', () => {
    it('validate_givenInvalidValue_marksInputInvalidAndShowsError', () => {
        // Arrange
        const {input, feedback} = renderField('my_route');
        const field = new VanityKeyField(input);

        // Act
        const result = field.validate();

        // Assert
        expect(result).toBe(false);
        expect(input.classList.contains('is-invalid')).toBe(true);
        expect(feedback.textContent).toBe('js.vanity_key_invalid');
        expect(feedback.classList.contains('d-block')).toBe(true);
    });

    it('validate_givenValueFixedAfterError_clearsTheError', () => {
        // Arrange
        const {input, feedback} = renderField('my_route');
        const field = new VanityKeyField(input);
        field.validate();
        input.value = 'my-route';

        // Act
        const result = field.validate();

        // Assert
        expect(result).toBe(true);
        expect(input.classList.contains('is-invalid')).toBe(false);
        expect(feedback.textContent).toBe('');
        expect(feedback.classList.contains('d-block')).toBe(false);
    });

    it('validate_givenReservedKeyFromDataAttribute_returnsFalse', () => {
        // Arrange
        const {input} = renderField('new', ['invite', 'new']);
        const field = new VanityKeyField(input);

        // Act
        const result = field.validate();

        // Assert
        expect(result).toBe(false);
    });
});

describe('VanityKeyField.bindAll', () => {
    it('bindAll_givenTyping_validatesOnInput', () => {
        // Arrange
        const {input, feedback} = renderField('');
        VanityKeyField.bindAll(document);

        // Act
        input.value = 'ab';
        input.dispatchEvent(new Event('input'));

        // Assert
        expect(input.classList.contains('is-invalid')).toBe(true);
        expect(feedback.textContent).toBe('js.vanity_key_length');
    });

    it('bindAll_givenSubmitWithInvalidValue_preventsSubmit', () => {
        // Arrange
        const {form} = renderField('my_route');
        VanityKeyField.bindAll(document);
        const submitEvent = new Event('submit', {cancelable: true});

        // Act
        form.dispatchEvent(submitEvent);

        // Assert
        expect(submitEvent.defaultPrevented).toBe(true);
    });

    it('bindAll_givenSubmitWithValidValue_letsTheFormSubmit', () => {
        // Arrange
        const {form} = renderField('my-route');
        VanityKeyField.bindAll(document);
        const submitEvent = new Event('submit', {cancelable: true});

        // Act
        form.dispatchEvent(submitEvent);

        // Assert
        expect(submitEvent.defaultPrevented).toBe(false);
    });
});
