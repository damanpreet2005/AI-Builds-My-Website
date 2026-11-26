import { router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Icon, { Spinner } from '../../Components/Icon';
import ProjectHeader from '../../Components/ProjectHeader';
import SiteRenderer from '../../Components/Site/SiteRenderer';
import { ACCENTS, HERO_STYLES, THEMES } from '../../Components/Site/themes';
import { Button, cx, FieldError, Notice } from '../../Components/ui';
import AppLayout from '../../Layouts/AppLayout';
import usePolling from '../../lib/usePolling';

const SECTION_LABELS = {
    hero: 'Top banner',
    about: 'About',
    menu: 'Products and prices',
    services: 'Services',
    highlights: 'Highlights',
    gallery: 'Gallery',
    hours: 'Opening hours',
    contact: 'Contact',
};

const FIELD_LABELS = { headline: 'Headline', subheadline: 'Subheadline', heading: 'Title', text: 'Text', intro: 'Intro' };

export default function Website({ project, site }) {
    const building = site.generator_status === 'running';
    usePolling(building, ['project', 'site']);

    const [device, setDevice] = useState('desktop');
    const [panel, setPanel] = useState(null); // { mode: 'edit' | 'rewrite', sectionId }
    const base = `/projects/${project.id}/site`;
    const activeSection = panel && site.sections.find((s) => s.id === panel.sectionId);

    return (
        <AppLayout title={`Website for ${project.business_name}`} width="max-w-[1240px]">
            <ProjectHeader project={project} current="website" />

            {building && site.sections.length === 0 ? (
                <Building project={project} />
            ) : (
                <>
                    {building && (
                        <div className="mb-6">
                            <Notice kind="info" icon="retry" title="Rebuilding your website">
                                Writing every section again from your confirmed facts.
                            </Notice>
                        </div>
                    )}
                    {!building && site.generator_message && (
                        <div className="mb-6">
                            <Notice kind="warn" title="Some text was written without AI">
                                {site.generator_message}
                            </Notice>
                        </div>
                    )}

                    <Toolbar site={site} base={base} device={device} setDevice={setDevice} />

                    <div className="mt-6 grid gap-6 xl:grid-cols-[1fr_auto]">
                        <div className="min-w-0 rounded-[22px] bg-surface p-2 sm:p-3">
                            <div
                                className={cx(
                                    'mx-auto overflow-hidden rounded-[16px] bg-white shadow-[0_1px_2px_rgba(0,0,0,0.06),0_12px_40px_rgba(0,0,0,0.08)] transition-[max-width] duration-300',
                                    device === 'mobile' ? 'max-w-[390px]' : 'max-w-full',
                                )}
                            >
                                <SiteRenderer
                                    site={site}
                                    showHidden
                                    wrap={(s, node) => (
                                        <SectionFrame
                                            key={s.id}
                                            s={s}
                                            base={base}
                                            sections={site.sections}
                                            active={panel?.sectionId === s.id}
                                            onEdit={() => setPanel({ mode: 'edit', sectionId: s.id })}
                                            onRewrite={() => setPanel({ mode: 'rewrite', sectionId: s.id })}
                                        >
                                            {node}
                                        </SectionFrame>
                                    )}
                                />
                            </div>
                        </div>
                        {activeSection && (
                            <SidePanel
                                key={`${panel.mode}-${activeSection.id}`}
                                mode={panel.mode}
                                section={activeSection}
                                base={base}
                                projectId={project.id}
                                onClose={() => setPanel(null)}
                                onSwitch={(mode) => setPanel({ mode, sectionId: activeSection.id })}
                            />
                        )}
                    </div>
                </>
            )}
        </AppLayout>
    );
}

function Building({ project }) {
    return (
        <section aria-live="polite">
            <h2 className="flex items-center gap-3 text-headline font-semibold">
                <Spinner size={18} className="text-muted" />
                Building your website
            </h2>
            <p className="mt-2 max-w-[40rem] text-body text-muted">
                Choosing a design and writing each section from the facts you confirmed for {project.business_name}. Every sentence is checked so nothing
                new is added.
            </p>
            <div className="mt-8 overflow-hidden rounded-[22px] bg-surface p-3" aria-hidden="true">
                <div className="space-y-4 rounded-[16px] bg-white p-10">
                    <div className="h-10 w-2/3 animate-pulse rounded-full bg-surface-2" />
                    <div className="h-4 w-1/2 animate-pulse rounded-full bg-surface-2" />
                    <div className="h-48 animate-pulse rounded-2xl bg-surface-2" />
                </div>
            </div>
        </section>
    );
}

/* ---------------- Toolbar ---------------- */

function Toolbar({ site, base, device, setDevice }) {
    const patch = (data) => router.patch(`${base}/design`, data, { preserveScroll: true, preserveState: true });

    return (
        <div className="flex flex-col gap-4 rounded-2xl border border-line-soft p-4 lg:flex-row lg:items-center lg:justify-between">
            <div className="flex flex-wrap items-center gap-x-6 gap-y-3">
                <Field label="Theme">
                    <select
                        className="field h-9 w-auto py-0 pr-8 pl-3 text-callout"
                        value={site.theme}
                        onChange={(e) => patch({ theme: e.target.value, accent: null })}
                        aria-label="Theme"
                    >
                        {Object.entries(THEMES).map(([k, t]) => (
                            <option key={k} value={k}>
                                {t.label}: {t.hint}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label="Top banner">
                    <select className="field h-9 w-auto py-0 pr-8 pl-3 text-callout" value={site.hero_style} onChange={(e) => patch({ hero_style: e.target.value })} aria-label="Top banner style">
                        {Object.entries(HERO_STYLES).map(([k, l]) => (
                            <option key={k} value={k}>
                                {l}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label="Colour">
                    <div className="flex items-center gap-1.5" role="radiogroup" aria-label="Accent colour">
                        {ACCENTS.map((c) => {
                            const current = (site.accent || THEMES[site.theme]?.accent)?.toLowerCase() === c.toLowerCase();
                            return (
                                <button
                                    key={c}
                                    type="button"
                                    role="radio"
                                    aria-checked={current}
                                    aria-label={`Accent ${c}`}
                                    onClick={() => patch({ accent: c })}
                                    className={cx('size-6 rounded-full transition-transform hover:scale-110', current && 'ring-2 ring-ink ring-offset-2')}
                                    style={{ background: c }}
                                />
                            );
                        })}
                    </div>
                </Field>
            </div>

            <div className="flex flex-wrap items-center gap-2">
                <div className="flex rounded-full bg-surface p-0.5" role="group" aria-label="Preview size">
                    {['desktop', 'mobile'].map((d) => (
                        <button
                            key={d}
                            type="button"
                            onClick={() => setDevice(d)}
                            aria-pressed={device === d}
                            className={cx('rounded-full px-3 py-1.5 text-caption font-medium capitalize', device === d ? 'bg-white text-ink shadow-sm' : 'text-muted')}
                        >
                            {d === 'desktop' ? 'Desktop' : 'Phone'}
                        </button>
                    ))}
                </div>
                <Button
                    variant="secondary"
                    size="sm"
                    disabled={!site.can_undo}
                    title={site.last_change ? `Undo: ${site.last_change.replace(/^Before /, '')}` : 'Nothing to undo'}
                    onClick={() => router.post(`${base}/undo`, {}, { preserveScroll: true })}
                >
                    <Icon name="retry" size={14} className="-scale-x-100" />
                    Undo
                </Button>
                <Button
                    variant="secondary"
                    size="sm"
                    onClick={() => {
                        if (confirm('Rewrite every section from your facts? Your edits will be replaced, but you can undo.')) router.post(`${base}/generate`);
                    }}
                >
                    Rebuild all
                </Button>
                <Publish site={site} base={base} />
            </div>
        </div>
    );
}

function Field({ label, children }) {
    return (
        <div className="flex items-center gap-2.5">
            <span className="text-caption text-muted">{label}</span>
            {children}
        </div>
    );
}

function Publish({ site, base }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ slug: site.slug });
    const { flash } = usePage().props;
    const [copied, setCopied] = useState(false);
    const published = site.status === 'published';

    useEffect(() => setCopied(false), [flash?.at]);

    return (
        <div className="relative">
            <Button size="sm" onClick={() => setOpen((o) => !o)} aria-expanded={open}>
                {published ? (
                    <>
                        <span className="size-2 rounded-full bg-[#30d158]" aria-hidden="true" />
                        Published
                    </>
                ) : (
                    'Publish'
                )}
            </Button>
            {open && (
                <div className="absolute right-0 z-30 mt-2 w-[min(92vw,380px)] rounded-2xl bg-white p-5 shadow-[0_0_0_1px_rgba(0,0,0,0.06),0_16px_48px_rgba(0,0,0,0.16)]">
                    {published ? (
                        <>
                            <p className="text-callout font-semibold">Your website is live</p>
                            <a href={site.url} target="_blank" rel="noreferrer" className="mt-2 block truncate text-callout text-accent-ink hover:underline">
                                {site.url}
                            </a>
                            <div className="mt-4 flex gap-2">
                                <Button
                                    size="sm"
                                    variant="secondary"
                                    onClick={() => {
                                        navigator.clipboard?.writeText(site.url);
                                        setCopied(true);
                                    }}
                                >
                                    {copied ? 'Copied' : 'Copy link'}
                                </Button>
                                <a
                                    href={site.url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex h-8 items-center rounded-full bg-surface px-3.5 text-caption font-medium hover:bg-surface-2"
                                >
                                    Open
                                </a>
                                <Button
                                    size="sm"
                                    variant="danger"
                                    className="ml-auto"
                                    onClick={() => {
                                        if (confirm('Unpublish? The public link will stop working until you publish again.')) {
                                            router.delete(`${base}/publish`, { preserveScroll: true, onSuccess: () => setOpen(false) });
                                        }
                                    }}
                                >
                                    Unpublish
                                </Button>
                            </div>
                            <p className="mt-3 text-caption text-muted">Changes you make appear on the live site straight away.</p>
                        </>
                    ) : (
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                form.post(`${base}/publish`, { preserveScroll: true });
                            }}
                        >
                            <label htmlFor="slug" className="text-callout font-semibold">
                                Choose your web address
                            </label>
                            <div className="mt-3 flex items-center rounded-xl border border-line focus-within:border-accent">
                                <span className="pl-3 text-callout text-muted">{site.url.replace(site.slug, '')}</span>
                                <input
                                    id="slug"
                                    className="min-w-0 flex-1 bg-transparent py-2.5 pr-3 text-callout outline-none"
                                    value={form.data.slug}
                                    onChange={(e) => form.setData('slug', e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, '-'))}
                                    aria-invalid={form.errors.slug ? 'true' : undefined}
                                />
                            </div>
                            <FieldError message={form.errors.slug} />
                            <Button type="submit" className="mt-4 w-full" loading={form.processing}>
                                Publish website
                            </Button>
                            <p className="mt-3 text-caption text-muted">Anyone with the link can see it. You can unpublish any time.</p>
                        </form>
                    )}
                </div>
            )}
        </div>
    );
}

/* ---------------- Section controls ---------------- */

function SectionFrame({ s, base, sections, active, onEdit, onRewrite, children }) {
    const idx = sections.findIndex((x) => x.id === s.id);
    const patch = (data) => router.patch(`${base}/sections/${s.id}`, data, { preserveScroll: true, preserveState: true });
    const who = { ai: 'Written by AI', fallback: 'Plain text from your facts', owner: 'Edited by you' }[s.written_by];

    return (
        <div className={cx('group/section relative', !s.visible && 'opacity-40', active && 'outline-2 -outline-offset-2 outline-[#0071e3]')}>
            {children}
            <div className="pointer-events-none absolute inset-0 outline-2 -outline-offset-2 outline-transparent transition-[outline-color] group-hover/section:outline-[#0071e3]/60" />
            <div
                className={cx(
                    'absolute top-3 right-3 z-10 flex items-center gap-1 rounded-full bg-white/95 p-1 font-sans text-[13px] text-[#1d1d1f] shadow-[0_0_0_0.5px_rgba(0,0,0,0.1),0_6px_20px_rgba(0,0,0,0.15)] backdrop-blur transition-opacity',
                    active ? 'opacity-100' : 'opacity-0 group-hover/section:opacity-100 focus-within:opacity-100',
                )}
            >
                <span className="px-2.5 font-medium">{SECTION_LABELS[s.type]}</span>
                <ToolButton onClick={onEdit} label="Edit text">
                    <Icon name="pencil" size={15} />
                </ToolButton>
                <ToolButton onClick={onRewrite} label="Rewrite with AI">
                    <Sparkle />
                </ToolButton>
                {idx > 0 && (
                    <>
                        <ToolButton onClick={() => patch({ move: 'up' })} label="Move up" disabled={idx <= 1}>
                            <Icon name="chevronDown" size={15} className="rotate-180" />
                        </ToolButton>
                        <ToolButton onClick={() => patch({ move: 'down' })} label="Move down" disabled={idx >= sections.length - 1}>
                            <Icon name="chevronDown" size={15} />
                        </ToolButton>
                        <ToolButton onClick={() => patch({ visible: !s.visible })} label={s.visible ? 'Hide section' : 'Show section'}>
                            <Icon name={s.visible ? 'x' : 'plus'} size={15} />
                        </ToolButton>
                    </>
                )}
            </div>
            {!s.visible && (
                <div className="absolute top-3 left-3 z-10 rounded-full bg-[#1d1d1f] px-3 py-1 font-sans text-[12px] text-white">Hidden from your website</div>
            )}
            <span className="sr-only">{who}</span>
        </div>
    );
}

function ToolButton({ onClick, label, disabled, children }) {
    return (
        <button
            type="button"
            onClick={onClick}
            disabled={disabled}
            aria-label={label}
            title={label}
            className="flex size-8 items-center justify-center rounded-full hover:bg-[#f5f5f7] disabled:opacity-30"
        >
            {children}
        </button>
    );
}

function Sparkle() {
    return (
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinejoin="round" aria-hidden="true">
            <path d="M12 3.5 13.9 9a1.6 1.6 0 0 0 1.1 1.1l5.5 1.9-5.5 1.9a1.6 1.6 0 0 0-1.1 1.1L12 20.5 10.1 15A1.6 1.6 0 0 0 9 13.9L3.5 12 9 10.1A1.6 1.6 0 0 0 10.1 9L12 3.5Z" />
        </svg>
    );
}

function SidePanel({ mode, section, base, projectId, onClose, onSwitch }) {
    return (
        <aside className="w-full rounded-2xl border border-line-soft p-5 xl:sticky xl:top-20 xl:w-[340px] xl:self-start">
            <div className="flex items-center justify-between">
                <p className="text-callout font-semibold">{SECTION_LABELS[section.type]}</p>
                <button type="button" onClick={onClose} aria-label="Close" className="flex size-8 items-center justify-center rounded-full text-faint hover:bg-surface hover:text-ink">
                    <Icon name="x" size={16} />
                </button>
            </div>
            <div className="mt-3 flex rounded-full bg-surface p-0.5">
                {[
                    ['edit', 'Edit text'],
                    ['rewrite', 'Rewrite with AI'],
                ].map(([m, l]) => (
                    <button
                        key={m}
                        type="button"
                        onClick={() => onSwitch(m)}
                        aria-pressed={mode === m}
                        className={cx('flex-1 rounded-full py-1.5 text-caption font-medium', mode === m ? 'bg-white text-ink shadow-sm' : 'text-muted')}
                    >
                        {l}
                    </button>
                ))}
            </div>

            <WrittenBy section={section} />

            {mode === 'edit' ? <EditForm section={section} base={base} onDone={onClose} /> : <RewriteForm section={section} base={base} />}

            {['menu', 'services', 'hours', 'contact', 'gallery', 'highlights'].includes(section.type) && (
                <p className="mt-5 border-t border-line-soft pt-4 text-caption text-muted">
                    Prices, phone numbers, hours and photos come from your confirmed facts.{' '}
                    <a href={`/projects/${projectId}/facts`} className="text-accent-ink hover:underline">
                        Change them on the Facts step
                    </a>
                    .
                </p>
            )}
        </aside>
    );
}

function WrittenBy({ section }) {
    const label = { ai: 'Written by AI from your facts', fallback: 'Plain text built from your facts', owner: 'Edited by you' }[section.written_by];
    return (
        <div className="mt-4 text-caption text-muted">
            <p>{label}</p>
            {section.written_by === 'fallback' && section.notes?.length > 0 && (
                <details className="mt-1">
                    <summary className="cursor-pointer text-accent-ink">Why not AI?</summary>
                    <ul className="mt-1 list-disc space-y-0.5 pl-4">
                        {section.notes.map((n, i) => (
                            <li key={i}>{n}</li>
                        ))}
                    </ul>
                </details>
            )}
        </div>
    );
}

function EditForm({ section, base, onDone }) {
    const form = useForm({ content: { ...section.content } });
    const fields = Object.keys(section.fields || {});
    return (
        <form
            className="mt-5 space-y-4"
            onSubmit={(e) => {
                e.preventDefault();
                form.patch(`${base}/sections/${section.id}`, { preserveScroll: true, preserveState: true, onSuccess: onDone });
            }}
        >
            {fields.map((f) => (
                <div key={f}>
                    <label htmlFor={`f-${f}`} className="mb-1.5 block text-caption font-medium">
                        {FIELD_LABELS[f] ?? f}
                    </label>
                    {f === 'text' || f === 'subheadline' || f === 'intro' ? (
                        <textarea
                            id={`f-${f}`}
                            className={cx('field text-callout', f === 'text' ? 'min-h-40' : 'min-h-20')}
                            value={form.data.content[f] ?? ''}
                            onChange={(e) => form.setData('content', { ...form.data.content, [f]: e.target.value })}
                        />
                    ) : (
                        <input
                            id={`f-${f}`}
                            className="field text-callout"
                            value={form.data.content[f] ?? ''}
                            onChange={(e) => form.setData('content', { ...form.data.content, [f]: e.target.value })}
                        />
                    )}
                    <FieldError message={form.errors[`content.${f}`]} />
                </div>
            ))}
            <Button type="submit" className="w-full" loading={form.processing}>
                Save
            </Button>
        </form>
    );
}

function RewriteForm({ section, base }) {
    const [instruction, setInstruction] = useState('');
    const [busy, setBusy] = useState(false);
    const chips = ['Shorter', 'More formal', 'Friendlier', 'Different wording'];
    const run = (text) => {
        setBusy(true);
        router.post(
            `${base}/sections/${section.id}/regenerate`,
            { instruction: text || null },
            { preserveScroll: true, preserveState: true, onFinish: () => setBusy(false) },
        );
    };
    return (
        <div className="mt-5">
            <p className="text-caption text-muted">The AI only uses your confirmed facts. Anything new it tries to add is rejected.</p>
            <div className="mt-3 flex flex-wrap gap-1.5">
                {chips.map((c) => (
                    <button
                        key={c}
                        type="button"
                        disabled={busy}
                        onClick={() => run(c)}
                        className="rounded-full bg-surface px-3 py-1.5 text-caption hover:bg-surface-2 disabled:opacity-50"
                    >
                        {c}
                    </button>
                ))}
            </div>
            <form
                className="mt-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    run(instruction);
                }}
            >
                <label htmlFor="instruction" className="mb-1.5 block text-caption font-medium">
                    Or describe the change
                </label>
                <textarea
                    id="instruction"
                    className="field min-h-20 text-callout"
                    maxLength={300}
                    value={instruction}
                    onChange={(e) => setInstruction(e.target.value)}
                    placeholder="Mention that we’re a family business"
                />
                <Button type="submit" className="mt-3 w-full" loading={busy}>
                    {busy ? 'Rewriting' : 'Rewrite'}
                </Button>
            </form>
        </div>
    );
}
