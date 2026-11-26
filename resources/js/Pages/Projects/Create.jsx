import { useForm } from '@inertiajs/react';
import { FileDrop, LinkList } from '../../Components/SourceInputs';
import { Button, Input, Label, Notice, Textarea } from '../../Components/ui';
import AppLayout from '../../Layouts/AppLayout';

export default function Create() {
    const form = useForm({
        business_name: '',
        city: '',
        links: ['', '', ''],
        files: [],
        notes: '',
    });
    const { data, setData, errors, processing } = form;

    const submit = (e) => {
        e.preventDefault();
        // Blank links are sent as-is (the server skips them) so error indices match the rows on screen.
        form.post('/projects', {
            forceFormData: true,
            preserveScroll: true,
            onError: () => {
                requestAnimationFrame(() => {
                    const first = document.querySelector('form [aria-invalid="true"]') ?? document.querySelector('form [role="alert"]');
                    first?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    if (first?.matches('input, textarea')) first.focus({ preventScroll: true });
                });
            },
        });
    };

    const hasErrors = Object.keys(errors).length > 0;
    const nothingToRead = !data.links.some((l) => l.trim()) && data.files.length === 0 && !data.notes.trim();

    return (
        <AppLayout title="New website" width="max-w-[720px]">
            <h1 className="text-title font-semibold">Tell us about your business</h1>
            <p className="mt-3 text-headline text-muted">
                Share whatever you already have. Nothing goes on the website until you’ve checked it.
            </p>

            <form onSubmit={submit} className="mt-12 space-y-14" noValidate>
                {hasErrors && (
                    <Notice kind="danger" title="Some details need fixing">
                        Check the fields marked in red below.
                    </Notice>
                )}

                <section aria-labelledby="s-business">
                    <h2 id="s-business" className="text-headline font-semibold">
                        Business
                    </h2>
                    <div className="mt-5 grid gap-5 sm:grid-cols-[1.4fr_1fr]">
                        <div>
                            <Label htmlFor="business_name">Business name</Label>
                            <Input
                                id="business_name"
                                value={data.business_name}
                                onChange={(e) => setData('business_name', e.target.value)}
                                placeholder="Sharma Sweets"
                                autoComplete="organization"
                                error={errors.business_name}
                                autoFocus
                            />
                        </div>
                        <div>
                            <Label htmlFor="city">City</Label>
                            <Input
                                id="city"
                                value={data.city}
                                onChange={(e) => setData('city', e.target.value)}
                                placeholder="Chandigarh"
                                autoComplete="address-level2"
                                error={errors.city}
                            />
                        </div>
                    </div>
                    <p className="mt-3 text-caption text-muted">
                        We use these to find your business online. If several businesses share the name, you’ll pick yours.
                    </p>
                </section>

                <section aria-labelledby="s-links">
                    <div className="flex items-baseline justify-between">
                        <h2 id="s-links" className="text-headline font-semibold">
                            Links
                        </h2>
                        <span className="text-caption text-muted">Optional</span>
                    </div>
                    <p className="mt-1 mb-5 text-callout text-muted">
                        Your website, social profiles or Google Business listing.
                    </p>
                    <LinkList
                        links={data.links}
                        onChange={(v) => {
                            if (v.length !== data.links.length) form.clearErrors(...Object.keys(errors).filter((k) => k.startsWith('links.')));
                            setData('links', v);
                        }}
                        errors={errors}
                    />
                </section>

                <section aria-labelledby="s-files">
                    <div className="flex items-baseline justify-between">
                        <h2 id="s-files" className="text-headline font-semibold">
                            Files
                        </h2>
                        <span className="text-caption text-muted">Optional</span>
                    </div>
                    <p className="mt-1 mb-5 text-callout text-muted">A brochure, menu, price list or photos of your work.</p>
                    <FileDrop files={data.files} onChange={(v) => setData('files', v)} errors={errors} />
                </section>

                <section aria-labelledby="s-notes">
                    <div className="flex items-baseline justify-between">
                        <h2 id="s-notes" className="text-headline font-semibold">
                            Anything else
                        </h2>
                        <span className="text-caption text-muted">Optional</span>
                    </div>
                    <p className="mt-1 mb-5 text-callout text-muted">Opening hours, services, or anything the links above don’t say.</p>
                    <Textarea
                        id="notes"
                        aria-label="Anything else"
                        value={data.notes}
                        onChange={(e) => setData('notes', e.target.value)}
                        placeholder="Open 9 am to 9 pm, closed Tuesdays. We also take catering orders."
                        error={errors.notes}
                    />
                </section>

                <div className="flex flex-col gap-4 border-t border-line-soft pt-8 sm:flex-row sm:items-center sm:justify-between">
                    <p className="text-caption text-muted sm:max-w-xs">
                        {nothingToRead
                            ? 'With only a name and city, we’ll rely on web search. You can add more later.'
                            : 'Reading usually takes under a minute.'}
                    </p>
                    <Button type="submit" size="lg" loading={processing}>
                        {processing ? 'Uploading' : 'Read my sources'}
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
