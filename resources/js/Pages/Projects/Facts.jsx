import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import Icon, { Spinner } from '../../Components/Icon';
import ProjectHeader from '../../Components/ProjectHeader';
import { Button, cx, FieldError, Notice } from '../../Components/ui';
import AppLayout from '../../Layouts/AppLayout';
import { plural } from '../../lib/sources';
import usePolling from '../../lib/usePolling';

export default function Facts({ project, facts }) {
    const running = project.facts_status === 'running';
    usePolling(running, ['project', 'facts']);

    const open = facts.questions.filter((q) => q.status === 'open');
    const answered = facts.questions.filter((q) => q.status !== 'open');
    const confirmed = ['facts_confirmed', 'site_draft', 'published'].includes(project.status);

    return (
        <AppLayout title={`Facts for ${project.business_name}`}>
            <ProjectHeader project={project} current="facts" />

            {running ? (
                <Reading project={project} />
            ) : (
                <div className="grid gap-12 lg:grid-cols-[1fr_300px]">
                    <div className="min-w-0 space-y-14">
                        {(project.facts_status === 'ai_unavailable' || project.facts_status === 'failed') && (
                            <Notice
                                kind="warn"
                                title="The AI couldn’t read everything"
                                action={
                                    <Button size="sm" variant="secondary" onClick={() => router.post(`/projects/${project.id}/facts/extract`, {}, { preserveScroll: true })}>
                                        <Icon name="retry" size={15} />
                                        Read again
                                    </Button>
                                }
                            >
                                {project.facts_message}
                            </Notice>
                        )}

                        {open.length > 0 && (
                            <section aria-labelledby="questions">
                                <h2 id="questions" className="text-headline font-semibold">
                                    {open.length === 1 ? 'One question for you' : `${open.length} questions for you`}
                                </h2>
                                <p className="mt-1 text-callout text-muted">We won’t guess. Your answers go on the website exactly as you give them.</p>
                                <div className="mt-6 space-y-4">
                                    {open.map((q) => (
                                        <QuestionCard key={q.id} projectId={project.id} q={q} />
                                    ))}
                                </div>
                            </section>
                        )}

                        <section aria-labelledby="facts">
                            <h2 id="facts" className="text-headline font-semibold">
                                What we know
                            </h2>
                            <TrustLine stats={facts.stats} />
                            <div className="mt-8 space-y-10">
                                {facts.sections.map((s) => (
                                    <FactSection key={s.key} projectId={project.id} section={s} labels={facts.labels} />
                                ))}
                            </div>
                        </section>

                        {answered.length > 0 && (
                            <p className="text-caption text-muted">
                                You answered {plural(answered.length, 'question')}. Your answers are saved and stay even if we read your sources again.
                            </p>
                        )}
                    </div>

                    <aside className="lg:sticky lg:top-20 lg:self-start">
                        <Summary project={project} stats={facts.stats} openCount={open.length} confirmed={confirmed} />
                    </aside>
                </div>
            )}
        </AppLayout>
    );
}

function Reading({ project }) {
    return (
        <section aria-live="polite">
            <h2 className="flex items-center gap-3 text-headline font-semibold">
                <Spinner size={18} className="text-muted" />
                Reading the facts
            </h2>
            <p className="mt-2 max-w-[40rem] text-body text-muted">
                We’re going through your sources for {project.business_name}. Every detail we keep must appear word-for-word in one of them.
            </p>
            <div className="group-list mt-8" aria-hidden="true">
                {[0, 1, 2, 3].map((i) => (
                    <div key={i} className="group-row flush flex gap-6 px-5 py-4">
                        <div className="h-3.5 w-24 animate-pulse rounded-full bg-surface-2" />
                        <div className="h-3.5 flex-1 animate-pulse rounded-full bg-surface-2" />
                    </div>
                ))}
            </div>
        </section>
    );
}

function TrustLine({ stats }) {
    return (
        <p className="mt-1 max-w-[42rem] text-callout text-muted">
            Every fact shows where it came from.
            {stats.discarded > 0 && (
                <>
                    {' '}
                    We threw away {plural(stats.discarded, 'detail')} the AI suggested but couldn’t point to in your sources.
                </>
            )}
        </p>
    );
}

function Summary({ project, stats, openCount, confirmed }) {
    const [saving, setSaving] = useState(false);
    if (confirmed) {
        return (
            <div className="rounded-2xl bg-surface p-5">
                <p className="flex items-center gap-2 text-callout font-semibold">
                    <Icon name="checkCircle" size={18} className="text-ok" />
                    Facts confirmed
                </p>
                <p className="mt-1 text-callout text-muted">Your website will be built from these {plural(stats.accepted, 'fact')} only.</p>
                {project.has_site ? (
                    <Button className="mt-4 w-full" href={`/projects/${project.id}/site`}>
                        Open website editor
                    </Button>
                ) : (
                    <Button
                        className="mt-4 w-full"
                        loading={saving}
                        onClick={() => {
                            setSaving(true);
                            router.post(`/projects/${project.id}/site/generate`, {}, { onFinish: () => setSaving(false) });
                        }}
                    >
                        Build my website
                    </Button>
                )}
            </div>
        );
    }
    return (
        <div className="rounded-2xl bg-surface p-5">
            <p className="text-callout font-semibold">{openCount > 0 ? `${plural(openCount, 'question')} left` : 'Ready to confirm'}</p>
            <p className="mt-1 text-callout text-muted">
                {openCount > 0
                    ? 'Answer or skip each question, then confirm the facts.'
                    : `${plural(stats.accepted, 'fact')} ready. Edit or remove anything that isn’t right.`}
            </p>
            <Button
                className="mt-4 w-full"
                disabled={openCount > 0}
                loading={saving}
                onClick={() => {
                    setSaving(true);
                    router.post(`/projects/${project.id}/facts/confirm`, {}, { preserveScroll: true, onFinish: () => setSaving(false) });
                }}
            >
                Confirm facts
            </Button>
            <button
                type="button"
                onClick={() => {
                    if (confirm('Read all sources again? Your answers and edits are kept.')) router.post(`/projects/${project.id}/facts/extract`);
                }}
                className="mt-3 w-full text-center text-caption text-accent-ink hover:underline underline-offset-4"
            >
                Read sources again
            </button>
        </div>
    );
}

/* ---------------- Questions ---------------- */

function QuestionCard({ projectId, q }) {
    const [choices, setChoices] = useState([]);
    const [custom, setCustom] = useState('');
    const [useCustom, setUseCustom] = useState(q.kind === 'missing');
    const [error, setError] = useState(null);
    const [saving, setSaving] = useState(false);

    const toggle = (i) => {
        setError(null);
        if (q.multiple) setChoices((c) => (c.includes(i) ? c.filter((x) => x !== i) : [...c, i]));
        else {
            setChoices([i]);
            setUseCustom(false);
        }
    };

    const submit = (payload) => {
        setSaving(true);
        router.post(`/projects/${projectId}/questions/${q.id}`, payload, {
            preserveScroll: true,
            onError: (e) => setError(e.choices || e.custom || 'Something went wrong. Try again.'),
            onFinish: () => setSaving(false),
        });
    };

    const isLong = q.field === 'description' || q.field === 'hours' || q.field === 'address';

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                submit({ choices, custom: useCustom ? custom : null });
            }}
            className="rounded-2xl bg-surface p-5 sm:p-6"
        >
            <fieldset>
                <legend className="text-body font-semibold">{q.prompt}</legend>
                {q.help && <p className="mt-1 text-callout text-muted">{q.help}</p>}

                {q.options.length > 0 && (
                    <div className="mt-5 space-y-2.5">
                        {q.options.map((o, i) => {
                            const checked = choices.includes(i);
                            return (
                                <label
                                    key={i}
                                    className={cx(
                                        'flex cursor-pointer gap-3.5 rounded-xl bg-canvas p-4 transition-shadow',
                                        checked ? 'shadow-[0_0_0_2px_var(--color-accent)]' : 'shadow-[0_0_0_1px_var(--color-line-soft)] hover:shadow-[0_0_0_1px_var(--color-line)]',
                                    )}
                                >
                                    <input type={q.multiple ? 'checkbox' : 'radio'} name={`q-${q.id}`} aria-label={o.value} className="peer sr-only" checked={checked} onChange={() => toggle(i)} />
                                    <Check checked={checked} round={!q.multiple} />
                                    <div className="min-w-0 flex-1">
                                        <p className="text-body font-medium break-words tabular-nums">{o.value}</p>
                                        <ul className="mt-1.5 space-y-1">
                                            {o.sources.map((s, j) => (
                                                <li key={j} className="text-caption text-muted">
                                                    <span className="font-medium text-ink-2">{s.title}</span>
                                                    {s.quote && s.quote !== o.value && <q className="ml-1.5 break-words">{s.quote}</q>}
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                </label>
                            );
                        })}

                        <label
                            className={cx(
                                'flex cursor-pointer items-center gap-3.5 rounded-xl bg-canvas p-4 transition-shadow',
                                useCustom ? 'shadow-[0_0_0_2px_var(--color-accent)]' : 'shadow-[0_0_0_1px_var(--color-line-soft)] hover:shadow-[0_0_0_1px_var(--color-line)]',
                            )}
                        >
                            <input
                                type={q.multiple ? 'checkbox' : 'radio'}
                                name={`q-${q.id}`}
                                className="peer sr-only"
                                checked={useCustom}
                                onChange={() => {
                                    setUseCustom((u) => (q.multiple ? !u : true));
                                    if (!q.multiple) setChoices([]);
                                }}
                            />
                            <Check checked={useCustom} round={!q.multiple} />
                            <span className="text-body">{q.multiple ? 'Another one' : 'None of these'}</span>
                        </label>
                    </div>
                )}

                {useCustom && (
                    <div className="mt-3">
                        {isLong ? (
                            <textarea
                                className="field min-h-24"
                                aria-label="Your answer"
                                value={custom}
                                onChange={(e) => {
                                    setCustom(e.target.value);
                                    setError(null);
                                }}
                                autoFocus={q.options.length > 0}
                            />
                        ) : (
                            <input
                                className="field"
                                aria-label="Your answer"
                                value={custom}
                                onChange={(e) => {
                                    setCustom(e.target.value);
                                    setError(null);
                                }}
                                placeholder={q.field.includes('item') || q.field === 'service' ? 'Correct price, e.g. 40' : 'Type the correct value'}
                                autoFocus={q.options.length > 0}
                            />
                        )}
                    </div>
                )}
            </fieldset>

            <FieldError message={error} />

            <div className="mt-5 flex items-center justify-end gap-3">
                {q.kind === 'missing' && (
                    <Button type="button" variant="secondary" size="md" className="bg-canvas hover:bg-surface-2" onClick={() => submit({ skip: true })} disabled={saving}>
                        Skip, leave it off
                    </Button>
                )}
                <Button type="submit" size="md" loading={saving}>
                    Save answer
                </Button>
            </div>
        </form>
    );
}

function Check({ checked, round }) {
    return (
        <span
            aria-hidden="true"
            className={cx(
                'mt-0.5 flex size-[22px] shrink-0 items-center justify-center border-[1.5px] transition-colors peer-focus-visible:ring-4 peer-focus-visible:ring-accent/30',
                round ? 'rounded-full' : 'rounded-[7px]',
                checked ? 'border-accent bg-accent text-white' : 'border-line bg-canvas',
            )}
        >
            {checked && <Icon name="check" size={13} strokeWidth={3} />}
        </span>
    );
}

/* ---------------- Facts ---------------- */

function FactSection({ projectId, section, labels }) {
    const [adding, setAdding] = useState(false);
    const isPhotos = section.key === 'photos';
    const isOffer = section.key === 'offer';

    return (
        <div>
            <div className="mb-3 flex items-baseline justify-between gap-4">
                <h3 className="text-callout font-semibold">{section.title}</h3>
                {!isPhotos && !adding && (
                    <button type="button" onClick={() => setAdding(true)} className="inline-flex items-center gap-1 text-caption text-accent-ink hover:underline underline-offset-4">
                        <Icon name="plus" size={14} strokeWidth={2} />
                        Add
                    </button>
                )}
            </div>

            {isPhotos ? (
                section.facts.length > 0 ? (
                    <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                        {section.facts.map((f) => (
                            <PhotoTile key={f.id} projectId={projectId} f={f} />
                        ))}
                    </ul>
                ) : (
                    <Empty>No photos yet. Add some on the Sources step.</Empty>
                )
            ) : section.facts.length > 0 || adding ? (
                <ul className="group-list">
                    {section.facts.map((f) => (
                        <FactRow key={f.id} projectId={projectId} f={f} isItem={isOffer} />
                    ))}
                    {adding && <AddFact projectId={projectId} fields={section.fields} labels={labels} onDone={() => setAdding(false)} />}
                </ul>
            ) : (
                <Empty>Nothing found yet.</Empty>
            )}
        </div>
    );
}

function Empty({ children }) {
    return <p className="rounded-2xl bg-surface px-5 py-4 text-callout text-muted">{children}</p>;
}

function formatPrice(f) {
    if (!f.price) return null;
    const cur = f.currency === 'INR' || f.currency === '₹' || f.currency === 'Rs' || !f.currency ? '₹' : `${f.currency} `;
    return `${cur}${f.price}`;
}

function FactRow({ projectId, f, isItem }) {
    const [editing, setEditing] = useState(false);
    const [showSource, setShowSource] = useState(false);
    const form = useForm({ value: isItem ? f.name || f.value : f.value, price: f.price ?? '' });
    const url = `/projects/${projectId}/facts/${f.id}`;

    if (editing) {
        return (
            <li className="group-row flush px-5 py-4">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.patch(url, { preserveScroll: true, onSuccess: () => setEditing(false) });
                    }}
                    className="space-y-3"
                >
                    <p className="text-caption text-muted">{f.label}</p>
                    <div className={cx('grid gap-3', isItem && 'sm:grid-cols-[1fr_140px]')}>
                        {f.field === 'description' ? (
                            <textarea className="field min-h-24" aria-label={f.label} value={form.data.value} onChange={(e) => form.setData('value', e.target.value)} autoFocus />
                        ) : (
                            <input className="field" aria-label={f.label} value={form.data.value} onChange={(e) => form.setData('value', e.target.value)} autoFocus />
                        )}
                        {isItem && <input className="field" aria-label="Price" inputMode="decimal" placeholder="Price" value={form.data.price} onChange={(e) => form.setData('price', e.target.value)} />}
                    </div>
                    <FieldError message={form.errors.value} />
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="secondary" size="sm" onClick={() => setEditing(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" size="sm" loading={form.processing}>
                            Save
                        </Button>
                    </div>
                </form>
            </li>
        );
    }

    const price = formatPrice(f);

    return (
        <li className="group-row flush">
            <div className="group/row flex items-start gap-4 px-5 py-3.5">
                {!isItem && <span className="w-28 shrink-0 pt-px text-caption text-muted sm:w-32">{f.label}</span>}
                <div className="min-w-0 flex-1">
                    <p className={cx('text-callout break-words whitespace-pre-line', isItem && 'font-medium')}>{isItem ? f.name || f.value : f.value}</p>
                    {isItem && f.details && <p className="text-caption text-muted">{f.details}</p>}
                    <button
                        type="button"
                        onClick={() => setShowSource((s) => !s)}
                        className="mt-0.5 inline-flex max-w-full items-center gap-1 text-caption text-muted hover:text-ink"
                        aria-expanded={showSource}
                    >
                        <span className="truncate">{f.origin === 'owner' ? f.quote || 'You' : f.source}</span>
                        {f.quote && f.origin !== 'owner' && <Icon name="chevronDown" size={12} className={cx('shrink-0 transition-transform', showSource && 'rotate-180')} />}
                    </button>
                    {showSource && f.quote && f.origin !== 'owner' && (
                        <q className="mt-1.5 block rounded-lg bg-canvas px-3 py-2 text-caption break-words text-ink-2 shadow-[0_0_0_0.5px_rgba(0,0,0,0.06)]">{f.quote}</q>
                    )}
                </div>
                {price && <span className="shrink-0 text-callout font-medium tabular-nums">{price}</span>}
                <div className="flex shrink-0 items-center gap-0.5 sm:opacity-0 sm:transition-opacity sm:group-hover/row:opacity-100 sm:focus-within:opacity-100">
                    <IconButton icon="pencil" label={`Edit ${f.label}`} onClick={() => setEditing(true)} />
                    <IconButton
                        icon="trash"
                        label={`Remove ${f.label}`}
                        onClick={() => router.delete(url, { preserveScroll: true })}
                    />
                </div>
            </div>
        </li>
    );
}

function IconButton({ icon, label, onClick }) {
    return (
        <button type="button" onClick={onClick} aria-label={label} title={label} className="flex size-8 items-center justify-center rounded-full text-faint hover:bg-surface-2 hover:text-ink">
            <Icon name={icon} size={15} />
        </button>
    );
}

function AddFact({ projectId, fields, labels, onDone }) {
    const form = useForm({ field: fields.find((f) => f !== 'name') ?? fields[0], value: '', price: '' });
    const isItem = ['menu_item', 'service'].includes(form.data.field);
    return (
        <li className="group-row flush px-5 py-4">
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(`/projects/${projectId}/facts`, { preserveScroll: true, onSuccess: onDone });
                }}
                className="space-y-3"
            >
                <div className={cx('grid gap-3', isItem ? 'sm:grid-cols-[170px_1fr_110px]' : 'sm:grid-cols-[170px_1fr]')}>
                    <select className="field" aria-label="What is it" value={form.data.field} onChange={(e) => form.setData('field', e.target.value)}>
                        {fields
                            .filter((f) => f !== 'name')
                            .map((f) => (
                                <option key={f} value={f}>
                                    {labels[f]}
                                </option>
                            ))}
                    </select>
                    <input className="field" aria-label="Value" value={form.data.value} onChange={(e) => form.setData('value', e.target.value)} autoFocus placeholder={isItem ? 'Name' : 'Value'} />
                    {isItem && <input className="field" aria-label="Price" inputMode="decimal" placeholder="Price" value={form.data.price} onChange={(e) => form.setData('price', e.target.value)} />}
                </div>
                <FieldError message={form.errors.value || form.errors.field} />
                <div className="flex justify-end gap-2">
                    <Button type="button" variant="secondary" size="sm" onClick={onDone}>
                        Cancel
                    </Button>
                    <Button type="submit" size="sm" loading={form.processing}>
                        Add
                    </Button>
                </div>
            </form>
        </li>
    );
}

function PhotoTile({ projectId, f }) {
    return (
        <li className="group/photo relative overflow-hidden rounded-2xl bg-surface">
            {f.image_url && <img src={f.image_url} alt={f.value} className="aspect-[4/3] w-full object-cover" loading="lazy" />}
            <div className="px-3 py-2.5">
                <p className="line-clamp-2 text-caption text-ink-2">{f.value}</p>
                {f.quality === 'poor' && <p className="mt-0.5 text-caption text-warn">May look blurry on your website</p>}
            </div>
            <button
                type="button"
                onClick={() => router.delete(`/projects/${projectId}/facts/${f.id}`, { preserveScroll: true })}
                aria-label="Don’t use this photo"
                title="Don’t use this photo"
                className="absolute top-2 right-2 flex size-8 items-center justify-center rounded-full bg-white/90 text-ink-2 opacity-0 shadow-sm backdrop-blur transition-opacity group-hover/photo:opacity-100 focus-visible:opacity-100"
            >
                <Icon name="x" size={15} />
            </button>
        </li>
    );
}
