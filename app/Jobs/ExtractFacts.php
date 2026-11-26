<?php

namespace App\Jobs;

use App\Models\Project;
use App\Services\Facts\FactPipeline;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ExtractFacts implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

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
