<?php

namespace App\Jobs;

use App\Models\Project;
use App\Services\Business\BusinessFinder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class FindBusiness implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(public string $projectId) {}

    public function handle(BusinessFinder $finder): void
    {
        if ($project = Project::find($this->projectId)) {
            $finder->run($project);
        }
    }

    public function failed(?Throwable $e): void
    {
        Project::find($this->projectId)?->update([
            'finder_status' => 'failed',
            'finder_message' => 'The search stopped unexpectedly. Try again.',
        ]);
    }
}
