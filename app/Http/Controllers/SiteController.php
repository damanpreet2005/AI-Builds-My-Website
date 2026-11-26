<?php

namespace App\Http\Controllers;

use App\Jobs\GenerateSite;
use App\Models\Project;
use App\Models\Site;
use App\Models\SiteSection;
use App\Services\Ai\AiUnavailableException;
use App\Services\Site\SiteBuilder;
use App\Services\Site\SiteFacts;
use App\Services\Site\SiteWriter;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SiteController extends Controller
{
    public function show(Project $project): Response|RedirectResponse
    {
        $site = $project->site;
        if (! $site) {
            return redirect()->route('facts.show', $project);
        }

        return Inertia::render('Projects/Website', [
            'project' => Present::project($project),
            'site' => self::sitePayload($site, SiteFacts::for($project)),
        ]);
    }

    public function generate(Project $project, SiteBuilder $builder): RedirectResponse
    {
        $open = $project->questions()->where('status', 'open')->count();
        if ($open > 0 || ! in_array($project->status, ['facts_confirmed', 'site_draft'], true)) {
            return redirect()->route('facts.show', $project)->with('status', 'Confirm your facts first.');
        }
        $builder->prepare($project);
        GenerateSite::dispatch($project->id);

        return redirect()->route('site.show', $project);
    }

    public function design(Request $request, Project $project): RedirectResponse
    {
        $site = $this->site($project);
        $data = $request->validate([
            'theme' => ['sometimes', Rule::in(Site::THEMES)],
            'hero_style' => ['sometimes', Rule::in(Site::HERO_STYLES)],
            'accent' => ['sometimes', 'nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);
        $site->snapshot('Before changing the design');
        $site->update($data);

        return back();
    }

    public function updateSection(Request $request, Project $project, SiteSection $section): RedirectResponse
    {
        $site = $this->site($project);
        abort_unless($section->site_id === $site->id, 404);

        $fields = array_keys(SiteWriter::FIELDS[$section->type] ?? []);
        $rules = ['visible' => ['sometimes', 'boolean'], 'move' => ['sometimes', Rule::in(['up', 'down'])]];
        foreach ($fields as $f) {
            $rules["content.{$f}"] = ['sometimes', 'nullable', 'string', 'max:'.($f === 'text' ? 1200 : 200)];
        }
        $data = $request->validate($rules);

        if (isset($data['move'])) {
            $site->snapshot('Before moving a section');
            $sections = $site->sections()->get()->values();
            $i = $sections->search(fn ($s) => $s->id === $section->id);
            $j = $data['move'] === 'up' ? $i - 1 : $i + 1;
            if ($j >= 1 && $j < $sections->count() && $i >= 1) { // the hero always stays first
                [$a, $b] = [$sections[$i], $sections[$j]];
                [$pa, $pb] = [$a->position, $b->position];
                $a->update(['position' => $pb]);
                $b->update(['position' => $pa]);
            }

            return back();
        }

        if (array_key_exists('visible', $data)) {
            $site->snapshot($data['visible'] ? 'Before showing a section' : 'Before hiding a section');
            $section->update(['visible' => $data['visible']]);
        }

        if (isset($data['content'])) {
            $content = array_merge($section->content, array_map(fn ($v) => trim((string) $v), $data['content']));
            if ($section->type === 'hero' && ($content['headline'] ?? '') === '') {
                throw ValidationException::withMessages(['content.headline' => 'The headline can’t be empty.']);
            }
            $site->snapshot('Before editing '.self::label($section->type));
            $section->update(['content' => $content, 'written_by' => 'owner', 'notes' => null]);
        }

        return back()->with('status', 'Saved.');
    }

    public function regenerate(Request $request, Project $project, SiteSection $section, SiteBuilder $builder): RedirectResponse
    {
        $site = $this->site($project);
        abort_unless($section->site_id === $site->id, 404);
        $data = $request->validate(['instruction' => ['nullable', 'string', 'max:300']]);

        try {
            $section = $builder->regenerate($site, $section, $data['instruction'] ?? null);
        } catch (AiUnavailableException $e) {
            // Nothing changed, so drop the snapshot we just took.
            $site->versions()->first()?->delete();

            return back()->with('status', $e->userMessage());
        }

        return back()->with('status', $section->written_by === 'ai'
            ? 'Rewritten.'
            : 'The AI kept adding details that aren’t in your facts, so we used plain text.');
    }

    public function undo(Project $project): RedirectResponse
    {
        $site = $this->site($project);
        $version = $site->versions()->first();
        if (! $version) {
            return back()->with('status', 'Nothing to undo.');
        }
        $snap = $version->snapshot;
        $site->update(['theme' => $snap['theme'], 'hero_style' => $snap['hero_style'], 'accent' => $snap['accent']]);
        foreach ($snap['sections'] as $s) {
            SiteSection::updateOrCreate(['site_id' => $site->id, 'type' => $s['type']], $s);
        }
        $version->delete();

        return back()->with('status', 'Undone: '.str_replace('Before ', '', $version->reason).'.');
    }

    public function publish(Request $request, Project $project, SiteBuilder $builder): RedirectResponse
    {
        $site = $this->site($project);
        $data = $request->validate([
            'slug' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
        ], ['slug.regex' => 'Use lowercase letters, numbers and single hyphens only.']);

        if (! empty($data['slug']) && $data['slug'] !== $site->slug) {
            if (Site::where('slug', $data['slug'])->where('id', '!=', $site->id)->exists() || $builder->uniqueSlug($data['slug']) !== $data['slug']) {
                throw ValidationException::withMessages(['slug' => 'That address is taken. Try another.']);
            }
            $site->slug = $data['slug'];
        }
        $site->status = 'published';
        $site->published_at = now();
        $site->save();
        $project->update(['status' => 'published']);

        return back()->with('status', 'Published.');
    }

    public function unpublish(Project $project): RedirectResponse
    {
        $site = $this->site($project);
        $site->update(['status' => 'draft']);
        $project->update(['status' => 'site_draft']);

        return back()->with('status', 'Unpublished. The public link no longer works.');
    }

    /* ---------------- Public site ---------------- */

    public function public(string $slug): Response
    {
        $site = Site::where('slug', $slug)->where('status', 'published')->firstOrFail();
        $facts = SiteFacts::for($site->project, url('/s/'.$site->slug.'/photos'));
        $payload = self::sitePayload($site, $facts, public: true);

        Inertia::setRootView('site');
        $meta = self::meta($site, $facts, $payload);

        return Inertia::render('PublicSite', ['site' => $payload, 'title' => $meta['title']])
            ->withViewData(['meta' => $meta]);
    }

    public function publicPhoto(string $slug, int $source)
    {
        $site = Site::where('slug', $slug)->where('status', 'published')->firstOrFail();
        $src = $site->project->sources()->where('id', $source)->where('kind', 'image')->firstOrFail();
        // Only photos the owner kept as facts are public.
        abort_unless($site->project->facts()->where('field', 'photo')->where('status', 'accepted')->where('source_id', $src->id)->exists(), 404);
        $disk = Storage::disk('local');
        abort_unless($src->path && $disk->exists($src->path), 404);

        return response()->file($disk->path($src->path), [
            'Content-Type' => $src->meta['mime'] ?? 'image/jpeg',
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /* ---------------- Helpers ---------------- */

    public static function label(string $type): string
    {
        return [
            'hero' => 'the top banner', 'about' => 'About', 'menu' => 'Products and prices', 'services' => 'Services',
            'highlights' => 'Highlights', 'gallery' => 'Gallery', 'hours' => 'Opening hours', 'contact' => 'Contact',
        ][$type] ?? $type;
    }

    private function site(Project $project): Site
    {
        return $project->site ?? abort(404);
    }

    public static function sitePayload(Site $site, array $facts, bool $public = false): array
    {
        $site->loadMissing('sections');

        return [
            'id' => $site->id,
            'slug' => $site->slug,
            'url' => $site->publicUrl(),
            'status' => $site->status,
            'published_at' => $site->published_at?->toIso8601String(),
            'theme' => $site->theme,
            'hero_style' => $site->hero_style,
            'accent' => $site->accent,
            'generator_status' => $public ? null : $site->generator_status,
            'generator_message' => $public ? null : $site->generator_message,
            'can_undo' => $public ? false : $site->versions()->exists(),
            'last_change' => $public ? null : $site->versions()->first()?->reason,
            'sections' => $site->sections
                ->when($public, fn ($c) => $c->where('visible', true))
                ->map(fn (SiteSection $s) => [
                    'id' => $s->id,
                    'type' => $s->type,
                    'visible' => $s->visible,
                    'content' => $s->content,
                    'written_by' => $public ? null : $s->written_by,
                    'notes' => $public ? null : $s->notes,
                    'fields' => $public ? null : SiteWriter::FIELDS[$s->type] ?? [],
                ])->values(),
            'facts' => $facts,
        ];
    }

    private static function meta(Site $site, array $f, array $payload): array
    {
        $hero = collect($payload['sections'])->firstWhere('type', 'hero')['content'] ?? [];
        $about = collect($payload['sections'])->firstWhere('type', 'about')['content']['text'] ?? null;
        $description = \Illuminate\Support\Str::limit($about ?: ($hero['subheadline'] ?? $f['name']), 155);
        $image = collect($f['photos'])->firstWhere('quality', 'good')['url'] ?? null;

        $jsonLd = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'LocalBusiness',
            'name' => $f['name'],
            'description' => $description,
            'url' => $site->publicUrl(),
            'telephone' => $f['phones'][0] ?? null,
            'email' => $f['emails'][0] ?? null,
            'address' => $f['address'] ? ['@type' => 'PostalAddress', 'streetAddress' => $f['address'], 'addressLocality' => $f['city']] : null,
            'image' => $image,
            'priceRange' => $f['price_range'],
            'sameAs' => array_column($f['socials'], 'url') ?: null,
        ]);

        return [
            'title' => $f['name'].($f['category'] ? ' – '.$f['category'].' in '.$f['city'] : ' – '.$f['city']),
            'description' => $description,
            'image' => $image,
            'url' => $site->publicUrl(),
            'theme' => $site->theme,
            'json_ld' => $jsonLd,
        ];
    }
}
