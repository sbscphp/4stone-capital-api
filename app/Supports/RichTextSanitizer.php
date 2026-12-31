<?php

namespace App\Supports;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

/**
 * Makes editor HTML safe to print on the website. The HTML is parsed as a browser would and written
 * again from scratch with only the tags and attributes below, so anything unknown is lost, never
 * passed through. Images are left out on purpose: they belong in media fields.
 */
final class RichTextSanitizer
{
    /** Allowed tag => allowed attributes. */
    private const TAGS = [
        'p' => [], 'br' => [], 'hr' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'h5' => [], 'h6' => [],
        'strong' => [], 'em' => [], 'u' => [], 's' => [], 'sub' => [], 'sup' => [], 'code' => [], 'pre' => [],
        'blockquote' => [], 'ul' => [], 'ol' => ['start'], 'li' => [], 'a' => ['href', 'title', 'target'],
        'table' => [], 'caption' => [], 'thead' => [], 'tbody' => [], 'tfoot' => [], 'tr' => [],
        'th' => ['colspan', 'rowspan', 'scope'], 'td' => ['colspan', 'rowspan'],
    ];

    /** The page title is the only h1. */
    private const RENAMED = ['h1' => 'h2', 'b' => 'strong', 'i' => 'em', 'strike' => 's', 'del' => 's'];

    private const VOID = ['br', 'hr'];

    /** Removed together with what is inside; any other unknown tag keeps its content. */
    private const DROPPED = [
        'script', 'style', 'template', 'noscript', 'iframe', 'frame', 'frameset', 'noframes', 'object', 'embed',
        'applet', 'svg', 'math', 'title', 'textarea', 'select', 'button', 'xmp', 'plaintext', 'noembed',
    ];

    /**
     * Null when nothing readable is left, e.g. for the `<p></p>` of an empty editor.
     */
    public static function sanitize(string $html): ?string
    {
        $body = HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html, LIBXML_NOERROR, 'UTF-8')->body;
        $clean = $body === null ? '' : trim(self::children($body));
        $text = html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_match('/[^\s\x{00A0}]/u', $text) === 1 ? $clean : null;
    }

    private static function children(Node $node): string
    {
        $html = '';

        foreach ($node->childNodes as $child) {
            $html .= match (true) {
                $child instanceof Text => htmlspecialchars($child->data, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'),
                $child instanceof Element => self::element($child),
                default => '',
            };
        }

        return $html;
    }

    private static function element(Element $element): string
    {
        $tag = strtolower($element->localName);

        if (in_array($tag, self::DROPPED, true)) {
            return '';
        }

        $tag = self::RENAMED[$tag] ?? $tag;

        if (! isset(self::TAGS[$tag])) {
            return self::children($element);
        }

        $open = $tag.self::attributes($element, $tag);

        return in_array($tag, self::VOID, true) ? "<{$open}>" : "<{$open}>".self::children($element)."</{$tag}>";
    }

    private static function attributes(Element $element, string $tag): string
    {
        $html = '';

        foreach (self::TAGS[$tag] as $name) {
            $value = trim((string) $element->getAttribute($name));

            $isValid = match ($name) {
                'href' => SafeUrl::isAllowed($value),
                'target' => $value === '_blank',
                'scope' => in_array($value, ['row', 'col', 'rowgroup', 'colgroup'], true),
                'start', 'colspan', 'rowspan' => preg_match('/^\d{1,4}$/', $value) === 1,
                default => $value !== '',
            };

            if ($isValid) {
                $html .= " {$name}=\"".htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8').'"';
                $html .= $name === 'target' ? ' rel="noopener"' : '';
            }
        }

        return $html;
    }
}
