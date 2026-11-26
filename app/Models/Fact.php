<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Fact extends Model
{
    protected $fillable = [
        'project_id', 'source_id', 'field', 'value', 'data', 'quote', 'origin', 'status', 'norm',
    ];

    protected $casts = [
        'data' => 'array',
    ];

    /** Fields where only one value can be true (or that customers must not see twice). */
    public const SINGLE = ['name', 'category', 'address', 'hours', 'founded_year', 'price_range'];

    /** Fields where two different values from two sources means the owner must choose. */
    public const CONFLICTING = ['name', 'category', 'address', 'hours', 'founded_year', 'price_range', 'phone', 'email', 'whatsapp'];

    /** Items with a name and an optional price (price disagreements are conflicts). */
    public const ITEMS = ['menu_item', 'service'];

    public const LABELS = [
        'name' => 'Business name',
        'category' => 'Type of business',
        'description' => 'About',
        'address' => 'Address',
        'phone' => 'Phone',
        'email' => 'Email',
        'whatsapp' => 'WhatsApp',
        'hours' => 'Opening hours',
        'founded_year' => 'Founded',
        'price_range' => 'Price range',
        'service' => 'Service',
        'menu_item' => 'Product or menu item',
        'highlight' => 'Highlight',
        'payment_method' => 'Payment method',
        'area_served' => 'Area served',
        'social' => 'Social profile',
        'photo' => 'Photo',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    public function label(): string
    {
        return self::LABELS[$this->field] ?? ucfirst(str_replace('_', ' ', $this->field));
    }

    /** Where this came from, in words an owner understands. */
    public function sourceLabel(): string
    {
        return match ($this->origin) {
            'owner' => 'You',
            'business' => 'Business you confirmed',
            default => $this->source?->title() ?? 'Unknown source',
        };
    }
}
