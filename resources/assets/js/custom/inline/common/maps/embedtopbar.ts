import {METRIC_CATEGORY_DUNGEON_ROUTE_MDT_COPY, METRIC_TAG_MDT_COPY_EMBED} from '../../../constants.ts';
import {copyToClipboard} from '../../../util.ts';
import {InlineCode} from '../../inlinecode.ts';
import type {SidebarNavigationOptions} from './sidebarnavigation.ts';

/** The embeds have no sidebar to open or close: only the floor select is used. */
export interface CommonMapsEmbedTopBarOptions extends Pick<SidebarNavigationOptions, 'switchDungeonFloorSelect' | 'defaultSelectedFloorId'> {
    mdtStringCopyEnabled: boolean;
}

export class CommonMapsEmbedTopBar extends InlineCode {

    declare options: CommonMapsEmbedTopBarOptions;
    declare sidebar: SidebarNavigation;

    constructor(id: string, bladePath: string, options: CommonMapsEmbedTopBarOptions) {
        super(id, bladePath, options);

        this.sidebar = new SidebarNavigation(options);
    }

    activate() {
        super.activate();

        this.sidebar.activate();

        $('#embed_copy_mdt_string').unbind('click').bind('click', this._fetchMdtExportStringAndCopy.bind(this));

        refreshTooltips();
    }

    cleanup() {
        super.cleanup();

        this.sidebar.cleanup();
    }

    /**
     * @private
     */
    _fetchMdtExportStringAndCopy() {
        if (!this.options.mdtStringCopyEnabled) {
            console.log(`Not exporting MDT string - not enabled for dungeon`);
            return;
        }

        // The explore and heatmap embeds share this top bar with a map context that has no dungeon
        // route, hence no signed export url - they pass mdtStringCopyEnabled false, but don't rely on it
        let mdtExportUrl = (getState().getMapContext() as Partial<MapContextDungeonRoute>).getMdtExportUrl?.();
        if (!mdtExportUrl) {
            console.log(`Not exporting MDT string - no export url in the map context`);
            return;
        }

        $.ajax({
            type: 'GET',
            url: mdtExportUrl,
            dataType: 'json',
            beforeSend: function () {
                $('#embed_copy_mdt_string_loader').show();
                $('#embed_copy_mdt_string').hide();
            },
            success: function (json) {
                copyToClipboard(json.mdt_string, null, 2000);

                getState().sendMetricForDungeonRoute(METRIC_CATEGORY_DUNGEON_ROUTE_MDT_COPY, METRIC_TAG_MDT_COPY_EMBED);
            },
            error: mdtExportAjaxErrorFn,
            complete: function () {
                $('#embed_copy_mdt_string_loader').hide();
                $('#embed_copy_mdt_string').show();
            }
        });
    }
}
