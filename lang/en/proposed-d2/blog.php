<?php

/*
| Design 2 blog (client, 2026-12-03; App\Support\Blog, designs/d2/blog/*): interface text the DOCX files do not cover.
| PROPOSED COPY, needs client approval in EN/AR/RU (docs/proposed-copy.md). Read as d2p('blog.<key>'). The posts
| themselves are written in the admin (pending approval until the client approves each one); the author is always
| the organisation (ui('brand.name')).
*/

return [
    // Header and menu link, the list's H1 and breadcrumb.
    'nav' => 'Blog',
    'title' => 'Blog',
    // Under the H1 of the list, and its meta description.
    'intro' => 'Articles on legal matters in the United Arab Emirates by Summit Legal Consultancy.',
    // The list's title on page 2 and after (SEO title): "Blog, page 2".
    'page_title' => ':title, page :page',
    // The featured post's label.
    'featured' => 'Featured',
    // Category filter: its name (screen readers) and the first chip.
    'filter_label' => 'Filter by category',
    'all' => 'All',
    'empty' => 'There are no articles in this category yet.',
    // Reading time, e.g. "5 min read".
    'minutes' => ':count min read|:count min read',
    'published' => 'Published :date',
    'updated' => 'Updated :date',
    'by' => 'By :name',
    'tags' => 'Tags',
    'practice_area' => 'Related practice area',
    'related' => 'Related articles',
    // Share links at the end of a post.
    'share' => 'Share this article',
    'share_on' => 'Share on :network',
    'email' => 'Email',
    'copy_link' => 'Copy link',
    'link_copied' => 'Link copied',
    // The WhatsApp call to action at the end of a post (its button is the approved ui('cta.whatsapp')).
    'cta_heading' => 'Discuss your matter with Summit',
    'cta_text' => 'Send us your question on WhatsApp in Arabic, English or Russian.',
    // Pagination.
    'pages' => 'Pages',
    'previous' => 'Previous page',
    'next' => 'Next page',
    'page' => 'Page :page',
    // RSS: the feed link's name and the feed's description.
    'feed' => 'Blog RSS feed',
];
