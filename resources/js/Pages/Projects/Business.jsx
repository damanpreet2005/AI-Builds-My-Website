import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import Icon, { Spinner } from '../../Components/Icon';
import ProjectHeader from '../../Components/ProjectHeader';
import { Button, cx, Input, Label, Notice } from '../../Components/ui';
import AppLayout from '../../Layouts/AppLayout';
import usePolling from '../../lib/usePolling';

export default function Business({ project }) {
    const searching = project.finder_status === 'running' || project.busy;
    usePolling(searching);

    const selected = project.candidates.find((c) => c.id === project.selected_candidate_id);

    return (
        <AppLayout title={`Choose business for ${project.business_name}`} width="max-w-[820px]">
            <ProjectHeader project={project} current="business" />

            {selected ? (
                <Confirmed project={project} candidate={selected} />
            ) : searching ? (
                <Searching project={project} />
            ) : (
                <Choose project={project} />
            )}
        </AppLayout>
    );
}

function Searching({ project }) {
    return (
        <section aria-live="polite">
            <h2 className="flex items-center gap-3 text-headline font-semibold">
                <Spinner size={18} className="text-muted" />
                Looking for {project.business_name} in {project.city}
            </h2>
            <p className="mt-2 text-body text-muted">We’re searching the web and checking for other businesses with the same name.</p>
            <div className="group-list mt-8" aria-hidden="true">
                {[0, 1, 2].map((i) => (
                    <div key={i} className="group-row flush px-5 py-5">
                        <div className="h-4 w-48 animate-pulse rounded-full bg-surface-2" />
                        <div className="mt-3 h-3 w-72 max-w-full animate-pulse rounded-full bg-surface-2" />
                        <div className="mt-2 h-3 w-40 animate-pulse rounded-full bg-surface-2" />
                    </div>
                ))}
            </div>
        </section>
    );
}

function Choose({ project }) {
    const candidates = project.candidates;
    const [choice, setChoice] = useState(candidates.length === 1 ? candidates[0].id : null);
    const [manual, setManual] = useState(candidates.length === 0);
    const [saving, setSaving] = useState(false);
    const aiDown = project.finder_status === 'ai_unavailable' || project.finder_status === 'failed';

    const confirm = () => {
        if (!choice) return;
        setSaving(true);
        router.post(`/projects/${project.id}/business/select`, { candidate_id: choice }, { preserveScroll: true, onFinish: () => setSaving(false) });
    };

    return (
        <section>
            {aiDown ? (
                <Notice
                    kind="warn"
                    title="Web search isn’t available"
                    action={
                        <Button size="sm" variant="secondary" onClick={() => router.post(`/projects/${project.id}/business/search`, {}, { preserveScroll: true })}>
                            <Icon name="retry" size={15} />
                            Search again
                        </Button>
                    }
                >
                    {project.finder_message}
                </Notice>
            ) : (
                <>
                    <h2 className="text-headline font-semibold">
                        {candidates.length > 1 ? 'Which one is your business?' : candidates.length === 1 ? 'Is this your business?' : 'We couldn’t find your business online'}
                    </h2>
                    <p className="mt-2 max-w-[40rem] text-body text-muted">
                        {candidates.length > 1
                            ? 'Several businesses match this name. We’ll only use details about the one you choose.'
                            : candidates.length === 1
                              ? 'Check the details match. We’ll only use information about this business.'
                              : 'That’s fine. Enter your details below and we’ll use only what you and your sources say.'}
                    </p>
                    {project.finder_notes && <p className="mt-2 max-w-[40rem] text-callout text-ink-2">{project.finder_notes}</p>}
                </>
            )}

            {candidates.length > 0 && (
                <fieldset className="mt-8">
                    <legend className="sr-only">Matching businesses</legend>
                    <div className="space-y-3">
                        {candidates.map((c) => (
                            <CandidateOption key={c.id} c={c} checked={choice === c.id} onChange={() => { setChoice(c.id); setManual(false); }} />
                        ))}
                    </div>
                </fieldset>
            )}

            {!manual && candidates.length > 0 && (
                <div className="mt-8 flex flex-col-reverse gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <button type="button" onClick={() => { setManual(true); setChoice(null); }} className="text-callout text-accent-ink hover:underline underline-offset-4">
                        None of these is my business
                    </button>
                    <Button size="lg" onClick={confirm} disabled={!choice} loading={saving}>
                        This is my business
                    </Button>
                </div>
            )}

            {manual && <ManualForm projectId={project.id} defaults={{ name: project.business_name, city: project.city }} onCancel={candidates.length ? () => setManual(false) : null} />}
        </section>
    );
}

function CandidateOption({ c, checked, onChange }) {
    return (
        <label
            className={cx(
                'relative flex cursor-pointer gap-4 rounded-2xl p-5 transition-[box-shadow,background-color] duration-150',
                checked ? 'bg-canvas shadow-[0_0_0_2px_var(--color-accent)]' : 'bg-surface hover:bg-surface-2',
            )}
        >
            <input type="radio" name="candidate" className="peer sr-only" checked={checked} onChange={onChange} />
            <span
                aria-hidden="true"
                className={cx(
                    'mt-0.5 flex size-[22px] shrink-0 items-center justify-center rounded-full border-[1.5px] transition-colors peer-focus-visible:ring-4 peer-focus-visible:ring-accent/30',
                    checked ? 'border-accent bg-accent text-white' : 'border-line bg-canvas',
                )}
            >
                {checked && <Icon name="check" size={13} strokeWidth={3} />}
            </span>
            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                    <p className="text-body font-semibold">{c.name}</p>
                    <p className="text-caption text-muted">{c.origin_label}</p>
                </div>
                {c.category && <p className="text-callout text-muted">{c.category}</p>}

                <dl className="mt-3 grid gap-x-8 gap-y-2 text-callout sm:grid-cols-2">
                    <Line icon="pin" label="Address" value={c.address} />
                    <Line icon="phone" label="Phone" value={c.phone} mono />
                    <Line icon="globe" label="Website" value={c.website && c.website.replace(/^https?:\/\/(www\.)?/, '').replace(/\/$/, '')} />
                </dl>

                {(c.matches.length > 0 || c.warnings.length > 0) && (
                    <ul className="mt-4 space-y-1.5">
                        {c.matches.map((m) => (
                            <li key={m.text} className="flex items-center gap-2 text-caption font-medium text-ok">
                                <Icon name="checkCircle" size={15} />
                                {m.text}
                            </li>
                        ))}
                        {c.warnings.map((m) => (
                            <li key={m.text} className="flex items-center gap-2 text-caption text-warn">
                                <Icon name="alert" size={15} />
                                {m.text}
                            </li>
                        ))}
                    </ul>
                )}
                {c.evidence && <p className="mt-3 text-caption text-muted">{c.evidence}</p>}
            </div>
        </label>
    );
}

function Line({ icon, label, value, mono }) {
    return (
        <div className="flex min-w-0 items-start gap-2">
            <Icon name={icon} size={16} className="mt-0.5 shrink-0 text-faint" />
            <dt className="sr-only">{label}</dt>
            <dd className={cx('min-w-0 break-words', value ? 'text-ink-2' : 'text-faint', mono && 'tabular-nums')}>{value || `No ${label.toLowerCase()} listed`}</dd>
        </div>
    );
}

function ManualForm({ projectId, defaults, onCancel }) {
    const form = useForm({ name: defaults.name, address: '', phone: '', website: '' });
    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.post(`/projects/${projectId}/business/manual`, { preserveScroll: true });
            }}
            className="mt-8 rounded-2xl border border-line-soft p-5 sm:p-6"
            noValidate
        >
            <h3 className="text-headline font-semibold">Your business details</h3>
            <p className="mt-1 text-callout text-muted">We’ll treat these as correct and use them over anything we found online.</p>
            <div className="mt-6 grid gap-5 sm:grid-cols-2">
                <div className="sm:col-span-2">
                    <Label htmlFor="m-name">Business name</Label>
                    <Input id="m-name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} />
                </div>
                <div className="sm:col-span-2">
                    <Label htmlFor="m-address">Street address</Label>
                    <Input
                        id="m-address"
                        value={form.data.address}
                        onChange={(e) => form.setData('address', e.target.value)}
                        placeholder={`Shop number, street, area, ${defaults.city}`}
                        autoComplete="street-address"
                        error={form.errors.address}
                    />
                </div>
                <div>
                    <Label htmlFor="m-phone" hint="Optional">
                        Phone
                    </Label>
                    <Input id="m-phone" type="tel" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} placeholder="+91 98765 43210" autoComplete="tel" error={form.errors.phone} />
                </div>
                <div>
                    <Label htmlFor="m-website" hint="Optional">
                        Website
                    </Label>
                    <Input id="m-website" type="url" value={form.data.website} onChange={(e) => form.setData('website', e.target.value)} placeholder="https://" error={form.errors.website} />
                </div>
            </div>
            <div className="mt-8 flex items-center justify-end gap-3">
                {onCancel && (
                    <Button type="button" variant="secondary" onClick={onCancel}>
                        Back to matches
                    </Button>
                )}
                <Button type="submit" loading={form.processing}>
                    Use these details
                </Button>
            </div>
        </form>
    );
}

function Confirmed({ project, candidate: c }) {
    return (
        <section>
            <Notice kind="ok" title="Business confirmed">
                We’ll only use details about this business. Facts from other businesses with the same name are ignored.
            </Notice>
            <div className="mt-6 rounded-2xl bg-surface p-6">
                <p className="text-headline font-semibold">{c.name}</p>
                {c.category && <p className="text-callout text-muted">{c.category}</p>}
                <dl className="mt-4 grid gap-x-8 gap-y-2 text-callout sm:grid-cols-2">
                    <Line icon="pin" label="Address" value={c.address} />
                    <Line icon="phone" label="Phone" value={c.phone} mono />
                    <Line icon="globe" label="Website" value={c.website} />
                </dl>
                <p className="mt-4 text-caption text-muted">{c.origin_label}</p>
            </div>
            <div className="mt-8 flex flex-col-reverse gap-4 sm:flex-row sm:items-center sm:justify-between">
                <button
                    type="button"
                    onClick={() => router.delete(`/projects/${project.id}/business/select`, { preserveScroll: true })}
                    className="text-callout text-accent-ink hover:underline underline-offset-4"
                >
                    Choose a different business
                </button>
                <Button size="lg" href={`/projects/${project.id}/facts`}>
                    Check the facts
                </Button>
            </div>
        </section>
    );
}
