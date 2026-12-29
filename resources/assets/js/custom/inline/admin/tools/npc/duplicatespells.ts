import {InlineCode} from '../../../inlinecode.ts';
import {showErrorNotification, showSuccessNotification} from '../../../layouts/app.ts';

export interface AdminToolsNpcDuplicateSpellsOptions {
    showMissingSpellSelector: string;
    groupSelector: string;
    spellSelector: string;
    saveSelector: string;
}

export class AdminToolsNpcDuplicateSpells extends InlineCode {
    declare options: AdminToolsNpcDuplicateSpellsOptions;

    activate() {
        super.activate();

        let self = this;

        $(this.options.showMissingSpellSelector).on('click', function () {
            self._showMissingSpell($(this));
        });

        $(this.options.groupSelector).on('change', this.options.spellSelector, function () {
            let $group = $(this).closest(self.options.groupSelector);
            $group.find(self.options.saveSelector).prop('disabled', $group.find(`${self.options.spellSelector}:checked`).length === 0);
        }).on('click', this.options.saveSelector, function () {
            self._saveGroup($(this));
        });
    }

    _showMissingSpell($button: JQuery) {
        $button.prop('disabled', true);

        $.ajax({
            type: 'PUT',
            url: `/ajax/admin/spell/${$button.data('id')}`,
            data: {
                hidden_on_map: 0
            },
            dataType: 'json'
        }).done(function () {
            showSuccessNotification(lang.get('js.toggle_spell_visibility_success'));
            $button.closest('li').remove();
        }).fail(function () {
            showErrorNotification(lang.get('js.toggle_spell_visibility_error'));
            $button.prop('disabled', false);
        });
    }

    _saveGroup($button: JQuery) {
        let $group = $button.closest(this.options.groupSelector);
        let getIds = (selector: string): number[] => $group.find(selector).toArray().map(element => $(element).data('id'));

        $button.prop('disabled', true);

        $.ajax({
            type: 'PUT',
            url: '/ajax/admin/duplicate-spells',
            data: {
                shown: getIds(`${this.options.spellSelector}:checked`),
                hidden: getIds(`${this.options.spellSelector}:not(:checked)`)
            }
        }).done(function () {
            showSuccessNotification(lang.get('js.toggle_spell_visibility_success'));
            $group.remove();
        }).fail(function (xhr) {
            showErrorNotification(xhr.responseJSON?.errors?.hidden?.[0] ?? lang.get('js.toggle_spell_visibility_error'));
            $button.prop('disabled', false);
        });
    }
}
