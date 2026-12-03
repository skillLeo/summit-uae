@props([
    'context' => 'plain',     // header | footer | sheet | plain
    'variant' => 'auto',      // auto (the context decides) | one-line | two-line
    'height' => null,         // plain: the height in CSS px (one-line 32/36/40/48, two-line 40/44/48/56)
    'link' => true,           // a link to the home page of the page language
    'href' => null,           // another link target (the error pages: the home page of the URL's language)
    'priority' => false,      // the first logo on the page: fetchpriority high, not lazy
    'pictureClass' => null,   // extra class on the <picture> (the header's d2-brand__lockup)
])
{{--
    The logo (web v2, client 2026-12-03; App\Design\D2\Logo): one <picture> with WebP and PNG at 1x, 2x and 3x, the real
    width and height of the file shown (no layout shift), the alt text "Summit Legal Consultancy", a link to the home
    page of the page language. The artwork is always left to right, also on Arabic pages (dir="ltr" on the picture);
    only its position mirrors with the page.
      header  one line (A, 40, 36 once scrolled) from the window width where it fits beside the full menu in the 1440 px
              header with room to spare (Logo::oneLineFrom, measured: English and Arabic on wide windows, never Russian);
              two lines (B, 40 px on phones, 56 from 768 px; 44 once scrolled from 1024 px: header.css) below it: a media
              query on the sources and the same query in a nonce'd <style>, so nothing is swapped by script.
      footer  one line (A, 48 px, scaled down to its column where that is narrower: logo.css; letters never under 13 px);
              two lines below 360 px windows, where even that would not fit
      sheet   two lines (B, 44 px)
--}}
@php
    use App\Design\D2\Logo;
    use App\Support\SiteUrl;

    $alt = Logo::ALT;
    // [media query (null = the fallback), layout, height]
    $sources = match ($context) {
        'header' => array_values(array_filter([
            ($from = $variant === 'two-line' ? null : ($variant === 'one-line' ? 0 : Logo::oneLineFrom(app()->getLocale(), \App\Support\Blog::visible()))) !== null
                ? ['(min-width: '.$from.'px)', 'a', Logo::HEADER_A] : null,
            ['(min-width: 768px)', 'b', Logo::HEADER_B],
            [null, 'b', Logo::PHONE_B],
        ])),
        'footer' => $variant === 'two-line' ? [[null, 'b', 56]] : [['(min-width: 360px)', 'a', 48], [null, 'b', 48]],
        'sheet' => [[null, 'b', 44]],
        default => [[null, $variant === 'one-line' ? 'a' : 'b', (int) ($height ?? ($variant === 'one-line' ? 40 : 56))]],
    };
    $fallback = end($sources);
    [$fw, $fh] = Logo::size($fallback[1], $fallback[2]);
    $tag = $link ? 'a' : 'span';
@endphp
@if ($context === 'header' && ($from ?? null) !== null)
    {{-- The one-line logo's sizes, at the same width as its <source> (Logo::oneLineFrom). --}}
    <style nonce="{{ Vite::cspNonce() }}">@media (min-width: {{ $from }}px){.d2-header .d2-logo img{block-size:{{ Logo::HEADER_A }}px}.d2-header{--lockup-compact:{{ round(Logo::COMPACT_A / Logo::HEADER_A, 4) }}}}</style>
@endif
<{{ $tag }} {{ $attributes->class(['d2-logo', 'd2-logo--'.$context]) }} @if ($link) href="{{ $href ?? SiteUrl::home() }}" @endif>
    <picture @class(['d2-logo__picture', $pictureClass]) dir="ltr">
        @foreach ($sources as [$media, $layout, $h])
            @php [$w, $hh] = Logo::size($layout, $h); @endphp
            <source type="image/webp" srcset="{{ Logo::srcset($layout, $h, 'webp') }}" width="{{ $w }}" height="{{ $hh }}" @if ($media) media="{{ $media }}" @endif>
            @if ($media)
                <source type="image/png" srcset="{{ Logo::srcset($layout, $h, 'png') }}" width="{{ $w }}" height="{{ $hh }}" media="{{ $media }}">
            @endif
        @endforeach
        <img src="{{ Logo::url($fallback[1], $fallback[2]) }}" srcset="{{ Logo::srcset($fallback[1], $fallback[2], 'png') }}" width="{{ $fw }}" height="{{ $fh }}"
            alt="{{ $alt }}" lang="en" decoding="async" @if ($priority) fetchpriority="high" @else loading="lazy" @endif>
    </picture>
</{{ $tag }}>
