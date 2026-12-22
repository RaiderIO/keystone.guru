import {installFakeNoty, shownTexts} from '../../../test/noty.js';
import {ProfileEdit} from './edit.ts';

globalThis.$ = globalThis.jQuery = require('jquery');

const options = {
    subscriptionsTableSelector: '#profile_subscriptions_table',
    subscriptionsEmptySelector: '#profile_subscriptions_empty',
    subscriptionUnfollowSelector: '.profile_subscription_unfollow',
};

/**
 * Mirrors profile/edittabs/subscriptions.blade.php.
 * @param {Array<string>} unfollowUrls
 */
function renderTab(unfollowUrls) {
    const rows = unfollowUrls.map((url) => `
        <tr><td><button type="button" class="profile_subscription_unfollow" data-unfollow-url="${url}">Unfollow</button></td></tr>`).join('');

    document.body.innerHTML = `
        <p id="profile_subscriptions_empty" style="display: none;">Empty</p>
        <table id="profile_subscriptions_table"><tbody>${rows}</tbody></table>`;
}

/**
 * @returns {ProfileEdit}
 */
function buildProfileEdit() {
    return new ProfileEdit('profile/edit', 'profile/edit', options);
}

describe('ProfileEdit._setupSubscriptions', () => {
    let notifications;

    beforeEach(() => {
        globalThis.lang = {get: (key) => key};
        notifications = installFakeNoty();
    });

    afterEach(() => {
        vi.restoreAllMocks();
        document.body.innerHTML = '';
        delete globalThis.Noty;
    });

    it('click_givenTwoFollows_deletesTheFollowAndRemovesOnlyThatRow', () => {
        // Arrange
        const ajaxSpy = vi.spyOn($, 'ajax').mockImplementation((ajaxOptions) => ajaxOptions.success());
        renderTab(['/ajax/profile/first/follow', '/ajax/profile/second/follow']);
        buildProfileEdit()._setupSubscriptions();

        // Act
        $('.profile_subscription_unfollow').first().trigger('click');

        // Assert
        expect(ajaxSpy).toHaveBeenCalledWith(expect.objectContaining({type: 'DELETE', url: '/ajax/profile/first/follow'}));
        expect($('.profile_subscription_unfollow').map((i, el) => $(el).data('unfollow-url')).get()).toEqual(['/ajax/profile/second/follow']);
        expect($('#profile_subscriptions_empty').css('display')).toBe('none');
        expect(shownTexts(notifications, 'success')).toEqual(['js.creator_follow_removed_success']);
    });

    it('click_givenTheLastFollow_hidesTheTableAndShowsTheEmptyState', () => {
        // Arrange
        vi.spyOn($, 'ajax').mockImplementation((ajaxOptions) => ajaxOptions.success());
        renderTab(['/ajax/profile/only/follow']);
        buildProfileEdit()._setupSubscriptions();

        // Act
        $('.profile_subscription_unfollow').trigger('click');

        // Assert
        expect($('#profile_subscriptions_table').css('display')).toBe('none');
        expect($('#profile_subscriptions_empty').css('display')).not.toBe('none');
    });

    it('click_givenTheRequestFails_keepsTheRowAndReenablesTheButton', () => {
        // Arrange
        vi.spyOn($, 'ajax').mockImplementation((ajaxOptions) => ajaxOptions.error({}, 'error', 'Server Error'));
        renderTab(['/ajax/profile/only/follow']);
        buildProfileEdit()._setupSubscriptions();

        // Act
        $('.profile_subscription_unfollow').trigger('click');

        // Assert
        expect($('.profile_subscription_unfollow').length).toBe(1);
        expect($('.profile_subscription_unfollow').prop('disabled')).toBe(false);
        expect(shownTexts(notifications, 'error')).toHaveLength(1);
        expect(shownTexts(notifications, 'success')).toEqual([]);
    });
});
