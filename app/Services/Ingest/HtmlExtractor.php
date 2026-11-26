<?php

namespace App\Services\Ingest;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Turns an HTML page into readable text + structured data.
 * Text hidden from human visitors is kept apart so it can be scanned
 * for planted instructions but is never treated as business content.
 */
class HtmlExtractor
{
    private const BLOCK = ['p', 'div', 'section', 'article', 'header', 'footer', 'main', 'aside', 'nav',
        'li', 'ul', 'ol', 'tr', 'table', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'br', 'hr', 'address',
        'blockquote', 'dd', 'dt', 'figcaption', 'form', 'label', 'td', 'th'];

    public function extract(string $html): array
    {
        $doc = new DOMDocument;
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        $xp = new DOMXPath($doc);

        $meta = [
            'title' => $this->clean($xp->evaluate('string(//title)')),
            'description' => $this->metaContent($xp, 'description'),
            'og' => [],
            'jsonld' => [],
            'phones_tel' => [],
            'emails_mailto' => [],
        ];

        foreach ($xp->query('//meta[starts-with(@property,"og:")]') as $m) {
            /** @var DOMElement $m */
            $meta['og'][substr($m->getAttribute('property'), 3)] = $this->clean($m->getAttribute('content'));
        }

        foreach ($xp->query('//script[@type="application/ld+json"]') as $s) {
            $decoded = json_decode(trim($s->textContent), true);
            if (is_array($decoded)) {
                $meta['jsonld'] = array_merge($meta['jsonld'], $this->flattenJsonLd($decoded));
            }
        }

        foreach ($xp->query('//a[starts-with(@href,"tel:")]') as $a) {
            $n = ContactExtractor::normalizePhone(substr($a->getAttribute('href'), 4));
            if ($n) {
                $meta['phones_tel'][] = $n;
            }
        }
        foreach ($xp->query('//a[starts-with(@href,"mailto:")]') as $a) {
            $e = strtolower(strtok(substr($a->getAttribute('href'), 7), '?'));
            if (filter_var($e, FILTER_VALIDATE_EMAIL)) {
                $meta['emails_mailto'][] = $e;
            }
        }
        $meta['phones_tel'] = array_values(array_unique($meta['phones_tel']));
        $meta['emails_mailto'] = array_values(array_unique($meta['emails_mailto']));

        foreach (iterator_to_array($xp->query('//script|//style|//noscript|//svg|//template|//iframe|//canvas')) as $n) {
            $n->parentNode?->removeChild($n);
        }

        // Hidden-to-humans content: kept separately for the injection scanner.
        $hidden = [];
        $hiddenQuery = '//*[@hidden] | //*[@aria-hidden="true"]'
            .' | //*[contains(translate(@style," ",""),"display:none")]'
            .' | //*[contains(translate(@style," ",""),"visibility:hidden")]'
            .' | //*[contains(translate(@style," ",""),"font-size:0")]'
            .' | //*[contains(translate(@style," ",""),"opacity:0")]';
        foreach (iterator_to_array($xp->query($hiddenQuery)) as $n) {
            $t = $this->clean($n->textContent);
            if ($t !== '') {
                $hidden[] = $t;
            }
            $n->parentNode?->removeChild($n);
        }

        $lines = [];
        $body = $doc->getElementsByTagName('body')->item(0);
        if ($body) {
            $buf = '';
            $this->walk($body, $buf);
            foreach (preg_split('/\n+/', $buf) as $line) {
                $line = $this->clean($line);
                if ($line !== '' && end($lines) !== $line) {
                    $lines[] = $line;
                }
            }
        }

        return [
            'text' => mb_substr(implode("\n", $lines), 0, 30000),
            'hidden' => implode("\n", $hidden),
            'meta' => $meta,
        ];
    }

    private function walk(DOMNode $node, string &$buf): void
    {
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $buf .= $child->nodeValue;
            } elseif ($child instanceof DOMElement) {
                $block = in_array(strtolower($child->tagName), self::BLOCK, true);
                if ($block) {
                    $buf .= "\n";
                }
                if (strtolower($child->tagName) === 'img' && $child->getAttribute('alt') !== '') {
                    $buf .= ' '.$child->getAttribute('alt').' ';
                }
                $this->walk($child, $buf);
                if ($block) {
                    $buf .= "\n";
                }
            }
        }
    }

    private function metaContent(DOMXPath $xp, string $name): string
    {
        return $this->clean($xp->evaluate('string(//meta[@name="'.$name.'"]/@content)'));
    }

    private function clean(string $s): string
    {
        $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/[ \t\x{00A0}]+/u', ' ', $s) ?? $s);
    }

    /** Pull out schema.org objects (LocalBusiness, Organization, …) from any JSON-LD shape. */
    private function flattenJsonLd(array $data): array
    {
        $out = [];
        if (isset($data['@graph']) && is_array($data['@graph'])) {
            foreach ($data['@graph'] as $item) {
                if (is_array($item)) {
                    $out = array_merge($out, $this->flattenJsonLd($item));
                }
            }

            return $out;
        }
        if (array_is_list($data)) {
            foreach ($data as $item) {
                if (is_array($item)) {
                    $out = array_merge($out, $this->flattenJsonLd($item));
                }
            }

            return $out;
        }
        if (isset($data['@type'])) {
            $keep = array_intersect_key($data, array_flip([
                '@type', 'name', 'description', 'telephone', 'email', 'url', 'address',
                'openingHours', 'openingHoursSpecification', 'priceRange', 'geo', 'sameAs', 'servesCuisine',
            ]));
            $out[] = $keep;
        }

        return $out;
    }
}
