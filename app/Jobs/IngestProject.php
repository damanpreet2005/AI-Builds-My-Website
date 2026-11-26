<?php

namespace App\Jobs;

use App\Models\Project;
use App\Services\Business\BusinessFinder;
use App\Services\Ingest\SourceProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Reads every pending source, then (optionally) searches for the business.
 * Each source is isolated: one bad file or blocked site never stops the rest.
 */
class IngestProject implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(
        public string $projectId,
        public bool $findBusiness = true,
    ) {}

    public function handle(SourceProcessor $processor, BusinessFinder $finder): void
    {
        $project = Project::find($this->projectId);
        if (! $project) {
            return;
        }

        $project->update(['status' => 'ingesting']);

        foreach ($project->sources()->whereIn('status', ['pending', 'processing'])->get() as $source) {
            $processor->process($source);
        }

        $project->update(['status' => $project->selected_candidate_id ? 'business_confirmed' : 'choosing_business']);

        if ($this->findBusiness) {
            $finder->run($project->fresh());
        }
    }

    public function failed(?Throwable $e): void
    {
        $project = Project::find($this->projectId);
        $project?->sources()->whereIn('status', ['pending', 'processing'])
            ->update(['status' => 'failed', 'status_message' => 'Reading stopped unexpectedly. Try again.']);
        $project?->update([
            'status' => $project->selected_candidate_id ? 'business_confirmed' : 'choosing_business',
            'finder_status' => $project->finder_status === 'running' ? 'failed' : $project->finder_status,
            'finder_message' => $project->finder_status === 'running' ? 'The search stopped unexpectedly. Try again.' : $project->finder_message,
        ]);
    }
}
