<?php

namespace App\Jobs;

use App\Models\Project;
use App\Services\Facts\FactPipeline;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * At most one run per project waits in the queue: repeated clicks collapse
 * into it instead of queueing duplicate paid Gemini runs. The lock is released
 * when the run starts, so a request made during a run (e.g. after choosing a
 * different business) still queues one fresh run.
 */
class ExtractFacts implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    /** Lock expiry, in case a queued job is lost. */
    public int $uniqueFor = 900;

    public function uniqueId(): string
    {
        return $this->projectId;
    }

    public int $tries = 1;

    public function __construct(public string $projectId) {}

    public function handle(FactPipeline $pipeline): void
    {
        if ($project = Project::find($this->projectId)) {
            $pipeline->run($project);
        }
    }

    public function failed(?Throwable $e): void
    {
        Project::find($this->projectId)?->update([
            'facts_status' => 'failed',
            'facts_message' => 'Reading facts stopped unexpectedly. Try again.',
            'status' => 'facts_review',
        ]);
    }
}
