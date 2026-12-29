import {guardedAjaxClick, showSuccessNotification} from '../../layouts/app.ts';

export interface LineupSpecialization {
    id: number;
    key: string;
    /** A translation key, like the name of a class. */
    name: string;
    isTank: boolean;
}

export interface LineupClass {
    id: number;
    key: string;
    name: string;
    specializations: LineupSpecialization[];
}

export interface LineupMember {
    userId: number;
    name: string;
}

export interface LineupSlot {
    position: number;
    character_class_id: number;
    character_class_specialization_id: number;
    user_id: number | null;
}

export interface Lineup {
    id: number;
    name: string;
    version: string;
    slots: LineupSlot[];
}

/** A lineup whose assigned routes a new one can start with. */
export interface LineupRoutesSource {
    id: number;
    name: string;
    /** Of the routes that would be copied. */
    routeCount: number;
}

/** What became of the routes of the lineup the new one started with. */
export interface CopiedRoutes {
    copied: number;
    left_out: number;
}

export interface LineupDialogOptions {
    dialogSelector: string;
    lineupUrl: string;
    classes: LineupClass[];
    /** Called with the lineup as the server stored it. */
    onSaved: (lineup: Lineup, isNew: boolean) => void;
    /** Called when somebody else changed or deleted the lineup. */
    onOutdated: () => void;
    /** Called when the dialog is gone, to put the focus back on the page. */
    onHidden: () => void;
}

type SlotField = 'class' | 'specialization' | 'member';

interface SlotOption {
    value: number;
    text: string;
    cssClass?: string;
}

const TANK_POSITION = 1;

/**
 * Creates a lineup or changes one. The markup is team/lineups/modal.blade.php.
 */
export class LineupDialog {
    declare _options: LineupDialogOptions;
    declare _lineup: Lineup | null;
    declare _members: LineupMember[];
    declare _routesSources: LineupRoutesSource[];
    /** Whether the name still follows the tank. */
    declare _isNameSuggested: boolean;

    constructor(options: LineupDialogOptions) {
        this._options = options;
        this._lineup = null;
        this._members = [];
        this._routesSources = [];
        this._isNameSuggested = true;
    }

    activate() {
        this._find('form').on('submit', submitEvent => {
            submitEvent.preventDefault();
            this._save();
        });
        this._find('select[data-field]').on('change', changeEvent => this._onSlotChanged(changeEvent.currentTarget as HTMLSelectElement));
        this._find('[name="name"]').on('input', () => {
            this._isNameSuggested = this._lineup === null && this._getName() === '';
            this._showError('');
        });
        this._find('.team_lineup_party_toggle').on('click', () => this._showParty(!this._isPartyShown()));
        $(this._options.dialogSelector).on('hidden.bs.modal', () => this._options.onHidden());
    }

    /**
     * @param lineup Null to create one
     * @param members Of the team, everybody who has a slot in the lineup included
     * @param routesSources The lineups that have routes to start a new one with
     */
    open(lineup: Lineup | null, members: LineupMember[], routesSources: LineupRoutesSource[] = []) {
        this._lineup = lineup;
        this._members = members;
        this._routesSources = lineup === null ? routesSources : [];
        this._isNameSuggested = lineup === null;

        this._find('#team_lineup_modal_title').text(lang.get(lineup === null ? 'js.team_lineup_title_new' : 'js.team_lineup_title_edit'));
        this._find('.team_lineup_save').text(lang.get(lineup === null ? 'js.team_lineup_save_new' : 'js.team_lineup_save_edit'));
        this._find('[name="name"]').val(lineup?.name ?? '');

        for (let position of this._getPositions()) {
            let slot = lineup?.slots.find(candidate => candidate.position === position);

            this._fillClasses(position, slot?.character_class_id ?? 0);
            this._fillSpecializations(position, slot?.character_class_specialization_id ?? 0);
            this._showSlotError(position, '');
        }
        this._fillMembers(new Map(lineup?.slots.map(slot => [slot.position, slot.user_id ?? 0])));
        this._fillRoutesSources();
        refreshSelectPickers();

        this._showError('');
        this._showParty(lineup?.slots.some(slot => slot.position !== TANK_POSITION) ?? false);
        this._getModal().show();
    }

    /**
     * @private
     */
    _onSlotChanged(select: HTMLSelectElement) {
        let position = parseInt(select.closest<HTMLElement>('[data-position]')!.dataset.position!);

        if (select.dataset.field === 'class') {
            this._onClassChanged(position);
        } else if (select.dataset.field === 'specialization') {
            this._onSpecializationChanged(position);
        } else {
            this._fillMembers(this._getMembers());
        }
        refreshSelectPickers();

        this._showSlotError(position, '');
        this._showError('');
        this._suggestName();
    }

    /**
     * Most classes have one specialization that tanks: choosing the class chooses that one as well.
     * @private
     */
    _onClassChanged(position: number) {
        let specializations = this._getClass(position)?.specializations.filter(candidate => this._isAllowed(position, candidate)) ?? [];
        let current = this._getValue(position, 'specialization');
        let isKept = specializations.some(candidate => candidate.id === current);

        this._fillSpecializations(position, isKept ? current : (specializations.length === 1 ? specializations[0]!.id : 0));
    }

    /**
     * @private
     */
    _onSpecializationChanged(position: number) {
        let specializationId = this._getValue(position, 'specialization');
        let characterClass = this._options.classes.find(candidate => candidate.specializations
            .some(specialization => specialization.id === specializationId));

        if (characterClass !== undefined && characterClass.id !== this._getValue(position, 'class')) {
            this._fillClasses(position, characterClass.id);
            this._fillSpecializations(position, specializationId);
        }
    }

    /**
     * @private
     */
    _fillClasses(position: number, selected: number) {
        this._fill(position, 'class', selected, lang.get('js.class_select'), this._options.classes
            .filter(characterClass => characterClass.specializations.some(specialization => this._isAllowed(position, specialization)))
            .map(characterClass => ({
                value: characterClass.id,
                text: lang.get(characterClass.name),
                cssClass: `class_icon_${this._getClassIconKey(characterClass)}`,
            })));
    }

    /**
     * Those of the chosen class, or of every class while none is chosen.
     * @private
     */
    _fillSpecializations(position: number, selected: number) {
        let chosenClass = this._getClass(position);
        let classes = chosenClass === undefined ? this._options.classes : [chosenClass];

        this._fill(position, 'specialization', selected, lang.get('js.specialization_select'), classes.flatMap(characterClass => characterClass.specializations
            .filter(specialization => this._isAllowed(position, specialization))
            .map(specialization => ({
                value: specialization.id,
                text: chosenClass === undefined ? this._getFullName(characterClass, specialization) : lang.get(specialization.name),
                cssClass: `spec_icon_${this._getClassIconKey(characterClass)}-${specialization.key}`,
            }))));
    }

    /**
     * A member plays one slot at most, so the ones who have a slot are left out of the others.
     *
     * @param members User ids by position
     * @private
     */
    _fillMembers(members: Map<number, number>) {
        for (let position of this._getPositions()) {
            let taken = [...members].filter(([other]) => other !== position).map(([, userId]) => userId);

            this._fill(position, 'member', members.get(position) ?? 0, lang.get('js.team_lineup_anyone'), this._members
                .filter(member => !taken.includes(member.userId))
                .map(member => ({value: member.userId, text: member.name})));
        }
    }

    /**
     * With several to choose from the moderator has to say which one is meant.
     * @private
     */
    _fillRoutesSources() {
        let sources = this._routesSources;
        let selected = sources.length === 1 ? sources[0]!.id : '';

        this._find('.team_lineup_routes').prop('hidden', sources.length === 0);
        this._find('[name="routes_from_lineup_id"]').empty().append(
            $('<option>', {value: '', text: lang.get('js.team_lineup_routes_from_none')}),
            ...sources.map(source => $('<option>', {
                value: source.id,
                text: lang.get(source.routeCount === 1 ? 'js.team_lineup_routes_from_one' : 'js.team_lineup_routes_from_many', {
                    name: source.name,
                    count: source.routeCount,
                }),
            })),
        ).val(`${selected}`);
    }

    /**
     * The options look like the ones of common/group/composition. Refresh the select pickers afterwards.
     * @private
     */
    _fill(position: number, field: SlotField, selected: number, placeholder: string, options: SlotOption[]) {
        let $select = this._findField(position, field);

        $select.empty().append($('<option>', {value: '0', text: placeholder}));
        for (let option of options) {
            let $option = $('<option>', {value: option.value, text: option.text});
            if (option.cssClass !== undefined) {
                // The select shows this as HTML
                $option.attr('data-content', Handlebars.templates['composition_icon_option_template']!({
                    name: option.text,
                    css_class: option.cssClass,
                }));
            }
            $select.append($option);
        }
        $select.val(`${selected}`);
    }

    /**
     * @private
     */
    _suggestName() {
        if (!this._isNameSuggested) {
            return;
        }

        let $name = this._find('[name="name"]');
        let characterClass = this._getClass(TANK_POSITION);
        let specializationId = this._getValue(TANK_POSITION, 'specialization');
        let specialization = characterClass?.specializations.find(candidate => candidate.id === specializationId);
        if (characterClass === undefined || specialization === undefined) {
            $name.val('');
            return;
        }

        let member = this._members.find(candidate => candidate.userId === this._getValue(TANK_POSITION, 'member'));
        let fullName = this._getFullName(characterClass, specialization);
        let suggestion = member === undefined ? fullName : lang.get('js.team_lineup_name_of_member', {
            member: member.name,
            specialization: fullName,
        });

        $name.val(suggestion.length > ($name[0] as HTMLInputElement).maxLength ? fullName : suggestion);
    }

    /**
     * @private
     */
    _save() {
        let slots = this._getSlots();
        for (let slot of slots) {
            if (slot.character_class_id === 0 || slot.character_class_specialization_id === 0) {
                this._failSlot(slot.position, lang.get(slot.position === TANK_POSITION ?
                    'js.team_lineup_tank_missing' :
                    'js.team_lineup_specialization_missing'), slot.character_class_id === 0 ? 'class' : 'specialization');
                return;
            }
        }
        if (this._getName() === '') {
            this._showError(lang.get('js.team_lineup_name_missing'));
            this._find('[name="name"]').trigger('focus');
            return;
        }

        let isNew = this._lineup === null;
        let routesSource = this._routesSources.find(source => `${source.id}` === this._find('[name="routes_from_lineup_id"]').val());
        this._showError('');

        guardedAjaxClick(this._find('.team_lineup_save'), {
            type: 'POST',
            url: isNew ? this._options.lineupUrl : `${this._options.lineupUrl}/${this._lineup!.id}`,
            dataType: 'json',
            data: {
                ...(isNew ? {routes_from_lineup_id: routesSource?.id ?? ''} : {_method: 'PUT', version: this._lineup!.version}),
                name: this._getName(),
                // An empty field reads as null
                slots: slots.map(slot => ({...slot, user_id: slot.user_id ?? ''})),
            },
            success: (response: {data: Lineup, copied_routes?: CopiedRoutes | null}) => {
                showSuccessNotification(isNew ?
                    this._describeCreated(routesSource, response.copied_routes ?? null) :
                    lang.get('js.team_lineup_saved'));
                this._getModal().hide();
                this._options.onSaved(response.data, isNew);
            },
            error: (xhr: JQuery.jqXHR) => this._onSaveFailed(xhr, slots),
        });
    }

    /**
     * Says which routes the new lineup runs, as HTML.
     * @private
     */
    _describeCreated(source: LineupRoutesSource | undefined, copiedRoutes: CopiedRoutes | null): string {
        if (source === undefined || copiedRoutes === null) {
            return lang.get('js.team_lineup_created');
        }

        let {copied, left_out: leftOut} = copiedRoutes;
        let created = copied === 0 ? 'without_routes' : (copied === 1 ? 'with_route' : 'with_routes');
        let sentences = [lang.get(`js.team_lineup_created_${created}`, {
            name: Handlebars.escapeExpression(source.name),
            count: copied,
        })];
        if (leftOut > 0) {
            sentences.push(lang.get(leftOut === 1 ? 'js.team_lineup_route_left_out' : 'js.team_lineup_routes_left_out', {count: leftOut}));
        }

        return sentences.join(' ');
    }

    /**
     * @private
     */
    _onSaveFailed(xhr: JQuery.jqXHR, slots: LineupSlot[]) {
        if (xhr.status === 404 && this._lineup !== null) {
            this._showError(lang.get('js.team_lineup_gone'));
            this._options.onOutdated();
            return;
        }
        if (xhr.status === 409) {
            this._options.onOutdated();
        }

        let messages: string[] = [];
        for (let [field, fieldMessages] of Object.entries((xhr.responseJSON?.errors ?? {}) as Record<string, string[]>)) {
            // What is wrong with a slot is said there: `slots.0`, in the order they were sent
            let slot = slots[parseInt(/^slots\.(\d+)/.exec(field)?.[1] ?? '')];
            if (slot === undefined) {
                messages.push(...fieldMessages);
            } else {
                this._failSlot(slot.position, fieldMessages.join(' '), 'class');
            }
        }

        if (xhr.responseJSON?.errors === undefined) {
            messages.push(xhr.responseJSON?.message || lang.get('js.ajax_error_default'));
        }
        this._showError(messages.join(' '));
    }

    /**
     * @private
     */
    _failSlot(position: number, message: string, field: SlotField) {
        if (position !== TANK_POSITION) {
            this._showParty(true);
        }
        this._showSlotError(position, message);
        this._focusField(position, field);
    }

    /**
     * @private
     */
    _showSlotError(position: number, message: string) {
        this._find(`#team_lineup_error_${position}`).text(message).prop('hidden', message === '');
    }

    /**
     * @private
     */
    _showError(message: string) {
        this._find('.team_lineup_error').text(message).prop('hidden', message === '');
    }

    /**
     * @private
     */
    _isPartyShown(): boolean {
        return !this._find('#team_lineup_party').prop('hidden');
    }

    /**
     * @private
     */
    _showParty(isShown: boolean) {
        this._find('#team_lineup_party').prop('hidden', !isShown);
        this._find('.team_lineup_party_toggle').attr('aria-expanded', `${isShown}`);
    }

    /**
     * Also opens the list of the picker.
     * @private
     */
    _focusField(position: number, field: SlotField) {
        let select = this._findField(position, field)[0] as HTMLSelectElement;
        (select.tomselect ?? select).focus();
    }

    /**
     * The tank, and every other slot in which something is chosen.
     * @private
     */
    _getSlots(): LineupSlot[] {
        return this._getPositions()
            .map(position => ({
                position: position,
                character_class_id: this._getValue(position, 'class'),
                character_class_specialization_id: this._getValue(position, 'specialization'),
                user_id: this._getValue(position, 'member') || null,
            }))
            .filter(slot => slot.position === TANK_POSITION || slot.character_class_id !== 0 ||
                slot.character_class_specialization_id !== 0 || slot.user_id !== null);
    }

    /**
     * @private
     */
    _getMembers(): Map<number, number> {
        return new Map(this._getPositions()
            .map((position): [number, number] => [position, this._getValue(position, 'member')])
            .filter(([, userId]) => userId !== 0));
    }

    /**
     * @private
     */
    _getPositions(): number[] {
        return this._find('[data-position]').toArray().map(slot => parseInt(slot.dataset.position!));
    }

    /**
     * @private
     */
    _isAllowed(position: number, specialization: LineupSpecialization): boolean {
        return position !== TANK_POSITION || specialization.isTank;
    }

    /**
     * @private
     */
    _getClass(position: number): LineupClass | undefined {
        let classId = this._getValue(position, 'class');

        return this._options.classes.find(candidate => candidate.id === classId);
    }

    /**
     * @private
     */
    _getFullName(characterClass: LineupClass, specialization: LineupSpecialization): string {
        return lang.get('js.team_lineup_specialization_of_class', {
            specialization: lang.get(specialization.name),
            class: lang.get(characterClass.name),
        });
    }

    /**
     * @private
     */
    _getClassIconKey(characterClass: LineupClass): string {
        return characterClass.key.replace(/_/g, '').toLowerCase();
    }

    /**
     * @private
     */
    _getName(): string {
        return `${this._find('[name="name"]').val()}`.trim();
    }

    /**
     * @private
     */
    _getValue(position: number, field: SlotField): number {
        return parseInt(`${this._findField(position, field).val()}`) || 0;
    }

    /**
     * @private
     */
    _findField(position: number, field: SlotField): JQuery {
        return this._find(`[data-position="${position}"] select[data-field="${field}"]`);
    }

    /**
     * @private
     */
    _getModal() {
        return bootstrap.Modal.getOrCreateInstance(document.querySelector(this._options.dialogSelector)!);
    }

    /**
     * @private
     */
    _find(selector: string): JQuery {
        return $(this._options.dialogSelector).find(selector);
    }
}
