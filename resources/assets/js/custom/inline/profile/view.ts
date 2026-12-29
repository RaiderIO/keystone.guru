import {ajaxRequest} from '../../ajaxrequest.ts';
import {InlineCode} from '../inlinecode.ts';
import {showSuccessNotification} from '../layouts/app.ts';

export interface ProfileViewOptions {
    user: {id: number};
    /** Set when the viewer may follow this creator. */
    followUrl: string | null;
}

export class ProfileView extends InlineCode {
    declare options: ProfileViewOptions;

    activate() {
        super.activate();

        let code = (_inlineManager.getInlineCode('dungeonroute/table') as DungeonRouteTable);
        let tableView = code.getTableView();
        tableView.setUser!(this.options.user);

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
     */
    _follow(value: boolean) {
        let self = this;

        ajaxRequest({
            type: !value ? 'DELETE' : 'POST',
            url: this.options.followUrl!,
            dataType: 'json',
            success: function () {
                self._setFollowing(value);
                showSuccessNotification(lang.get(value ? 'js.creator_follow_added_success' : 'js.creator_follow_removed_success'));
            }
        });
    }

    _setFollowing(value: boolean) {
        $('#creator_follow').data('following', value ? 1 : 0);
        $('#creator_following').css('display', value ? 'inherit' : 'none');
        $('#creator_not_following').css('display', value ? 'none' : 'inherit');
    }
}
