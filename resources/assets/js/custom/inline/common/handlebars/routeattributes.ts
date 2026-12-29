export interface RouteAttributeData {
    name: string;
    description: string;
}

/**
 * Renders the attributes of a route.
 */
export function handlebarsRouteAttributesParse(routeAttributes: RouteAttributeData[]): string {
    return Handlebars.templates['routeattributes_row_template']({
        attributes: routeAttributes.map(({name, description}) => ({name, description}))
    });
}
