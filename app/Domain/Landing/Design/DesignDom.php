<?php

namespace App\Domain\Landing\Design;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/** Reads a piece of (already cleaned) HTML as a tree, and writes it back. */
final class DesignDom
{
    private DOMDocument $dom;

    private DOMElement $root;

    public function __construct(string $html)
    {
        $this->dom = new DOMDocument('1.0', 'UTF-8');
        $before = libxml_use_internal_errors(true);
        $this->dom->loadHTML('<?xml encoding="UTF-8"><div id="hs-design-root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $nodes = (new DOMXPath($this->dom))->query('//div[@id="hs-design-root"]');
        $root = $nodes ? $nodes->item(0) : null;
        $this->root = $root instanceof DOMElement ? $root : $this->dom->createElement('div');
    }

    /** @return list<DOMElement> */
    public function find(string $xpath): array
    {
        $out = [];
        foreach ((new DOMXPath($this->dom))->query($xpath, $this->root) ?: [] as $node) {
            if ($node instanceof DOMElement) {
                $out[] = $node;
            }
        }

        return $out;
    }

    /** @param array<string, string> $attributes */
    public function element(string $tag, array $attributes = [], string $text = ''): DOMElement
    {
        $el = $this->dom->createElement($tag);
        foreach ($attributes as $name => $value) {
            $el->setAttribute($name, $value);
        }
        if ($text !== '') {
            $el->appendChild($this->dom->createTextNode($text));
        }

        return $el;
    }

    /** Take out everything that is not an element or text (comments, processing instructions). */
    public function removeNonContent(): void
    {
        $nodes = (new DOMXPath($this->dom))->query('.//comment() | .//processing-instruction()', $this->root);
        foreach ($nodes ? iterator_to_array($nodes) : [] as $node) {
            $node->parentNode?->removeChild($node);
        }
    }

    /** How many elements, and how deep the deepest one sits. @return array{0: int, 1: int} */
    public function size(): array
    {
        $count = 0;
        $deepest = 0;
        $stack = [[$this->root, 0]];
        while ($stack !== []) {
            [$node, $depth] = array_pop($stack);
            foreach ($node->childNodes as $child) {
                if ($child instanceof DOMElement) {
                    $count++;
                    $deepest = max($deepest, $depth + 1);
                    $stack[] = [$child, $depth + 1];
                }
            }
        }

        return [$count, $deepest];
    }

    public function isTopLevel(DOMNode $node): bool
    {
        return $node->parentNode === $this->root;
    }

    /**
     * Move an element out of every box it sits in, up to the top of the page, keeping the
     * page in the same order: each box is cut in two around it.
     *
     * @return bool whether it had to be moved
     */
    public function hoist(DOMElement $node): bool
    {
        $moved = false;
        while ($node->parentNode instanceof DOMElement && $node->parentNode !== $this->root) {
            $parent = $node->parentNode;
            $outer = $parent->parentNode;
            if ($outer === null) {
                break;
            }
            $tail = $parent->cloneNode(false);
            if ($tail instanceof DOMElement) {
                $tail->removeAttribute('id');
            }
            while ($node->nextSibling) {
                $tail->appendChild($node->nextSibling);
            }
            $outer->insertBefore($node, $parent->nextSibling);
            if (self::hasContent($tail)) {
                $outer->insertBefore($tail, $node->nextSibling);
            }
            if (! self::hasContent($parent)) {
                $outer->removeChild($parent);
            }
            $moved = true;
        }

        return $moved;
    }

    /**
     * The page as two pieces of HTML: everything before a top-level element, and everything after it.
     *
     * @return array{0: string, 1: string}
     */
    public function around(DOMElement $at): array
    {
        $before = '';
        $after = '';
        $passed = false;
        foreach ($this->root->childNodes as $child) {
            if ($child === $at) {
                $passed = true;

                continue;
            }
            if ($passed) {
                $after .= $this->dom->saveHTML($child);
            } else {
                $before .= $this->dom->saveHTML($child);
            }
        }

        return [$before, $after];
    }

    public function text(): string
    {
        return (string) $this->root->textContent;
    }

    public function html(): string
    {
        $html = '';
        foreach ($this->root->childNodes as $child) {
            $html .= $this->dom->saveHTML($child);
        }

        return $html;
    }

    private static function hasContent(DOMNode $node): bool
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement || trim((string) $child->textContent) !== '') {
                return true;
            }
        }

        return false;
    }
}
