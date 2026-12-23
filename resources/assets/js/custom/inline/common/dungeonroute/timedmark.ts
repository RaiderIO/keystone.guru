/**
 * Shows the tooltip of every timed mark, the ones that are added to the page later included. refreshTooltips() skips
 * mobile and hides a tooltip on click, but this explanation has to be reachable by touch as well.
 */
export function initTimedMarks(): void {
    new bootstrap.Tooltip(document.body, {selector: '.timed_mark', trigger: 'hover focus'});

    // In a route picker row the mark sits in the label of the row's checkbox: asking what it means must not tick the route
    document.addEventListener('click', (event: MouseEvent) => {
        if (event.target instanceof Element && event.target.closest('.timed_mark') !== null) {
            event.preventDefault();
        }
    });
}
