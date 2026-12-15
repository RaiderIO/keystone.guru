import type PickrModule from '@simonwep/pickr';

export interface AttributeOptions {
    name: string;
    type: string;
    default?: unknown;
    values?: unknown[] | (() => unknown[]);
    admin?: boolean;
    show_default?: boolean;
    live_search?: boolean;
    multiple?: boolean;
    edit?: boolean;
    save?: boolean;
    bulk_edit?: boolean;
    category?: string;
    description?: string;
    buttonType?: string;
    buttonText?: string;
    clicked?: (event: unknown) => void;
    setter?: (value: any) => void;
    getter?: () => any;
    attributes?: Attribute[];
}

export class Attribute {
    options: AttributeOptions;

    // Copied from the options by the constructor; absent (not undefined) when the option is absent,
    // since callers test them with hasOwnProperty()
    declare name: string;
    declare type: string;
    declare default?: unknown;
    declare values?: unknown[] | (() => unknown[]);
    declare admin?: boolean;
    declare show_default?: boolean;
    declare live_search?: boolean;
    declare multiple?: boolean;
    declare edit?: boolean;
    declare save?: boolean;
    declare bulk_edit?: boolean;
    declare category?: string;
    declare description?: string;
    declare buttonType?: string;
    declare buttonText?: string;
    declare clicked?: (event: unknown) => void;
    declare setter?: (value: any) => void;
    declare getter?: () => any;
    declare attributes?: Attribute[];

    // Set by MapObject while its popup is open on a color attribute
    declare _pickr?: PickrModule;
    declare _tempPickrColor?: string | null;

    constructor(options: AttributeOptions) {
        this.options = options;

        for (let index in this.options) {
            if (this.options.hasOwnProperty(index)) {
                // Make all options accessible by directly calling attribute.<property>
                (this as Record<string, unknown>)[index] = this.options[index as keyof AttributeOptions];
            }
        }
    }

    /**
     * If `admin` is true and we are in an admin map, return true. If not set or of `admin` is false (and we are NOT in an admin state)
     * return true as well. False in all other cases.
     */
    isEditableAdmin(): boolean {
        return (
            // If set & the admin state is what we're looking for
            (this.options.hasOwnProperty('admin') && this.options.admin === getState().isMapAdmin()) ||
            // Or if it's not set at all
            !this.options.hasOwnProperty('admin')
        )
    }

    /**
     * Checks if the attribute may be editable in the current map state.
     */
    isEditable(): boolean | undefined {
        let edit = this.options.hasOwnProperty('edit') ? this.options.edit : true;
        // If we want to display this attribute at all
        return edit && this.isEditableAdmin();
    }

    /**
     * Checks if the attribute may be edited for several map objects at once.
     */
    isBulkEditable(): boolean | undefined {
        return this.isEditable() && (this.options.hasOwnProperty('bulk_edit') ? this.options.bulk_edit : true);
    }

    /**
     * Checks if this property may be saved to the database or not.
     */
    isSaveable(): boolean | undefined {
        // Save by default, but allow people to override the behaviour
        return this.options.hasOwnProperty('save') ? this.options.save : true;
    }

    getCategory(): string | undefined {
        return this.options.hasOwnProperty('category') ? this.options.category : 'general';
    }
}
