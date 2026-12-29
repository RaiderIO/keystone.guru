import {ajaxRequest} from '../../../../ajaxrequest.ts';
import {InlineCodeAjaxBatchProcessor} from '../../../inlinecodeajaxbatchprocessor.ts';
import type {InlineCodeAjaxBatchProcessorOptions} from '../../../inlinecodeajaxbatchprocessor.ts';

export interface OrphanAuditRelation {
    key: string;
    kind: string;
    sources: string[];
    child_connection: string;
    child_table: string;
    child_key: string;
    parent_connection: string;
    parent_table: string;
    parent_key: string;
    auditable: boolean;
    combatlog: boolean;
}

export interface OrphanAuditResult {
    relation: OrphanAuditRelation;
    status: string;
    orphan_count: number | null;
    top_orphan_values: Array<{value: string, orphans: number}>;
    estimated_rows: number | null;
    duration_ms: number;
    message: string | null;
}

export interface AdminToolsDatabaseOrphanAuditOptions extends Omit<InlineCodeAjaxBatchProcessorOptions, 'etaSelector'> {
    batchUrl: string;
    relations: OrphanAuditRelation[];
    includeCombatLogSelector: string;
    resultsSelector: string;
    downloadBtnSelector: string;
}

export class AdminToolsDatabaseOrphanAudit extends InlineCodeAjaxBatchProcessor {
    declare options: AdminToolsDatabaseOrphanAuditOptions;

    declare _queue: OrphanAuditRelation[];
    declare _currentIndex: number;
    declare _results: OrphanAuditResult[];
    declare _inFlight: boolean;
    /** Raised by every start, so a response to an earlier run is recognised. */
    declare _generation: number;
    declare _includeCombatLog: boolean;

    activate() {
        this._queue        = [];
        this._currentIndex = 0;
        this._results      = [];
        this._inFlight     = false;
        this._generation   = 0;
        this._includeCombatLog = false;

        super.activate();

        let self = this;
        $(this.options.downloadBtnSelector).on('click', function () {
            self._download();
        });
    }

    _start() {
        let includeCombatLog = $(this.options.includeCombatLogSelector).is(':checked');
        this._includeCombatLog = includeCombatLog;

        this._queue = this.options.relations.filter(function (relation) {
            return includeCombatLog || !relation.combatlog;
        });
        this._currentIndex = 0;
        this._results      = [];
        this._state        = 'running';
        this._inFlight     = false;
        this._generation++;

        this._renderResults();
        this._setButtonState('running');
        this._startTimerSegment();
        this._appendLog('Auditing ' + this._queue.length + ' relations.\n');
        this._runNext();
    }

    _resume() {
        super._resume();

        // A request still running from before the pause continues the queue from its own callback
        if (!this._inFlight) {
            this._runNext();
        }
    }

    _complete() {
        this._pauseTimerSegment();
        this._setProgress(100, this._queue.length + ' / ' + this._queue.length);
        this._setRemainingCount(0);
        this._setButtonState('completed');

        let withOrphans = this._results.filter(function (result) {
            return result.orphan_count! > 0;
        }).length;
        this._appendLog('\nDone - ' + withOrphans + ' of ' + this._results.length + ' relations have orphaned rows.');
    }

    _computeEtaSeconds(elapsedMs: number) {
        if (this._currentIndex <= 0) {
            return null;
        }

        return Math.floor(((elapsedMs / this._currentIndex) * (this._queue.length - this._currentIndex)) / 1000);
    }

    /**
     * @private
     */
    _runNext() {
        if (this._state !== 'running') {
            return;
        }

        if (this._currentIndex >= this._queue.length) {
            this._complete();
            return;
        }

        let self       = this;
        let relation   = this._queue[this._currentIndex];
        let generation = this._generation;

        this._setProgress(Math.round((this._currentIndex / this._queue.length) * 100), this._currentIndex + ' / ' + this._queue.length);
        this._setRemainingCount(this._queue.length - this._currentIndex);

        this._inFlight = true;
        ajaxRequest<OrphanAuditResult>({
            type: 'POST',
            url: this.options.batchUrl,
            dataType: 'json',
            data: {
                relation: relation.key,
            },
            success: function (result) {
                if (generation !== self._generation) {
                    return;
                }
                self._inFlight = false;
                self._results.push(result);
                self._renderResults();

                if (result.status !== 'ok' && result.status !== 'skipped') {
                    self._appendLog(relation.key + ': ' + result.status + (result.message ? ' - ' + result.message : '') + '\n');
                }

                self._currentIndex++;
                self._runNext();
            },
            notifyError: false,
            error: function (xhr) {
                if (generation !== self._generation) {
                    return;
                }
                self._inFlight = false;
                let msg = xhr.responseJSON ? (xhr.responseJSON.message || xhr.responseText) : xhr.responseText;
                self._onError(relation.key + ': ' + msg);
            }
        });
    }

    /**
     * Orphans first (most first), then relations that failed to count, then clean ones, then skipped ones.
     * @private
     */
    _renderResults() {
        let rank = function (result: OrphanAuditResult): number {
            if (result.orphan_count! > 0) {
                return 0;
            } else if (result.status === 'ok') {
                return 2;
            } else if (result.status === 'skipped') {
                return 3;
            }
            return 1;
        };

        let sorted = this._results.slice().sort(function (a, b) {
            if (rank(a) !== rank(b)) {
                return rank(a) - rank(b);
            }

            if (a.orphan_count !== b.orphan_count) {
                return (b.orphan_count || 0) - (a.orphan_count || 0);
            }

            return a.relation.key.localeCompare(b.relation.key);
        });

        $(this.options.downloadBtnSelector).prop('disabled', this._results.length === 0);

        let $tbody = $(this.options.resultsSelector).empty();

        for (let index in sorted) {
            $tbody.append(this._renderRow(sorted[index]));
        }
    }

    /**
     * Everything audited so far, including a stopped or paused run's partial results.
     * @private
     */
    _buildExport(): object {
        return {
            exported_at: new Date().toISOString(),
            page_url: window.location.href,
            include_combatlog: this._includeCombatLog,
            relations_queued: this._queue.length,
            relations_audited: this._results.length,
            complete: this._results.length === this._queue.length,
            results: this._results,
        };
    }

    /**
     * @private
     */
    _download() {
        let blob = new Blob([JSON.stringify(this._buildExport(), null, 2)], {type: 'application/json'});
        let url  = URL.createObjectURL(blob);
        let $a   = $('<a>').attr({href: url, download: 'orphan-audit-' + new Date().toISOString().replace(/[:.]/g, '-') + '.json'});

        $('body').append($a);
        $a[0].click();
        $a.remove();
        URL.revokeObjectURL(url);
    }

    /**
     * @private
     */
    _renderRow(result: OrphanAuditResult): JQuery {
        let relation = result.relation;

        let statusClass = 'text-muted';
        if (result.status === 'skipped') {
            statusClass = 'badge bg-secondary';
        } else if (result.status !== 'ok') {
            statusClass = 'badge bg-warning text-dark';
        }

        let $orphans = $('<span>').text(result.orphan_count === null ? '-' : result.orphan_count.toLocaleString());
        if (result.orphan_count! > 0) {
            $orphans.addClass('badge bg-danger');
        }

        let target = relation.parent_table + '.' + relation.parent_key;
        if (relation.parent_connection !== relation.child_connection) {
            target = relation.parent_connection + ':' + target;
        }

        let sources = relation.sources.map(function (source) {
            return source.replace('App\\Models\\', '');
        }).join(', ');

        let topValues = result.top_orphan_values.map(function (value) {
            return value.value + ' (' + value.orphans.toLocaleString() + ')';
        }).join(', ');

        return $('<tr>').append(
            $('<td>').append(
                $('<code>').text(relation.child_table + '.' + relation.child_key),
                ' → ',
                $('<code>').text(target),
            ),
            $('<td>').append($('<small>').text(sources)),
            $('<td>').attr('title', result.message || '').append($('<span>').addClass(statusClass).text(result.status)),
            $('<td class="text-end">').append($orphans),
            $('<td class="text-end">').text(result.estimated_rows === null ? '-' : result.estimated_rows.toLocaleString()),
            $('<td>').append($('<small>').text(topValues)),
            $('<td class="text-end">').text(result.duration_ms.toLocaleString() + ' ms'),
        );
    }
}
