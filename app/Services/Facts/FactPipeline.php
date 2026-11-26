<?php

namespace App\Services\Facts;

use App\Models\Fact;
use App\Models\Project;
use App\Services\Ai\AiUnavailableException;
use App\Services\Ingest\InjectionScanner;
use App\Services\Ingest\LinkClassifier;
use App\Services\Ingest\SourceProcessor;
use Throwable;

/**
 * Sources -> facts -> questions.
 *
 * Runs again safely: AI and rule facts are rebuilt each time, while anything
 * the owner said (answers, edits) is kept and always wins.
 */
class FactPipeline
{
    public function __construct(
        private RuleExtractor $rules,
        private AiExtractor $ai,
        private VisionReader $vision,
        private Reconciler $reconciler,
        private SourceProcessor $processor,
    ) {}

    public function run(Project $project): void
    {
        $project->update(['facts_status' => 'running', 'facts_message' => null, 'status' => 'extracting']);
        $project->load('sources', 'selectedCandidate');

        // Keep only what the owner said directly (answers, edits, additions).
        $project->facts()->where(fn ($q) => $q->where('origin', '!=', 'owner')->orWhere('data->from_candidate', true))->delete();
        $stats = ['skipped' => $project->facts_stats['skipped'] ?? [], 'discarded' => [], 'ai' => true];
        $aiError = null;
        $rows = [];

        // 0. The web pages that listed the business the owner picked.
        $this->readWebPages($project);

        // 1. AI reads what plain code can't: scanned PDFs and photos.
        try {
            foreach ($project->sources->where('kind', 'pdf')->filter(fn ($s) => ($s->meta['needs_ocr'] ?? false)) as $s) {
                $this->vision->transcribePdf($s);
            }
            foreach ($project->sources->where('kind', 'image')->where('status', 'done')->take(12) as $s) {
                if ($row = $this->vision->describePhoto($s)) {
                    $rows[] = $row;
                }
            }
        } catch (AiUnavailableException $e) {
            $aiError = $e;
        }
        $project->load('sources');

        // 2. Rules: no AI needed.
        $rows = array_merge($rows, $this->rules->extract($project));

        // 3. AI text extraction, verified against the sources.
        if (! $aiError) {
            $textSources = $project->sources
                ->where('kind', '!=', 'web_search')
                ->whereIn('status', ['done', 'limited'])
                ->filter(fn ($s) => str_word_count((string) $s->content) >= 3);
            try {
                if ($textSources->isNotEmpty()) {
                    $result = $this->ai->extract($project, $textSources);
                    $rows = array_merge($rows, $result['facts']);
                    $stats['discarded'] = $result['discarded'];
                }
            } catch (AiUnavailableException $e) {
                $aiError = $e;
            }
        }

        // Photos without AI: still usable, just without a caption.
        if ($aiError) {
            $stats['ai'] = false;
            foreach ($project->sources->where('kind', 'image')->where('status', 'done') as $s) {
                $rows[] = ['source_id' => $s->id, 'field' => 'photo', 'value' => $s->title(), 'data' => ['category' => 'other'], 'origin' => 'rule', 'status' => 'accepted'];
            }
        }

        // Per-day hour lines from one source are one schedule, not a conflict.
        $rows = HoursMerger::merge($rows);
        $this->store($project, $rows);

        try {
            $this->reconciler->run($project->fresh());
        } catch (Throwable $e) {
            report($e);
        }

        $project->refresh();
        $stats['discarded_total'] = array_sum($stats['discarded']);
        $stats['facts'] = $project->facts()->where('status', 'accepted')->count();

        $project->update([
            'facts_status' => $aiError ? 'ai_unavailable' : 'done',
            'facts_message' => $aiError
                ? $aiError->userMessage().' We pulled out what we could without it: phone numbers, emails, price lists and website data.'
                : null,
            'facts_stats' => $stats,
            'status' => 'facts_review',
        ]);
    }

    private function store(Project $project, array $rows): void
    {
        $seen = [];
        foreach ($rows as $r) {
            $value = trim((string) ($r['value'] ?? ''));
            if ($value === '') {
                continue;
            }
            $norm = Normalizer::norm($r['field'], $value, $r['data'] ?? null);
            $price = Normalizer::price($r['data']['price'] ?? null);
            $key = implode('|', [$r['field'], $norm, $r['source_id'] ?? 'x', $price]);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            Fact::create([
                'project_id' => $project->id,
                'source_id' => $r['source_id'] ?? null,
                'field' => $r['field'],
                'value' => mb_substr($value, 0, 2000),
                'data' => $r['data'] ?? null,
                'quote' => $r['quote'] ?? null,
                'origin' => $r['origin'],
                'status' => $r['status'] ?? 'pending',
                'norm' => $norm,
            ]);
        }
    }

    /**
     * The pages that listed the chosen business (its site, a directory listing).
     * We use the text read during search; a page with no text is fetched now.
     * Their facts go through the same quote check, and the owner reviews them
     * like everything else before the website is built.
     */
    private function readWebPages(Project $project): void
    {
        $c = $project->selectedCandidate;
        $pages = $c && $c->origin === 'search'
            ? collect($c->urls ?? [])->map(fn ($p) => is_string($p) ? ['url' => $p] : $p)->filter(fn ($p) => is_string($p['url'] ?? null))->take(3)->values()
            : collect();
        $urls = $pages->pluck('url')->all();
        $key = fn (?string $u) => rtrim(strtolower(preg_replace('#^https?://(www\.)?#i', '', (string) $u)), '/');
        $shared = $project->sources->where('origin', 'link')->map(fn ($s) => $key($s->url))->all();

        // Pages about a business the owner didn't pick no longer belong here.
        $project->sources()->where('origin', 'search')->where('kind', '!=', 'web_search')->get()
            ->reject(fn ($s) => in_array($s->url, $urls, true))
            ->each->delete();

        $scanner = app(InjectionScanner::class);
        foreach ($pages as $p) {
            if (in_array($key($p['url']), $shared, true)) {
                continue; // the owner already gave us this link
            }
            $s = $project->sources()->firstOrCreate(
                ['origin' => 'search', 'url' => $p['url']],
                ['kind' => LinkClassifier::kind($p['url']), 'status' => 'pending'],
            );
            if (! $s->wasRecentlyCreated && ! in_array($s->status, ['pending', 'failed', 'blocked'], true)) {
                continue;
            }
            $text = trim((string) ($p['text'] ?? ''));
            if (str_word_count($text) >= 15) {
                $s->update([
                    'status' => 'done',
                    'status_message' => 'Read during the web search.',
                    'content' => InjectionScanner::sanitize($text),
                    'word_count' => str_word_count($text),
                    'flags' => $scanner->scan($text) ?: null,
                ]);
            } else {
                $this->processor->process($s);
            }
        }
        $project->load('sources');
    }
}
