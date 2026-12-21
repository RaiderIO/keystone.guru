// ---------------------------------------------------------------------------
// Covers $.fn.passwordStrength (#3597), the self-owned replacement for the
// removed `password-strength-meter` plugin. The widget renders a Bootstrap
// progress bar + text tip below a password <input>, scoring the typed value
// with a small dependency-free character-class/repetition heuristic on every
// 'input'/'change' event.
// ---------------------------------------------------------------------------

const $ = require('jquery');
require('./password-strength.ts');

const OPTIONS = {
    shortPass: 'too short',
    badPass: 'weak',
    goodPass: 'medium',
    strongPass: 'strong',
    minimumLength: 8,
};

/**
 * @returns {HTMLInputElement}
 */
function createPasswordInput() {
    document.body.innerHTML = '<div><input type="password" id="register_password" /></div>';

    return document.querySelector('#register_password');
}

/**
 * @param {HTMLInputElement} input
 * @param {string} value
 */
function typePassword(input, value) {
    input.value = value;
    $(input).trigger('input');
}

describe('$.fn.passwordStrength (#3597)', () => {
    afterEach(() => {
        document.body.innerHTML = '';
    });

    test('passwordStrength_givenInput_rendersBootstrapProgressBarInClosestWrappingDiv', () => {
        const input = createPasswordInput();

        $(input).passwordStrength(OPTIONS);

        const $bar = $('.password-strength .progress > .progress-bar');
        expect(input.closest('div').querySelector('.password-strength')).not.toBeNull();
        expect($bar.length).toBe(1);
        expect($bar.attr('role')).toBe('progressbar');
        expect(document.querySelector('.password-strength__text').innerHTML).toBe('&nbsp;');
    });

    test('passwordStrength_givenEmptyInput_showsBlankTextAndNoWidth', () => {
        const input = createPasswordInput();
        $(input).passwordStrength(OPTIONS);

        typePassword(input, 'something');
        typePassword(input, '');

        const bar = document.querySelector('.progress-bar');
        expect(document.querySelector('.password-strength__text').innerHTML).toBe('&nbsp;');
        expect(bar.style.width).toBe('0%');
        expect(bar.getAttribute('aria-valuenow')).toBe('0');
        expect(bar.className).toBe('progress-bar');
    });

    test('passwordStrength_givenPasswordShorterThanMinimum_showsShortPassTip', () => {
        const input = createPasswordInput();
        $(input).passwordStrength(OPTIONS);

        typePassword(input, 'abc123');

        const $bar = $('.progress-bar');
        expect(document.querySelector('.password-strength__text').textContent).toBe(OPTIONS.shortPass);
        expect($bar.hasClass('bg-danger')).toBe(true);
        expect($bar[0].style.width).toBe('10%');
    });

    test('passwordStrength_givenCommonLowercaseWord_showsWeakTip', () => {
        const input = createPasswordInput();
        $(input).passwordStrength(OPTIONS);

        typePassword(input, 'password');

        const $bar = $('.progress-bar');
        expect(document.querySelector('.password-strength__text').textContent).toBe(OPTIONS.badPass);
        expect($bar.hasClass('bg-danger')).toBe(true);
    });

    test('passwordStrength_givenRepeatingPattern_showsWeakTipDespiteLength', () => {
        const input = createPasswordInput();
        $(input).passwordStrength(OPTIONS);

        typePassword(input, 'abababababab');

        const $bar = $('.progress-bar');
        expect(document.querySelector('.password-strength__text').textContent).toBe(OPTIONS.badPass);
        expect($bar.hasClass('bg-danger')).toBe(true);
    });

    test('passwordStrength_givenShortMixedCasePassword_showsMediumTip', () => {
        const input = createPasswordInput();
        $(input).passwordStrength(OPTIONS);

        typePassword(input, 'Password1');

        const $bar = $('.progress-bar');
        expect(document.querySelector('.password-strength__text').textContent).toBe(OPTIONS.goodPass);
        expect($bar.hasClass('bg-warning')).toBe(true);
    });

    test('passwordStrength_givenLongRandomPassword_showsStrongTip', () => {
        const input = createPasswordInput();
        $(input).passwordStrength(OPTIONS);

        typePassword(input, 'Tr7$kQm2!vLp9#Zx');

        const $bar = $('.progress-bar');
        expect(document.querySelector('.password-strength__text').textContent).toBe(OPTIONS.strongPass);
        expect($bar.hasClass('bg-success')).toBe(true);
        expect($bar[0].style.width).toBe('100%');
        expect($bar.attr('aria-valuenow')).toBe('100');
    });

    test('passwordStrength_givenRepeatInit_doesNotDuplicateWidget', () => {
        const input = createPasswordInput();

        $(input).passwordStrength(OPTIONS);
        $(input).passwordStrength(OPTIONS);

        expect(document.querySelectorAll('.password-strength').length).toBe(1);
    });

    test('passwordStrength_givenNonInputElement_doesNotThrowAndRendersNothing', () => {
        document.body.innerHTML = '<div><select id="not_a_password"></select></div>';

        expect(() => $('#not_a_password').passwordStrength(OPTIONS)).not.toThrow();
        expect(document.querySelector('.password-strength')).toBeNull();
    });

    test('passwordStrength_givenInputInsideInputGroup_rendersTheMeterBelowTheGroup', () => {
        // A password input sharing an .input-group with its reveal button: the meter belongs under
        // the whole group, not squeezed in beside the button
        document.body.innerHTML = '<div class="mb-3"><div class="input-group">' +
            '<input type="password" id="register_password" /><button type="button">show</button>' +
            '</div></div>';

        $('#register_password').passwordStrength(OPTIONS);

        const widget = document.querySelector('.password-strength');
        expect(widget).not.toBeNull();
        expect(widget.closest('.input-group')).toBeNull();
        expect(widget.parentElement.classList.contains('mb-3')).toBe(true);
        expect(widget.previousElementSibling.classList.contains('input-group')).toBe(true);
    });

    test('passwordStrength_givenStrongPasswordShortenedToWeak_swapsTheBarColour', () => {
        const input = createPasswordInput();
        $(input).passwordStrength(OPTIONS);

        typePassword(input, 'Tr7$kQm2!vLp9#Zx');
        typePassword(input, 'password');

        const bar = document.querySelector('.progress-bar');
        expect(bar.classList.contains('bg-danger')).toBe(true);
        expect(bar.classList.contains('bg-success')).toBe(false);
    });

    test('passwordStrength_givenChangeEvent_updatesTheMeter', () => {
        const input = createPasswordInput();
        $(input).passwordStrength(OPTIONS);

        input.value = 'abc123';
        $(input).trigger('change');

        expect(document.querySelector('.password-strength__text').textContent).toBe(OPTIONS.shortPass);
    });

    test('passwordStrength_givenNoOptions_usesTheDefaultTipsAndMinimumLength', () => {
        const input = createPasswordInput();
        $(input).passwordStrength();

        typePassword(input, 'abcdefg');

        expect(document.querySelector('.password-strength__text').textContent).toBe('The password is too short');
    });

    test('passwordStrength_givenCustomMinimumLength_appliesIt', () => {
        const input = createPasswordInput();
        $(input).passwordStrength({...OPTIONS, minimumLength: 12});

        typePassword(input, 'Password1');

        expect(document.querySelector('.password-strength__text').textContent).toBe(OPTIONS.shortPass);
    });
});
