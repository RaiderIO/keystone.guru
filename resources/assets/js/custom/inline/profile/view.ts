import {InlineCode} from '../inlinecode.ts';
import {showSuccessNotification} from '../layouts/app.ts';

/**
 * @typedef {Object} ProfileViewOptions
 * @property {Object} user
 * @property {string|null} followUrl Set when the viewer may follow this creator.
 */

/**
 * @property {ProfileViewOptions} options
 */
export class ProfileView extends InlineCode {

    activate() {
        super.activate();

        let code = /** @type {DungeonRouteTable} */ (_inlineManager.getInlineCode('dungeonroute/table'));
        let tableView = code.getTableView();
        tableView.setUser(this.options.user);

        this._setupFollow();
    }

    _setupFollow() {
        let self = this;

        $('#creator_follow').unbind('click').bind('click', function () {
            // If the viewer was not following, they are now
            self._follow(parseInt($(this).data('following')) === 0);
        });
    }

    /**
     * Follows the creator whose profile this is, or stops following them.
     * @param value bool
     */
    _follow(value) {
        let self = this;

        $.ajax({
            type: !value ? 'DELETE' : 'POST',
            url: this.options.followUrl,
            dataType: 'json',
            success: function () {
                self._setFollowing(value);
                showSuccessNotification(lang.get(value ? 'js.creator_follow_added_success' : 'js.creator_follow_removed_success'));
            }
        });
    }

    /**
     * @param value bool
     */
    _setFollowing(value) {
        $('#creator_follow').data('following', value ? 1 : 0);
        $('#creator_following').css('display', value ? 'inherit' : 'none');
        $('#creator_not_following').css('display', value ? 'none' : 'inherit');
    }
}
