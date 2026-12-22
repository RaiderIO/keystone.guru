<?php

namespace App\Logic\Utils;

use DOMDocument;
use DOMElement;
use DOMNode;

class HtmlSanitizer
{
    /**
     * A browser only opens a tag on a `<` followed by a letter, `/`, `!` or `?`; any other `<`
     * (`a < b`, `I <3 this`) is text. An unterminated tag runs to the end of the input, which is
     * where a browser drops it too.
     */
    private const string TAG_PATTERN = '/<[a-z\/!?][^>]*(?:>|$)/i';

    /**
     * Removes every HTML tag, keeping the text between them. Entities are left as they are, so
     * the result never contains markup that was not already escaped in the input.
     */
    public function stripAllTags(?string $input): ?string
    {
        if ($input === null || $input === '') {
            return $input;
        }

        // Repeat until stable: removing one tag can join the text around it into a new one (`<<b>script>`)
        do {
            $previous = $input;
            $input    = preg_replace(self::TAG_PATTERN, '', $input) ?? '';
        } while ($input !== $previous);

        return $input;
    }

    /**
     * Turns the output of sanitize() back into the text the user typed, for an input that escapes its value again
     * on render (e.g. html()->textarea()). The result is plain text that may contain markup, and must never be
     * rendered unescaped.
     */
    public function toEditableText(?string $sanitizedHtml): string
    {
        return html_entity_decode($sanitizedHtml ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * The result holds only elements and text.
     *
     * @param  string|null $input
     * @param  bool        $convertLineEnding
     * @return string
     */
    public function sanitize(?string $input, bool $convertLineEnding = true): string
    {
        if (is_null($input) || empty($input)) {
            return $input ?? '';
        }

        $allowedTags    = config('keystoneguru.sanitize_text.allowed_tags');
        $allowedDomains = config('keystoneguru.sanitize_text.allowed_domains');

        if ($convertLineEnding) {
            $input = str_replace("\n", '<br>', $input);
            if (!in_array('br', $allowedTags)) {
                $allowedTags[] = 'br';
            }
        }

        // Use DOMDocument to parse the HTML
        $dom = new DOMDocument();
        // Use a wrapper to handle multiple root elements and avoid issues with HTML snippets
        // Use MB_CONVERT_ENCODING to handle UTF-8 correctly
        $libxml_previous_state = libxml_use_internal_errors(true);
        // We wrap it in a div to ensure we have a single root element to work with
        $dom->loadHTML('<div>' . mb_convert_encoding($input, 'HTML-ENTITIES', 'UTF-8') . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($libxml_previous_state);

        $wrapper = $dom->getElementsByTagName('div')->item(0);
        if ($wrapper instanceof DOMElement) {
            $this->sanitizeNode($dom, $wrapper, $allowedTags, $allowedDomains);

            // Extract the content from the wrapper
            $output = '';
            foreach ($wrapper->childNodes as $child) {
                $output .= $dom->saveHTML($child);
            }

            return $output;
        }

        return '';
    }

    /**
     * @param DOMDocument        $dom
     * @param DOMNode            $element
     * @param array<int, string> $allowedTags
     * @param array<int, string> $allowedDomains
     */
    private function sanitizeNode(DOMDocument $dom, DOMNode $element, array $allowedTags, array $allowedDomains): void
    {
        $childNodes = iterator_to_array($element->childNodes);
        /** @var DOMNode $child */
        foreach ($childNodes as $child) {
            if ($child instanceof DOMElement) {
                $tagName = strtolower($child->tagName);

                if (!in_array($tagName, $allowedTags)) {
                    // Replace element with its text content
                    $textNode = $dom->createTextNode($child->textContent);
                    $element->replaceChild($textNode, $child);
                } else {
                    // Allowed tag, now check attributes
                    if ($tagName === 'a') {
                        $href = $child->getAttribute('href');
                        if (!empty($href)) {
                            $href = $this->normalizeHref($href);
                            if (!$this->isHrefAllowed($href, $allowedDomains)) {
                                // Disallowed link target, replace with text
                                $textNode = $dom->createTextNode($child->textContent);
                                $element->replaceChild($textNode, $child);
                                continue;
                            }

                            $child->setAttribute('href', $href);
                        }
                    }

                    // Remove all attributes except href for <a>
                    $attributes = iterator_to_array($child->attributes);
                    foreach ($attributes as $attr) {
                        if (!($tagName === 'a' && $attr->name === 'href')) {
                            $child->removeAttributeNode($attr);
                        }
                    }

                    // Recursively sanitize children
                    $this->sanitizeNode($dom, $child, $allowedTags, $allowedDomains);
                }
            } elseif ($child->nodeType !== XML_TEXT_NODE) {
                // Compared by node type: a CDATA section is an instance of DOMText as well
                $element->removeChild($child);
            }
        }
    }

    /**
     * The href the way a browser reads it: without surrounding control characters and spaces, without tabs and line
     * breaks, and with a backslash before the query string or fragment as a forward slash. Angle brackets and any
     * other backslash are percent-encoded here, because not every libxml version does so when it writes the href.
     */
    private function normalizeHref(string $href): string
    {
        $href       = str_replace(["\t", "\n", "\r", '<', '>'], ['', '', '', '%3C', '%3E'], trim($href, "\x00..\x20"));
        $pathLength = strcspn($href, '?#');

        return str_replace('\\', '/', substr($href, 0, $pathLength)) . str_replace('\\', '%5C', substr($href, $pathLength));
    }

    /**
     * @param string             $href           As returned by normalizeHref()
     * @param array<int, string> $allowedDomains
     */
    private function isHrefAllowed(string $href, array $allowedDomains): bool
    {
        if ($href === '') {
            return false;
        }

        // Without a scheme the link resolves against the current origin - except for the
        // protocol-relative form, which points at another host and must be checked as absolute
        if (preg_match('/^[a-z][a-z\d+.\-]*:/i', $href) !== 1) {
            return !str_starts_with($href, '//');
        }

        $url = parse_url($href) ?: [];

        return in_array(strtolower($url['scheme'] ?? ''), ['http', 'https'], true) &&
            in_array(strtolower($url['host'] ?? ''), $allowedDomains, true);
    }
}
