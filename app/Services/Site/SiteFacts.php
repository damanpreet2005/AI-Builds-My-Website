<?php

namespace App\Services\Site;

use App\Services\Facts\Verifier;

use App\Models\Fact;
use App\Models\Project;
use App\Services\Facts\Normalizer;
use Illuminate\Support\Str;

/**
 * The confirmed facts, shaped for a website. This is the ONLY data a site is
 * built from: the AI writes words around it, but every phone, price, address
 * and hour shown on the page comes straight from here.
 */
class SiteFacts
{
    public static function for(Project $project, ?string $photoBase = null): array
    {
        $facts = $project->facts()->with('source')->where('status', 'accepted')->orderBy('id')->get();
        $all = fn (string $field) => $facts->where('field', $field)->values();
        $first = fn (string $field) => $all($field)->first()?->value;

        $photoBase ??= "/projects/{$project->id}/sources";

        $item = fn (Fact $f) => [
            'id' => $f->id,
            'name' => $f->data['name'] ?? $f->value,
            'price' => Normalizer::price($f->data['price'] ?? null),
            'currency' => self::currency($f->data['currency'] ?? null),
            'details' => $f->data['details'] ?? null,
        ];

        $phones = $all('phone')->pluck('value')->unique()->values()->all();
        $whatsapp = $all('whatsapp')->pluck('value')->first();
        $address = $first('address');

        return [
            'name' => $first('name') ?? $project->business_name,
            'city' => $project->city,
            'category' => $first('category'),
            'descriptions' => $all('description')->pluck('value')->unique()->values()->all(),
            'founded_year' => $first('founded_year'),
            'price_range' => $first('price_range'),
            'address' => $address,
            'map_url' => $address ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($address) : null,
            'phones' => $phones,
            'emails' => $all('email')->pluck('value')->unique()->values()->all(),
            'whatsapp' => $whatsapp,
            'whatsapp_url' => $whatsapp ? 'https://wa.me/'.preg_replace('/\D/', '', $whatsapp) : null,
            'hours' => $first('hours'),
            'items' => $all('menu_item')->map($item)->values()->all(),
            'services' => $all('service')->map($item)->values()->all(),
            'highlights' => $all('highlight')->pluck('value')->unique()->values()->all(),
            'payment_methods' => $all('payment_method')->pluck('value')->unique()->values()->all(),
            'areas' => $all('area_served')->pluck('value')->unique()->values()->all(),
            // Only real web links reach the page; "instagram.com/x" becomes https://instagram.com/x.
            'socials' => $all('social')->map(fn (Fact $f) => Verifier::webUrl($f->value))->filter()
                ->map(fn (string $url) => ['url' => $url, 'label' => self::socialLabel($url)])
                ->unique('url')->values()->all(),
            'photos' => $all('photo')->filter(fn (Fact $f) => $f->source_id)->map(fn (Fact $f) => [
                'id' => $f->id,
                'url' => "{$photoBase}/{$f->source_id}/file",
                'caption' => $f->value,
                'category' => $f->data['category'] ?? 'other',
                'quality' => $f->data['quality'] ?? 'good',
            ])->values()->all(),
        ];
    }

    /** Flat text of everything confirmed: what AI copy is checked against. */
    public static function corpus(array $f): string
    {
        return Str::lower(implode("\n", array_filter([
            $f['name'], $f['city'], $f['category'], implode("\n", $f['descriptions']), $f['founded_year'],
            $f['price_range'], $f['address'], $f['hours'],
            implode("\n", array_column($f['items'], 'name')), implode("\n", array_filter(array_column($f['items'], 'details'))),
            implode("\n", array_column($f['services'], 'name')), implode("\n", array_filter(array_column($f['services'], 'details'))),
            implode("\n", $f['highlights']), implode("\n", $f['payment_methods']), implode("\n", $f['areas']),
        ])));
    }

    private static function currency(?string $c): string
    {
        $c = strtoupper(trim((string) $c));

        return match ($c) {
            '', 'INR', 'RS', 'RS.', '₹', 'RUPEES' => '₹',
            'USD', '$' => '$',
            'EUR', '€' => '€',
            'GBP', '£' => '£',
            default => $c.' ',
        };
    }

    private static function socialLabel(string $url): string
    {
        $host = preg_replace('/^(www\.|m\.)/', '', strtolower((string) parse_url($url, PHP_URL_HOST)));

        return match (true) {
            str_contains($host, 'instagram') => 'Instagram',
            str_contains($host, 'facebook') => 'Facebook',
            str_contains($host, 'youtube') => 'YouTube',
            $host === 'x.com' || str_contains($host, 'twitter') => 'X',
            str_contains($host, 'linkedin') => 'LinkedIn',
            str_contains($host, 'zomato') => 'Zomato',
            str_contains($host, 'swiggy') => 'Swiggy',
            default => $host ?: 'Website',
        };
    }
}
