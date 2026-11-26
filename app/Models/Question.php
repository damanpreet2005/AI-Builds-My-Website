<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Question extends Model
{
    protected $fillable = [
        'project_id', 'kind', 'field', 'item_key', 'prompt', 'help', 'options', 'multiple', 'status', 'answer',
    ];

    protected $casts = [
        'options' => 'array',
        'answer' => 'array',
        'multiple' => 'boolean',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
