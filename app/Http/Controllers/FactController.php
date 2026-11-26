<?php

namespace App\Http\Controllers;

use App\Jobs\ExtractFacts;
use App\Models\Fact;
use App\Models\Project;
use App\Models\Question;
use App\Services\Facts\Normalizer;
use App\Services\Facts\Reconciler;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FactController extends Controller
{
    public function show(Project $project): Response|RedirectResponse
    {
        if (! $project->selected_candidate_id) {
            return redirect()->route('business.show', $project);
        }

        return Inertia::render('Projects/Facts', [
            'project' => Present::project($project),
            'facts' => Present::facts($project),
        ]);
    }

    public function extract(Project $project): RedirectResponse
    {
        abort_unless($project->selected_candidate_id, 409);
        $project->update(['facts_status' => 'running', 'facts_message' => null]);
        ExtractFacts::dispatch($project->id);

        return back();
    }

    /**
     * Answer a question. Whatever the owner picks is saved as their own fact,
     * so it survives re-reading the sources.
     */
    public function answer(Request $request, Project $project, Question $question, Reconciler $reconciler): RedirectResponse
    {
        abort_unless($question->project_id === $project->id, 404);
        $data = $request->validate([
            'choices' => ['array'],
            'choices.*' => ['integer', 'min:0'],
            'custom' => ['nullable', 'string', 'max:1000'],
            'skip' => ['boolean'],
        ]);
        $choices = array_values(array_unique($data['choices'] ?? []));
        $custom = trim((string) ($data['custom'] ?? ''));

        if (! empty($data['skip'])) {
            if ($question->kind !== 'missing') {
                throw ValidationException::withMessages(['choices' => 'Choose an option, or type the correct value.']);
            }
            $stats = $project->facts_stats ?? [];
            $stats['skipped'] = array_values(array_unique([...($stats['skipped'] ?? []), $question->field]));
            $project->update(['facts_stats' => $stats]);
            $question->update(['status' => 'skipped', 'answer' => ['skip' => true]]);

            return back()->with('status', 'Skipped. We’ll leave this off your website.');
        }

        if ($choices === [] && $custom === '') {
            throw ValidationException::withMessages(['choices' => $question->kind === 'missing' ? 'Type an answer, or skip this question.' : 'Choose an option, or type the correct value.']);
        }
        if (! $question->multiple && count($choices) + ($custom !== '' ? 1 : 0) > 1) {
            throw ValidationException::withMessages(['choices' => 'Choose one answer.']);
        }

        $options = $question->options ?? [];
        $allFactIds = collect($options)->pluck('fact_ids')->flatten()->all();
        $relatedQuery = Fact::where('project_id', $project->id)->where('field', $question->field)
            ->when($question->item_key, fn ($q) => $q->where('norm', $question->item_key));

        // Everything previously known for this field is superseded by the owner's answer.
        (clone $relatedQuery)->where('origin', 'owner')->delete();
        Fact::whereIn('id', $allFactIds)->update(['status' => 'rejected']);

        foreach ($choices as $i) {
            $opt = $options[$i] ?? null;
            if (! $opt) {
                continue;
            }
            $template = Fact::whereIn('id', $opt['fact_ids'])->first();
            if (! $template) {
                continue;
            }
            Fact::whereIn('id', $opt['fact_ids'])->update(['status' => 'accepted']);
            $this->ownerFact($project, $question->field, $template->value, $template->data, $template->source_id, 'You chose this from '.$template->sourceLabel());
        }

        if ($custom !== '') {
            $value = $custom;
            $itemData = null;
            if (in_array($question->field, Fact::ITEMS, true)) {
                $template = Fact::whereIn('id', $allFactIds)->first();
                $itemData = array_merge($template?->data ?? [], ['price' => Normalizer::price($custom) ?? $custom]);
                $value = $template?->value ?? $custom;
            }
            $this->ownerFact($project, $question->field, $value, $itemData, null, 'You typed this');
        }

        $question->update(['status' => 'answered', 'answer' => ['choices' => $choices, 'custom' => $custom ?: null]]);

        return back()->with('status', 'Saved.');
    }

    /** Owner corrects a fact. The original is kept (rejected) so the change is traceable. */
    public function update(Request $request, Project $project, Fact $fact): RedirectResponse
    {
        abort_unless($fact->project_id === $project->id, 404);
        $data = $request->validate([
            'value' => ['required', 'string', 'max:2000'],
            'price' => ['nullable', 'string', 'max:40'],
        ], ['value.required' => 'This can’t be empty. Remove it instead.']);

        $itemData = $fact->data;
        if (in_array($fact->field, Fact::ITEMS, true)) {
            $itemData = array_merge($fact->data ?? [], ['name' => trim($data['value']), 'price' => Normalizer::price($data['price'] ?? null)]);
        }

        if ($fact->origin === 'owner') {
            $fact->update([
                'value' => trim($data['value']),
                'data' => $itemData,
                'norm' => Normalizer::norm($fact->field, trim($data['value']), $itemData),
            ]);
        } else {
            $fact->update(['status' => 'rejected']);
            $this->ownerFact($project, $fact->field, trim($data['value']), $itemData, $fact->source_id, 'You edited this');
        }

        return back()->with('status', 'Saved.');
    }

    public function destroy(Project $project, Fact $fact): RedirectResponse
    {
        abort_unless($fact->project_id === $project->id, 404);
        $fact->origin === 'owner' ? $fact->delete() : $fact->update(['status' => 'rejected']);

        return back()->with('status', 'Removed. It won’t appear on your website.');
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'field' => ['required', 'in:'.implode(',', array_keys(Fact::LABELS))],
            'value' => ['required', 'string', 'max:2000'],
            'price' => ['nullable', 'string', 'max:40'],
        ]);
        $itemData = in_array($data['field'], Fact::ITEMS, true)
            ? ['name' => trim($data['value']), 'price' => Normalizer::price($data['price'] ?? null), 'currency' => 'INR']
            : null;
        $this->ownerFact($project, $data['field'], trim($data['value']), $itemData, null, 'You added this');

        return back()->with('status', 'Added.');
    }

    public function confirm(Project $project): RedirectResponse
    {
        $open = $project->questions()->where('status', 'open')->count();
        if ($open > 0) {
            return back()->with('status', "Answer the {$open} remaining ".($open === 1 ? 'question' : 'questions').' first.');
        }
        $project->update(['status' => $project->site ? 'site_draft' : 'facts_confirmed']);

        return back()->with('status', 'Facts confirmed.');
    }

    private function ownerFact(Project $project, string $field, string $value, ?array $data, ?int $sourceId, string $note): Fact
    {
        return Fact::create([
            'project_id' => $project->id,
            'source_id' => $sourceId,
            'field' => $field,
            'value' => $value,
            'data' => $data,
            'quote' => $note,
            'origin' => 'owner',
            'status' => 'accepted',
            'norm' => Normalizer::norm($field, $value, $data),
        ]);
    }
}
