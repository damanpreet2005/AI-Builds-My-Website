import { useRef, useState } from 'react';
import Icon, { kindIcon } from './Icon';
import { cx, FieldError } from './ui';
import { ACCEPT, fileKind, formatBytes, kindLabel, linkKind, MAX_FILE_BYTES, MAX_FILES } from '../lib/sources';

const placeholders = ['yourbusiness.com', 'instagram.com/yourbusiness', 'Google Maps link to your business'];

/** Editable list of links. Each row shows what kind of link we think it is. */
export function LinkList({ links, onChange, errors = {} }) {
    const update = (i, v) => onChange(links.map((l, j) => (j === i ? v : l)));
    const remove = (i) => onChange(links.length > 1 ? links.filter((_, j) => j !== i) : ['']);

    return (
        <div className="space-y-3">
            {links.map((value, i) => {
                const kind = linkKind(value);
                const error = errors[`links.${i}`];
                return (
                    <div key={i}>
                        <div className="relative">
                            <span
                                className={cx(
                                    'pointer-events-none absolute top-1/2 left-4 -translate-y-1/2 transition-colors',
                                    kind && kind !== 'invalid' ? 'text-ink-2' : 'text-faint',
                                )}
                            >
                                <Icon name={kind && kind !== 'invalid' ? kindIcon[kind] : 'link'} size={18} />
                            </span>
                            <input
                                id={`link-${i}`}
                                type="text"
                                inputMode="url"
                                autoComplete="off"
                                spellCheck="false"
                                value={value}
                                onChange={(e) => update(i, e.target.value)}
                                placeholder={placeholders[i] ?? 'Another link'}
                                aria-label={`Link ${i + 1}`}
                                aria-invalid={error ? 'true' : undefined}
                                className="field pr-36 pl-11"
                            />
                            <div className="absolute top-1/2 right-2 flex -translate-y-1/2 items-center gap-1">
                                {kind && (
                                    <span className={cx('rounded-full px-2.5 py-1 text-caption', kind === 'invalid' ? 'text-danger' : 'bg-surface text-ink-2')}>
                                        {kindLabel[kind]}
                                    </span>
                                )}
                                {(links.length > 1 || value) && (
                                    <button
                                        type="button"
                                        onClick={() => remove(i)}
                                        className="flex size-8 items-center justify-center rounded-full text-faint hover:bg-surface hover:text-ink"
                                        aria-label={`Remove link ${i + 1}`}
                                    >
                                        <Icon name="x" size={15} />
                                    </button>
                                )}
                            </div>
                        </div>
                        <FieldError message={error} />
                    </div>
                );
            })}
            {links.length < 10 && (
                <button
                    type="button"
                    onClick={() => onChange([...links, ''])}
                    className="inline-flex items-center gap-1.5 text-callout text-accent-ink hover:underline underline-offset-4"
                >
                    <Icon name="plus" size={15} strokeWidth={2} />
                    Add another link
                </button>
            )}
        </div>
    );
}

/** Drag-and-drop file picker with client-side checks that match the server's. */
export function FileDrop({ files, onChange, errors = {} }) {
    const input = useRef(null);
    const [dragging, setDragging] = useState(false);
    const [localError, setLocalError] = useState(null);

    const add = (list) => {
        const incoming = Array.from(list || []);
        const rejected = [];
        const accepted = [];
        for (const f of incoming) {
            if (!fileKind(f)) rejected.push(`${f.name} isn’t a supported file type.`);
            else if (f.size > MAX_FILE_BYTES) rejected.push(`${f.name} is larger than 15 MB.`);
            else if (files.some((x) => x.name === f.name && x.size === f.size)) continue;
            else accepted.push(f);
        }
        let next = [...files, ...accepted];
        if (next.length > MAX_FILES) {
            rejected.push(`You can upload up to ${MAX_FILES} files at a time.`);
            next = next.slice(0, MAX_FILES);
        }
        setLocalError(rejected.length ? rejected.join(' ') : null);
        onChange(next);
    };

    const serverErrors = Object.entries(errors)
        .filter(([k]) => k === 'files' || k.startsWith('files.'))
        .map(([k, v]) => {
            const idx = Number(k.split('.')[1]);
            return Number.isInteger(idx) && files[idx] ? `${files[idx].name}: ${v}` : v;
        });

    return (
        <div>
            <div
                onDragOver={(e) => {
                    e.preventDefault();
                    setDragging(true);
                }}
                onDragLeave={() => setDragging(false)}
                onDrop={(e) => {
                    e.preventDefault();
                    setDragging(false);
                    add(e.dataTransfer.files);
                }}
                className={cx(
                    'flex flex-col items-center rounded-2xl border border-dashed px-6 py-9 text-center transition-colors',
                    dragging ? 'border-accent bg-accent-soft' : 'border-line bg-surface/60',
                )}
            >
                <span className="flex size-11 items-center justify-center rounded-full bg-canvas text-ink-2 shadow-[0_1px_2px_rgba(0,0,0,0.08)]">
                    <Icon name="upload" size={20} />
                </span>
                <p className="mt-4 text-body">
                    Drag files here, or{' '}
                    <button type="button" onClick={() => input.current?.click()} className="font-medium text-accent-ink hover:underline underline-offset-4">
                        choose files
                    </button>
                </p>
                <p className="mt-1 text-caption text-muted">PDF, price list (CSV or Excel), or photos (JPG, PNG). Up to 15 MB each.</p>
                <input
                    ref={input}
                    type="file"
                    multiple
                    accept={ACCEPT}
                    className="sr-only"
                    tabIndex={-1}
                    aria-label="Upload files"
                    onChange={(e) => {
                        add(e.target.files);
                        e.target.value = '';
                    }}
                />
            </div>

            {files.length > 0 && (
                <ul className="group-list mt-3">
                    {files.map((f, i) => {
                        const kind = fileKind(f);
                        return (
                            <li key={`${f.name}-${f.size}`} className="group-row flex items-center gap-3.5 px-4 py-3">
                                <FileThumb file={f} kind={kind} />
                                <div className="min-w-0 flex-1">
                                    <p className="truncate text-callout font-medium">{f.name}</p>
                                    <p className="text-caption text-muted">
                                        {kindLabel[kind]}, {formatBytes(f.size)}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => onChange(files.filter((_, j) => j !== i))}
                                    className="flex size-8 items-center justify-center rounded-full text-faint hover:bg-surface-2 hover:text-ink"
                                    aria-label={`Remove ${f.name}`}
                                >
                                    <Icon name="x" size={15} />
                                </button>
                            </li>
                        );
                    })}
                </ul>
            )}
            <FieldError message={localError} />
            {serverErrors.map((e) => (
                <FieldError key={e} message={e} />
            ))}
        </div>
    );
}

function FileThumb({ file, kind }) {
    const [src] = useState(() => (kind === 'image' ? URL.createObjectURL(file) : null));
    if (src) {
        return <img src={src} alt="" className="size-9 shrink-0 rounded-lg object-cover" onLoad={() => URL.revokeObjectURL(src)} />;
    }
    return (
        <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-canvas text-ink-2">
            <Icon name={kindIcon[kind] ?? 'doc'} size={18} />
        </span>
    );
}
