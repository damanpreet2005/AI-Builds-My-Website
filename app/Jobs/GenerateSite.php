<?php

namespace App\Jobs;

use App\Models\Project;
use App\Services\Site\SiteBuilder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class GenerateSite implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(public string $projectId) {}

    public function handle(SiteBuilder $builder): void
    {
        if ($project = Project::find($this->projectId)) {
            $builder->generate($project);
        }
    }

    public function failed(?Throwable $e): void
    {
        Project::find($this->projectId)?->site?->update([
            'generator_status' => 'failed',
            'generator_message' => 'Building the website stopped unexpectedly. Try again.',
        ]);
    }
}
