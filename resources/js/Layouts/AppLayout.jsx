import { Head, Link, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Icon from '../Components/Icon';

export default function AppLayout({ title, children, width = 'max-w-[980px]' }) {
    const { flash } = usePage().props;
    const [toast, setToast] = useState(null);

    useEffect(() => {
        if (flash?.status) {
            setToast({ text: flash.status, key: Date.now() });
            const t = setTimeout(() => setToast(null), 3200);
            return () => clearTimeout(t);
        }
    }, [flash?.status, flash?.at]);

    return (
        <div className="min-h-screen">
            <Head title={title} />
            <a href="#main" className="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:rounded-full focus:bg-ink focus:px-4 focus:py-2 focus:text-white">
                Skip to content
            </a>
            <header className="sticky top-0 z-40 border-b border-line-soft bg-white/80 backdrop-blur-xl backdrop-saturate-150">
                <div className={`mx-auto flex h-12 items-center justify-between px-5 ${width}`}>
                    <Link href="/" className="flex items-center gap-2 text-callout font-semibold tracking-tight whitespace-nowrap text-ink">
                        <Mark />
                        AI Builds My Website
                    </Link>
                    <nav className="flex items-center gap-6 text-caption whitespace-nowrap">
                        <Link href="/" className="hidden text-ink-2 hover:text-ink sm:inline">
                            Your websites
                        </Link>
                        <Link href="/new" className="rounded-full bg-ink px-3.5 py-1.5 font-medium text-white hover:bg-ink-2">
                            New website
                        </Link>
                    </nav>
                </div>
            </header>

            <main id="main" className={`mx-auto px-5 pt-12 pb-24 sm:pt-16 ${width}`}>
                {children}
            </main>

            <div aria-live="polite" className="pointer-events-none fixed inset-x-0 bottom-6 z-50 flex justify-center px-5">
                {toast && (
                    <div key={toast.key} className="toast-in pointer-events-auto flex items-center gap-2.5 rounded-full bg-ink/92 px-5 py-3 text-callout text-white shadow-[0_8px_30px_rgba(0,0,0,0.18)] backdrop-blur">
                        <Icon name="checkCircle" size={18} className="text-[#30d158]" />
                        {toast.text}
                    </div>
                )}
            </div>
        </div>
    );
}

/** Logo: a page outline being filled in from the top. */
function Mark() {
    return (
        <svg width="20" height="20" viewBox="0 0 20 20" aria-hidden="true">
            <rect x="2.5" y="2.5" width="15" height="15" rx="4" fill="none" stroke="currentColor" strokeWidth="1.6" />
            <rect x="5.5" y="5.5" width="9" height="2.2" rx="1.1" fill="var(--color-accent)" />
            <rect x="5.5" y="9.4" width="6" height="1.6" rx="0.8" fill="currentColor" opacity="0.35" />
            <rect x="5.5" y="12.4" width="7.5" height="1.6" rx="0.8" fill="currentColor" opacity="0.35" />
        </svg>
    );
}
