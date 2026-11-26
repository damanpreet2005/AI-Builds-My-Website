<?php

namespace App\Services\Facts;

use App\Models\Candidate;
use App\Models\Project;
use App\Models\Source;
use App\Services\Ingest\ContactExtractor;

/**
 * Facts we can read without any AI: the confirmed business listing,
 * phone numbers and emails, schema.org data on websites, and price lists.
 * This is what still works when the AI is down.
 */
class RuleExtractor
{
    /** @return array<int, array> fact rows */
    public function extract(Project $project): array
    {
        $out = [];

        if ($c = $project->selectedCandidate) {
            $out = array_merge($out, $this->fromCandidate($project, $c));
        }

        foreach ($project->sources as $s) {
            // A profile link the owner shared is a fact in itself, even if the site blocked reading it.
            if ($s->origin === 'link' && in_array($s->kind, ['instagram', 'facebook', 'social'], true) && $s->url && $s->status !== 'failed') {
                $out[] = $this->row($s, 'social', $s->url, 'Link you shared: '.$s->url, ['network' => $s->kind]);
            }
            if ($s->origin === 'search' || ! in_array($s->status, ['done', 'limited'], true)) {
                continue;
            }
            $text = (string) $s->content;
            $meta = $s->meta ?? [];


            foreach (array_unique($meta['phones'] ?? []) as $phone) {
                $out[] = $this->row($s, 'phone', $this->prettyPhone($phone), $this->lineWithDigits($text, $phone) ?? $phone);
            }
            foreach (array_unique($meta['emails'] ?? []) as $email) {
                $out[] = $this->row($s, 'email', $email, $this->lineWith($text, $email) ?? $email);
            }

            foreach ($meta['jsonld'] ?? [] as $j) {
                $out = array_merge($out, $this->fromJsonLd($s, $j));
            }

            if ($s->kind === 'spreadsheet') {
                $out = array_merge($out, $this->fromTable($s, $meta['preview'] ?? []));
            }
        }

        return $out;
    }

    private function fromCandidate(Project $project, Candidate $c): array
    {
        $search = $project->sources->firstWhere('kind', 'web_search');
        $origin = $c->origin === 'manual' ? 'owner' : 'business';
        $src = $c->origin === 'search' ? $search?->id : null;
        $quote = $c->origin === 'manual' ? 'You entered this when confirming your business' : $c->evidence;

        // Rebuilt on every run (marked from_candidate), so re-reading never duplicates them.
        $mark = ['from_candidate' => true];
        $rows = [['source_id' => $src, 'field' => 'name', 'value' => $c->name, 'data' => $mark, 'quote' => $quote, 'origin' => $origin, 'status' => 'accepted']];
        foreach (['address' => $c->address, 'phone' => $c->phone, 'category' => $c->category] as $field => $value) {
            if ($value) {
                $rows[] = ['source_id' => $src, 'field' => $field, 'value' => $field === 'phone' ? $this->prettyPhone($value) : $value, 'data' => $mark, 'quote' => $quote, 'origin' => $origin];
            }
        }
        if ($c->website) {
            $rows[] = ['source_id' => $src, 'field' => 'social', 'value' => $c->website, 'data' => $mark + ['network' => 'website'], 'quote' => $quote, 'origin' => $origin];
        }

        return $rows;
    }

    private function fromJsonLd(Source $s, array $j): array
    {
        $rows = [];
        $q = 'Structured data on '.$s->title();
        if (is_string($j['telephone'] ?? null) && ($p = ContactExtractor::normalizePhone($j['telephone']))) {
            $rows[] = $this->row($s, 'phone', $this->prettyPhone($p), $q.': '.$j['telephone']);
        }
        if (is_string($j['email'] ?? null)) {
            $rows[] = $this->row($s, 'email', strtolower(str_replace('mailto:', '', $j['email'])), $q.': '.$j['email']);
        }
        $addr = $j['address'] ?? null;
        if (is_array($addr)) {
            $addr = array_is_list($addr) ? ($addr[0] ?? []) : $addr;
            $addr = collect(['streetAddress', 'addressLocality', 'addressRegion', 'postalCode'])
                ->map(fn ($k) => is_string($addr[$k] ?? null) ? trim($addr[$k]) : null)->filter()->implode(', ');
        }
        if (is_string($addr) && trim($addr) !== '') {
            $rows[] = $this->row($s, 'address', trim($addr), $q.': '.$addr);
        }
        $hours = $j['openingHours'] ?? null;
        if (is_array($hours)) {
            $hours = implode(', ', array_filter($hours, 'is_string'));
        }
        if (is_string($hours) && trim($hours) !== '') {
            $rows[] = $this->row($s, 'hours', trim($hours), $q.': '.$hours);
        }
        if (is_string($j['priceRange'] ?? null)) {
            $rows[] = $this->row($s, 'price_range', $j['priceRange'], $q.': '.$j['priceRange']);
        }
        foreach ((array) ($j['sameAs'] ?? []) as $url) {
            if (is_string($url) && filter_var($url, FILTER_VALIDATE_URL)) {
                $rows[] = $this->row($s, 'social', $url, $q.': '.$url, ['network' => parse_url($url, PHP_URL_HOST)]);
            }
        }

        return $rows;
    }

    /** Price lists: find the name column and the price column, one fact per row. */
    private function fromTable(Source $s, array $rows): array
    {
        if (count($rows) < 2) {
            return [];
        }
        $header = array_map(fn ($h) => strtolower((string) $h), $rows[0]);
        $priceCol = null;
        foreach ($header as $i => $h) {
            if (preg_match('/price|rate|cost|mrp|amount|rs|₹|inr|fee|charges/u', $h)) {
                $priceCol = $i;
                break;
            }
        }
        $dataRows = $priceCol === null ? $rows : array_slice($rows, 1);
        if ($priceCol === null) {
            // No header: use the last mostly-numeric column.
            $cols = count($rows[0]);
            for ($i = $cols - 1; $i >= 0; $i--) {
                $numeric = count(array_filter($rows, fn ($r) => Normalizer::price($r[$i] ?? null) !== null));
                if ($numeric >= count($rows) * 0.6) {
                    $priceCol = $i;
                    break;
                }
            }
        }
        if ($priceCol === null) {
            return [];
        }
        $currency = preg_match('/₹|rs|inr/u', implode(' ', $header)) ? 'INR' : null;

        $out = [];
        foreach (array_slice($dataRows, 0, 300) as $r) {
            $name = collect($r)->except($priceCol)->first(fn ($c) => trim((string) $c) !== '' && Normalizer::price($c) === null);
            $price = Normalizer::price($r[$priceCol] ?? null);
            if (! $name || $price === null) {
                continue;
            }
            $desc = collect($r)->except($priceCol)->filter(fn ($c) => trim((string) $c) !== '' && $c !== $name)->implode(', ');
            $out[] = $this->row($s, 'menu_item', trim($name), implode(' | ', $r), [
                'name' => trim($name),
                'price' => $price,
                'currency' => $currency ?? (preg_match('/₹|rs\.?\s*\d/iu', (string) $r[$priceCol]) ? 'INR' : null),
                'details' => $desc ?: null,
            ]);
        }

        return $out;
    }

    private function row(Source $s, string $field, string $value, string $quote, ?array $data = null): array
    {
        return ['source_id' => $s->id, 'field' => $field, 'value' => $value, 'quote' => $quote, 'data' => $data, 'origin' => 'rule'];
    }

    public function prettyPhone(string $phone): string
    {
        $d = preg_replace('/\D/', '', $phone) ?? '';
        if (preg_match('/^(?:91)?([6-9]\d{4})(\d{5})$/', $d, $m)) {
            return '+91 '.$m[1].' '.$m[2];
        }
        // Indian landline with STD code, e.g. 0172 466 0193.
        if (preg_match('/^(?:91)?0?(\d{3})(\d{3})(\d{4})$/', $d, $m) && strlen($d) <= 12) {
            return '0'.$m[1].' '.$m[2].' '.$m[3];
        }

        return trim($phone);
    }

    private function lineWithDigits(string $text, string $phone): ?string
    {
        $want = substr(preg_replace('/\D/', '', $phone) ?? '', -8);
        foreach (preg_split('/\n/', $text) as $line) {
            if ($want !== '' && str_contains(preg_replace('/\D/', '', $line) ?? '', $want)) {
                return mb_substr(trim($line), 0, 240);
            }
        }

        return null;
    }

    private function lineWith(string $text, string $needle): ?string
    {
        foreach (preg_split('/\n/', $text) as $line) {
            if (stripos($line, $needle) !== false) {
                return mb_substr(trim($line), 0, 240);
            }
        }

        return null;
    }
}
