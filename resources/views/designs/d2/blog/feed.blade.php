{!! '<'.'?xml version="1.0" encoding="UTF-8"?'.'>' !!}
{{-- RSS 2.0 of a language's blog posts (App\Http\Controllers\BlogController::feed()): canonical addresses, the date, the
     summary and the category; the author is the organisation. The XML declaration must stay the first bytes. --}}
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
    <channel>
        <title>{{ d2p('blog.title') }} | {{ ui('brand.name') }}</title>
        <link>{{ \App\Support\SiteUrl::canonical(\App\Support\Blog::indexPath()) }}</link>
        <atom:link href="{{ \App\Support\SiteUrl::canonical(\App\Support\Blog::indexPath().'feed.xml') }}" rel="self" type="application/rss+xml"/>
        <description>{{ d2p('blog.intro') }}</description>
        <language>{{ config("summit.locales.{$locale}.hreflang", $locale) }}</language>
@if ($posts !== [])
        <lastBuildDate>{{ \Illuminate\Support\Carbon::parse(max(array_column($posts, 'modified')))->toRfc2822String() }}</lastBuildDate>
@endif
@foreach ($posts as $post)
        <item>
            <title>{{ $post['title'] }}</title>
            <link>{{ \App\Support\SiteUrl::canonical($post['path']) }}</link>
            <guid isPermaLink="true">{{ \App\Support\SiteUrl::canonical($post['path']) }}</guid>
            <pubDate>{{ \Illuminate\Support\Carbon::parse($post['date'], \App\Support\Blog::TIMEZONE)->toRfc2822String() }}</pubDate>
@if ($post['excerpt'] !== '')
            <description>{{ $post['excerpt'] }}</description>
@endif
@if ($post['category_name'] !== '')
            <category>{{ $post['category_name'] }}</category>
@endif
        </item>
@endforeach
    </channel>
</rss>
