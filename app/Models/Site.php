<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Site extends Model
{
    protected $fillable = [
        'project_id', 'slug', 'theme', 'hero_style', 'accent', 'status', 'published_at',
        'generator_status', 'generator_message',
    ];

    protected $casts = [
        'published_at' => 'datetime',
    ];

    public const THEMES = ['warm', 'clean', 'bold', 'classic'];

    public const HERO_STYLES = ['photo', 'split', 'text'];

    public const SECTION_TYPES = ['hero', 'about', 'menu', 'services', 'highlights', 'gallery', 'hours', 'contact'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(SiteSection::class)->orderBy('position');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(SiteVersion::class)->orderByDesc('id');
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    public function publicUrl(): string
    {
        return url('/s/'.$this->slug);
    }

    /** Snapshot design + sections so a change can be undone. */
    public function snapshot(string $reason): void
    {
        $this->loadMissing('sections');
        $this->versions()->create([
            'reason' => $reason,
            'snapshot' => [
                'theme' => $this->theme,
                'hero_style' => $this->hero_style,
                'accent' => $this->accent,
                'sections' => $this->sections->map(fn (SiteSection $s) => $s->only(['type', 'position', 'visible', 'content', 'written_by', 'notes']))->values()->all(),
            ],
        ]);
        // Keep the last 30 versions.
        $old = $this->versions()->skip(30)->take(100)->pluck('id');
        if ($old->isNotEmpty()) {
            SiteVersion::whereIn('id', $old)->delete();
        }
    }
}
