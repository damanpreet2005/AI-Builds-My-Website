import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import Icon, { Spinner } from '../../Components/Icon';
import ProjectHeader from '../../Components/ProjectHeader';
import { FileDrop, LinkList } from '../../Components/SourceInputs';
import SourceRow from '../../Components/SourceRow';
import { Button, Label, Notice, Textarea } from '../../Components/ui';
import AppLayout from '../../Layouts/AppLayout';
import { plural } from '../../lib/sources';
import usePolling from '../../lib/usePolling';

export default function Sources({ project }) {
    usePolling(project.busy);

    const owner = project.sources.filter((s) => s.origin !== 'search');
    const search = project.sources.filter((s) => s.origin === 'search');
    const finished = owner.filter((s) => !['pending', 'processing'].includes(s.status));
    const needHelp = owner.filter((s) => s.can_paste);
    const flagged = project.sources.filter((s) => s.flags.length > 0);

    return (
        <AppLayout title={`Sources for ${project.business_name}`}>
            <ProjectHeader project={project} current="sources" />

            <div className="grid gap-12 lg:grid-cols-[1fr_300px]">
                <div className="min-w-0">
                    <div className="mb-5 flex items-end justify-between gap-4">
                        <div>
                            <h2 className="text-headline font-semibold">
                                {project.busy && finished.length < owner.length ? 'Reading your sources' : 'Your sources'}
                            </h2>
                            <p className="mt-1 text-callout text-muted" aria-live="polite">
                                {owner.length === 0
                                    ? 'You haven’t added any links or files.'
                                    : `${finished.length} of ${owner.length} read` + (needHelp.length ? `, ${needHelp.length} need${needHelp.length === 1 ? 's' : ''} your help` : '')}
                            </p>
                        </div>
                    </div>

                    {flagged.length > 0 && (
                        <div className="mb-5">
                            <Notice kind="warn" icon="shield" title={`${plural(flagged.length, 'source')} contain${flagged.length === 1 ? 's' : ''} hidden instructions`}>
                                We found text that tries to tell an AI what to do. We’ll treat it as plain data and never follow it. Open the source to see
                                what we found.
                            </Notice>
                        </div>
                    )}

                    {owner.length > 0 ? (
                        <ul className="group-list">
                            {owner.map((s) => (
                                <SourceRow key={s.id} projectId={project.id} source={s} />
                            ))}
                        </ul>
                    ) : (
                        <div className="rounded-2xl bg-surface px-6 py-10 text-center">
                            <p className="text-body text-muted">Add a link or a file below, or continue with web search only.</p>
                        </div>
                    )}

                    {search.length > 0 && (
                        <>
                            <h3 className="mt-10 mb-3 text-callout font-semibold">Found by us</h3>
                            <ul className="group-list">
                                {search.map((s) => (
                                    <SourceRow key={s.id} projectId={project.id} source={s} />
                                ))}
                            </ul>
                        </>
                    )}

                    <AddSources projectId={project.id} />
                </div>

                <aside className="lg:sticky lg:top-20 lg:self-start">
                    <NextStep project={project} />
                </aside>
            </div>
        </AppLayout>
    );
}

function NextStep({ project }) {
    const fs = project.finder_status;
    const n = project.candidates.length;
    const businessHref = `/projects/${project.id}/business`;

    if (project.selected_candidate_id) {
        const c = project.candidates.find((x) => x.id === project.selected_candidate_id);
        return (
            <div className="rounded-2xl bg-surface p-5">
                <p className="flex items-center gap-2 text-callout font-semibold">
                    <Icon name="checkCircle" size={18} className="text-ok" />
                    Business confirmed
                </p>
                <p className="mt-1 text-callout text-ink-2">{c?.name}</p>
                {c?.address && <p className="text-caption text-muted">{c.address}</p>}
                <Button href={`/projects/${project.id}/facts`} size="sm" className="mt-4">
                    Check the facts
                </Button>
            </div>
        );
    }

    if (project.busy || fs === 'running' || fs === 'idle') {
        return (
            <div className="rounded-2xl bg-surface p-5">
                <p className="flex items-center gap-2 text-callout font-semibold">
                    <Spinner size={16} className="text-muted" />
                    {fs === 'running' ? 'Searching the web' : 'Next: find your business'}
                </p>
                <p className="mt-1 text-callout text-muted">
                    {fs === 'running'
                        ? `Looking for ${project.business_name} in ${project.city}, and checking for other businesses with the same name.`
                        : 'Once your sources are read, we’ll search for businesses that match.'}
                </p>
            </div>
        );
    }

    if (fs === 'ai_unavailable' || fs === 'failed') {
        return (
            <div className="rounded-2xl bg-warn-soft p-5">
                <p className="flex items-center gap-2 text-callout font-semibold">
                    <Icon name="alert" size={18} className="text-warn" />
                    Web search didn’t run
                </p>
                <p className="mt-1 text-callout text-ink-2">{project.finder_message}</p>
                <Button href={businessHref} size="sm" className="mt-4">
                    Continue
                </Button>
            </div>
        );
    }

    return (
        <div className="rounded-2xl bg-surface p-5">
            <p className="text-callout font-semibold">{n === 0 ? 'No matches found' : n === 1 ? 'We found a match' : `We found ${n} possible matches`}</p>
            <p className="mt-1 text-callout text-muted">
                {n > 1 ? 'Several businesses could be yours. Pick the right one so we only use its details.' : 'Check it’s your business before we go on.'}
            </p>
            <Button href={businessHref} className="mt-4 w-full">
                Choose your business
            </Button>
        </div>
    );
}

function AddSources({ projectId }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ links: [''], files: [], notes: '' });

    if (!open) {
        return (
            <button
                type="button"
                onClick={() => setOpen(true)}
                className="mt-6 inline-flex items-center gap-1.5 text-callout text-accent-ink hover:underline underline-offset-4"
            >
                <Icon name="plus" size={15} strokeWidth={2} />
                Add more links or files
            </button>
        );
    }

    return (
        <form
            className="mt-10 space-y-6 rounded-2xl border border-line-soft p-5 sm:p-6"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(`/projects/${projectId}/sources`, {
                    forceFormData: true,
                    preserveScroll: true,
                    onSuccess: () => {
                        form.reset();
                        setOpen(false);
                    },
                });
            }}
        >
            <div className="flex items-center justify-between">
                <h3 className="text-headline font-semibold">Add more</h3>
                <button
                    type="button"
                    onClick={() => setOpen(false)}
                    className="flex size-8 items-center justify-center rounded-full text-faint hover:bg-surface hover:text-ink"
                    aria-label="Close"
                >
                    <Icon name="x" size={16} />
                </button>
            </div>
            <div>
                <Label>Links</Label>
                <LinkList links={form.data.links} onChange={(v) => form.setData('links', v)} errors={form.errors} />
            </div>
            <div>
                <Label>Files</Label>
                <FileDrop files={form.data.files} onChange={(v) => form.setData('files', v)} errors={form.errors} />
            </div>
            <div>
                <Label htmlFor="more-notes">Notes</Label>
                <Textarea id="more-notes" value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} error={form.errors.notes} className="min-h-20" />
            </div>
            <div className="flex justify-end">
                <Button type="submit" loading={form.processing}>
                    Add and read
                </Button>
            </div>
        </form>
    );
}
