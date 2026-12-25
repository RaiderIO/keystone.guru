/**
 * Shows the tooltip of every Verified badge, the ones that are added to the page later included. refreshTooltips() skips
 * mobile and hides a tooltip on click, but this explanation has to be reachable by touch as well.
 */
export function initTimedMarks(): void {
    new bootstrap.Tooltip(document.body, {selector: '.timed_mark', trigger: 'hover focus'});
}
