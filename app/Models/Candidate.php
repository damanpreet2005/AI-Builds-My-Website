<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Candidate extends Model
{
    protected $fillable = [
        'project_id', 'origin', 'name', 'address', 'phone', 'website',
        'category', 'evidence', 'urls', 'signals', 'position',
    ];

    protected $casts = [
        'signals' => 'array',
        'urls' => 'array',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return array<int, array{type:string,text:string}> */
    public function positiveSignals(): array
    {
        return array_values(array_filter($this->signals ?? [], fn ($s) => ($s['type'] ?? '') === 'match'));
    }

    /** @return array<int, array{type:string,text:string}> */
    public function warningSignals(): array
    {
        return array_values(array_filter($this->signals ?? [], fn ($s) => ($s['type'] ?? '') === 'warning'));
    }

    public function originLabel(): string
    {
        return match ($this->origin) {
            'search' => 'Found on the web',
            'owner_sources' => 'From the links you shared',
            'manual' => 'Entered by you',
            default => '',
        };
    }
}
