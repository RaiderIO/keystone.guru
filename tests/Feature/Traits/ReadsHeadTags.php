<?php

namespace Tests\Feature\Traits;

use DOMDocument;
use DOMElement;

trait ReadsHeadTags
{
    /**
     * The decoded content of the meta tag with this name or property, null when the HTML has none.
     */
    private function readHeadTag(string $html, string $name): ?string
    {
        $document = new DOMDocument();
        // The prefix makes libxml read the bytes as UTF-8
        @$document->loadHTML(sprintf('<?xml encoding="UTF-8">%s', $html));

        /** @var DOMElement $meta */
        foreach ($document->getElementsByTagName('meta') as $meta) {
            if ($meta->getAttribute('name') === $name || $meta->getAttribute('property') === $name) {
                return $meta->getAttribute('content');
            }
        }

        return null;
    }
}
