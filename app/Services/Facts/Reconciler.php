<?php

namespace App\Services\Facts;

use App\Models\Fact;
use App\Models\Project;
use App\Models\Question;
use Illuminate\Support\Collection;

/**
 * Decides what is settled and what needs the owner:
 *  - one value for a field        -> accepted
 *  - sources disagree             -> a "conflict" question with each value and where it came from
 *  - a must-have field is missing -> a "missing" question (owner can answer or skip)
 *  - the owner said something     -> that wins, no question
 */
class Reconciler
{
    private const MULTI_CHOICE = ['phone', 'email', 'whatsapp'];

    public function __construct(private ConflictJudge $judge) {}

    public function run(Project $project): void
    {
        $project->questions()->where('status', 'open')->delete();
        $facts = $project->facts()->with('source')->whereIn('status', ['pending', 'accepted'])->get();
        $skipped = $project->facts_stats['skipped'] ?? [];

        foreach (Fact::CONFLICTING as $field) {
            $this->reconcileField($project, $field, $facts->where('field', $field));
        }
        foreach (Fact::ITEMS as $field) {
            $this->reconcileItems($project, $field, $facts->where('field', $field));
        }
        foreach (['description', 'highlight', 'payment_method', 'area_served', 'social'] as $field) {
            $this->dedupe($facts->where('field', $field));
        }

        $this->askForMissing($project->fresh('facts'), $skipped);
    }

    private function reconcileField(Project $project, string $field, Collection $facts): void
    {
        if ($facts->isEmpty()) {
            return;
        }

        // The owner's own answer settles it.
        $owner = $facts->where('origin', 'owner');
        if ($owner->isNotEmpty()) {
            $keep = $owner->unique('norm');
            $this->setStatus($keep, 'accepted');
            $this->setStatus($facts->whereNotIn('id', $keep->pluck('id')), 'rejected');

            return;
        }

        $groups = $facts->groupBy('norm');
        // Only ask when the sources really disagree, not when they say the same thing differently.
        if ($groups->count() > 1) {
            $groups = $this->judge->merge($field, $groups, $project->id);
            $facts = $groups->flatten(1);
        }
        if ($groups->count() === 1) {
            if (in_array($field, Fact::SINGLE, true)) {
                // Same value from several sources: show it once, in its fullest wording.
                $keep = $facts->sortByDesc(fn ($f) => mb_strlen($f->value))->first();
                $this->setStatus(collect([$keep]), 'accepted');
                $this->setStatus($facts->where('id', '!=', $keep->id), 'rejected');
            } else {
                $this->setStatus($facts, 'accepted');
            }

            return;
        }

        $this->setStatus($facts, 'pending');
        $label = strtolower(Fact::LABELS[$field] ?? $field);
        $plural = ['phone' => 'phone numbers', 'email' => 'email addresses', 'whatsapp' => 'WhatsApp numbers'][$field] ?? $label.'s';
        $multiple = in_array($field, self::MULTI_CHOICE, true);

        Question::create([
            'project_id' => $project->id,
            'kind' => 'conflict',
            'field' => $field,
            'prompt' => $multiple
                ? "Your sources list {$groups->count()} different {$plural}. Which should be on your website?"
                : "Your sources disagree about your {$label}. Which one is right?",
            'help' => $multiple ? 'Choose all that are correct.' : null,
            'multiple' => $multiple,
            'options' => $groups->map(fn ($g) => $this->option($g))->sortByDesc(fn ($o) => count($o['sources']))->values()->all(),
        ]);
    }

    /** Items: same product listed with different prices is a conflict; exact repeats are merged. */
    private function reconcileItems(Project $project, string $field, Collection $facts): void
    {
        foreach ($facts->groupBy('norm') as $group) {
            $owner = $group->where('origin', 'owner');
            if ($owner->isNotEmpty()) {
                $this->setStatus($owner->take(1), 'accepted');
                $this->setStatus($group->diff($owner->take(1)), 'rejected');

                continue;
            }

            $prices = $group->map(fn ($f) => Normalizer::price($f->data['price'] ?? null))->filter()->unique();
            if ($prices->count() > 1) {
                $this->setStatus($group, 'pending');
                $byPrice = $group->filter(fn ($f) => Normalizer::price($f->data['price'] ?? null) !== null)
                    ->groupBy(fn ($f) => Normalizer::price($f->data['price'] ?? null));
                $name = $group->first()->data['name'] ?? $group->first()->value;

                Question::create([
                    'project_id' => $project->id,
                    'kind' => 'conflict',
                    'field' => $field,
                    'item_key' => $group->first()->norm,
                    'prompt' => "What does “{$name}” cost?",
                    'help' => 'Your sources list different prices.',
                    'multiple' => false,
                    'options' => $byPrice->map(fn ($g) => $this->option($g, $this->priceLabel($g->first())))->values()->all(),
                ]);

                continue;
            }

            // Keep the richest copy (with a price, from a file over a web page), mark the rest duplicates.
            $keep = $group->sortByDesc(fn ($f) => (isset($f->data['price']) ? 2 : 0) + ($f->origin === 'rule' ? 1 : 0))->first();
            $this->setStatus(collect([$keep]), 'accepted');
            $this->setStatus($group->where('id', '!=', $keep->id), 'rejected');
        }
    }

    private function dedupe(Collection $facts): void
    {
        foreach ($facts->groupBy('norm') as $group) {
            $keep = $group->firstWhere('origin', 'owner') ?? $group->first();
            $this->setStatus(collect([$keep]), 'accepted');
            $this->setStatus($group->where('id', '!=', $keep->id), 'rejected');
        }
    }

    private function askForMissing(Project $project, array $skipped): void
    {
        $accepted = fn (array $fields) => $project->facts->whereIn('field', $fields)->whereIn('status', ['accepted', 'pending'])->isNotEmpty();
        $city = $project->city;

        $asks = [
            'address' => [! $accepted(['address']), 'What’s your full address?', "So customers can find you. Include the shop number, street and area in {$city}."],
            'phone' => [! $accepted(['phone', 'email', 'whatsapp']), 'How should customers contact you?', 'We didn’t find a phone number or email. Add at least one, or skip to leave contact details off.'],
            'hours' => [! $accepted(['hours']), 'When are you open?', 'For example: Mon to Sat 9 am to 8 pm, closed Sunday.'],
            'description' => [! $accepted(['description']), 'How would you describe your business?', 'One or two sentences in your own words. We’ll use this for the About section.'],
        ];

        foreach ($asks as $field => [$missing, $prompt, $help]) {
            if ($missing && ! in_array($field, $skipped, true)) {
                Question::create([
                    'project_id' => $project->id,
                    'kind' => 'missing',
                    'field' => $field,
                    'prompt' => $prompt,
                    'help' => $help,
                    'options' => [],
                ]);
            }
        }
    }

    private function option(Collection $group, ?string $label = null): array
    {
        $first = $group->sortBy(fn ($f) => $f->origin === 'business' ? 0 : 1)->first();

        return [
            'value' => $label ?? $first->value,
            'fact_ids' => $group->pluck('id')->values()->all(),
            'sources' => $group->map(fn (Fact $f) => [
                'title' => $f->sourceLabel(),
                'quote' => $f->quote ? mb_substr($f->quote, 0, 220) : null,
            ])->unique('title')->values()->all(),
        ];
    }

    private function priceLabel(Fact $f): string
    {
        $p = Normalizer::price($f->data['price'] ?? null);
        $cur = $f->data['currency'] ?? null;

        return ($cur === 'INR' || $cur === '₹' || $cur === 'Rs' ? '₹' : ($cur ? $cur.' ' : '')).$p;
    }

    private function setStatus(Collection $facts, string $status): void
    {
        $ids = $facts->pluck('id')->filter()->all();
        if ($ids) {
            Fact::whereIn('id', $ids)->update(['status' => $status]);
        }
    }
}
