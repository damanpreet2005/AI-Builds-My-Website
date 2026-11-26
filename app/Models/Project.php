<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    use HasUlids;

    protected $fillable = [
        'business_name', 'city', 'status', 'finder_status',
        'finder_message', 'finder_notes', 'selected_candidate_id',
        'facts_status', 'facts_message', 'facts_stats',
    ];

    protected $casts = [
        'facts_stats' => 'array',
    ];

    public function sources(): HasMany
    {
        return $this->hasMany(Source::class)->orderBy('id');
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(Candidate::class)->orderBy('position')->orderBy('id');
    }

    public function facts(): HasMany
    {
        return $this->hasMany(Fact::class)->orderBy('id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)->orderBy('id');
    }

    public function site(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Site::class);
    }

    public function aiCalls(): HasMany
    {
        return $this->hasMany(AiCall::class);
    }

    public function selectedCandidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class, 'selected_candidate_id');
    }

    /** Sources the owner gave us (everything except our own web search). */
    public function ownerSources()
    {
        return $this->sources->where('origin', '!=', 'search');
    }

    public function isBusy(): bool
    {
        if ($this->status === 'ingesting' || $this->finder_status === 'running' || $this->facts_status === 'running') {
            return true;
        }

        return $this->sources->contains(fn (Source $s) => in_array($s->status, ['pending', 'processing'], true));
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->isBusy() => 'Reading sources',
            $this->status === 'choosing_business' => 'Confirm business',
            $this->site?->isPublished() => 'Published',
            $this->site !== null => 'Website draft',
            $this->status === 'facts_review' => 'Check facts',
            $this->status === 'facts_confirmed' => 'Facts confirmed',
            $this->status === 'business_confirmed' => 'Business confirmed',
            default => 'Draft',
        };
    }
}
