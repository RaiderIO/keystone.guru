/** What a reorder saves of a pull; its color, because a pull gradient follows the order. */
export interface PullPlace {
    index: number;
    color: string;
}

/**
 * Decides which place of a pull is the newest: the one this user saved, or one the server sent. The server numbers every
 * write of a pull, and messages about older writes can arrive after newer ones.
 */
export class NewestPullPlace {
    private _revision: number | null = null;
    private _savesInFlight: number = 0;
    /** The newest place that is known but not applied yet */
    private _candidate: {place: PullPlace, revision: number} | null = null;

    /**
     * @returns The place to give the pull, null to leave it where it is
     */
    receive(place: PullPlace, revision: number): PullPlace | null {
        if (this._candidate === null || revision >= this._candidate.revision) {
            this._candidate = {place, revision};
        }

        return this._takeCandidate();
    }

    /**
     * The pull already has the place that is being saved. Whether it may keep it is known when the save has ended.
     */
    startSave(): void {
        this._savesInFlight++;
    }

    /**
     * @param revision Null when the save failed, or when the server does not number its writes
     * @returns The place to give the pull, null to leave it where it is
     */
    endSave(place: PullPlace, revision: number | null): PullPlace | null {
        this._savesInFlight--;

        return revision === null ? this._takeCandidate() : this.receive(place, revision);
    }

    private _takeCandidate(): PullPlace | null {
        if (this._savesInFlight > 0 || this._candidate === null) {
            return null;
        }

        let {place, revision} = this._candidate;
        this._candidate = null;
        if (this._revision !== null && revision < this._revision) {
            return null;
        }
        this._revision = revision;

        return place;
    }
}
