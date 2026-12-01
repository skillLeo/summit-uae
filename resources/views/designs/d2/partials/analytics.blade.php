{{--
    Google Analytics 4 (docs/briefs/design2-only-black-header-ga4.md Part C), in the <head> of d2::layouts.app and the
    root chooser: @include('d2::partials.analytics', ['pageKey' => …]).
    Printed only when App\Support\Analytics::tag() returns a measurement ID: production, a valid ID (Settings,
    Integrations, else GA4_MEASUREMENT_ID), a public page (no admin, CMS preview, error, offline or styleguide page),
    nobody signed in. Otherwise nothing at all, and the CSP stays closed to Google.

    Nothing is loaded from Google before the visitor accepts (owner, 2026-12-01). This script only defines
    window.summitGa: start() loads the Google tag (gtm.js?id=G-…, initialised on load; no gtag('config')) and stop()
    silences it (window['ga-disable-G-…']). It starts by itself only for a visitor who accepted before (first-party
    cookie summit_consent=granted, 6 months, written by resources/js/d2/modules/analytics.js). Without a choice, or
    after Reject, no request goes to Google at all.
    Once started: analytics storage is granted before the first hit; ad storage, ad user data and ad personalisation
    stay denied always, Google signals and ad personalisation signals are off and ad identifiers are redacted.
    page_location is the address without its query and #hash (only the utm_* campaign fields are kept: they are set by
    whoever wrote the link, never typed by the visitor); page_referrer likewise without its query. The ID is validated
    (^G-[A-Z0-9]{6,12}$) and escaped. window.dataLayer is local until the tag runs, and the module adds no event to it
    without consent, so nothing from before Accept is sent afterwards.
    The consent bar: d2::partials.consent; the events: resources/js/d2/modules/analytics.js.
--}}
@php $gaId = \App\Support\Analytics::tag($pageKey ?? null); @endphp
@if ($gaId !== null)
<script nonce="{{ Vite::cspNonce() }}">
window.dataLayer = window.dataLayer || [];
function gtag() { dataLayer.push(arguments); }
gtag('consent', 'default', { analytics_storage: 'denied', ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied' });
gtag('set', 'ads_data_redaction', true);
(function (campaign) {
    var clean = function (href, keep) {
        try {
            var url = new URL(href), query = new URLSearchParams();
            keep.forEach(function (key) { if (url.searchParams.has(key)) { query.set(key, url.searchParams.get(key)); } });
            query = query.toString();
            return url.origin + url.pathname + (query ? '?' + query : '');
        } catch (e) { return ''; }
    };
    gtag('set', {
        page_location: clean(location.href, campaign),
        page_referrer: clean(document.referrer, []),
        allow_google_signals: false,
        allow_ad_personalization_signals: false
    });
})(['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id']);
window.summitGa = (function (id) {
    var started = false;
    return {
        start: function () {
            window['ga-disable-' + id] = false;
            gtag('consent', 'update', { analytics_storage: 'granted' });
            if (started) { return; }
            started = true;
            gtag('js', new Date());
            var tag = document.createElement('script');
            tag.async = true;
            tag.src = 'https://www.googletagmanager.com/gtm.js?id=' + encodeURIComponent(id);
            document.head.appendChild(tag);
        },
        stop: function () { window['ga-disable-' + id] = true; }
    };
})('{{ $gaId }}');
if (/(?:^|;\s*)summit_consent=granted(?:;|$)/.test(document.cookie)) { window.summitGa.start(); }
</script>
@endif
