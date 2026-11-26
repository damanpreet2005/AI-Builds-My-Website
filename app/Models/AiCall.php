<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiCall extends Model
{
    protected $fillable = [
        'project_id', 'purpose', 'model', 'status', 'http_status', 'error',
        'duration_ms', 'prompt_chars', 'response', 'usage',
    ];

    protected $casts = [
        'usage' => 'array',
    ];
}
