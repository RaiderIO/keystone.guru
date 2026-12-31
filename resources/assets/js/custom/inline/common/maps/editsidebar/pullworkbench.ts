import {c} from '../../../../constants.ts';
import {DungeonMap} from '../../../../dungeonmap.ts';
import {AddKillZoneMapState} from '../../../../mapstate/addkillzonemapstate.ts';
import {MapObjectGroup} from '../../../../mapobjectgroups/mapobjectgroup.ts';
import {MapObject} from '../../../../models/mapobject.ts';
import {Signalable} from '../../../../signalable.ts';
import {PullUndo} from './pullundo.ts';
import type PickrModule from '@simonwep/pickr';

/** The windows that edit the open pull */
const MODAL_SELECTOR = '#map_killzonessidebar_killzone_description_modal, #map_killzonessidebar_killzone_spells_modal';

export class PullWorkBench extends Signalable {

    declare killZonesSidebar: CommonMapsKillZonesSidebar;
    declare killZone: KillZone | null;
    declare colorPicker: PickrModule | null;
    /** Set by activate(), which only runs on a page that edits a route */
    declare $workbench: JQuery;
    /** Set by activate(): the sidebar has no map before that */
    declare pullUndo: PullUndo;

    constructor(killZonesSidebar: CommonMapsKillZonesSidebar) {
        super();

        this.killZonesSidebar = killZonesSidebar;
        this.killZone = null;
        this.colorPicker = null;
    }

    activate() {
        console.assert(this instanceof PullWorkBench, 'this is not a PullWorkBench', this);

        let self = this;

        this.$workbench = $('#pull_sidebar_workbench');

        this.colorPicker = this._initColorPicker();
        this.pullUndo = new PullUndo(this.killZonesSidebar.map);
        this.pullUndo.activate();

        // If we finished adding a killzone (kill area) we refresh the workbench to update tooltips
        getState().getDungeonMap().register(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this, function (mapStateChangedEvent) {
            if (mapStateChangedEvent.data.previousMapState instanceof AddKillZoneMapState && self.isActive()) {
                self.editPull(self.killZone!.id, {forceReopen: true});
            }
        });

        // By this user, or by another one
        this.killZonesSidebar.map.mapObjectGroupManager.getKillZoneMapObjectGroup()!.register(MapObjectGroup.SIGNALS.OBJECT_DELETED, this, function (killZoneDeletedEvent) {
            if (self.isOpenFor(killZoneDeletedEvent.data.object)) {
                self._close();
            }
        });

        // Bootstrap ignores hide() while a window is still fading in
        $(MODAL_SELECTOR).on('shown.bs.modal', function () {
            if (!self.isActive()) {
                self._hideModals();
            }
        });
    }

    /**
     * @private
     */
    _close() {
        this.killZone = null;
        this.$workbench.hide();
        this.colorPicker?.hide();
        this._hideModals();
    }

    /**
     * @private
     */
    _hideModals() {
        $(MODAL_SELECTOR).each(function () {
            bootstrap.Modal.getInstance(this)?.hide();
        });
    }

    /**
     * Initializes a color picker.
     * @private
     */
    _initColorPicker(): PickrModule {
        console.assert(this instanceof PullWorkBench, 'this is not a PullWorkBench', this);

        let self = this;

        // Simple example, see optional options for more configuration.
        return Pickr.create(($.extend(true, {}, c.map.colorPickerDefaultOptions, {
            el: `#map_killzonessidebar_killzone_color`,
            default: '#000', // self.killZone.color
        }) as PickrModule.Options)).on('save', (color: PickrModule.HSVaColor, instance: PickrModule) => {
            // Apply the new color
            let newColor = '#' + color.toHEXA().join('');
            // Only save when the color is valid
            if (self.killZone!.color !== newColor && newColor.length === 7) {
                self.killZone!.color = newColor;
                self.killZone!.save();
            }

            // Reset ourselves
            instance.hide();
        });
    }

    isActive() {
        console.assert(this instanceof PullWorkBench, 'this is not a PullWorkBench', this);

        return this.killZone !== null;
    }

    /**
     * @param options
     * @param options.forceReopen Skip the "close on same id" toggle behavior. Used by
     *   internal refresh calls (after add/remove kill area) which pass the currently open pull's
     *   own id purely to re-render, and must not be mistaken for the external "click the edit
     *   button of the already-open pull again to close it" interaction.
     */
    editPull(killZoneId: number, {forceReopen = false}: {forceReopen?: boolean} = {}) {
        console.assert(this instanceof PullWorkBench, 'this is not a PullWorkBench', this);

        // Depress a toggle button
        let oldKillZoneId = null;
        if (this.killZone !== null) {
            if (!forceReopen) {
                $(`#map_killzonessidebar_killzone_${this.killZone.id}_edit`).each(function () {
                    bootstrap.Button.getOrCreateInstance(this).toggle();
                });
            }
            oldKillZoneId = this.killZone.id;
        }

        let killZoneMapObjectGroup = this.killZonesSidebar.map.mapObjectGroupManager.getKillZoneMapObjectGroup()!;

        this.killZone = killZoneMapObjectGroup.findMapObjectById(killZoneId);
        if (this.killZone === null) {
            console.warn(`Unable to find killzone ${killZoneId}!`);
            this._close();
            return;
        } else if (!forceReopen && oldKillZoneId === this.killZone.id) {
            // Toggle it off again since our keypress turned it on just now
            $(`#map_killzonessidebar_killzone_${this.killZone.id}_edit`).each(function () {
                bootstrap.Button.getOrCreateInstance(this).toggle();
            });
            this._close();
            return;
        } else {
            this.$workbench.show();
        }

        this._refreshHeader();

        this._initDescriptionButton();
        this._initKillAreaButton();
        this._initColorPickerButton();
        this._initChainedButton();
        this._initDeletePullButton();
    }

    /**
     *
     * @private
     */
    _initDescriptionButton() {
        console.assert(this instanceof PullWorkBench, 'this is not a PullWorkBench', this);

        let self = this;

        $(`#map_killzonessidebar_killzone_description_modal_label`).text(
            lang.get('js.pull_workbench_pull_description_label', {index: String(this.killZone!.index)})
        );
        $(`#map_killzonessidebar_killzone_description_modal_supported_html_tags`).text(
            lang.get('js.pull_workbench_pull_supported_tags_label', {tags: c.map.sanitizeTextDefaultAllowedTags.join(', ')})
        );
        let $supportedDomains = $(`#map_killzonessidebar_killzone_description_modal_supported_domains`).attr(
            'title',
            getState().getSanitizeAllowedDomains().join('<br>')
        );
        refreshTooltips($supportedDomains);

        $(`#map_killzonessidebar_killzone_description_modal_textarea`).val(
            this.killZone!.description ?? ''
        ).on('keydown', this._descriptionKeyDown);

        $(`#map_killzonessidebar_killzone_spells_modal_select`).val(
            this.killZone!.spellIds.map(String)
        );

        this._descriptionKeyDown();
        refreshSelectPickers();
        $(`#map_killzonessidebar_killzone_description_modal_save`).unbind('click').bind('click', function () {
            self.killZone!.description = ($(`#map_killzonessidebar_killzone_description_modal_textarea`).val() as string);
            self.killZone!.save();
        });
        $(`#map_killzonessidebar_killzone_spells_modal_save`).unbind('click').bind('click', function () {
            self.killZone!.setSpells(($(`#map_killzonessidebar_killzone_spells_modal_select`).val() as string[]));
            self.killZone!.save();
        });
    }

    _descriptionKeyDown() {
        // Show or hide the warning
        let description = ($(`#map_killzonessidebar_killzone_description_modal_textarea`).val() as string);

        $(`#map_killzonessidebar_killzone_description_modal_remaining_characters`).toggle(
            description.length > c.map.editsidebar.pullsWorkbench.description.maxLength *
            c.map.editsidebar.pullsWorkbench.description.warningThreshold
        ).text(
            lang.get('js.pull_workbench_pull_description_length', {
                current: String(description.length),
                max: String(c.map.editsidebar.pullsWorkbench.description.maxLength)
            })
        );
    }

    /**
     *
     * @private
     */
    _initKillAreaButton() {
        console.assert(this instanceof PullWorkBench, 'this is not a PullWorkBench', this);

        let self = this;

        /**
         * Code to prevent calling refreshTooltips too often
         */
        let $killAreaLabel = $(`#map_killzonessidebar_killzone_kill_area_label`);
        let $killAreaButton = $(`#map_killzonessidebar_killzone_has_killzone`);
        let $killAreaIcon = $(`#map_killzonessidebar_killzone_has_killzone_icon`);

        let resultMessage: string;
        // Set and is currently 0
        if (this.killZone!.hasKillArea()) {
            // It was not, update it
            resultMessage = lang.get('js.pull_workbench_remove_kill_area_label');
            $killAreaButton.removeClass('btn-primary').addClass('btn-danger');
            $killAreaIcon.removeClass('fa-bullseye').addClass('fa-ban');
        } else {
            // Default
            resultMessage = lang.get('js.pull_workbench_add_kill_area_label');
            $killAreaButton.removeClass('btn-danger').addClass('btn-primary');
            $killAreaIcon.removeClass('fa-ban').addClass('fa-bullseye');
        }

        $killAreaLabel.attr('title', resultMessage).refreshTooltips();

        let $hasKillZone = $(`#map_killzonessidebar_killzone_has_killzone`).unbind('click').bind('click', function () {
            if (self.killZone!.layer === null) {
                getState().getDungeonMap().setMapState(
                    new AddKillZoneMapState(getState().getDungeonMap(), self.killZone!)
                );
            } else {
                self.killZone!.removeKillArea();

                // Re-init the workbench
                self.editPull(self.killZone!.id, {forceReopen: true});
            }
        });

        // Sync the toggle button's pressed state to whether we actually have a killzone layer.
        // Compare against the current state rather than blindly toggling - this method may run
        // more than once for the same pull (e.g. a `forceReopen` refresh after add/remove).
        let hasKillArea = self.killZone!.hasKillArea();
        $hasKillZone.each(function () {
            if (this.classList.contains('active') !== hasKillArea) {
                bootstrap.Button.getOrCreateInstance(this).toggle();
            }
        });
    }

    /**
     *
     * @private
     */
    _initColorPickerButton() {
        console.assert(this instanceof PullWorkBench, 'this is not a PullWorkBench', this);

        if (this.colorPicker !== null) {
            // SetColor is slow, check if we really need to set it
            let oldColor = '#' + this.colorPicker.getColor().toHEXA().join('');
            if (oldColor !== this.killZone!.color) {
                // Silent, or the picker's save event saves a pull whose color is written differently, such as #ABC.
                // A silent setColor() leaves the button as it was.
                this.colorPicker.setColor(this.killZone!.color, true);
                this.colorPicker.applyColor(true);
            }
        } else {
            console.warn('Color picker not found!', this.killZone, this.killZone!.id);
        }
    }

    /**
     *
     * @private
     */
    _initChainedButton() {
        console.assert(this instanceof PullWorkBench, 'this is not a PullWorkBench', this);

        $(`#map_killzonessidebar_killzone_chained`).unbind('click').bind('click', () => {
            this.killZone!.setChained(!this.killZone!.chained);
            this.killZone!.save();

            this.killZonesSidebar._updatePullTexts(this.killZone!.getIndex());
        });

        this.refreshChainedButton();
    }

    isOpenFor(killZone: KillZone): boolean {
        return this.killZone === killZone;
    }

    /**
     * Shows what another user, a reorder or a deleted pull may have changed of the open pull.
     */
    refresh() {
        this._refreshHeader();
        this.refreshChainedButton();
    }

    /**
     * @private
     */
    _refreshHeader() {
        $(`#pull_sidebar_workbench_header`).text(
            lang.get('js.pull_workbench_header_label', {index: String(this.killZone!.index)})
        );
    }

    /**
     * Shows whether the open pull is chained.
     */
    refreshChainedButton() {
        console.assert(this instanceof PullWorkBench, 'this is not a PullWorkBench', this);

        let isFirstPull = this.killZone!.getPreviousKillZone() === null;
        let isChained = this.killZone!.getChainedPreviousKillZone() !== null;

        $(`#map_killzonessidebar_killzone_chained`)
            .toggleClass('active', isChained)
            .attr('aria-pressed', String(isChained))
            .prop('disabled', isFirstPull);

        let label = lang.get(isFirstPull ? 'js.pull_workbench_chain_first_pull_label' : 'js.pull_workbench_chain_label');
        let $label = $(`#map_killzonessidebar_killzone_chained_label`);
        if ($label.data('label') !== label) {
            $label.data('label', label).attr('title', label).refreshTooltips();
        }
    }

    /**
     *
     * @private
     */
    _initDeletePullButton() {
        $(`#map_killzonessidebar_killzone_delete`).unbind('click').bind('click', this._deleteKillZoneClicked.bind(this));

        this._refreshDeletePullButton();
    }

    /**
     * Shows whether the open pull is being deleted. All pulls share the button, so it follows the pull that is open.
     * @private
     */
    _refreshDeletePullButton() {
        let isDeleting = this.killZone !== null && this.killZone._isDeleteInFlight;

        $(`#map_killzonessidebar_killzone_delete i`)
            .toggleClass('fa-trash', !isDeleting)
            .toggleClass('fa-circle-notch fa-spin', isDeleting);
    }

    /**
     * Called whenever the trash icon is clicked and the killzone should be deleted
     * @private
     */
    _deleteKillZoneClicked() {
        // Another pull may be open by the time the server answers
        let killZone = this.killZone;

        // Prevent double deletes if user presses the button twice in a row
        if (killZone === null || killZone._isDeleteInFlight) {
            return;
        }

        // Deleting takes its enemies away
        let offerRestore = this.pullUndo.prepareRestore(killZone);
        killZone.register(MapObject.SIGNALS.DELETE_SUCCESS, this, offerRestore);
        killZone.register(MapObject.SIGNALS.DELETE_ERROR, this, () => {
            killZone.unregister([MapObject.SIGNALS.DELETE_SUCCESS, MapObject.SIGNALS.DELETE_ERROR], this);

            this._refreshDeletePullButton();
        });

        killZone.delete();
        this._refreshDeletePullButton();
    }
}
