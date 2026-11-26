import { Fragment } from 'react';
import { themeVars } from './themes';

/**
 * Renders a business website from:
 *  - section words (written by AI or the owner, already checked), and
 *  - confirmed facts (phones, prices, hours, photos), shown exactly as stored.
 *
 * Used for both the editor preview and the public page. Container queries (@container)
 * make the editor's phone preview show the real mobile layout.
 *
 * `wrap(section, node)` lets the editor add its own controls around each section.
 */
export default function SiteRenderer({ site, wrap = (s, node) => node, showHidden = false }) {
    const f = site.facts;
    const sections = site.sections.filter((s) => showHidden || s.visible);
    const byType = Object.fromEntries(site.sections.map((s) => [s.type, s]));
    const nav = ['menu', 'services', 'about', 'gallery', 'contact'].filter((t) => byType[t]?.visible);
    const navLabels = { menu: byType.menu?.content.heading || 'Menu', services: byType.services?.content.heading || 'Services', about: 'About', gallery: 'Gallery', contact: 'Contact' };

    return (
        <div
            className="@container min-h-full bg-(--s-bg) text-(--s-ink) antialiased"
            style={{ ...themeVars(site.theme, site.accent), fontFamily: 'var(--s-body)' }}
        >
            <header className="sticky top-0 z-20 border-b border-(--s-line) bg-(--s-bg)/90 backdrop-blur">
                <div className="mx-auto flex h-14 max-w-6xl items-center justify-between gap-6 px-5 @3xl:px-8">
                    <a href="#top" className="truncate text-lg" style={{ fontFamily: 'var(--s-display)', fontWeight: 'var(--s-display-weight)' }}>
                        {f.name}
                    </a>
                    <nav className="hidden items-center gap-6 text-sm text-(--s-muted) @3xl:flex">
                        {nav.map((t) => (
                            <a key={t} href={`#${t}`} className="hover:text-(--s-ink)">
                                {navLabels[t]}
                            </a>
                        ))}
                    </nav>
                    <PrimaryCta f={f} small />
                </div>
            </header>

            <main id="top">
                {sections.map((s) => (
                    <Fragment key={s.id}>{wrap(s, <Section s={s} f={f} site={site} />)}</Fragment>
                ))}
            </main>

            <footer className="border-t border-(--s-line)">
                <div className="mx-auto flex max-w-6xl flex-col gap-2 px-5 py-10 text-sm text-(--s-muted) @3xl:flex-row @3xl:justify-between @3xl:px-8">
                    <p>
                        © {new Date().getFullYear()} {f.name}, {f.city}
                    </p>
                    <p>Made with AI Builds My Website</p>
                </div>
            </footer>
        </div>
    );
}

function Section({ s, f, site }) {
    const c = s.content || {};
    switch (s.type) {
        case 'hero':
            return <Hero c={c} f={f} style={site.hero_style} />;
        case 'about':
            return <About c={c} f={f} />;
        case 'menu':
            return <Items id="menu" c={c} items={f.items} />;
        case 'services':
            return <Items id="services" c={c} items={f.services} cards />;
        case 'highlights':
            return <Highlights c={c} f={f} />;
        case 'gallery':
            return <Gallery c={c} photos={f.photos} />;
        case 'hours':
            return <Hours c={c} f={f} />;
        case 'contact':
            return <Contact c={c} f={f} />;
        default:
            return null;
    }
}

/* ---------- pieces ---------- */

const Display = ({ as: Tag = 'h2', className = '', children }) => (
    <Tag className={`text-balance ${className}`} style={{ fontFamily: 'var(--s-display)', fontWeight: 'var(--s-display-weight)', letterSpacing: '-0.015em' }}>
        {children}
    </Tag>
);

const Wrap = ({ id, children, tone }) => (
    <section id={id} className={`scroll-mt-16 ${tone === 'surface' ? 'bg-(--s-surface)' : ''}`}>
        <div className="mx-auto max-w-6xl px-5 py-16 @3xl:px-8 @3xl:py-24">{children}</div>
    </section>
);

function PrimaryCta({ f, small }) {
    const base = small
        ? 'px-4 py-2 text-sm'
        : 'px-6 py-3.5 text-base';
    if (f.phones?.length) {
        return (
            <a href={`tel:${f.phones[0].replace(/[^\d+]/g, '')}`} className={`shrink-0 rounded-full bg-(--s-accent) font-medium text-(--s-on-accent) hover:brightness-110 ${base}`}>
                {small ? 'Call' : `Call ${f.phones[0]}`}
            </a>
        );
    }
    if (f.whatsapp_url) {
        return (
            <a href={f.whatsapp_url} target="_blank" rel="noreferrer" className={`shrink-0 rounded-full bg-(--s-accent) font-medium text-(--s-on-accent) hover:brightness-110 ${base}`}>
                WhatsApp
            </a>
        );
    }
    if (f.map_url) {
        return (
            <a href={f.map_url} target="_blank" rel="noreferrer" className={`shrink-0 rounded-full bg-(--s-accent) font-medium text-(--s-on-accent) hover:brightness-110 ${base}`}>
                Directions
            </a>
        );
    }
    return null;
}

function SecondaryCtas({ f, light }) {
    const cls = `rounded-full border px-6 py-3.5 text-base font-medium ${light ? 'border-white/40 text-white hover:bg-white/10' : 'border-(--s-line) hover:bg-(--s-surface)'}`;
    return (
        <>
            {f.phones?.length > 0 && f.whatsapp_url && (
                <a href={f.whatsapp_url} target="_blank" rel="noreferrer" className={cls}>
                    WhatsApp
                </a>
            )}
            {(f.phones?.length > 0 || f.whatsapp_url) && f.map_url && (
                <a href={f.map_url} target="_blank" rel="noreferrer" className={cls}>
                    Directions
                </a>
            )}
        </>
    );
}

function heroPhoto(f) {
    const good = f.photos.filter((p) => p.quality !== 'poor');
    return (
        good.find((p) => p.category === 'storefront') ||
        good.find((p) => ['food', 'interior', 'product', 'work_sample'].includes(p.category)) ||
        good[0] ||
        null
    );
}

function Hero({ c, f, style }) {
    const photo = heroPhoto(f);
    const effective = !photo && style !== 'text' ? 'text' : style;
    const sub = c.subheadline;

    if (effective === 'photo') {
        return (
            <section className="relative isolate overflow-hidden">
                <img src={photo.url} alt={photo.caption} className="absolute inset-0 -z-10 size-full object-cover" />
                <div className="absolute inset-0 -z-10 bg-gradient-to-t from-black/80 via-black/45 to-black/20" />
                <div className="mx-auto flex min-h-[520px] max-w-6xl flex-col justify-end px-5 pt-32 pb-14 @3xl:min-h-[620px] @3xl:px-8 @3xl:pb-20">
                    {f.category && <p className="mb-4 text-sm font-medium tracking-wide text-white/80">{f.category}, {f.city}</p>}
                    <Display as="h1" className="max-w-3xl text-4xl leading-[1.05] text-white @3xl:text-7xl">
                        {c.headline}
                    </Display>
                    {sub && <p className="mt-5 max-w-xl text-lg leading-relaxed text-white/85 @3xl:text-xl">{sub}</p>}
                    <div className="mt-8 flex flex-wrap gap-3">
                        <PrimaryCta f={f} />
                        <SecondaryCtas f={f} light />
                    </div>
                </div>
            </section>
        );
    }

    if (effective === 'split') {
        return (
            <section>
                <div className="mx-auto grid max-w-6xl items-center gap-10 px-5 py-14 @3xl:grid-cols-[1.1fr_1fr] @3xl:px-8 @3xl:py-24">
                    <div>
                        {f.category && <p className="mb-4 text-sm font-medium text-(--s-accent)">{f.category}, {f.city}</p>}
                        <Display as="h1" className="text-4xl leading-[1.05] @3xl:text-6xl">
                            {c.headline}
                        </Display>
                        {sub && <p className="mt-5 max-w-xl text-lg leading-relaxed text-(--s-muted)">{sub}</p>}
                        <div className="mt-8 flex flex-wrap gap-3">
                            <PrimaryCta f={f} />
                            <SecondaryCtas f={f} />
                        </div>
                    </div>
                    <img src={photo.url} alt={photo.caption} className="aspect-[4/3] w-full object-cover" style={{ borderRadius: 'var(--s-radius)' }} />
                </div>
            </section>
        );
    }

    return (
        <section className="border-b border-(--s-line)">
            <div className="mx-auto max-w-6xl px-5 py-20 @3xl:px-8 @3xl:py-32">
                {f.category && <p className="mb-5 text-sm font-medium text-(--s-accent)">{f.category}, {f.city}</p>}
                <Display as="h1" className="max-w-4xl text-5xl leading-[1.02] @3xl:text-8xl">
                    {c.headline}
                </Display>
                {sub && <p className="mt-6 max-w-2xl text-xl leading-relaxed text-(--s-muted)">{sub}</p>}
                <div className="mt-10 flex flex-wrap gap-3">
                    <PrimaryCta f={f} />
                    <SecondaryCtas f={f} />
                </div>
            </div>
        </section>
    );
}

function About({ c, f }) {
    return (
        <Wrap id="about">
            <div className="grid gap-8 @3xl:grid-cols-[1fr_2fr] @3xl:gap-16">
                <div>
                    <Display className="text-3xl @3xl:text-4xl">{c.heading}</Display>
                    {f.founded_year && <p className="mt-4 text-sm text-(--s-muted)">Since {f.founded_year}</p>}
                </div>
                <p className="max-w-2xl text-lg leading-relaxed whitespace-pre-line @3xl:text-xl">{c.text}</p>
            </div>
        </Wrap>
    );
}

function money(i) {
    return i.price ? `${i.currency || '₹'}${i.price}` : null;
}

function Items({ id, c, items, cards }) {
    if (!items?.length) return <Wrap id={id}><Empty>Nothing to show yet.</Empty></Wrap>;
    return (
        <Wrap id={id} tone="surface">
            <Display className="text-3xl @3xl:text-4xl">{c.heading}</Display>
            {c.intro && <p className="mt-3 max-w-2xl text-lg text-(--s-muted)">{c.intro}</p>}
            {cards ? (
                <ul className="mt-10 grid gap-4 @xl:grid-cols-2 @4xl:grid-cols-3">
                    {items.map((i) => (
                        <li key={i.id} className="border border-(--s-line) bg-(--s-bg) p-6" style={{ borderRadius: 'var(--s-radius)' }}>
                            <div className="flex items-baseline justify-between gap-4">
                                <p className="text-lg font-semibold">{i.name}</p>
                                {money(i) && <p className="shrink-0 tabular-nums text-(--s-accent)">{money(i)}</p>}
                            </div>
                            {i.details && <p className="mt-2 text-(--s-muted)">{i.details}</p>}
                        </li>
                    ))}
                </ul>
            ) : (
                <ul className="mt-10 grid gap-x-14 gap-y-1 @3xl:grid-cols-2">
                    {items.map((i) => (
                        <li key={i.id} className="border-b border-(--s-line) py-4">
                            <div className="flex items-baseline gap-3">
                                <span className="text-lg">{i.name}</span>
                                <span className="flex-1 translate-y-[-4px] border-b border-dotted border-(--s-line)" aria-hidden="true" />
                                {money(i) && <span className="shrink-0 text-lg tabular-nums">{money(i)}</span>}
                            </div>
                            {i.details && <p className="mt-1 text-sm text-(--s-muted)">{i.details}</p>}
                        </li>
                    ))}
                </ul>
            )}
        </Wrap>
    );
}

function Highlights({ c, f }) {
    const groups = [
        ['', f.highlights],
        ['Payment', f.payment_methods],
        ['Areas we serve', f.areas],
    ].filter(([, list]) => list?.length);
    return (
        <Wrap id="highlights">
            <Display className="text-3xl @3xl:text-4xl">{c.heading}</Display>
            <div className="mt-10 grid gap-10 @3xl:grid-cols-3">
                {groups.map(([label, list]) => (
                    <div key={label || 'h'} className={label ? '' : '@3xl:col-span-3'}>
                        {label && <p className="mb-3 text-sm font-medium text-(--s-muted)">{label}</p>}
                        <ul className={label ? 'space-y-2' : 'grid gap-3 @xl:grid-cols-2 @4xl:grid-cols-3'}>
                            {list.map((h) => (
                                <li key={h} className={label ? 'text-lg' : 'flex items-start gap-3 text-lg'}>
                                    {!label && <span className="mt-2.5 size-2 shrink-0 rounded-full bg-(--s-accent)" aria-hidden="true" />}
                                    {h}
                                </li>
                            ))}
                        </ul>
                    </div>
                ))}
            </div>
        </Wrap>
    );
}

function Gallery({ c, photos }) {
    const list = photos.filter((p) => p.quality !== 'poor').length >= 2 ? photos.filter((p) => p.quality !== 'poor') : photos;
    return (
        <Wrap id="gallery">
            <Display className="text-3xl @3xl:text-4xl">{c.heading}</Display>
            <ul className="mt-10 grid grid-cols-2 gap-3 @3xl:grid-cols-3">
                {list.map((p, i) => (
                    <li key={p.id} className={i === 0 && list.length > 4 ? 'col-span-2 row-span-2' : ''}>
                        <img src={p.url} alt={p.caption} loading="lazy" className="size-full min-h-40 object-cover" style={{ borderRadius: 'var(--s-radius)' }} />
                    </li>
                ))}
            </ul>
        </Wrap>
    );
}

function Hours({ c, f }) {
    return (
        <Wrap id="hours" tone="surface">
            <div className="grid gap-6 @3xl:grid-cols-[1fr_2fr] @3xl:gap-16">
                <Display className="text-3xl @3xl:text-4xl">{c.heading}</Display>
                <p className="text-2xl leading-snug whitespace-pre-line">{f.hours}</p>
            </div>
        </Wrap>
    );
}

function Contact({ c, f }) {
    return (
        <Wrap id="contact">
            <div className="grid gap-10 @3xl:grid-cols-[1fr_2fr] @3xl:gap-16">
                <div>
                    <Display className="text-3xl @3xl:text-4xl">{c.heading}</Display>
                    {c.text && <p className="mt-4 text-lg text-(--s-muted)">{c.text}</p>}
                </div>
                <dl className="grid gap-8 @xl:grid-cols-2">
                    {f.address && (
                        <Item label="Address">
                            <p className="whitespace-pre-line">{f.address}</p>
                            {f.map_url && (
                                <a href={f.map_url} target="_blank" rel="noreferrer" className="mt-2 inline-block text-(--s-accent) underline-offset-4 hover:underline">
                                    Open in Google Maps
                                </a>
                            )}
                        </Item>
                    )}
                    {f.phones?.length > 0 && (
                        <Item label={f.phones.length > 1 ? 'Phone numbers' : 'Phone'}>
                            {f.phones.map((p) => (
                                <a key={p} href={`tel:${p.replace(/[^\d+]/g, '')}`} className="block tabular-nums hover:text-(--s-accent)">
                                    {p}
                                </a>
                            ))}
                        </Item>
                    )}
                    {f.whatsapp && (
                        <Item label="WhatsApp">
                            <a href={f.whatsapp_url} target="_blank" rel="noreferrer" className="tabular-nums hover:text-(--s-accent)">
                                {f.whatsapp}
                            </a>
                        </Item>
                    )}
                    {f.emails?.length > 0 && (
                        <Item label="Email">
                            {f.emails.map((e) => (
                                <a key={e} href={`mailto:${e}`} className="block break-all hover:text-(--s-accent)">
                                    {e}
                                </a>
                            ))}
                        </Item>
                    )}
                    {f.socials?.length > 0 && (
                        <Item label="Find us online">
                            {f.socials.map((s) => (
                                <a key={s.url} href={s.url} target="_blank" rel="noreferrer" className="block hover:text-(--s-accent)">
                                    {s.label}
                                </a>
                            ))}
                        </Item>
                    )}
                </dl>
            </div>
        </Wrap>
    );
}

const Item = ({ label, children }) => (
    <div>
        <dt className="mb-2 text-sm font-medium text-(--s-muted)">{label}</dt>
        <dd className="text-lg">{children}</dd>
    </div>
);

const Empty = ({ children }) => <p className="text-(--s-muted)">{children}</p>;
