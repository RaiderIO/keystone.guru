/**
 * Decides which value of one field is the newest: the one this user saved, or one the server sent. The server numbers
 * every write, and messages about older writes can arrive after newer ones. A save takes part only when it sends the
 * field: the number of any other save says nothing about it.
 */
export class NewestValue<T> {
    private _revision: number | null = null;
    private _savesInFlight: number = 0;
    private _lastSentValue: T | null = null;
    /** The newest value that is known but not applied yet */
    private _candidate: {value: T, revision: number} | null = null;

    /**
     * @returns The value to apply, null to keep the current one
     */
    receive(value: T, revision: number): T | null {
        if (this._candidate === null || revision >= this._candidate.revision) {
            this._candidate = {value, revision};
        }

        return this._takeCandidate();
    }

    /**
     * The field already has the value that is being saved. Whether it may keep it is known when the save has ended.
     */
    startSave(value: T): void {
        this._savesInFlight++;
        this._lastSentValue = value;
    }

    /**
     * @param value What this save sent
     * @param revision Null when the save failed, or when the server does not number its writes
     * @param currentValue An edit that no save has sent yet is newer than anything the server knows, so it stays
     * @returns The value to apply, null to keep the current one
     */
    endSave(value: T, revision: number | null, currentValue: T): T | null {
        this._savesInFlight--;
        let newestValue = revision === null ? this._takeCandidate() : this.receive(value, revision);

        return currentValue === this._lastSentValue ? newestValue : null;
    }

    private _takeCandidate(): T | null {
        if (this._savesInFlight > 0 || this._candidate === null) {
            return null;
        }

        let {value, revision} = this._candidate;
        this._candidate = null;
        // The same revision again is the same value again, which an edit made since has replaced
        if (this._revision !== null && revision <= this._revision) {
            return null;
        }
        this._revision = revision;

        return value;
    }
}
