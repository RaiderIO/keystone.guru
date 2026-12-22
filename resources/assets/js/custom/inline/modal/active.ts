import {InlineCode} from '../inlinecode.ts';

export interface ModalActiveOptions {
    id: string;
}

export class ModalActive extends InlineCode {
    declare options: ModalActiveOptions;

    activate() {
        super.activate();

        bootstrap.Modal.getOrCreateInstance(document.querySelector(this.options.id)).show();
    }
}
