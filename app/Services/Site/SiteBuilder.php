<?php

namespace App\Services\Site;

use App\Models\Project;
use App\Models\Site;
use App\Models\SiteSection;
use Illuminate\Support\Str;

class SiteBuilder
{
    private const RESERVED = ['admin', 'api', 'new', 'projects', 'login', 'logout', 'www', 'app', 'static', 'assets', 'build', 's'];

    public function __construct(private DesignPicker $design, private SiteWriter $writer) {}

    /** Create the site record right away (so the page can show progress) and mark it as building. */
    public function prepare(Project $project): Site
    {
        $facts = SiteFacts::for($project);
        $design = $this->design->pick($facts);

        $site = $project->site ?? $project->site()->create([
            'slug' => $this->uniqueSlug($facts['name'].' '.$project->city),
            'theme' => $design['theme'],
            'hero_style' => $design['hero_style'],
            'status' => 'draft',
        ]);
        $site->update(['generator_status' => 'running', 'generator_message' => null]);

        return $site;
    }

    /** Write every section from the confirmed facts. Runs in a queued job. */
    public function generate(Project $project): Site
    {
        $site = $project->site ?? $this->prepare($project);
        $facts = SiteFacts::for($project);
        $design = $this->design->pick($facts);
        $firstBuild = $site->sections()->doesntExist();
        if (! $firstBuild) {
            $site->snapshot('Before rebuilding the whole site');
        }

        $order = $design['order'];
        // Context for the writer: what the visitor will actually see.
        $shown = array_values(array_filter($order, fn ($t) => DesignPicker::hasContent($t, $facts)
            && ! ($site->sections->firstWhere('type', $t)?->visible === false)));
        $result = $this->writer->writeAll($project, $facts, $order, $firstBuild ? null : $site->theme, $shown);

        // The AI may suggest a theme on the first build; after that the owner's choice stands.
        if ($firstBuild && $result['theme']) {
            $site->theme = $result['theme'];
        }

        // Keep the owner's section order and hidden sections on rebuilds.
        $existing = $site->sections()->get()->keyBy('type');
        if ($existing->isNotEmpty()) {
            $order = $existing->sortBy('position')->keys()->merge(array_diff($order, $existing->keys()->all()))->values()->all();
        }

        foreach ($order as $i => $type) {
            $s = $result['sections'][$type];
            SiteSection::updateOrCreate(
                ['site_id' => $site->id, 'type' => $type],
                [
                    'position' => $i,
                    'visible' => isset($existing[$type]) && ! $existing[$type]->visible ? false : DesignPicker::hasContent($type, $facts),
                    'content' => $s['content'],
                    'written_by' => $s['written_by'],
                    'notes' => $s['notes'] ?: null,
                ]
            );
        }

        $fallbacks = collect($result['sections'])->where('written_by', 'fallback')->count();
        $site->fill([
            'generator_status' => $result['ai_error'] ? 'ai_unavailable' : 'done',
            'generator_message' => match (true) {
                (bool) $result['ai_error'] => $result['ai_error']->userMessage().' We built your site with plain text from your facts. You can rewrite sections with AI once it’s back.',
                $fallbacks > 0 => "The AI’s text for {$fallbacks} ".Str::plural('section', $fallbacks).' added details that aren’t in your facts, so we used plain text there instead.',
                default => null,
            },
        ])->save();

        $project->update(['status' => 'site_draft']);

        return $site->fresh('sections');
    }

    /** Rewrite one section with AI, optionally following the owner's instruction. */
    public function regenerate(Site $site, SiteSection $section, ?string $instruction): SiteSection
    {
        $project = $site->project;
        $facts = SiteFacts::for($project);
        $site->snapshot('Before rewriting '.\App\Http\Controllers\SiteController::label($section->type));

        $shown = $site->sections()->where('visible', true)->pluck('type')->all();
        $s = $this->writer->writeOne($project, $facts, $section->type, $instruction, [], throw: true,
            theme: $site->theme, otherTypes: $shown ?: [$section->type], current: $section->content);
        $section->update(['content' => $s['content'], 'written_by' => $s['written_by'], 'notes' => $s['notes'] ?: null]);

        return $section;
    }

    public function uniqueSlug(string $text): string
    {
        $base = Str::limit(Str::slug($text), 60, '') ?: 'site';
        if (in_array($base, self::RESERVED, true)) {
            $base .= '-site';
        }
        $slug = $base;
        $n = 2;
        while (Site::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }
}
