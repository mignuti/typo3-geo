<?php

declare(strict_types=1);

namespace Mignuti\Geo\Domain;

/**
 * Takes the content area out of a rendered page: the first element matching a simple selector (tag, #id, .class,
 * tag.class, tag#id; several separated by commas, first hit wins). Without a hit: <body> without header, footer,
 * nav and aside. Also reads what the head says (title, robots noindex, canonical, language).
 */
final class ContentScope
{
    /**
     * @return array{html: string, found: bool, title: string, description: string, h1: string, noindex: bool, canonical: string, lang: string}
     */
    public static function extract(string $html, string $selector): array
    {
        $out = ['html' => '', 'found' => false, 'title' => '', 'description' => '', 'h1' => '', 'noindex' => false, 'canonical' => '', 'lang' => ''];
        if (trim($html) === '') {
            return $out;
        }
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"?>' . $html, \LIBXML_NONET | \LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xp = new \DOMXPath($doc);

        $title = self::first($xp, '//head/title');
        $out['title'] = $title !== null ? trim((string) preg_replace('/\s+/u', ' ', $title->textContent)) : '';
        foreach (self::all($xp, '//meta[@name]') as $meta) {
            if ($meta instanceof \DOMElement && \in_array(strtolower($meta->getAttribute('name')), ['robots', 'googlebot'], true)
                && str_contains(strtolower($meta->getAttribute('content')), 'noindex')) {
                $out['noindex'] = true;
            }
            if ($meta instanceof \DOMElement && strtolower($meta->getAttribute('name')) === 'description' && $out['description'] === '') {
                $out['description'] = trim((string) preg_replace('/\s+/u', ' ', $meta->getAttribute('content')));
            }
        }
        foreach (self::all($xp, '//link[@rel]') as $link) {
            if ($link instanceof \DOMElement && strtolower(trim($link->getAttribute('rel'))) === 'canonical') {
                $out['canonical'] = trim($link->getAttribute('href'));
                break;
            }
        }
        $htmlEl = self::first($xp, '//html');
        if ($htmlEl instanceof \DOMElement) {
            $out['lang'] = $htmlEl->getAttribute('lang');
        }

        $node = null;
        foreach (explode(',', $selector !== '' ? $selector : 'main') as $one) {
            $query = self::toXPath(trim($one));
            if ($query !== '' && ($hit = self::first($xp, $query)) instanceof \DOMElement) {
                $node = $hit;
                break;
            }
        }
        if ($node instanceof \DOMElement) {
            $out['found'] = true;
            $h1 = $node->getElementsByTagName('h1')->item(0);
            $out['h1'] = $h1 !== null ? trim((string) preg_replace('/\s+/u', ' ', $h1->textContent)) : '';
        } else {
            $node = self::first($xp, '//body');
            if ($node instanceof \DOMElement) {
                foreach (['header', 'footer', 'nav', 'aside'] as $tag) {
                    foreach (iterator_to_array($node->getElementsByTagName($tag)) as $drop) {
                        $drop->parentNode?->removeChild($drop);
                    }
                }
            }
        }
        if ($node instanceof \DOMElement) {
            $inner = '';
            foreach ($node->childNodes as $child) {
                $inner .= $doc->saveHTML($child);
            }
            $out['html'] = $inner;
        }

        return $out;
    }

    private static function first(\DOMXPath $xp, string $query): ?\DOMNode
    {
        $list = $xp->query($query);

        return $list instanceof \DOMNodeList ? $list->item(0) : null;
    }

    /** @return list<\DOMNode> */
    private static function all(\DOMXPath $xp, string $query): array
    {
        $list = $xp->query($query);

        return $list instanceof \DOMNodeList ? iterator_to_array($list) : [];
    }

    private static function toXPath(string $selector): string
    {
        if (!preg_match('/^([a-zA-Z][a-zA-Z0-9-]*)?(?:([#.])([A-Za-z0-9_-]+))?$/', $selector, $m) || $selector === '') {
            return '';
        }
        $tag = ($m[1] ?? '') !== '' ? strtolower($m[1]) : '*';
        if (($m[2] ?? '') === '#') {
            return '//' . $tag . '[@id="' . $m[3] . '"]';
        }
        if (($m[2] ?? '') === '.') {
            return '//' . $tag . '[contains(concat(" ", normalize-space(@class), " "), " ' . $m[3] . ' ")]';
        }

        return '//' . $tag;
    }
}
