@props([
    'post',                 // App\Support\Blog::posts() item
    'featured' => false,    // the list's first, larger card (image beside the text from 1024 px)
    'level' => 2,           // heading level of the title
])
{{--
    A blog post card (client, 2026-12-03): the cover (16:9, when the post has one), the category, the title (the card's
    one link, stretched over the card: <x-d2.ui.card>), the excerpt and "date · reading time". Approved post copy is
    printed with Bidi::isolate; the date follows the page language (and its digits setting: App\Design\D2\Digits).
--}}
@php
    use App\Content\Cms\MediaFiles;
    use App\Design\D2\Bidi;
    use App\Design\D2\Digits;
    use App\Support\Blog;
    use App\Support\SiteUrl;

    $src = $post['cover'] !== null ? MediaFiles::url($post['cover'], $featured ? 'webp-1280' : 'webp-768') : null;
    $srcset = $post['cover'] !== null ? MediaFiles::srcset($post['cover']) : '';
    $date = Digits::localise(Blog::displayDate($post['date']));
@endphp
<x-d2.ui.card as="article" :href="SiteUrl::abs($post['path'])" :title="Bidi::isolate($post['title'])" :title-level="$level"
    {{ $attributes->class(['blog-card', 'blog-card--featured' => $featured, 'blog-card--text' => $src === null]) }}>
    @if ($src)
        <x-slot:media class="blog-card__media">
            <img src="{{ $src }}" @if ($srcset) srcset="{{ $srcset }}" sizes="{{ $featured ? '(min-width: 1024px) 50vw, 100vw' : '(min-width: 1280px) 33vw, (min-width: 768px) 50vw, 100vw' }}" @endif
                alt="{{ $post['cover_alt'] }}" width="1280" height="720" loading="{{ $featured ? 'eager' : 'lazy' }}" decoding="async">
        </x-slot:media>
    @endif
    <p class="blog-card__kicker">
        @if ($featured)<span class="blog-card__badge" @proposed>{{ d2p('blog.featured') }}</span>@endif
        @if ($post['category_name'] !== '')<span>{{ Bidi::isolate($post['category_name']) }}</span>@endif
    </p>
    @if ($post['excerpt'] !== '')
        <p class="blog-card__excerpt">{{ Bidi::isolate($post['excerpt']) }}</p>
    @endif
    <x-slot:footer class="blog-card__meta">
        <time datetime="{{ $post['date'] }}">{{ $date }}</time>
        <span aria-hidden="true">·</span>
        <span @proposed>{{ Digits::localise(trans_choice('proposed.d2.blog.minutes', $post['minutes'], ['count' => $post['minutes']])) }}</span>
    </x-slot:footer>
</x-d2.ui.card>
