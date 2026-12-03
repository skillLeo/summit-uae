/**
 * Inner-page kit Alpine components (resources/views/components/d2/inner/*, designs/d2/inner/legal.blade.php).
 *
 * d2InnerPrint   the "Print this page" button of long reading pages. Its wrapper is not drawn without
 *                JavaScript; under html.js its row is reserved from the first paint (visibility: hidden,
 *                legal.css) and this component reveals it with .is-ready (x-bind:class="readyClass"), so
 *                the button never appears where it cannot work and the head never changes height.
 *                Printing uses the page's own print stylesheet (legal.css).
 * d2Share        a blog post's "Copy link" (designs/d2/blog/post.blade.php): shown only with JavaScript and a
 *                clipboard; copies the post's canonical address (data-url) and says so in a toast (data-copied).
 */
import { toast } from '../lib/toast.js';

export default (Alpine) => {
    Alpine.data('d2Share', () => ({
        cannotCopy: !(navigator.clipboard && window.isSecureContext),

        async copy() {
            try {
                await navigator.clipboard.writeText(this.$root.dataset.url || window.location.href);
                if (this.$root.dataset.copied) toast(this.$root.dataset.copied, { tone: 'success' });
            } catch {
                /* the visitor can still copy the address bar */
            }
        },
    }));

    Alpine.data('d2InnerPrint', () => ({
        isHidden: typeof window.print !== 'function',

        get readyClass() {
            return this.isHidden ? '' : 'is-ready';
        },

        print() {
            window.print();
        },
    }));
};
