const paths = {
    globe: (
        <>
            <circle cx="12" cy="12" r="9" />
            <path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3Z" />
        </>
    ),
    camera: (
        <>
            <rect x="3.5" y="3.5" width="17" height="17" rx="5" />
            <circle cx="12" cy="12" r="3.8" />
            <circle cx="17" cy="7" r="0.6" fill="currentColor" />
        </>
    ),
    people: (
        <>
            <circle cx="9" cy="8.5" r="3.2" />
            <path d="M3.5 19c.6-3.2 2.8-5 5.5-5s4.9 1.8 5.5 5" />
            <path d="M15.5 5.6a3 3 0 0 1 0 5.8M17.5 14.2c1.6.6 2.7 2.2 3 4.8" />
        </>
    ),
    pin: (
        <>
            <path d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0c0 5.4-6.5 11-6.5 11Z" />
            <circle cx="12" cy="10" r="2.4" />
        </>
    ),
    at: (
        <>
            <circle cx="12" cy="12" r="3.6" />
            <path d="M15.6 12v1.4a2.6 2.6 0 0 0 5.2 0V12a8.8 8.8 0 1 0-3.4 6.9" />
        </>
    ),
    doc: (
        <>
            <path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8l-5-5Z" />
            <path d="M14 3v5h5M9 13h6M9 17h4" />
        </>
    ),
    table: (
        <>
            <rect x="3.5" y="4.5" width="17" height="15" rx="2" />
            <path d="M3.5 9.5h17M3.5 14.5h17M9.5 9.5v10" />
        </>
    ),
    photo: (
        <>
            <rect x="3.5" y="4.5" width="17" height="15" rx="2.5" />
            <circle cx="9" cy="10" r="1.7" />
            <path d="m20.5 16-4.8-4.8L6 19.5" />
        </>
    ),
    pencil: (
        <>
            <path d="M4 20h4L19 9a2.1 2.1 0 0 0-3-3L5 17v3Z" />
            <path d="m14.5 7.5 3 3" />
        </>
    ),
    search: (
        <>
            <circle cx="11" cy="11" r="6.5" />
            <path d="m20 20-4.4-4.4" />
        </>
    ),
    check: <path d="m5 12.5 4.5 4.5L19 7.5" />,
    checkCircle: (
        <>
            <circle cx="12" cy="12" r="9" />
            <path d="m8 12.3 2.8 2.8L16.2 9.6" />
        </>
    ),
    alert: (
        <>
            <path d="M10.3 4.2 2.9 17.3A2 2 0 0 0 4.6 20h14.8a2 2 0 0 0 1.7-2.7L13.7 4.2a2 2 0 0 0-3.4 0Z" />
            <path d="M12 9.5v4M12 16.8v.1" />
        </>
    ),
    shield: (
        <>
            <path d="M12 3 4.5 6v5.5c0 4.6 3.1 8.2 7.5 9.5 4.4-1.3 7.5-4.9 7.5-9.5V6L12 3Z" />
            <path d="M12 8.5v4.5M12 15.8v.1" />
        </>
    ),
    block: (
        <>
            <circle cx="12" cy="12" r="9" />
            <path d="m5.6 5.6 12.8 12.8" />
        </>
    ),
    x: <path d="M6 6l12 12M18 6 6 18" />,
    xCircle: (
        <>
            <circle cx="12" cy="12" r="9" />
            <path d="m9 9 6 6M15 9l-6 6" />
        </>
    ),
    plus: <path d="M12 5v14M5 12h14" />,
    chevronRight: <path d="m9.5 6 6 6-6 6" />,
    chevronDown: <path d="m6 9.5 6 6 6-6" />,
    chevronLeft: <path d="m14.5 6-6 6 6 6" />,
    upload: (
        <>
            <path d="M12 15.5V4M7.5 8.5 12 4l4.5 4.5" />
            <path d="M4.5 15v3a2 2 0 0 0 2 2h11a2 2 0 0 0 2-2v-3" />
        </>
    ),
    trash: (
        <>
            <path d="M4.5 7h15M10 11v6M14 11v6" />
            <path d="M6 7l.9 12a2 2 0 0 0 2 1.9h6.2a2 2 0 0 0 2-1.9L18 7M9 7V5a1.5 1.5 0 0 1 1.5-1.5h3A1.5 1.5 0 0 1 15 5v2" />
        </>
    ),
    retry: (
        <>
            <path d="M4.5 12a7.5 7.5 0 0 1 12.8-5.3L19.5 9" />
            <path d="M19.5 4v5h-5M19.5 12a7.5 7.5 0 0 1-12.8 5.3L4.5 15" />
            <path d="M4.5 20v-5h5" />
        </>
    ),
    phone: <path d="M6.6 3.5h2.6l1.4 4-2 1.3a11 11 0 0 0 6.6 6.6l1.3-2 4 1.4v2.6a2 2 0 0 1-2.2 2A16.6 16.6 0 0 1 4.6 5.7a2 2 0 0 1 2-2.2Z" />,
    link: (
        <>
            <path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1" />
            <path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1" />
        </>
    ),
};

export const kindIcon = {
    website: 'globe',
    instagram: 'camera',
    facebook: 'people',
    google_business: 'pin',
    social: 'at',
    pdf: 'doc',
    spreadsheet: 'table',
    image: 'photo',
    text: 'doc',
    owner_note: 'pencil',
    web_search: 'search',
};

export default function Icon({ name, size = 20, className = '', strokeWidth = 1.6, ...rest }) {
    return (
        <svg
            width={size}
            height={size}
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth={strokeWidth}
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
            className={className}
            {...rest}
        >
            {paths[name] ?? null}
        </svg>
    );
}

export function Spinner({ size = 16, className = '' }) {
    return (
        <svg width={size} height={size} viewBox="0 0 24 24" aria-hidden="true" className={`animate-spin-slow ${className}`}>
            <circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" strokeOpacity="0.2" strokeWidth="2.5" />
            <path d="M21 12a9 9 0 0 0-9-9" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" />
        </svg>
    );
}
