import { Link } from '@inertiajs/react';
import { forwardRef } from 'react';
import Icon, { Spinner } from './Icon';

const cx = (...c) => c.filter(Boolean).join(' ');
export { cx };

const variants = {
    primary: 'bg-accent text-white hover:bg-accent-hover active:brightness-95 disabled:bg-line disabled:text-white',
    secondary: 'bg-surface text-ink hover:bg-surface-2 disabled:text-faint',
    plain: 'text-accent-ink hover:underline underline-offset-4 disabled:text-faint px-0!',
    danger: 'text-danger hover:bg-danger-soft',
};
const sizes = {
    lg: 'h-12 px-6 text-body',
    md: 'h-10 px-5 text-callout',
    sm: 'h-8 px-3.5 text-caption',
};

export const Button = forwardRef(function Button(
    { variant = 'primary', size = 'md', href, loading = false, className, children, disabled, ...rest },
    ref,
) {
    const classes = cx(
        'inline-flex select-none items-center justify-center gap-2 rounded-full font-medium whitespace-nowrap transition-colors duration-150 disabled:cursor-not-allowed',
        variants[variant],
        sizes[size],
        className,
    );
    if (href) {
        return (
            <Link href={href} className={classes} ref={ref} {...rest}>
                {children}
            </Link>
        );
    }
    return (
        <button ref={ref} className={classes} disabled={disabled || loading} {...rest}>
            {loading && <Spinner size={15} />}
            {children}
        </button>
    );
});

export function Label({ htmlFor, children, hint }) {
    return (
        <div className="mb-2 flex items-baseline justify-between gap-4">
            <label htmlFor={htmlFor} className="text-callout font-medium text-ink">
                {children}
            </label>
            {hint && <span className="text-caption text-muted">{hint}</span>}
        </div>
    );
}

export function FieldError({ message, id }) {
    if (!message) return null;
    return (
        <p id={id} className="mt-2 text-caption text-danger" role="alert">
            {message}
        </p>
    );
}

export const Input = forwardRef(function Input({ error, className, id, ...rest }, ref) {
    return (
        <>
            <input
                ref={ref}
                id={id}
                className={cx('field', className)}
                aria-invalid={error ? 'true' : undefined}
                aria-describedby={error ? `${id}-error` : undefined}
                {...rest}
            />
            <FieldError message={error} id={`${id}-error`} />
        </>
    );
});

export function Textarea({ error, className, id, ...rest }) {
    return (
        <>
            <textarea
                id={id}
                className={cx('field min-h-28 resize-y', className)}
                aria-invalid={error ? 'true' : undefined}
                aria-describedby={error ? `${id}-error` : undefined}
                {...rest}
            />
            <FieldError message={error} id={`${id}-error`} />
        </>
    );
}

const tone = {
    info: 'bg-accent-soft text-ink [&_svg]:text-accent',
    ok: 'bg-ok-soft text-ink [&_svg]:text-ok',
    warn: 'bg-warn-soft text-ink [&_svg]:text-warn',
    danger: 'bg-danger-soft text-ink [&_svg]:text-danger',
};
const toneIcon = { info: 'search', ok: 'checkCircle', warn: 'alert', danger: 'xCircle' };

export function Notice({ kind = 'info', title, children, action, icon }) {
    return (
        <div className={cx('flex gap-3 rounded-2xl px-5 py-4', tone[kind])} role={kind === 'danger' ? 'alert' : 'status'}>
            <Icon name={icon ?? toneIcon[kind]} className="mt-0.5 shrink-0" />
            <div className="min-w-0 flex-1">
                {title && <p className="text-callout font-semibold">{title}</p>}
                {children && <div className="text-callout text-ink-2">{children}</div>}
                {action && <div className="mt-3">{action}</div>}
            </div>
        </div>
    );
}

/** Step indicator across the project flow. The flow really is a sequence, so it's numbered. */
export function Steps({ project, current }) {
    const steps = [
        { key: 'sources', label: 'Sources', href: `/projects/${project.id}` },
        { key: 'business', label: 'Business', href: `/projects/${project.id}/business` },
        { key: 'facts', label: 'Facts', href: `/projects/${project.id}/facts` },
        { key: 'website', label: 'Website', href: project.has_site ? `/projects/${project.id}/site` : undefined },
    ];
    const doneUntil =
        project.status === 'published' ? 4 : ['facts_confirmed', 'site_draft'].includes(project.status) ? 3 : project.selected_candidate_id ? 2 : project.status === 'choosing_business' ? 1 : 0;

    return (
        <nav aria-label="Progress" className="-mx-5 overflow-x-auto px-5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
            <ol className="flex min-w-max items-center gap-2 text-caption">
                {steps.map((s, i) => {
                    const isCurrent = s.key === current;
                    const isDone = i < doneUntil && !isCurrent;
                    const clickable = s.href && (i <= doneUntil || isCurrent);
                    const inner = (
                        <span
                            className={cx(
                                'inline-flex h-8 items-center gap-2 rounded-full pr-3.5 pl-1.5 transition-colors',
                                isCurrent ? 'bg-ink text-white' : isDone ? 'bg-surface text-ink hover:bg-surface-2' : 'text-faint',
                            )}
                        >
                            <span
                                className={cx(
                                    'flex size-5 items-center justify-center rounded-full text-[11px] font-semibold',
                                    isCurrent ? 'bg-white text-ink' : isDone ? 'bg-ok text-white' : 'border border-line text-faint',
                                )}
                            >
                                {isDone ? <Icon name="check" size={12} strokeWidth={2.6} /> : i + 1}
                            </span>
                            <span className="font-medium">{s.label}</span>
                        </span>
                    );
                    return (
                        <li key={s.key} className="flex items-center gap-2">
                            {i > 0 && <span className="h-px w-5 bg-line" aria-hidden="true" />}
                            {clickable ? (
                                <Link href={s.href} aria-current={isCurrent ? 'step' : undefined}>
                                    {inner}
                                </Link>
                            ) : (
                                <span aria-disabled={!s.href || undefined}>{inner}</span>
                            )}
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}
