import { Link } from '@inertiajs/react';
import Icon from '../Components/Icon';
import { Button } from '../Components/ui';
import AppLayout from '../Layouts/AppLayout';

export default function Home({ projects }) {
    return (
        <AppLayout>
            <section className="grid items-center gap-14 lg:grid-cols-[1.3fr_1fr]">
                <div>
                    <h1 className="font-display text-[2.75rem] leading-[1.07] font-semibold tracking-[-0.028em] text-balance sm:text-hero">
                        Share what you have. Get a website you can publish.
                    </h1>
                    <p className="mt-6 max-w-[34rem] text-headline text-muted">
                        Add your business name, links and files. We read them, check every fact with you, and
                        never make anything up.
                    </p>
                    <div className="mt-9 flex flex-wrap items-center gap-5">
                        <Button href="/new" size="lg">
                            Start a website
                        </Button>
                        {projects.length > 0 && (
                            <a href="#your-websites" className="text-body text-accent-ink hover:underline underline-offset-4">
                                Continue where you left off
                            </a>
                        )}
                    </div>
                </div>
                <Preview />
            </section>

            <section className="mt-28" aria-labelledby="how">
                <h2 id="how" className="text-title font-semibold">
                    How it works
                </h2>
                <ol className="mt-10 grid gap-10 sm:grid-cols-3">
                    {[
                        ['Share what you have', 'Your website, Instagram, Google listing, a menu PDF, a price list or photos. Any mix works.'],
                        ['Confirm the facts', 'When two sources disagree or something is missing, we ask you instead of guessing.'],
                        ['Edit and publish', 'Change any section, rewrite one with AI, and publish it to a public link.'],
                    ].map(([title, body], i) => (
                        <li key={title}>
                            <span className="text-callout font-semibold text-accent">Step {i + 1}</span>
                            <h3 className="mt-2 text-headline font-semibold">{title}</h3>
                            <p className="mt-2 text-body text-muted">{body}</p>
                        </li>
                    ))}
                </ol>
            </section>

            <section id="your-websites" className="mt-28 scroll-mt-20" aria-labelledby="yours">
                <div className="flex items-end justify-between gap-4">
                    <h2 id="yours" className="text-title font-semibold">
                        Your websites
                    </h2>
                    {projects.length > 0 && (
                        <Button href="/new" variant="secondary" size="sm">
                            <Icon name="plus" size={15} strokeWidth={2} />
                            New website
                        </Button>
                    )}
                </div>

                {projects.length === 0 ? (
                    <div className="mt-8 rounded-2xl bg-surface px-6 py-12 text-center">
                        <p className="text-headline font-semibold">No websites yet</p>
                        <p className="mx-auto mt-2 max-w-sm text-body text-muted">
                            Start with your business name and city. You can add links and files on the same page.
                        </p>
                        <Button href="/new" className="mt-6">
                            Start a website
                        </Button>
                    </div>
                ) : (
                    <ul className="group-list mt-8">
                        {projects.map((p) => (
                            <li key={p.id} className="group-row flush">
                                <Link
                                    href={
                                        ['site_draft', 'published'].includes(p.status)
                                            ? `/projects/${p.id}/site`
                                            : ['facts_review', 'facts_confirmed', 'extracting', 'business_confirmed'].includes(p.status)
                                            ? `/projects/${p.id}/facts`
                                            : p.status === 'choosing_business'
                                              ? `/projects/${p.id}/business`
                                              : `/projects/${p.id}`
                                    }
                                    className="flex items-center gap-4 px-5 py-4 transition-colors hover:bg-surface-2"
                                >
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate text-body font-medium">{p.business_name}</p>
                                        <p className="truncate text-caption text-muted">
                                            {p.city}, {p.sources_count} {p.sources_count === 1 ? 'source' : 'sources'}
                                        </p>
                                    </div>
                                    <span className="shrink-0 text-caption text-muted">{p.status_label}</span>
                                    <Icon name="chevronRight" size={16} className="shrink-0 text-faint" />
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </AppLayout>
    );
}

/** A still from the product: sources being read and a question instead of a guess. */
function Preview() {
    return (
        <div aria-hidden="true" className="relative select-none">
            <div className="rounded-[28px] bg-surface p-3 sm:p-4">
                <div className="rounded-[20px] bg-canvas shadow-[0_1px_2px_rgba(0,0,0,0.06),0_8px_24px_rgba(0,0,0,0.05)]">
                    {[
                        { icon: 'doc', title: 'menu-2026.pdf', sub: '412 words read', state: 'ok' },
                        { icon: 'camera', title: 'instagram.com/chaicorner', sub: 'Login wall. Bio pasted by owner', state: 'ok' },
                        { icon: 'pin', title: 'Google Business listing', sub: 'Name and map location', state: 'ok' },
                        { icon: 'search', title: 'Web search', sub: '3 businesses share this name', state: 'warn' },
                    ].map((r, i) => (
                        <div key={r.title} className={`flex items-center gap-3.5 px-4 py-3.5 ${i ? 'border-t border-line-soft' : ''}`}>
                            <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-surface text-ink-2">
                                <Icon name={r.icon} size={17} />
                            </span>
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-callout font-medium">{r.title}</p>
                                <p className="truncate text-caption text-muted">{r.sub}</p>
                            </div>
                            <Icon
                                name={r.state === 'ok' ? 'checkCircle' : 'alert'}
                                size={18}
                                className={r.state === 'ok' ? 'text-ok' : 'text-warn'}
                            />
                        </div>
                    ))}
                </div>

                <div className="mt-3 rounded-[20px] bg-canvas p-4 shadow-[0_1px_2px_rgba(0,0,0,0.06),0_8px_24px_rgba(0,0,0,0.05)]">
                    <p className="text-callout font-semibold">Which phone number is right?</p>
                    <p className="mt-0.5 text-caption text-muted">Your PDF and your Google listing disagree.</p>
                    <div className="mt-3 grid gap-2">
                        <div className="flex items-center justify-between rounded-xl border-2 border-accent px-3.5 py-2.5">
                            <span className="text-callout font-medium tabular-nums">+91 98140 22631</span>
                            <span className="text-caption text-muted">menu-2026.pdf</span>
                        </div>
                        <div className="flex items-center justify-between rounded-xl border border-line px-3.5 py-2.5">
                            <span className="text-callout tabular-nums text-ink-2">+91 172 466 0193</span>
                            <span className="text-caption text-muted">Google listing</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}
