import { Head } from '@inertiajs/react';
import SiteRenderer from '../Components/Site/SiteRenderer';

/** The published website. No editor chrome, no app header. */
export default function PublicSite({ site, title }) {
    return (
        <>
            <Head title={`site:${title}`} />
            <SiteRenderer site={site} />
        </>
    );
}
