<?php

namespace App\Support;

use App\Models\Candidate;
use App\Models\Fact;
use App\Models\Project;
use App\Models\Source;

/** Shapes models into the props React pages receive. Nothing secret leaves here. */
class Present
{
    public static function projectSummary(Project $p): array
    {
        return [
            'id' => $p->id,
            'business_name' => $p->business_name,
            'city' => $p->city,
            'status' => $p->status,
            'status_label' => $p->statusLabel(),
            'sources_count' => $p->sources_count ?? $p->sources->count(),
            'updated_at' => $p->updated_at?->toIso8601String(),
        ];
    }

    public static function project(Project $p): array
    {
        $p->loadMissing('sources', 'candidates');

        return self::projectSummary($p) + [
            'busy' => $p->isBusy(),
            'finder_status' => $p->finder_status,
            'finder_message' => $p->finder_message,
            'finder_notes' => $p->finder_notes,
            'selected_candidate_id' => $p->selected_candidate_id,
            'facts_status' => $p->facts_status,
            'facts_message' => $p->facts_message,
            'open_questions' => $p->questions()->where('status', 'open')->count(),
            'has_site' => $p->site()->exists(),
            'sources' => $p->sources->map(fn (Source $s) => self::source($s))->values(),
            'candidates' => $p->candidates->map(fn (Candidate $c) => self::candidate($c))->values(),
        ];
    }

    public static function source(Source $s): array
    {
        $meta = $s->meta ?? [];

        return [
            'id' => $s->id,
            'origin' => $s->origin,
            'kind' => $s->kind,
            'kind_label' => $s->kindLabel(),
            'title' => $s->title(),
            'url' => $s->url,
            'size' => $s->size,
            'status' => $s->status,
            'message' => $s->status_message,
            'word_count' => $s->word_count,
            'excerpt' => $s->excerpt(1200),
            'can_paste' => $s->canPaste(),
            'pasted' => (bool) ($meta['pasted'] ?? false),
            'flags' => array_values($s->flags ?? []),
            'details' => array_filter([
                'pages' => $meta['pages'] ?? null,
                'rows' => $meta['rows'] ?? null,
                'dimensions' => isset($meta['width']) ? $meta['width'].' × '.$meta['height'] : null,
                'phones' => $meta['phones'] ?? null,
                'emails' => $meta['emails'] ?? null,
                'place_name' => $meta['place_name'] ?? null,
                'metadata_removed' => $meta['metadata_removed'] ?? null,
                'web_sources' => $meta['web_sources'] ?? null,
            ], fn ($v) => $v !== null && $v !== []),
        ];
    }

    public static function candidate(Candidate $c): array
    {
        return [
            'id' => $c->id,
            'origin' => $c->origin,
            'origin_label' => $c->originLabel(),
            'name' => $c->name,
            'address' => $c->address,
            'phone' => $c->phone,
            'website' => $c->website,
            'category' => $c->category,
            'evidence' => $c->evidence,
            'matches' => $c->positiveSignals(),
            'warnings' => $c->warningSignals(),
        ];
    }

    private const SECTIONS = [
        'basics' => ['About your business', ['name', 'category', 'description', 'founded_year', 'price_range']],
        'contact' => ['Contact and location', ['address', 'phone', 'whatsapp', 'email', 'hours', 'area_served', 'social']],
        'offer' => ['Products and services', ['menu_item', 'service']],
        'highlights' => ['Highlights', ['highlight', 'payment_method']],
        'photos' => ['Photos', ['photo']],
    ];

    public static function facts(Project $p): array
    {
        $facts = $p->facts()->with('source')->get();
        $accepted = $facts->where('status', 'accepted');
        $order = array_flip(array_merge(...array_map(fn ($s) => $s[1], array_values(self::SECTIONS))));

        $sections = [];
        foreach (self::SECTIONS as $key => [$title, $fields]) {
            $items = $accepted->whereIn('field', $fields)
                ->sortBy(fn (Fact $f) => [$order[$f->field] ?? 99, $f->id])
                ->map(fn (Fact $f) => self::fact($p, $f))->values();
            $sections[] = ['key' => $key, 'title' => $title, 'fields' => $fields, 'facts' => $items];
        }

        $stats = $p->facts_stats ?? [];

        return [
            'sections' => $sections,
            'questions' => $p->questions()->get()->map(fn ($q) => [
                'id' => $q->id,
                'kind' => $q->kind,
                'field' => $q->field,
                'label' => Fact::LABELS[$q->field] ?? $q->field,
                'prompt' => $q->prompt,
                'help' => $q->help,
                'multiple' => $q->multiple,
                'options' => $q->options ?? [],
                'status' => $q->status,
                'answer' => $q->answer,
            ])->values(),
            'labels' => Fact::LABELS,
            'stats' => [
                'accepted' => $accepted->count(),
                'removed' => $facts->where('status', 'rejected')->where('origin', '!=', 'owner')->count(),
                'discarded' => (int) ($stats['discarded_total'] ?? 0),
                'discarded_reasons' => $stats['discarded'] ?? [],
                'ai' => (bool) ($stats['ai'] ?? true),
            ],
        ];
    }

    public static function fact(Project $p, Fact $f): array
    {
        $isPhoto = $f->field === 'photo';

        return [
            'id' => $f->id,
            'field' => $f->field,
            'label' => $f->label(),
            'value' => $f->value,
            'name' => $f->data['name'] ?? null,
            'price' => $f->data['price'] ?? null,
            'currency' => $f->data['currency'] ?? null,
            'details' => $f->data['details'] ?? null,
            'category' => $f->data['category'] ?? null,
            'quality' => $f->data['quality'] ?? null,
            'quote' => $f->quote,
            'origin' => $f->origin,
            'source' => $f->sourceLabel(),
            'image_url' => $isPhoto && $f->source_id ? "/projects/{$p->id}/sources/{$f->source_id}/file" : null,
        ];
    }
}
