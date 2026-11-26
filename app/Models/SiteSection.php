<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SiteSection extends Model
{
    protected $fillable = ['site_id', 'type', 'position', 'visible', 'content', 'written_by', 'notes'];

    protected $casts = [
        'content' => 'array',
        'notes' => 'array',
        'visible' => 'boolean',
    ];

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
