<?php

namespace App\Http\Controllers;

use App\Jobs\IngestProject;
use App\Models\Project;
use App\Models\Source;
use App\Services\Ingest\ContactExtractor;
use App\Services\Ingest\InjectionScanner;
use App\Support\SourceIntake;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SourceController extends Controller
{
    /** Add more links, files or notes to an existing project. */
    public function store(Request $request, Project $project, SourceIntake $intake): RedirectResponse
    {
        $data = $request->validate(SourceIntake::rules(), SourceIntake::messages());
        $links = $intake->validLinks($request);

        $added = $intake->addAll($project, $links, $request->file('files', []), $data['notes'] ?? null);
        if ($added === 0) {
            return back()->with('status', 'Nothing new to add.');
        }

        // Re-search only while the owner hasn't confirmed their business yet.
        IngestProject::dispatch($project->id, findBusiness: ! $project->selected_candidate_id);

        return back()->with('status', $added === 1 ? 'Added 1 source.' : "Added {$added} sources.");
    }

    public function retry(Project $project, Source $source): RedirectResponse
    {
        abort_unless($source->project_id === $project->id, 404);
        $source->update(['status' => 'pending', 'status_message' => null]);
        IngestProject::dispatch($project->id, findBusiness: false);

        return back();
    }

    /** Owner pastes what a blocked page says (e.g. their Instagram bio). */
    public function paste(Request $request, Project $project, Source $source, InjectionScanner $scanner): RedirectResponse
    {
        abort_unless($source->project_id === $project->id, 404);
        $data = $request->validate(['content' => ['required', 'string', 'min:3', 'max:10000']], [
            'content.required' => 'Paste the text from this page first.',
        ]);

        $text = InjectionScanner::sanitize(trim($data['content']));
        $source->update([
            'status' => 'done',
            'status_message' => 'You pasted the text from this page.',
            'content' => $text,
            'word_count' => str_word_count($text),
            'meta' => array_merge($source->meta ?? [], [
                'pasted' => true,
                'phones' => ContactExtractor::phones($text),
                'emails' => ContactExtractor::emails($text),
            ]),
            'flags' => $scanner->scan($text) ?: null,
        ]);

        return back()->with('status', 'Saved.');
    }

    public function destroy(Project $project, Source $source): RedirectResponse
    {
        abort_unless($source->project_id === $project->id, 404);
        if ($source->path) {
            Storage::disk('local')->delete($source->path);
        }
        $source->delete();

        return back()->with('status', 'Source removed.');
    }

    /** Serves an uploaded photo for previews. Only images, only from this project. */
    public function file(Project $project, Source $source)
    {
        abort_unless($source->project_id === $project->id && $source->kind === 'image' && $source->path, 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($source->path), 404);

        return response()->file($disk->path($source->path), [
            'Content-Type' => $source->meta['mime'] ?? 'image/jpeg',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
