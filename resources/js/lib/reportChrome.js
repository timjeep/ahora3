export const reportTokens = [
    { id: 'generated_date', label: 'Generated Date', token: '{{generated_date}}' },
    { id: 'generated_date_time', label: 'Generated Date Time', token: '{{generated_date_time}}' },
    { id: 'page', label: 'Page #', token: '{{page}}' },
    { id: 'pages', label: 'Pages', token: '{{pages}}' },
    { id: 'task', label: 'Task', token: '{{task}}' },
    { id: 'site_name', label: 'Site Name', token: '{{site_name}}' },
    { id: 'site_id', label: 'Site Id', token: '{{site_id}}' },
    { id: 'site_coordinates', label: 'Site Coordinates', token: '{{site_coordinates}}' },
    { id: 'started', label: 'Started Date', token: '{{started}}' },
    { id: 'completed', label: 'Completed Date', token: '{{completed}}' },
    { id: 'po_number', label: 'PO Number', token: '{{po_number}}' },
    { id: 'scope', label: 'Scope', token: '{{scope}}' },
    { id: 'client', label: 'Client', token: '{{client}}' },
    { id: 'cover_title', label: 'Cover Title', token: '{{cover_title}}' },
    { id: 'title', label: 'Title', token: '{{title}}' },
];

const logoTokens = [
    { id: 'contractor_logo', label: 'Contractor logo', token: '{{contractor_logo}}' },
    { id: 'client_logo', label: 'Client logo', token: '{{client_logo}}' },
];

const tokenNames = 'generated_date_time|generated_date|site_coordinates|site_name|site_id|cover_title|po_number|contractor_logo|client_logo|completed|started|pages|scope|page|task|client|title';
const tokenSource = `\\{\\{\\s*(${tokenNames})\\s*\\}\\}`;
const fontSizes = new Set(['0.875rem', '1rem', '1.125rem', '1.25rem', '1.5rem']);
const alignments = new Set(['left', 'center', 'right']);
const allowedTags = new Set(['P', 'STRONG', 'EM', 'U', 'SPAN', 'TABLE', 'THEAD', 'TBODY', 'TFOOT', 'TR', 'TH', 'TD', 'COLGROUP', 'COL', 'HR', 'H1', 'H2', 'H3', 'UL', 'OL', 'LI']);

export function reportTokenLabel(id) {
    return [...reportTokens, ...logoTokens].find((item) => item.id === id)?.label ?? id;
}

export function reportTokenButtons(logos = {}) {
    return [
        ...reportTokens,
        ...logoTokens.map((item) => ({
            ...item,
            image: item.id === 'contractor_logo' ? (logos.contractor || '') : (logos.client || ''),
        })),
    ];
}

function safeLogoUrl(value) {
    const url = String(value ?? '').trim();

    if (url.startsWith('https://') || url.startsWith('http://') || url.startsWith('/')) {
        return url;
    }

    return '';
}

function escapeHtml(text) {
    return text
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

function replaceBraceTokens(text) {
    return text.replace(new RegExp(tokenSource, 'gi'), (_, key) => `<span data-report-token="${key.toLowerCase()}"></span>`);
}

function isEditorHtml(text) {
    return /^\s*<(p|table|h[1-3]|ul|ol|hr)[\s>]/i.test(text) || text.includes('data-report-token');
}

export function toEditorHtml(stored) {
    const raw = String(stored ?? '');

    if (!raw.trim()) {
        return '<p></p>';
    }

    if (isEditorHtml(raw)) {
        return replaceBraceTokens(raw);
    }

    return raw.split('\n').map((line) => `<p>${replaceBraceTokens(escapeHtml(line))}</p>`).join('');
}

export function reportChromeHasContent(stored) {
    const html = toEditorHtml(stored);

    if (/data-report-token\s*=/i.test(html) || /<table[\s>]/i.test(html) || /<hr[\s>]/i.test(html)) {
        return true;
    }

    return html.replace(/<[^>]*>/g, '').replace(/&nbsp;/gi, ' ').trim() !== '';
}

function appendToken(target, key, values, doc, source = null) {
    if (key.endsWith('_logo')) {
        const url = safeLogoUrl(values[key]);

        if (url) {
            const image = doc.createElement('img');
            image.setAttribute('src', url);
            image.setAttribute('alt', reportTokenLabel(key));
            image.setAttribute('class', 'report-chrome-logo');
            target.append(image);

            return;
        }

        const missing = doc.createElement('span');
        missing.setAttribute('class', 'report-chrome-logo-missing');
        missing.textContent = reportTokenLabel(key);
        target.append(missing);

        return;
    }

    const value = values[key];
    const text = doc.createTextNode(value === undefined || value === null ? '' : String(value));
    const size = source?.style?.fontSize || '';

    if (fontSizes.has(size)) {
        const span = doc.createElement('span');
        span.style.fontSize = size;
        span.append(text);
        target.append(span);

        return;
    }

    target.append(text);
}

function copySpan(element, next, name) {
    const value = Number(element.getAttribute(name));

    if (Number.isInteger(value) && value > 1 && value < 20) {
        next.setAttribute(name, String(value));
    }
}

function applyChromeStyle(element, next) {
    const tag = element.tagName;

    const align = element.style.textAlign || element.getAttribute('align') || '';

    if ((tag === 'P' || tag === 'H1' || tag === 'H2' || tag === 'H3' || tag === 'TD' || tag === 'TH') && alignments.has(align)) {
        next.style.textAlign = align;
    }

    if (tag === 'SPAN' && fontSizes.has(element.style.fontSize)) {
        next.style.fontSize = element.style.fontSize;
    }
}

function appendSanitized(source, target, values, doc) {
    for (const node of source.childNodes) {
        if (node.nodeType === Node.TEXT_NODE) {
            target.append(doc.createTextNode(node.textContent ?? ''));
            continue;
        }

        if (node.nodeType !== Node.ELEMENT_NODE) {
            continue;
        }

        const element = node;
        const token = element.getAttribute('data-report-token');

        if (token && new RegExp(`^(${tokenNames})$`, 'i').test(token)) {
            appendToken(target, token.toLowerCase(), values, doc, element);
            continue;
        }

        const tag = element.tagName;

        if (tag === 'SCRIPT' || tag === 'STYLE') {
            continue;
        }

        if (tag === 'BR' || tag === 'HR') {
            target.append(doc.createElement(tag.toLowerCase()));
            continue;
        }

        if (!allowedTags.has(tag)) {
            appendSanitized(element, target, values, doc);
            continue;
        }

        const next = doc.createElement(tag.toLowerCase());
        applyChromeStyle(element, next);

        if (tag === 'TABLE') {
            next.setAttribute('class', 'report-chrome-table');
            next.setAttribute('data-borders', element.getAttribute('data-borders') === 'off' ? 'off' : 'on');
        }

        if (tag === 'TD' || tag === 'TH') {
            copySpan(element, next, 'colspan');
            copySpan(element, next, 'rowspan');
        }

        if (tag === 'COL') {
            const span = Number(element.getAttribute('span'));

            if (Number.isInteger(span) && span > 0 && span < 20) {
                next.setAttribute('span', String(span));
            }
        }

        appendSanitized(element, next, values, doc);
        if (tag === 'P' && next.textContent.trim() === '' && next.children.length === 0) {
            next.append('\u00a0');
        }
        target.append(next);
    }
}

export function reportChromeHtml(stored, values = {}) {
    if (typeof DOMParser === 'undefined') {
        return escapeHtml(String(stored ?? ''));
    }

    const doc = new DOMParser().parseFromString(toEditorHtml(stored), 'text/html');
    const clean = doc.createElement('div');
    appendSanitized(doc.body, clean, values, doc);

    return clean.innerHTML;
}

export function reportChromeVisible(text, values = {}) {
    const html = reportChromeHtml(text, values);

    if (html.includes('<img') || html.includes('<table') || html.includes('<hr')) {
        return true;
    }

    return html.replace(/<[^>]*>/g, '').replace(/&nbsp;/gi, ' ').trim() !== '';
}

function outlineEntries(outline, level, page) {
    const entries = [];

    for (const node of outline ?? []) {
        if (node.toc) {
            entries.push({
                label: node.title || (level ? 'Subsection' : 'Section'),
                level,
                page,
            });
        }

        entries.push(...outlineEntries(node.sections, level + 1, page));
    }

    return entries;
}

export function contentsPlan(sections, depth, toc = false, frontPage = false) {
    const entries = [];
    let page = 1 + (frontPage ? 1 : 0) + (toc ? 1 : 0);

    for (const section of sections ?? []) {
        const outline = section.outline;

        if (Array.isArray(outline) && outline.length) {
            const instances = section.items ?? section.instances ?? [];

            if (depth === 'instance' && instances.length) {
                for (const item of instances) {
                    entries.push({
                        label: item.label ?? '',
                        level: 0,
                        page,
                    });
                    entries.push(...outlineEntries(outline, 1, page));
                }
            } else {
                entries.push(...outlineEntries(outline, 0, page));
            }

            page += 1;
            continue;
        }

        entries.push({
            label: section.label ?? section.kind ?? '',
            level: 0,
            page,
        });

        if (depth === 'instance') {
            for (const item of section.items ?? section.instances ?? []) {
                entries.push({
                    label: item.label ?? '',
                    level: 1,
                    page,
                });
            }
        }

        page += 1;
    }

    return {
        entries,
        pages: Math.max(page - 1, 1),
    };
}
