class SearchEnemy extends Enemy {
    constructor(map, layer) {
        super(map, layer);

        this.included = false;
        this.excluded = false;
    }

    /**
     * @returns {boolean}
     */
    isIncluded() {
        return this.included;
    }

    /**
     * @param {boolean} value
     */
    setIncluded(value) {
        console.assert(this instanceof SearchEnemy, 'this is not a SearchEnemy', this);
        if (this.included !== value) {
            this.included = value;
            this.signal(Enemy.SIGNALS.INCLUDED_CHANGED);
        }
    }

    /**
     * @returns {boolean}
     */
    isExcluded() {
        return this.excluded;
    }

    /**
     * @param {boolean} value
     */
    setExcluded(value) {
        console.assert(this instanceof SearchEnemy, 'this is not a SearchEnemy', this);
        if (this.excluded !== value) {
            this.excluded = value;
            this.signal(Enemy.SIGNALS.EXCLUDED_CHANGED);
        }
    }

    /**
     * Precedence: excluded (red cross) → included (green plus).
     * @returns {{iconClass: string, colorClass: string}|null}
     */
    getStateOverlay() {
        if (this.excluded) {
            return {iconClass: 'fa-times-circle', colorClass: 'text-danger'};
        } else if (this.included) {
            return {iconClass: 'fa-plus-circle', colorClass: 'text-success'};
        }
        return null;
    }

    toString() {
        return 'SearchEnemy-' + this.id;
    }
}

if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {
        SearchEnemy,
    });
}
