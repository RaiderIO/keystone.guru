/**
 * Shows the tooltip of every timed badge and Raider.IO score, the ones that are added to the page later included. refreshTooltips() skips
 * mobile and hides a tooltip on click, but this explanation has to be reachable by touch as well.
 */
export function initTimedMarks(): void {
    new bootstrap.Tooltip(document.body, {selector: '.timed_mark, .raiderio_score', trigger: 'hover focus'});
}
