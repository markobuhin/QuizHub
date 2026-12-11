<?php
declare(strict_types=1);

namespace App\Core;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Čisti HTML iz rich text editora (whitelist). Dopuštene su samo osnovne oznake za formatiranje,
 * svi atributi se uklanjaju (osim sigurnog href-a na linkovima), a script/style/iframe nestaju.
 */
final class HtmlSanitizer
{
    private const ALLOWED = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li', 'h2', 'h3', 'h4',
                             'blockquote', 'a', 'code', 'pre'];
    private const REMOVE_WITH_CONTENT = ['script', 'style', 'iframe', 'object', 'embed', 'noscript', 'template',
                                         'svg', 'math', 'head', 'title', 'meta', 'link', 'textarea', 'select',
                                         'option', 'button', 'form', 'input', 'audio', 'video', 'canvas'];

    public static function clean(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }
        $dom = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML(
            '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><div>' . $html . '</div></body></html>',
            LIBXML_NONET
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $dom->getElementsByTagName('body')->item(0);
        $root = $body?->firstChild;
        if (!$root instanceof DOMElement) {
            return '';
        }
        self::walk($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }
        return trim($out);
    }

    private static function walk(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node instanceof DOMText) {
                continue;
            }
            if (!$node instanceof DOMElement) {      // komentari, CDATA, processing instructions
                $parent->removeChild($node);
                continue;
            }
            $tag = strtolower($node->tagName);
            if (in_array($tag, self::REMOVE_WITH_CONTENT, true)) {
                $parent->removeChild($node);
                continue;
            }

            self::walk($node);

            if (!in_array($tag, self::ALLOWED, true)) {   // nepoznata oznaka: zadrži samo tekst/djecu
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);
                continue;
            }

            foreach (iterator_to_array($node->attributes) as $attr) {
                $keep = $tag === 'a' && $attr->name === 'href' && self::safeUrl($attr->value);
                if (!$keep) {
                    $node->removeAttributeNode($attr);
                }
            }
            if ($tag === 'a') {
                if ($node->hasAttribute('href')) {
                    $node->setAttribute('rel', 'noopener noreferrer nofollow');
                }
            }
        }
    }

    private static function safeUrl(string $url): bool
    {
        $url = preg_replace('/[\x00-\x20\x7F]+/', '', $url) ?? '';   // trikovi tipa "java\nscript:"
        return (bool) preg_match('#^(https?://|mailto:)#i', $url);
    }
}
