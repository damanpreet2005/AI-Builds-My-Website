import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import Icon, { kindIcon, Spinner } from './Icon';
import { Button, cx, Textarea } from './ui';
import { formatBytes, plural } from '../lib/sources';

const statusView = {
    pending: { text: 'Waiting', className: 'text-muted', icon: null },
    processing: { text: 'Reading', className: 'text-muted', icon: 'spinner' },
    done: { text: 'Read', className: 'text-ok', icon: 'checkCircle' },
    limited: { text: 'Partly read', className: 'text-warn', icon: 'alert' },
    blocked: { text: 'Blocked', className: 'text-warn', icon: 'block' },
    failed: { text: 'Couldn’t read', className: 'text-danger', icon: 'xCircle' },
};

function summary(s) {
    if (s.status === 'pending') return 'In the queue';
    if (s.status === 'processing') return 'Reading now';
    if (s.message && s.status !== 'done') return s.message;
    const d = s.details || {};
    if (s.kind === 'image') return d.dimensions ? `Photo, ${d.dimensions}` : 'Photo saved';
    if (s.kind === 'web_search') return s.message || 'Search results saved';
    if (d.rows) return `${plural(d.rows, 'row')} read`;
    if (s.word_count) return `${plural(s.word_count, 'word')} read${d.pages ? ` from ${plural(d.pages, 'page')}` : ''}`;
    return s.message || 'Read';
}

export default function SourceRow({ projectId, source: s }) {
    const [open, setOpen] = useState(false);
    const view = statusView[s.status] ?? statusView.pending;
    const flagged = s.flags.length > 0;
    const needsHelp = s.can_paste;
    const canOpen = s.status !== 'pending' && s.status !== 'processing';

    return (
        <li className="group-row">
            <button
                type="button"
                onClick={() => canOpen && setOpen((o) => !o)}
                aria-expanded={canOpen ? open : undefined}
                disabled={!canOpen}
                className={cx('flex w-full items-center gap-3.5 px-4 py-3.5 text-left', canOpen && 'hover:bg-surface-2/60')}
            >
                <span className="flex size-9 shrink-0 items-center justify-center rounded-[10px] bg-canvas text-ink-2 shadow-[0_0_0_0.5px_rgba(0,0,0,0.06)]">
                    <Icon name={kindIcon[s.kind] ?? 'doc'} size={18} />
                </span>
                <div className="min-w-0 flex-1">
                    <p className="truncate text-callout font-medium">{s.title}</p>
                    <p className={cx('text-caption', needsHelp || flagged ? 'text-ink-2' : 'text-muted', open ? '' : 'truncate')}>
                        {flagged ? 'Contains text that looks like instructions to an AI. Treated as data only.' : summary(s)}
                    </p>
                </div>
                <span className={cx('flex shrink-0 items-center gap-1.5 text-caption font-medium', flagged ? 'text-warn' : view.className)}>
                    {view.icon === 'spinner' ? <Spinner size={15} /> : view.icon && <Icon name={flagged ? 'shield' : view.icon} size={17} />}
                    <span className="hidden sm:inline">{flagged ? 'Check this' : view.text}</span>
                </span>
                {canOpen && (
                    <Icon name="chevronDown" size={16} className={cx('shrink-0 text-faint transition-transform duration-200', open && 'rotate-180')} />
                )}
            </button>

            {open && <SourceDetails projectId={projectId} source={s} />}
        </li>
    );
}

function SourceDetails({ projectId, source: s }) {
    const d = s.details || {};
    const base = `/projects/${projectId}/sources/${s.id}`;

    return (
        <div className="space-y-5 px-4 pt-1 pb-5 sm:pl-[3.875rem]">
            {s.flags.length > 0 && (
                <div className="rounded-xl bg-warn-soft px-4 py-3.5">
                    <p className="flex items-center gap-2 text-callout font-semibold">
                        <Icon name="shield" size={17} className="text-warn" />
                        Possible hidden instructions
                    </p>
                    <p className="mt-1 text-caption text-ink-2">
                        This source contains text aimed at an AI rather than at your customers. We’ll never follow it, and it won’t appear on your
                        website. If you didn’t write it, check where this file came from.
                    </p>
                    <ul className="mt-3 space-y-2">
                        {s.flags.slice(0, 5).map((f, i) => (
                            <li key={i} className="text-caption">
                                <span className="font-medium">{f.label}</span>
                                {f.where === 'hidden' && <span className="text-muted">, hidden from visitors</span>}
                                {f.excerpt && <q className="mt-0.5 block break-words text-muted">{f.excerpt}</q>}
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            {(d.phones?.length > 0 || d.emails?.length > 0 || d.place_name) && (
                <dl className="grid gap-x-8 gap-y-3 text-caption sm:grid-cols-2">
                    {d.place_name && <Detail label="Place name">{d.place_name}</Detail>}
                    {d.phones?.length > 0 && <Detail label="Phone numbers found">{d.phones.slice(0, 4).join(', ')}</Detail>}
                    {d.emails?.length > 0 && <Detail label="Emails found">{d.emails.slice(0, 3).join(', ')}</Detail>}
                </dl>
            )}

            {d.metadata_removed && <p className="text-caption text-muted">Photo metadata (such as GPS location) was removed before saving.</p>}

            {d.web_sources?.length > 0 && (
                <div>
                    <p className="text-caption font-medium">Pages Google Search used</p>
                    <ul className="mt-1.5 space-y-1 text-caption text-muted">
                        {d.web_sources.slice(0, 8).map((w) => (
                            <li key={w.uri} className="truncate">
                                <a href={w.uri} target="_blank" rel="noreferrer noopener" className="hover:text-accent-ink hover:underline">
                                    {w.title || w.uri}
                                </a>
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            {s.excerpt && (
                <div>
                    <p className="text-caption font-medium">{s.pasted ? 'What you pasted' : 'What we read'}</p>
                    <p className="mt-1.5 max-h-48 overflow-auto rounded-xl bg-canvas px-4 py-3 text-caption whitespace-pre-line text-ink-2 shadow-[0_0_0_0.5px_rgba(0,0,0,0.06)]">
                        {s.excerpt}
                    </p>
                </div>
            )}

            {s.can_paste && <PasteForm action={`${base}/paste`} kindLabel={s.kind_label} />}

            <div className="flex flex-wrap items-center gap-x-5 gap-y-2 text-caption">
                {s.url && (
                    <a href={s.url} target="_blank" rel="noreferrer noopener" className="text-accent-ink hover:underline underline-offset-4">
                        Open link
                    </a>
                )}
                {s.size ? <span className="text-muted">{formatBytes(s.size)}</span> : null}
                {s.origin !== 'search' && ['failed', 'blocked', 'limited'].includes(s.status) && (
                    <button
                        type="button"
                        onClick={() => router.post(`${base}/retry`, {}, { preserveScroll: true })}
                        className="inline-flex items-center gap-1 text-accent-ink hover:underline underline-offset-4"
                    >
                        Try again
                    </button>
                )}
                {s.origin !== 'search' && (
                    <button
                        type="button"
                        onClick={() => {
                            if (confirm(`Remove ${s.title}? We won’t use it for your website.`)) {
                                router.delete(base, { preserveScroll: true });
                            }
                        }}
                        className="text-danger hover:underline underline-offset-4"
                    >
                        Remove
                    </button>
                )}
            </div>
        </div>
    );
}

function Detail({ label, children }) {
    return (
        <div>
            <dt className="text-muted">{label}</dt>
            <dd className="mt-0.5 font-medium break-words text-ink tabular-nums">{children}</dd>
        </div>
    );
}

function PasteForm({ action, kindLabel }) {
    const form = useForm({ content: '' });
    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.post(action, { preserveScroll: true, onSuccess: () => form.reset() });
            }}
            className="rounded-xl bg-canvas p-4 shadow-[0_0_0_0.5px_rgba(0,0,0,0.06)]"
        >
            <label htmlFor={`paste-${action}`} className="text-callout font-semibold">
                {kindLabel === 'Website' ? 'Paste the text from this page' : `Paste the text from your ${kindLabel} profile`}
            </label>
            <p className="mt-0.5 mb-3 text-caption text-muted">Your bio, address, hours or post captions. Copy them from the app or browser.</p>
            <Textarea
                id={`paste-${action}`}
                value={form.data.content}
                onChange={(e) => form.setData('content', e.target.value)}
                error={form.errors.content}
                className="min-h-24 text-callout"
                placeholder="Fresh chai and snacks since 1998. Sector 17, Chandigarh. Open daily 7 am to 10 pm."
            />
            <div className="mt-3 flex justify-end">
                <Button type="submit" size="sm" loading={form.processing}>
                    Save text
                </Button>
            </div>
        </form>
    );
}
