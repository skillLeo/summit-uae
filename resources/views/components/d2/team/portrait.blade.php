@props([
    'member',                 // content()->teamMembers() record (code, name, alt, portrait …)
    'sizes' => '(min-width: 1280px) 410px, (min-width: 1024px) 31vw, (min-width: 768px) 240px, 85vw',
    'eager' => false,         // true only when the portrait is in the first viewport
])
{{--
    <x-d2.team.portrait :member="$member" />
    The 4:5 portrait of a team member (Design 2.1 D42, D43; the About DOCX: "Use a 4:5 portrait crop with the face
    intact", "Keep styling and image proportions consistent"). Every frame is 4:5 wherever it is drawn (cards, rows,
    the About head tiles). AVIF and WebP at 480 and 800 px from public/images/d2/team/ (scripts/d2/portraits.mjs),
    explicit width/height (no layout shift), lazy, object-fit cover. The alt text is the member's approved `alt`.
    One eye line (D42): config('design.d2.team') holds each photo's focal point (the midpoint between the pupils);
    App\Design\D2\Portraits turns it into custom properties (printed once per page in a nonce'd <style>) that place
    the photo so the eyes of every portrait sit on the same line (components/profile.css). The admin sets the focal
    point per photo in Phase 4.
    Photo pending (D43; the owner, 2026-12-04): while the member's photo_pending flag is on (Ms Sarah Zaki) or a file is
    missing, a panel of the same 4:5 size on dark shows a profile icon in gold line: a generic head-and-shoulders
    silhouette (hair to the shoulders, a jacket's lapels), no face, never a photo or a likeness. Drawn so its eye level
    sits on the portraits' shared eye line (config design.d2.team.eye_line) at the photos' head size. It is the
    member's picture until the photo comes: role="img", named with the member's approved name. Never mirrored in RTL.
    Uploaded photo (Phase 4, brief §8.9): a photo uploaded in the admin's Team screen (media collection "photo", custom
    property source = upload; App\Content\Cms\MediaFiles::teamPhoto()) replaces the static files: its AVIF and WebP
    conversions (4:5, 480 … 1600 px, never upscaled) are printed instead. Without an upload the output is unchanged
    (the directives of that branch start at column 0, so they print no whitespace).
--}}
@php
    use App\Design\D2\Portraits;
    use Illuminate\Support\Facades\Vite;

    $code = (string) ($member['code'] ?? '');
    $slug = is_string($member['portrait'] ?? null) ? basename($member['portrait']) : '';
    $file = fn (int $width, string $ext) => "images/d2/team/{$slug}-{$width}.{$ext}";
    $upload = \App\Content\Cms\MediaFiles::teamPhoto($code);
    $hasFiles = $upload !== null || ($slug !== '' && is_file(public_path($file(480, 'webp'))) && is_file(public_path($file(800, 'webp'))));
    $hasPortrait = $hasFiles && ! Portraits::pending($code);
    $name = trim((string) ($member['name'] ?? ''));
    $alt = trim((string) ($member['alt'] ?? '')) ?: $name;
    // The icon is drawn in a 480 × 600 box with its eye level at 35 % (y 210); it moves with the shared eye line.
    $eyeShift = round((Portraits::eyeLine() - 0.35) * 600, 2);
    $css = $hasPortrait ? Portraits::css() : '';
@endphp
@if ($css !== '')
    @once
        <style nonce="{{ Vite::cspNonce() }}" data-portraits>{!! $css !!}</style>
    @endonce
@endif
<div {{ $attributes->class(['portrait', 'portrait--photo' => $hasPortrait, 'portrait--pending' => ! $hasPortrait]) }} data-member="{{ $code }}"
    @unless ($hasPortrait) data-photo-pending="true" @endunless>
    @if ($hasPortrait)
@if ($upload !== null)
        <picture>
            <source type="image/avif" srcset="{{ \App\Content\Cms\MediaFiles::mediaSrcset($upload, 'avif') }}" sizes="{{ $sizes }}">
            <img class="portrait__img" src="{{ \App\Content\Cms\MediaFiles::mediaUrl($upload, 'webp-480') }}" srcset="{{ \App\Content\Cms\MediaFiles::mediaSrcset($upload, 'webp') }}"
                sizes="{{ $sizes }}" width="480" height="600" alt="{{ $alt }}"
                @if ($eager) fetchpriority="high" @else loading="lazy" @endif decoding="async">
        </picture>
@else
        <picture>
            <source type="image/avif" srcset="/{{ $file(480, 'avif') }} 480w, /{{ $file(800, 'avif') }} 800w" sizes="{{ $sizes }}">
            <img class="portrait__img" src="/{{ $file(480, 'webp') }}" srcset="/{{ $file(480, 'webp') }} 480w, /{{ $file(800, 'webp') }} 800w"
                sizes="{{ $sizes }}" width="480" height="600" alt="{{ $alt }}"
                @if ($eager) fetchpriority="high" @else loading="lazy" @endif decoding="async">
        </picture>
@endif
    @else
        <div class="portrait__panel">
            <svg class="portrait__avatar" viewBox="0 0 480 600" preserveAspectRatio="xMidYMid slice" role="img" aria-label="{{ $name }}" focusable="false">
                <g transform="translate(0 {{ $eyeShift }}) translate(240 210) scale(1.3) translate(-240 -210)" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                    <path class="portrait__avatar-tint" stroke="none" d="M30 640C34 490 92 424 176 400C202 392 218 370 222 340L258 340C262 370 278 392 304 400C388 424 446 490 450 640ZM186 214C186 262 208 296 240 298C272 296 294 258 294 206C296 178 282 156 262 142C226 156 196 180 186 214Z"/>
                    <path class="portrait__avatar-hair" fill-rule="evenodd" stroke="none" d="M218 300C208 322 198 336 184 346C164 330 152 292 154 240C156 160 192 116 240 116C288 116 324 160 326 240C328 292 316 330 296 346C282 336 272 322 262 300ZM186 214C186 262 208 296 240 298C272 296 294 258 294 206C296 178 282 156 262 142C226 156 196 180 186 214Z"/>
                    <path d="M218 300C208 322 198 336 184 346C164 330 152 292 154 240C156 160 192 116 240 116C288 116 324 160 326 240C328 292 316 330 296 346C282 336 272 322 262 300"/>
                    <path d="M186 214C186 262 208 296 240 298C272 296 294 258 294 206C296 178 282 156 262 142C226 156 196 180 186 214"/>
                    <path d="M224 294L222 340M256 294L258 340"/>
                    <path d="M30 640C34 490 92 424 176 400C202 392 218 370 222 340M450 640C446 490 388 424 304 400C278 392 262 370 258 340"/>
                    <path d="M222 346C226 370 232 380 240 382C248 380 254 370 258 346"/>
                    <path d="M176 400C200 444 222 486 240 520C258 486 280 444 304 400"/>
                </g>
            </svg>
        </div>
    @endif
</div>
