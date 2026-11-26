/**
 * Our own website themes. Each one is a complete, tested palette and type pairing,
 * so every generated site looks finished. The owner can override the accent colour.
 */
export const THEMES = {
    warm: {
        label: 'Warm',
        hint: 'Food, cafés, sweet shops',
        bg: '#FFF8F0',
        surface: '#F6EADB',
        ink: '#2A1B10',
        muted: '#76604F',
        line: '#E8D6C2',
        accent: '#B4441A',
        onAccent: '#FFFFFF',
        display: "'Fraunces', Georgia, serif",
        body: "'Inter', system-ui, sans-serif",
        displayWeight: 600,
        radius: '18px',
    },
    clean: {
        label: 'Clean',
        hint: 'Clinics, classes, professional services',
        bg: '#FFFFFF',
        surface: '#F1F6F8',
        ink: '#0F1E2C',
        muted: '#566573',
        line: '#DAE4EA',
        accent: '#0B7A75',
        onAccent: '#FFFFFF',
        display: "'Inter', system-ui, sans-serif",
        body: "'Inter', system-ui, sans-serif",
        displayWeight: 700,
        radius: '14px',
    },
    bold: {
        label: 'Bold',
        hint: 'Gyms, salons, fashion',
        bg: '#0E0E10',
        surface: '#19191D',
        ink: '#F4F4F5',
        muted: '#A1A1AA',
        line: '#2B2B31',
        accent: '#E8336D',
        onAccent: '#FFFFFF',
        display: "'Archivo', system-ui, sans-serif",
        body: "'Inter', system-ui, sans-serif",
        displayWeight: 800,
        radius: '6px',
    },
    classic: {
        label: 'Classic',
        hint: 'Shops and everything else',
        bg: '#FAFAF7',
        surface: '#EFEEE8',
        ink: '#1C1B19',
        muted: '#67645C',
        line: '#E0DED5',
        accent: '#2348C4',
        onAccent: '#FFFFFF',
        display: "'DM Serif Display', Georgia, serif",
        body: "'DM Sans', system-ui, sans-serif",
        displayWeight: 400,
        radius: '10px',
    },
};

export const ACCENTS = ['#B4441A', '#0B7A75', '#E8336D', '#2348C4', '#7C3AED', '#15803D', '#C2410C', '#0F172A'];

export const HERO_STYLES = {
    photo: 'Big photo',
    split: 'Photo beside text',
    text: 'Text only',
};

export function themeVars(themeKey, accent) {
    const t = THEMES[themeKey] ?? THEMES.classic;
    return {
        '--s-bg': t.bg,
        '--s-surface': t.surface,
        '--s-ink': t.ink,
        '--s-muted': t.muted,
        '--s-line': t.line,
        '--s-accent': accent || t.accent,
        '--s-on-accent': t.onAccent,
        '--s-display': t.display,
        '--s-body': t.body,
        '--s-display-weight': t.displayWeight,
        '--s-radius': t.radius,
    };
}
