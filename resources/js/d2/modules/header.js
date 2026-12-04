/**
 * Header behaviour (<x-d2.shell.header>, components/header.css; brief §3.7, §3.8, D13; the client's final changes,
 * item 1: logo, navigation and language only, on black; the owner, 2026-12-04: one row, the logo stays one line, the
 * menu adapts).
 *
 * 1. Compact state. The header is sticky at --header-h minus --header-h-top (-16 px from 768 px), so scrolling
 *    itself shrinks the visible masthead to the compact bar. Once it has (scrollY >= the header's own lift, at
 *    least 8 px), [data-d2-header] gets .is-scrolled. A small hysteresis keeps the state from flickering at the edge.
 *    'd2:header-compact' ({ detail: { compact } }) is dispatched on window when the state changes (the mega menu
 *    closes unless focus is inside). .is-live is added after the first frame.
 * 2. Priority+ (from 768 px): the links that do not fit beside the logo and the language menu move into "More", the
 *    least important first (data-nav-priority on the list: config summit.nav_priority); fewer than two left, the
 *    whole menu becomes the menu button (.is-nav-collapsed). Before the first paint the server's container queries
 *    (App\Design\D2\HeaderFit, measured labels) show the right state; once the fonts are in, this measures the real
 *    widths (another text size, a label changed in the CMS) on every width change and takes over (.is-fitted). The
 *    links never wrap, shrink or take a second row.
 * 3. Search: a click on any [data-d2-search] trigger (the header has none; other pages may), "/" (when not typing
 *    in a field) and Ctrl/Cmd+K dispatch a cancelable window CustomEvent 'd2:palette-open' ({ detail: { source } }).
 *    Ctrl/Cmd+K inside a field dispatches too, but never falls back to navigating (typed text stays). PROTOCOL for
 *    the command palette: listen on window, call event.preventDefault() to claim the event, then open. While nothing
 *    claims it, the visitor goes to Legal Resources (the trigger's href, or the header's data-search-url). When the
 *    palette is ready it may dispatch 'd2:palette-ready' (or set <html data-palette>): the triggers then announce
 *    aria-haspopup="dialog".
 */
import { isEditable } from '../lib/dom.js';

/** Phones (no masthead lift): compact after this much scroll. */
export const MIN_SCROLL = 8;

/** Back to the top state only this far above the threshold (no flicker at the edge). */
export const HYSTERESIS = 8;

/** Fewer links than this fit: the menu button instead (App\Design\D2\HeaderFit::MIN_LINKS). */
export const MIN_LINKS = 2;

/** Scroll distance at which the header is compact: the masthead's lift (its negative sticky top), at least 8 px. */
export function compactThreshold(stickyTop) {
    const lift = Number.isFinite(stickyTop) ? Math.max(0, -stickyTop) : 0;
    return Math.max(MIN_SCROLL, lift);
}

/** The next compact state for a scroll position, with hysteresis on the way back up. */
export function nextCompact(compact, scrollY, threshold) {
    if (compact) return scrollY > Math.max(0, threshold - HYSTERESIS);
    return scrollY >= threshold;
}

/**
 * Which links show in a width (App\Design\D2\HeaderFit::fit, the same rule): all where all fit (1 px of rounding
 * slack); else the most important ones while they fit beside "More"; fewer than MIN_LINKS: none, collapsed.
 * items: [{ key, width }] in importance order. Returns { shown: [keys], over: [keys], collapsed }.
 */
export function priorityFit(items, more, available) {
    const keys = items.map((item) => item.key);
    const total = items.reduce((sum, item) => sum + item.width, 0);
    if (total <= available + 1) return { shown: keys, over: [], collapsed: false };
    let used = more;
    const shown = [];
    for (const item of items) {
        if (used + item.width > available + 1) break;
        used += item.width;
        shown.push(item.key);
    }
    if (shown.length < MIN_LINKS) return { shown: [], over: keys, collapsed: true };
    return { shown, over: keys.filter((key) => !shown.includes(key)), collapsed: false };
}

/** The keys in importance order: the listed ones first, then the others in their own order. */
export function byPriority(keys, priority) {
    const first = priority.filter((key) => keys.includes(key));
    return [...first, ...keys.filter((key) => !first.includes(key))];
}

/** The palette shortcut a keydown is: 'shortcut-k' (Ctrl/Cmd+K, by physical key too), 'shortcut-slash' or null. */
export function shortcut(e, typing) {
    if (!e || e.defaultPrevented || e.isComposing || e.repeat) return null;
    const commandK = (e.ctrlKey || e.metaKey) && !e.altKey && !e.shiftKey && (e.key?.toLowerCase() === 'k' || e.code === 'KeyK');
    if (commandK) return 'shortcut-k';
    if (e.key === '/' && !e.ctrlKey && !e.metaKey && !e.altKey && !typing) return 'shortcut-slash';
    return null;
}

const px = (value) => parseFloat(value) || 0;

/** The content width of an element (its box minus its inline padding). */
function contentWidth(el) {
    const style = getComputedStyle(el);
    return el.getBoundingClientRect().width - px(style.paddingInlineStart) - px(style.paddingInlineEnd);
}

/**
 * Measures the bar (section 2 above) and applies the fit: .is-over on the links in "More" and on their entries in
 * its list, .has-more, .is-nav-collapsed. Everything is read with every link shown (.is-measuring) and set again in
 * the same frame, so nothing paints in between. Phones (the links hidden by header.css): nothing to fit.
 */
function fit(header) {
    const bar = header.querySelector('.d2-header__bar');
    const start = header.querySelector('.d2-header__start');
    const lang = header.querySelector('.d2-header__lang');
    const nav = header.querySelector('.d2-nav');
    const list = nav?.querySelector('.d2-nav__list');
    const more = list?.querySelector('.d2-nav__more');
    if (!bar || !start || !nav || !list || !more) return;

    header.classList.add('is-measuring');
    header.classList.remove('has-more', 'is-nav-collapsed');
    header.querySelectorAll('.is-over').forEach((el) => el.classList.remove('is-over'));

    if (getComputedStyle(nav).display === 'none') {
        header.classList.add('is-fitted');
        header.classList.remove('is-measuring');
        return;
    }
    const gap = px(getComputedStyle(bar).columnGap);
    const links = Array.from(list.children).filter((li) => li !== more && li.dataset.navKey);
    const widths = Object.fromEntries(links.map((li) => [li.dataset.navKey, li.getBoundingClientRect().width]));
    const priority = (list.dataset.navPriority || '').split(' ').filter(Boolean);
    const items = byPriority(Object.keys(widths), priority).map((key) => ({ key, width: widths[key] }));
    const available = contentWidth(bar) - start.getBoundingClientRect().width - 2 * gap - (lang?.getBoundingClientRect().width ?? 0);
    const result = priorityFit(items, more.getBoundingClientRect().width, available);

    for (const key of result.over) {
        list.querySelector(`:scope > [data-nav-key="${key}"]`)?.classList.add('is-over');
        more.querySelector(`[data-more-key="${key}"]`)?.classList.add('is-over');
    }
    header.classList.toggle('has-more', !result.collapsed && result.over.length > 0);
    header.classList.toggle('is-nav-collapsed', result.collapsed);
    header.classList.add('is-fitted');
    header.classList.remove('is-measuring');
}

/** The header's state machine: the compact state on scroll. Returns refresh(), which measures again and re-applies. */
function controller(header) {
    let threshold = MIN_SCROLL;
    let compact = false;
    let ticking = false;
    // The labels are measured with the real fonts only: until they are in, the server's answer stands.
    const fontsIn = () => !document.fonts || document.fonts.status === 'loaded';

    const apply = (next) => {
        if (next === compact) return;
        compact = next;
        header.classList.toggle('is-scrolled', next);
        window.dispatchEvent(new CustomEvent('d2:header-compact', { detail: { compact: next } }));
    };

    const update = () => {
        ticking = false;
        apply(nextCompact(compact, window.scrollY, threshold));
    };

    const refresh = () => {
        threshold = compactThreshold(px(getComputedStyle(header).top));
        if (fontsIn()) fit(header);
        apply(nextCompact(compact, window.scrollY, threshold));
    };

    refresh();
    window.requestAnimationFrame(() => window.requestAnimationFrame(() => header.classList.add('is-live')));

    window.addEventListener(
        'scroll',
        () => {
            if (ticking) return;
            ticking = true;
            window.requestAnimationFrame(update);
        },
        { passive: true },
    );

    return refresh;
}

/** Measures again on every width change (and once the fonts are in): breakpoints, fonts and text size move the fit. */
function watch(header, refresh) {
    let frame = 0;
    let width = -1;
    const schedule = () => {
        window.cancelAnimationFrame(frame);
        frame = window.requestAnimationFrame(refresh);
    };
    if ('ResizeObserver' in window) {
        new ResizeObserver((entries) => {
            const next = Math.round(entries[0]?.contentRect.width ?? 0);
            if (next === width) return;
            width = next;
            schedule();
        }).observe(header);
    }
    // Breakpoints also move the masthead's lift (the compact threshold), even when the width observer is missing.
    window.addEventListener('resize', schedule, { passive: true });
    document.fonts?.ready.then(schedule);
    document.fonts?.addEventListener?.('loadingdone', schedule);
}

function fallbackUrl(trigger) {
    return trigger?.href || document.querySelector('[data-d2-search]')?.href || document.querySelector('[data-search-url]')?.dataset.searchUrl || null;
}

function openPalette(source, trigger, navigate = true) {
    const event = new CustomEvent('d2:palette-open', { cancelable: true, detail: { source } });
    window.dispatchEvent(event);
    if (event.defaultPrevented || !navigate) return;
    const url = fallbackUrl(trigger);
    if (url) window.location.assign(url);
}

function paletteReady() {
    document.querySelectorAll('[data-d2-search]').forEach((trigger) => {
        trigger.setAttribute('role', 'button');
        trigger.setAttribute('aria-haspopup', 'dialog');
    });
}

export default function header() {
    const bar = document.querySelector('[data-d2-header]');
    if (bar) watch(bar, controller(bar));
    // The styleguide's specimens (static, data-d2-fit): their links fit their frame as on the live header.
    document.querySelectorAll('.d2-header--demo[data-d2-fit]').forEach((demo) => {
        const run = () => {
            if (!document.fonts || document.fonts.status === 'loaded') fit(demo);
        };
        if ('ResizeObserver' in window) new ResizeObserver(run).observe(demo);
        document.fonts?.ready.then(run);
    });

    document.addEventListener('click', (e) => {
        const trigger = e.target.closest?.('[data-d2-search]');
        if (!trigger || e.defaultPrevented) return;
        // A modified click (new tab or window) keeps the link: Legal Resources.
        if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        e.preventDefault();
        openPalette('click', trigger);
    });

    document.addEventListener('keydown', (e) => {
        const typing = isEditable(e.target) || isEditable(document.activeElement);
        const source = shortcut(e, typing);
        if (!source) return;
        e.preventDefault();
        // Typing in a field: the palette may open over it, but the fallback never navigates away (a form being
        // filled in would be lost).
        openPalette(source, null, !typing);
    });

    if (document.documentElement.hasAttribute('data-palette')) paletteReady();
    window.addEventListener('d2:palette-ready', paletteReady, { once: true });
}
