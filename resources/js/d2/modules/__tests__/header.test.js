import { describe, expect, it } from 'vitest';
import { HYSTERESIS, MIN_LINKS, MIN_SCROLL, byPriority, compactThreshold, nextCompact, priorityFit, shortcut } from '../header.js';

// Lives outside modules/*.js on purpose: app.js eagerly imports every modules/*.js file.
// The header (brief §3.7, §3.8, D13, D14; the client's final changes, item 1): the compact state, the navigation fit
// and the search shortcuts.
describe('header: compact state', () => {
    it('turns compact once the masthead has lifted by its own spare height (80 - 64 = 16 px from 768 px)', () => {
        expect(compactThreshold(-16)).toBe(16);
        expect(compactThreshold(-24)).toBe(24);
        expect(compactThreshold(-8)).toBe(MIN_SCROLL); // phones: 64 → 56
        expect(nextCompact(false, 23, 24)).toBe(false);
        expect(nextCompact(false, 24, 24)).toBe(true);
    });

    it('never turns compact before 8 px of scroll (phones: no masthead lift)', () => {
        expect(MIN_SCROLL).toBe(8);
        expect(compactThreshold(0)).toBe(8);
        expect(compactThreshold(12)).toBe(8); // a positive sticky top is not a lift
        expect(compactThreshold(Number.NaN)).toBe(8); // "auto" or unreadable
        expect(nextCompact(false, 7, compactThreshold(0))).toBe(false);
        expect(nextCompact(false, 8, compactThreshold(0))).toBe(true);
    });

    it('returns to the top state only clearly above the threshold (no flicker at the edge)', () => {
        expect(HYSTERESIS).toBe(8);
        expect(nextCompact(true, 23, 24)).toBe(true);
        expect(nextCompact(true, 17, 24)).toBe(true);
        expect(nextCompact(true, 16, 24)).toBe(false);
        expect(nextCompact(true, 0, 8)).toBe(false);
        expect(nextCompact(true, 1, 8)).toBe(true); // phones: back only at the very top
    });
});

describe('header: priority+ (the owner, 2026-12-04: one row, the logo stays one line, the menu adapts)', () => {
    // Measured English links (resources/brand/header-measure.json), in importance order.
    const PRIORITY = ['practice', 'contact', 'resources', 'blog', 'about', 'cases', 'faq', 'home'];
    const widths = { home: 65, practice: 146.5, resources: 140.5, cases: 116.8, faq: 61.4, about: 89.7, contact: 103.9 };
    const items = byPriority(['home', 'practice', 'resources', 'cases', 'faq', 'about', 'contact'], PRIORITY).map((key) => ({ key, width: widths[key] }));
    const MORE = 80.2;
    const total = Object.values(widths).reduce((a, b) => a + b, 0);

    it('orders the keys by importance, unknown keys last in their own order', () => {
        expect(byPriority(['home', 'practice', 'x', 'resources', 'cases', 'faq', 'about', 'contact', 'y'], PRIORITY))
            .toEqual(['practice', 'contact', 'resources', 'about', 'cases', 'faq', 'home', 'x', 'y']);
    });

    it('shows every link, and no "More", where they all fit (1 px of rounding slack)', () => {
        expect(priorityFit(items, MORE, total)).toEqual({ shown: items.map((i) => i.key), over: [], collapsed: false });
        expect(priorityFit(items, MORE, total - 1).over).toEqual([]);
    });

    it('moves the least important links into "More" first: Home, FAQs, Case Studies, About Us, Legal Resources, Contact Us', () => {
        const fit = priorityFit(items, MORE, total - 2);
        expect(fit.collapsed).toBe(false);
        expect(fit.over.length).toBeGreaterThan(0);
        expect(fit.over).toContain('home');
        const two = priorityFit(items, MORE, widths.practice + widths.contact + MORE);
        expect(two).toEqual({ shown: ['practice', 'contact'], over: ['resources', 'about', 'cases', 'faq', 'home'], collapsed: false });
        const three = priorityFit(items, MORE, widths.practice + widths.contact + widths.resources + MORE + 10);
        expect(three.shown).toEqual(['practice', 'contact', 'resources']);
    });

    it('never skips a link to show a smaller, less important one (the order of importance holds)', () => {
        // Room for Practice Areas, Contact Us and FAQs but not Legal Resources: FAQs still waits in "More".
        const fit = priorityFit(items, MORE, widths.practice + widths.contact + widths.faq + MORE);
        expect(fit.shown).toEqual(['practice', 'contact']);
    });

    it('gives the whole menu to the menu button where fewer than two links fit', () => {
        expect(MIN_LINKS).toBe(2);
        expect(priorityFit(items, MORE, widths.practice + widths.contact + MORE - 2)).toEqual({ shown: [], over: items.map((i) => i.key), collapsed: true });
        expect(priorityFit(items, MORE, 0).collapsed).toBe(true);
    });
});

describe('header: search shortcuts (D14: no key cap, the shortcuts stay)', () => {
    const key = (init) => ({ key: '', code: '', ctrlKey: false, metaKey: false, altKey: false, shiftKey: false, repeat: false, isComposing: false, defaultPrevented: false, ...init });

    it('opens the palette on "/" unless the visitor is typing', () => {
        expect(shortcut(key({ key: '/' }), false)).toBe('shortcut-slash');
        expect(shortcut(key({ key: '/' }), true)).toBe(null);
        expect(shortcut(key({ key: '/', ctrlKey: true }), false)).toBe(null);
        expect(shortcut(key({ key: '/', altKey: true }), false)).toBe(null);
    });

    it('opens the palette on Ctrl+K and Cmd+K, also while typing, also on non-Latin layouts (physical key)', () => {
        expect(shortcut(key({ key: 'k', ctrlKey: true }), false)).toBe('shortcut-k');
        expect(shortcut(key({ key: 'K', metaKey: true }), true)).toBe('shortcut-k');
        expect(shortcut(key({ key: 'л', code: 'KeyK', ctrlKey: true }), false)).toBe('shortcut-k'); // Russian layout
        expect(shortcut(key({ key: 'ن', code: 'KeyK', metaKey: true }), false)).toBe('shortcut-k'); // Arabic layout
        expect(shortcut(key({ key: 'k', ctrlKey: true, shiftKey: true }), false)).toBe(null);
        expect(shortcut(key({ key: 'k', ctrlKey: true, altKey: true }), false)).toBe(null);
        expect(shortcut(key({ key: 'k' }), false)).toBe(null);
    });

    it('ignores repeats, IME composition and keys another handler has claimed', () => {
        expect(shortcut(key({ key: '/', repeat: true }), false)).toBe(null);
        expect(shortcut(key({ key: '/', isComposing: true }), false)).toBe(null);
        expect(shortcut(key({ key: 'k', ctrlKey: true, defaultPrevented: true }), false)).toBe(null);
        expect(shortcut(null, false)).toBe(null);
    });
});
