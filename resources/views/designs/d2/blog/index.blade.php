{{--
    The blog's list (client, 2026-12-03; App\Http\Controllers\BlogController::index): the head (breadcrumbs, the H1, the
    introduction), the category filter (links: each category is its own address, so it works without JavaScript and
    has its own canonical URL), the featured post on the first page of the whole list, the grid (3 columns from
    1280 px, 2 from 768 px, 1 on phones) and the pages. Interface text is proposed (proposed-d2/blog.php).
--}}
@extends('d2::layouts.app')

@section('content')
    @php
        use App\Design\D2\Bidi;
        use App\Design\D2\Digits;
        use App\Support\Blog;
        use App\Support\SiteUrl;
        use App\Http\Controllers\BlogController;
    @endphp
    <div class="blog">
        <x-d2.inner.head :title="$title" :crumbs="$crumbs" :intro="$category === null ? d2p('blog.intro') : null" class="blog__head" />

        <div class="container blog__body">
            @if (count($categories) > 1)
                <nav class="blog__filter" aria-label="{{ d2p('blog.filter_label') }}" @proposed>
                    <ul class="blog__chips" role="list">
                        <li><x-d2.ui.chip :href="SiteUrl::abs(Blog::indexPath())" :pressed="$category === null">{{ d2p('blog.all') }}</x-d2.ui.chip></li>
                        @foreach ($categories as $c)
                            <li><x-d2.ui.chip :href="SiteUrl::abs(BlogController::listPath(app()->getLocale(), $c['slug'], 1))" :pressed="$category !== null && $category['code'] === $c['code']" :count="Digits::localise((string) $c['count'])">{{ Bidi::isolate($c['name']) }}</x-d2.ui.chip></li>
                        @endforeach
                    </ul>
                </nav>
            @endif

            @if ($featured)
                <x-d2.blog.card :post="$featured" featured :level="2" class="blog__featured" />
            @endif

            @if ($posts !== [])
                <ul class="blog__grid" role="list">
                    @foreach ($posts as $post)
                        <li><x-d2.blog.card :post="$post" :level="$featured ? 3 : 2" /></li>
                    @endforeach
                </ul>
            @elseif (! $featured)
                <p class="blog__empty" @proposed>{{ d2p('blog.empty') }}</p>
            @endif

            @if ($pages > 1)
                <nav class="blog__pages" aria-label="{{ d2p('blog.pages') }}" @proposed>
                    <ul role="list">
                        @if ($page > 1)
                            <li><a class="blog__page blog__page--step" href="{{ $pageUrl($page - 1) }}" rel="prev">{{ d2p('blog.previous') }}</a></li>
                        @endif
                        @for ($n = 1; $n <= $pages; $n++)
                            <li><a class="blog__page" href="{{ $pageUrl($n) }}" @if ($n === $page) aria-current="page" @endif aria-label="{{ d2p('blog.page', ['page' => $n]) }}">{{ Digits::localise((string) $n) }}</a></li>
                        @endfor
                        @if ($page < $pages)
                            <li><a class="blog__page blog__page--step" href="{{ $pageUrl($page + 1) }}" rel="next">{{ d2p('blog.next') }}</a></li>
                        @endif
                    </ul>
                </nav>
            @endif
        </div>
    </div>
@endsection
