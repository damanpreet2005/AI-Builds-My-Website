<?php

namespace App\Http\Controllers;

use App\Jobs\IngestProject;
use App\Models\Project;
use App\Support\Present;
use App\Support\SourceIntake;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    public function index(): Response
    {
        $projects = Project::withCount('sources')->latest('updated_at')->limit(50)->get();

        return Inertia::render('Home', [
            'projects' => $projects->map(fn ($p) => Present::projectSummary($p)),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Projects/Create');
    }

    public function store(Request $request, SourceIntake $intake): RedirectResponse
    {
        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:160'],
            'city' => ['required', 'string', 'max:100'],
            ...SourceIntake::rules(),
        ], SourceIntake::messages());

        $links = $intake->validLinks($request);

        $project = DB::transaction(function () use ($data, $request, $intake, $links) {
            $project = Project::create([
                'business_name' => trim($data['business_name']),
                'city' => trim($data['city']),
                'status' => 'ingesting',
            ]);
            $intake->addAll($project, $links, $request->file('files', []), $data['notes'] ?? null);

            return $project;
        });

        IngestProject::dispatch($project->id);

        return redirect()->route('projects.show', $project);
    }

    public function show(Project $project): Response
    {
        return Inertia::render('Projects/Sources', [
            'project' => Present::project($project),
        ]);
    }

    public function destroy(Project $project): RedirectResponse
    {
        Storage::disk('local')->deleteDirectory('projects/'.$project->id);
        $project->delete();

        return redirect()->route('home')->with('status', 'Website deleted.');
    }
}
