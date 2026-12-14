<?php
/** See biglistfeatures.handlebars */
?>
<script>
    /**
     * Converts a received row to a collection of features.
     * @returns {*}
     */
    function handlebarsBiglistFeaturesParse(row) {
        let template = Handlebars.templates['biglistfeatures_template'];

        let handlebarsData = $.extend({
            affixes: handlebarsAffixGroupsParse(row.affixes),
            showAttributes: row.route_attributes.length > 0,
            attributes: handlebarsRouteAttributesParse(row.route_attributes),
            setup: handlebarsGroupSetupParse(row.setup),
        }, getHandlebarsDefaultVariables());

        return template(handlebarsData);
    }
</script>
