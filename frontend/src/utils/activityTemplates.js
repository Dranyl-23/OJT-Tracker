const STORAGE_PREFIX = 'ojt-activity-templates:';
const MAX_TEMPLATES = 8;

const STARTER_TEMPLATES = [
    { id: 'starter-support', title: 'Assisted team tasks and daily operations', description: '' },
    { id: 'starter-docs', title: 'Updated documentation and progress reports', description: '' },
    { id: 'starter-dev', title: 'Implemented and tested assigned project tasks', description: '' },
    { id: 'starter-meeting', title: 'Attended supervisor check-in and team briefing', description: '' },
];

function storageKey(userId) {
    return `${STORAGE_PREFIX}${userId || 'guest'}`;
}

export function loadActivityTemplates(userId) {
    try {
        const raw = localStorage.getItem(storageKey(userId));
        if (!raw) return STARTER_TEMPLATES;
        const parsed = JSON.parse(raw);
        if (!Array.isArray(parsed)) return STARTER_TEMPLATES;
        return parsed.filter((item) => item && typeof item.title === 'string' && item.title.trim() !== '').slice(0, MAX_TEMPLATES);
    } catch {
        return STARTER_TEMPLATES;
    }
}

export function saveActivityTemplate(userId, { title, description = '' }) {
    const cleanTitle = String(title || '').trim().slice(0, 160);
    const cleanDescription = String(description || '').trim().slice(0, 400);
    if (!cleanTitle) return loadActivityTemplates(userId);

    const existing = loadActivityTemplates(userId);
    const deduped = existing.filter((item) => item.title.toLowerCase() !== cleanTitle.toLowerCase());
    const next = [
        {
            id: `tpl-${Date.now()}`,
            title: cleanTitle,
            description: cleanDescription,
        },
        ...deduped,
    ].slice(0, MAX_TEMPLATES);

    try {
        localStorage.setItem(storageKey(userId), JSON.stringify(next));
    } catch {
        // Storage unavailable; return updated list for current session.
    }
    return next;
}

export function removeActivityTemplate(userId, id) {
    const existing = loadActivityTemplates(userId);
    const next = existing.filter((item) => item.id !== id);
    try {
        localStorage.setItem(storageKey(userId), JSON.stringify(next));
    } catch {
        // Ignore storage errors cleanly.
    }
    return next;
}
