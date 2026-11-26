<?php

namespace App\Http\Controllers;

use App\Jobs\ExtractFacts;
use App\Jobs\FindBusiness;
use App\Models\Candidate;
use App\Models\Project;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BusinessController extends Controller
{
    public function show(Project $project): Response
    {
        return Inertia::render('Projects/Business', [
            'project' => Present::project($project),
        ]);
    }

    public function search(Project $project): RedirectResponse
    {
        $project->update(['finder_status' => 'running', 'finder_message' => null]);
        FindBusiness::dispatch($project->id);

        return back();
    }

    public function select(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate(['candidate_id' => ['required', 'integer']]);
        $candidate = Candidate::where('project_id', $project->id)->findOrFail($data['candidate_id']);

        $project->update([
            'selected_candidate_id' => $candidate->id,
            'status' => 'business_confirmed',
            'facts_status' => 'running',
        ]);
        ExtractFacts::dispatch($project->id);

        return redirect()->route('facts.show', $project)->with('status', 'Business confirmed. Now reading the facts.');
    }

    /** None of the matches is right: owner types their details. */
    public function manual(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'address' => ['required', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:60', 'regex:/^[+0-9 ()\-]{6,}$/'],
            'website' => ['nullable', 'url:http,https', 'max:500'],
        ], [
            'address.required' => 'Add the street address so customers can find you.',
            'phone.regex' => 'Use digits, spaces, + and - only.',
            'website.url' => 'Enter the full link, starting with https://',
        ]);

        $candidate = $project->candidates()->create($data + [
            'origin' => 'manual',
            'evidence' => 'Entered by the owner.',
            'signals' => [],
            'position' => 99,
        ]);

        $project->update([
            'selected_candidate_id' => $candidate->id,
            'status' => 'business_confirmed',
            'facts_status' => 'running',
        ]);
        ExtractFacts::dispatch($project->id);

        return redirect()->route('facts.show', $project)->with('status', 'Business confirmed. Now reading the facts.');
    }

    public function unselect(Project $project): RedirectResponse
    {
        // A different business means different facts, so start over.
        $project->facts()->delete();
        $project->questions()->delete();
        $project->update(['selected_candidate_id' => null, 'status' => 'choosing_business', 'facts_status' => 'idle', 'facts_message' => null, 'facts_stats' => null]);

        return back();
    }
}
