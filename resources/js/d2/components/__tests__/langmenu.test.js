import { describe, expect, it } from 'vitest';
import { SCROLL_CLOSE, scrolledAway } from '../langmenu.js';

describe('header menus close when the page scrolls away', () => {
    it('stays open for a nudge, closes past the threshold either way', () => {
        expect(SCROLL_CLOSE).toBe(24);
        expect(scrolledAway(0, 0)).toBe(false);
        expect(scrolledAway(100, 124)).toBe(false);
        expect(scrolledAway(100, 125)).toBe(true);
        expect(scrolledAway(300, 200)).toBe(true);
    });
});
