// Follows the global-script recipe from common/maps/map.favorite.test.js: stub the collaborators the
// class body touches at load time, then require the source.

globalThis.$ = globalThis.jQuery = require('jquery');

const {InlineCode} = require('../inlinecode');
globalThis.InlineCode = InlineCode;

const {ProfileView} = require('./view');

const followUrl = '/ajax/profile/the_public_key/follow';

/**
 * Mirrors the follow button in profile/view.blade.php.
 * @param {boolean} following
 */
function renderButton(following) {
    document.body.innerHTML = `
        <button type="button" id="creator_follow" data-following="${following ? '1' : '0'}">
            <span id="creator_not_following" style="display: ${following ? 'none' : 'inherit'}">Follow</span>
            <span id="creator_following" style="display: ${following ? 'inherit' : 'none'}">Following</span>
        </button>`;
}

/**
 * @returns {ProfileView}
 */
function buildProfileView() {
    return new ProfileView('profile/view', 'profile/view', {followUrl: followUrl});
}

describe('ProfileView._setupFollow', () => {
    let ajaxSpy;

    beforeEach(() => {
        globalThis.lang = {get: (key) => key};
        globalThis.showSuccessNotification = vi.fn();
        ajaxSpy = vi.spyOn($, 'ajax').mockImplementation((options) => {
            options.success();
        });
    });

    afterEach(() => {
        vi.clearAllMocks();
        document.body.innerHTML = '';
    });

    it('click_givenNotFollowing_postsAndShowsFollowing', () => {
        // Arrange
        renderButton(false);
        buildProfileView()._setupFollow();

        // Act
        $('#creator_follow').trigger('click');

        // Assert
        expect(ajaxSpy).toHaveBeenCalledWith(expect.objectContaining({type: 'POST', url: followUrl}));
        expect(showSuccessNotification).toHaveBeenCalledWith('js.creator_follow_added_success');
        expect($('#creator_following').css('display')).not.toBe('none');
        expect($('#creator_not_following').css('display')).toBe('none');
    });

    it('click_givenFollowing_deletesAndShowsNotFollowing', () => {
        // Arrange
        renderButton(true);
        buildProfileView()._setupFollow();

        // Act
        $('#creator_follow').trigger('click');

        // Assert
        expect(ajaxSpy).toHaveBeenCalledWith(expect.objectContaining({type: 'DELETE', url: followUrl}));
        expect(showSuccessNotification).toHaveBeenCalledWith('js.creator_follow_removed_success');
        expect($('#creator_following').css('display')).toBe('none');
        expect($('#creator_not_following').css('display')).not.toBe('none');
    });

    it('click_givenTwoClicks_followsThenUnfollows', () => {
        // Arrange
        renderButton(false);
        buildProfileView()._setupFollow();

        // Act
        $('#creator_follow').trigger('click');
        $('#creator_follow').trigger('click');

        // Assert
        expect(ajaxSpy.mock.calls.map((call) => call[0].type)).toEqual(['POST', 'DELETE']);
    });

    it('click_givenRequestFails_keepsTheButtonAsItWas', () => {
        // Arrange
        ajaxSpy.mockImplementation(() => {
        });
        renderButton(false);
        buildProfileView()._setupFollow();

        // Act
        $('#creator_follow').trigger('click');

        // Assert
        expect(showSuccessNotification).not.toHaveBeenCalled();
        expect($('#creator_following').css('display')).toBe('none');
        expect($('#creator_not_following').css('display')).not.toBe('none');
    });
});
