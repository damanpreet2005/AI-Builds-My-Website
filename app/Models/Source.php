<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Source extends Model
{
    protected $fillable = [
        'project_id', 'origin', 'kind', 'url', 'path', 'original_name', 'mime', 'size',
        'status', 'status_message', 'content', 'word_count', 'meta', 'flags',
    ];

    protected $casts = [
        'meta' => 'array',
        'flags' => 'array',
    ];

    public const KIND_LABELS = [
        'website' => 'Website',
        'instagram' => 'Instagram',
        'facebook' => 'Facebook',
        'google_business' => 'Google Business listing',
        'social' => 'Social profile',
        'pdf' => 'PDF',
        'spreadsheet' => 'Price list',
        'image' => 'Photo',
        'text' => 'Text file',
        'owner_note' => 'Your notes',
        'web_search' => 'Web search',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function kindLabel(): string
    {
        return self::KIND_LABELS[$this->kind] ?? ucfirst($this->kind);
    }

    /** Short human title: file name, host + path, or a description. */
    public function title(): string
    {
        if ($this->original_name) {
            return $this->original_name;
        }
        if ($this->url) {
            $p = parse_url($this->url);
            $path = rtrim($p['path'] ?? '', '/');

            return ($p['host'] ?? $this->url).($path !== '' ? $path : '');
        }

        return match ($this->kind) {
            'web_search' => 'Web search results',
            'owner_note' => 'Details you typed',
            default => $this->kindLabel(),
        };
    }

    public function isFinished(): bool
    {
        return in_array($this->status, ['done', 'limited', 'blocked', 'failed'], true);
    }

    /** Owner can paste content for sources we could not fully read. */
    public function canPaste(): bool
    {
        return $this->origin === 'link' && in_array($this->status, ['limited', 'blocked', 'failed'], true);
    }

    public function excerpt(int $chars = 600): string
    {
        return \Illuminate\Support\Str::limit((string) $this->content, $chars);
    }
}
