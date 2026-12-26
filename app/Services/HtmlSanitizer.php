<?php

declare(strict_types=1);

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMNode;

final class HtmlSanitizer
{
    /** @var array<string, list<string>> */
    private const ALLOWED_TAGS = [
        'p' => ['class'],
        'br' => [],
        'b' => [],
        'strong' => [],
        'i' => [],
        'em' => [],
        'u' => [],
        's' => [],
        'strike' => [],
        'del' => [],
        'ul' => ['class'],
        'ol' => ['class'],
        'li' => ['class'],
        'a' => ['href', 'title', 'target', 'rel', 'class'],
        'span' => ['class'],
        'div' => ['class', 'data-lang'],
        'h1' => [],
        'h2' => [],
        'h3' => [],
        'h4' => [],
        'blockquote' => [],
        'code' => ['class'],
        'pre' => ['class'],
        'img' => ['src', 'alt', 'title'],
        'hr' => [],
    ];

    /** Теги, которые удаляются вместе с текстовым содержимым */
    private const DROP_WITH_CONTENT = [
        'script', 'style', 'iframe', 'object', 'embed', 'applet', 'noscript', 'template', 'svg', 'math',
    ];

    public function sanitize(?string $html): string
    {
        $html = (string) ($html ?? '');
        if (trim($html) === '') {
            return '';
        }

        $prev = libxml_use_internal_errors(true);

        try {
            $dom = new DOMDocument('1.0', 'UTF-8');
            $wrapped = '<?xml encoding="UTF-8"><div id="__sanitize_root__">' . $html . '</div>';
            $dom->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);

            $root = $dom->getElementById('__sanitize_root__');
            if (!$root) {
                return e(strip_tags($html));
            }

            $this->cleanNode($root);

            $out = '';
            foreach ($root->childNodes as $child) {
                $out .= $dom->saveHTML($child);
            }

            return trim($out);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
    }

    public function isSafeUrl(string $url, bool $allowMailto = true): bool
    {
        $decoded = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Убираем управляющие символы и пробелы, которыми часто обходят проверку схемы
        $normalized = preg_replace('/[\x00-\x20\x7F]+/', '', $decoded) ?? '';
        if ($normalized === '') {
            return false;
        }

        if (str_starts_with($normalized, '/') && !str_starts_with($normalized, '//')) {
            return true;
        }

        if (str_starts_with($normalized, '#')) {
            return true;
        }

        $lower = strtolower($normalized);
        if (str_starts_with($lower, 'http://') || str_starts_with($lower, 'https://')) {
            return true;
        }

        if ($allowMailto && str_starts_with($lower, 'mailto:')) {
            return true;
        }

        return false;
    }

    private function cleanNode(DOMNode $parent): void
    {
        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $node) {
            if ($node->nodeType === XML_COMMENT_NODE) {
                $parent->removeChild($node);
                continue;
            }

            if (!$node instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($node->tagName);

            if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                $parent->removeChild($node);
                continue;
            }

            if (!array_key_exists($tag, self::ALLOWED_TAGS)) {
                // Разворачиваем содержимое неизвестного тега, не теряя текст
                $this->cleanNode($node);
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);
                continue;
            }

            $this->cleanAttributes($node, self::ALLOWED_TAGS[$tag], $tag);
            $this->cleanNode($node);
        }
    }

    /**
     * @param  list<string>  $allowedAttrs
     */
    private function cleanAttributes(DOMElement $el, array $allowedAttrs, string $tag): void
    {
        $attrs = [];
        foreach ($el->attributes as $attr) {
            $attrs[] = $attr->name;
        }

        foreach ($attrs as $name) {
            $lower = strtolower($name);
            if (!in_array($lower, $allowedAttrs, true)) {
                $el->removeAttribute($name);
                continue;
            }

            $value = (string) $el->getAttribute($name);

            if ($lower === 'href') {
                if (!$this->isSafeUrl($value, true)) {
                    $el->removeAttribute($name);
                }
            } elseif ($lower === 'src') {
                if (!$this->isSafeUrl($value, false)) {
                    $el->removeAttribute($name);
                }
            } elseif ($lower === 'target') {
                if ($value !== '_blank') {
                    $el->removeAttribute($name);
                }
            } elseif ($lower === 'class') {
                $safeClasses = preg_replace('/[^a-zA-Z0-9_\-\s]/', '', $value) ?? '';
                $el->setAttribute($name, trim($safeClasses));
            }
        }

        if ($tag === 'a' && $el->hasAttribute('href')) {
            if ($el->getAttribute('target') === '_blank') {
                $el->setAttribute('rel', 'noopener noreferrer');
            }
        }
    }
}
