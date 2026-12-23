import jQuery from 'jquery';
import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import {installFakeNoty, shownTexts} from '../../../test/noty.js';
import {ProfileEdit, type ProfileEditOptions} from './edit.ts';

interface ShownConfirm {
    buttons: Array<{attributes?: {id: string}, callback: (noty: {close: () => void}) => void}>;
}

describe('ProfileEdit._setupBattleNetUnlink', () => {
    let form: HTMLFormElement;
    let submit: ReturnType<typeof vi.spyOn>;
    let notifications: Array<object>;

    beforeEach(() => {
        Object.assign(globalThis, {$: jQuery, jQuery, lang: {get: (key: string) => key}});
        notifications = installFakeNoty();
        document.body.innerHTML = '<form id="profile_battlenet_unlink_form"><button type="submit">Unlink</button></form>';
        form = document.querySelector('form')!;
        submit = vi.spyOn(form, 'submit').mockImplementation(() => {});

        const options = {battleNetUnlinkFormSelector: '#profile_battlenet_unlink_form'} as ProfileEditOptions;
        new ProfileEdit('profile/edit', 'profile/edit', options)._setupBattleNetUnlink();
    });

    afterEach(() => {
        document.body.innerHTML = '';
        Reflect.deleteProperty(globalThis, 'Noty');
    });

    it('submit_givenNoAnswerYet_asksAndDoesNotUnlink', () => {
        // Act
        const isSubmitted = form.dispatchEvent(new Event('submit', {bubbles: true, cancelable: true}));

        // Assert
        expect(isSubmitted).toBe(false);
        expect(shownTexts(notifications, 'confirm')).toEqual([expect.stringContaining('js.battlenet_unlink_confirm')]);
        expect(submit).not.toHaveBeenCalled();
    });

    it('submit_givenAConfirmation_unlinks', () => {
        // Arrange
        form.dispatchEvent(new Event('submit', {bubbles: true, cancelable: true}));
        const [confirm] = notifications as ShownConfirm[];

        // Act
        confirm!.buttons.find((button) => button.attributes?.id === 'yes-button')!.callback({close: () => {}});

        // Assert
        expect(submit).toHaveBeenCalledOnce();
    });
});
