{{--
    A blog post (client, 2026-12-03; App\Http\Controllers\BlogController::post): one <article>. Head: breadcrumbs, the
    H1, "By Summit Legal Consultancy · date · reading time" (the author is always the organisation), the category; the
    cover image (when the post has one) with its alternative text in the page language; the text in the 720 px reading
    column (rich text, cleaned with HTMLPurifier: App\Content\Cms\Editing\RichText); the tags and the related practice
    area; the share links (WhatsApp, LinkedIn, X, e-mail: plain links that open the network's own share page, never a
    tracking script; copy link with JavaScript); the WhatsApp call to action (the approved WhatsApp button and message);
    the related posts. Arabic is RTL with the page.
--}}
@extends('d2::layouts.app')

@section('content')
    @php
        use App\Content\Cms\MediaFiles;
        use App\Design\D2\Bidi;
        use App\Design\D2\Digits;
        use App\Support\Blog;
        use App\Support\SiteUrl;

        $url = SiteUrl::canonical($post['path']);
        $src = $post['cover'] !== null ? MediaFiles::url($post['cover'], 'webp-1280') : null;
        $srcset = $post['cover'] !== null ? MediaFiles::srcset($post['cover']) : '';
        $share = [
            'WhatsApp' => 'https://wa.me/?text='.rawurlencode($post['title'].' '.$url),
            'LinkedIn' => 'https://www.linkedin.com/sharing/share-offsite/?url='.rawurlencode($url),
            'X' => 'https://x.com/intent/post?url='.rawurlencode($url).'&text='.rawurlencode($post['title']),
        ];
        $service = $post['practice_area'] !== null ? content()->service($post['practice_area']) : null;
    @endphp
    <x-d2.inner.progress target="post-text" />

    <article class="post" aria-labelledby="page-title">
        <x-d2.inner.head :title="$post['title']" :crumbs="$crumbs" size="document" class="post__head">
            <x-slot:meta>
                <p class="post__meta">
                    <span>{{ d2p('blog.by', ['name' => ui('brand.name')]) }}</span>
                    <span aria-hidden="true">·</span>
                    <time datetime="{{ $post['date'] }}">{{ Digits::localise(Blog::displayDate($post['date'])) }}</time>
                    <span aria-hidden="true">·</span>
                    <span @proposed>{{ Digits::localise(trans_choice('proposed.d2.blog.minutes', $post['minutes'], ['count' => $post['minutes']])) }}</span>
                    @if ($post['category_name'] !== '')
                        <span aria-hidden="true">·</span>
                        <a class="post__category" href="{{ SiteUrl::abs(\App\Http\Controllers\BlogController::listPath(app()->getLocale(), $post['category_slug'], 1)) }}">{{ Bidi::isolate($post['category_name']) }}</a>
                    @endif
                </p>
                @if ($post['excerpt'] !== '')
                    <p class="post__lead">{{ Bidi::isolate($post['excerpt']) }}</p>
                @endif
            </x-slot:meta>
        </x-d2.inner.head>

        <div class="container post__body">
            @if ($src)
                <figure class="post__cover">
                    <img src="{{ $src }}" @if ($srcset) srcset="{{ $srcset }}" sizes="(min-width: 1024px) 960px, 100vw" @endif
                        alt="{{ $post['cover_alt'] }}" width="1280" height="720" fetchpriority="high" decoding="async">
                </figure>
            @endif

            <div class="post__column" id="post-text">
                <div class="post__text prose-rich">{!! Digits::page($post['body']) !!}</div>

                @if ($post['tags'] !== [] || $service !== null)
                    <dl class="post__facts">
                        @if ($post['tags'] !== [])
                            <div><dt @proposed>{{ d2p('blog.tags') }}</dt><dd><ul class="post__tags" role="list">@foreach ($post['tags'] as $tag)<li>{{ Bidi::isolate($tag) }}</li>@endforeach</ul></dd></div>
                        @endif
                        @if ($service !== null)
                            <div><dt @proposed>{{ d2p('blog.practice_area') }}</dt><dd><a href="{{ SiteUrl::abs(SiteUrl::servicePath($post['practice_area'])) }}">{{ Bidi::isolate($service['title'] ?? '') }}</a></dd></div>
                        @endif
                    </dl>
                @endif

                <section class="post__share" aria-labelledby="post-share" x-data="d2Share" data-url="{{ $url }}" data-copied="{{ d2p('blog.link_copied') }}">
                    <h2 class="post__share-title" id="post-share" @proposed>{{ d2p('blog.share') }}</h2>
                    <ul class="post__share-list" role="list">
                        @foreach ($share as $network => $href)
                            <li><a class="post__share-link" href="{{ $href }}" target="_blank" rel="noopener noreferrer" aria-label="{{ d2p('blog.share_on', ['network' => $network]) }}">{{ $network }}</a></li>
                        @endforeach
                        <li><a class="post__share-link" href="mailto:?subject={{ rawurlencode($post['title']) }}&amp;body={{ rawurlencode($url) }}">{{ d2p('blog.email') }}</a></li>
                        <li class="post__share-copy" hidden x-bind:hidden="cannotCopy"><button type="button" class="post__share-link" x-on:click="copy">{{ d2p('blog.copy_link') }}</button></li>
                    </ul>
                </section>

                <section class="post__cta" aria-labelledby="post-cta">
                    <h2 class="post__cta-title" id="post-cta" @proposed>{{ d2p('blog.cta_heading') }}</h2>
                    <p class="post__cta-text" @proposed>{{ d2p('blog.cta_text') }}</p>
                    <x-d2.ui.button variant="whatsapp" size="52" :href="setting('whatsapp_url')">{{ ui('cta.whatsapp') }}</x-d2.ui.button>
                </section>
            </div>
        </div>

        @if ($related !== [])
            <section class="container post__related" aria-labelledby="post-related">
                <h2 id="post-related" @proposed>{{ d2p('blog.related') }}</h2>
                <ul class="blog__grid" role="list">
                    @foreach ($related as $item)
                        <li><x-d2.blog.card :post="$item" :level="3" /></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </article>
@endsection
