<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteVersion extends Model
{
    public $timestamps = false;

    protected $fillable = ['site_id', 'reason', 'snapshot', 'created_at'];

    protected $casts = [
        'snapshot' => 'array',
        'created_at' => 'datetime',
    ];
}
