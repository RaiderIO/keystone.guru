import {ajaxRequest} from '../../../ajaxrequest.ts';
import {PUBLISHED_STATE_UNPUBLISHED} from '../../../constants.ts';
import {KillZoneMapObjectGroup} from '../../../mapobjectgroups/killzonemapobjectgroup.ts';
import {getKillZoneMapObjectGroup} from '../../../util.ts';
import {InlineCode} from '../../inlinecode.ts';

export interface CommonDungeonRoutePublishOptions {
    /** The server-rendered common.forms.publishedstate select. */
    publishSelector: string;
    publishStatesAvailable: string[];
    publishUrl: string;
}

export class CommonDungeonRoutePublish extends InlineCode {

    declare options: CommonDungeonRoutePublishOptions;

    activate() {
        super.activate();

        let self = this;

        let $select = $(this.options.publishSelector);

        // When changed, trigger the change in the backend too
        $select.bind('change', function () {
            self._setPublished($(this).val() as string);
        });

        // Only the route editor has a map (and thus kill zones) to check the required enemies against
        let killZoneMapObjectGroup = getKillZoneMapObjectGroup();
        if (killZoneMapObjectGroup !== null) {
            this._refreshRequiredEnemiesState();
            // KillZone.setEnemies() suppresses the per-enemy signals and emits only enemieschanged - that is the
            // path remote/live-session updates take, so all three are needed to keep the state fresh
            killZoneMapObjectGroup.register(KillZoneMapObjectGroup.SIGNALS.KILLZONE_ENEMYADDED, this, this._refreshRequiredEnemiesState.bind(this));
            killZoneMapObjectGroup.register(KillZoneMapObjectGroup.SIGNALS.KILLZONE_ENEMYREMOVED, this, this._refreshRequiredEnemiesState.bind(this));
            killZoneMapObjectGroup.register(KillZoneMapObjectGroup.SIGNALS.KILLZONE_ENEMIESCHANGED, this, this._refreshRequiredEnemiesState.bind(this));
        }
    }

    cleanup() {
        let killZoneMapObjectGroup = getKillZoneMapObjectGroup();
        if (killZoneMapObjectGroup !== null) {
            killZoneMapObjectGroup.unregister(KillZoneMapObjectGroup.SIGNALS.KILLZONE_ENEMYADDED, this);
            killZoneMapObjectGroup.unregister(KillZoneMapObjectGroup.SIGNALS.KILLZONE_ENEMYREMOVED, this);
            killZoneMapObjectGroup.unregister(KillZoneMapObjectGroup.SIGNALS.KILLZONE_ENEMIESCHANGED, this);
        }

        super.cleanup();
    }

    /**
     * A route that does not kill all required enemies may not be published - but it must always remain possible to
     * _unpublish_ it, so only the publishing options are disabled rather than the select as a whole.
     * @private
     */
    _refreshRequiredEnemiesState() {
        let hasKilledAllRequiredEnemies = getKillZoneMapObjectGroup()!.hasKilledAllRequiredEnemies();
        let $select = $(this.options.publishSelector);

        $select.find('option').each((index, option) => {
            if (option.value === PUBLISHED_STATE_UNPUBLISHED) {
                return;
            }

            // Never re-enable an option that was unavailable for another reason to begin with
            let isAvailable = this.options.publishStatesAvailable.includes(option.value);
            option.disabled = !isAvailable || !hasKilledAllRequiredEnemies;
        });

        refreshSelectPickers();

        $('#map_route_publish_container')
            .attr('data-toggle', 'tooltip')
            .attr('title', hasKilledAllRequiredEnemies ? '' : lang.get('js.cannot_change_sharing_settings_not_all_required_enemies_killed'))
            .refreshTooltips();
    }

    /**
     * @param value Must be one of the available published states
     * @private
     */
    _setPublished(value: string) {
        ajaxRequest({
            type: 'POST',
            url: this.options.publishUrl,
            dataType: 'json',
            data: {
                published_state: value
            },
            success: function (json) {
                showSuccessNotification(lang.get('js.route_published_state_changed'));
            }
        });
    }
}
