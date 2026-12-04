@props([
    'current' => null,      // $navCurrent: home | practice | resources | cases | faq | about | contact
    'pageKey' => null,      // the layout's $pageKey ('error' points the language links at each home page)
    'idPrefix' => 'd2',     // id namespace: the styleguide renders several headers on one page
    'demo' => null,         // styleguide only (static, not sticky, no Alpine): top | scrolled | more | mega | lang | collapsed
    'preview' => null,      // styleguide only: the service previewed in the open mega menu (demo="mega")
])
{{--
    The header (brief §3.7, §3.8, D06, D13; the client's final changes, item 1, 2026-11-25; the owner, 2026-12-04: one
    row, the logo stays one line, the menu adapts): black, and it holds only the logo, the main navigation and the
    language menu. No button, no search, no WhatsApp, no subtitle under the name.

    One row at every width and zoom: 80 px at the top of the page from 768 px (64 on phones), sticky, 64 px once
    scrolled (56 on phones), by scrolling itself: no animated height, no layout shift.
      start   the one-line logo (<x-d2.logo context="header">: 40 px; on phones as large as the bar allows; two lines only
              under 384 px windows), the same size at the top and scrolled.
      nav     from 768 px, the approved labels in the DOCX order (Home first), never shortened, never on a second row.
              Where they do not all fit, the least important move into "More" (priority+: config summit.nav_priority;
              App\Design\D2\HeaderFit), a dropdown at the end of the row with the same links in the same order; fewer
              than two left, the whole menu becomes the menu button. The server writes the answer for every width as
              container queries before the first paint (the measured labels); modules/header.js measures again once
              the fonts are in (.is-fitted) and keeps it right at every width. Practice Areas opens the mega menu.
      tools   the language menu (from 768 px; on phones it is in the menu sheet) and the menu button (phones, and
              wherever the links collapse).
    Colours (header.css): #0B0B0C, a 1 px #27272A line, labels #E4E4E7, the current page and hover #FFFFFF with the
    current page's 2 px gold bar, muted controls #A1A1AA, the light gold focus ring.

    Without JavaScript every control is a plain link: Practice Areas → P02, "More" and the menu button → the footer
    navigation, the language menu → the footer's language list. "/" and Ctrl/Cmd+K still open the search palette
    (header.js; the header keeps data-search-url as the no-palette target).
--}}
@php
    use App\Design\D2\Shell;
    use App\Support\SiteUrl;

    $locale = app()->getLocale();
    $route = request()->route();
    // Unmatched URLs (the 404 page) have no route: their language links go to each home page (Shell).
    $pageKey ??= $route === null ? 'error' : null;
    $serviceSlug = $route?->parameter('service');
    $currentService = is_string($serviceSlug) ? (array_search($serviceSlug, config('summit.services'), true) ?: null) : null;
    $static = $demo !== null;

    // The seven approved navigation labels, in the DOCX order (01_Homepage: "the next seven labels form the
    // desktop and mobile navigation; keep the same order"). H-L001 … H-L007: the CMS menu "primary".
    $nav = Shell::nav('primary');
    // aria-current: "page" on the page itself, "true" on its sub-pages (a service page under Practice Areas).
    $currentAttr = fn (string $key) => $current === $key ? ($key === 'practice' && $currentService ? 'true' : 'page') : null;

    $searchUrl = SiteUrl::page('P03');
    // No-JS targets: the site footer (rendered once per page by the layout).
    $footerNav = 'd2-footer-nav';
    // Styleguide specimens: the state they show ("more": the three most important links in the row, the others in "More").
    $over = $demo === 'more' ? array_slice(\App\Design\D2\HeaderFit::priority(array_column($nav, 'key')), 3) : [];
    $moreId = $idPrefix.'-more';
@endphp
<header {{ $attributes->class([
        'd2-header',
        'd2-header--demo' => $static,
        'is-fitted' => $static,
        'is-scrolled' => $demo === 'scrolled',
        'has-more' => $over !== [],
        'is-nav-collapsed' => $demo === 'collapsed',
    ]) }}
    @unless ($static) data-d2-header @endunless
    data-search-url="{{ $searchUrl }}">
    <div class="d2-header__mast">
        <div class="container d2-header__bar">
            <div class="d2-header__start">
                {{-- The one-line logo (<x-d2.logo>; two lines only on the narrowest phones). --}}
                <x-d2.logo context="header" class="d2-brand" picture-class="d2-brand__lockup" :priority="true" :aria-current="$current === 'home' ? 'page' : null" />
            </div>

            <nav class="d2-nav" aria-label="{{ proposed('nav.main') }}">
                <ul class="d2-nav__list" data-nav-priority="{{ implode(' ', \App\Design\D2\HeaderFit::priority(array_column($nav, 'key'))) }}">
                    @foreach ($nav as $item)
                        @if ($item['mega'])
                            <x-d2.shell.megamenu
                                :label="$item['label']"
                                :href="$item['href']"
                                :current="$currentAttr('practice')"
                                :current-service="$currentService"
                                :id-prefix="$idPrefix"
                                :open="$demo === 'mega'"
                                :preview="$preview"
                                data-nav-key="{{ $item['key'] }}" />
                        @else
                            <li @class(['d2-nav__item', 'is-over' => in_array($item['key'], $over, true)]) data-nav-key="{{ $item['key'] }}">
                                <a class="d2-nav__link" href="{{ $item['href'] }}" @if ($currentAttr($item['key'])) aria-current="{{ $currentAttr($item['key']) }}" @endif>{{ $item['label'] }}</a>
                            </li>
                        @endif
                    @endforeach
                    {{-- "More" (priority+): the links that do not fit, in their order. A popover like the language menu's
                         (components/langmenu.js, d2Moremenu); without JavaScript a link to the footer navigation. --}}
                    <li class="d2-nav__item d2-nav__more"
                        @unless ($static)
                            x-data="d2Moremenu"
                            x-on:click.outside="onOutside"
                            x-on:focusout="onFocusOut"
                            x-on:keydown.escape.window="onEscape"
                        @endunless>
                        <a class="d2-nav__link d2-nav__more-toggle" href="#{{ $footerNav }}"
                            @unless ($static)
                                x-ref="toggle"
                                x-bind:role="toggleRole"
                                x-bind:aria-expanded="expanded"
                                x-bind:aria-controls="panelId"
                                x-on:click="onToggleClick"
                                x-on:keydown="onToggleKey"
                            @endunless><span @proposed>{{ d2p('shell.nav_more') }}</span><x-d2.ui.icon name="chevron-down" size="16" class="d2-nav__chev" /></a>
                        <div class="popover d2-more__panel" id="{{ $moreId }}" data-overlay @unless ($static) hidden x-ref="panel" x-bind:hidden="closed" @endunless>
                            <ul class="popover__list" @unless ($static) x-on:keydown="onListKey" @endunless>
                                @foreach ($nav as $item)
                                    @php $currentKey = $item['mega'] ? 'practice' : $item['key']; @endphp
                                    <li @class(['d2-more__item', 'is-over' => in_array($item['key'], $over, true)]) data-more-key="{{ $item['key'] }}">
                                        <a class="popover__option" href="{{ $item['href'] }}" @if ($currentAttr($currentKey)) aria-current="{{ $currentAttr($currentKey) }}" @endif>{{ $item['label'] }}</a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </li>
                </ul>
            </nav>

            <div class="d2-header__tools">
                <x-d2.shell.langmenu class="d2-header__lang" :links="Shell::languageLinks($pageKey)" :id-prefix="$idPrefix" :open="$demo === 'lang'" />

                <x-d2.ui.icon-button class="d2-header__menu d2-header__menu--end" icon="menu" variant="night" :label="ui('a11y.open_menu')"
                    size="44" href="#{{ $footerNav }}" data-sheet-open="menu" tip="none" />
            </div>
        </div>
    </div>
</header>
@php $fit = $static ? null : \App\Design\D2\HeaderFit::css(app()->getLocale(), $nav); @endphp
@if ($fit)
    {{-- Before the first paint: which links show at every header width (App\Design\D2\HeaderFit, measured), so the
         page never changes when header.js measures again (.is-fitted). --}}
    <style nonce="{{ Vite::cspNonce() }}">{!! $fit !!}</style>
@endif
@unless ($static)
    {{-- D48: the 6 % ink scrim under the open mega menu (header.css shows it with :has(); a click on it closes the
         menu, as any click outside). Outside the header, which contains its fixed descendants. --}}
    <div class="d2-scrim" aria-hidden="true"></div>
@endunless
