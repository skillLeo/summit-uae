<?php

// Admin: the blog's screens (App\Filament\Resources\BlogPosts, BlogCategories).
return [
    'posts' => [
        'singular' => 'blog post',
        'plural' => 'Blog posts',
        'section_post' => 'Post',
        'section_cover' => 'Cover image',
        'section_body' => 'Article',
        'slug' => 'Address (slug)',
        'slug_hint' => 'Lower-case Latin letters, digits and hyphens. The post is at /en/blog/this-address/ (the same in every language).',
        'title' => 'Title',
        'excerpt' => 'Excerpt',
        'excerpt_hint' => 'One or two sentences for the blog list, the search results and the RSS feed.',
        'body' => 'Article',
        'category' => 'Category',
        'practice_area' => 'Related practice area',
        'tags' => 'Tags',
        'tags_hint' => 'Press Enter after each tag.',
        'featured' => 'Featured on the blog list',
        'featured_hint' => 'The newest featured post opens the blog list.',
        'date' => 'Date shown',
        'date_hint' => 'Set when the post is first published. Change it only to correct it.',
        'cover_image' => 'Cover image (Media Library)',
        'cover_alt' => 'Alternative text of the cover',
        'cover_alt_hint' => 'What the image shows, for people who cannot see it. Empty: the Media Library\'s alternative text.',
        'author' => 'Author: always Summit Legal Consultancy.',
        'languages' => 'A post appears only in the languages that have its title and article.',
    ],
    'categories' => [
        'singular' => 'blog category',
        'plural' => 'Blog categories',
        'name' => 'Name',
        'description' => 'Description',
        'slug' => 'Address (slug)',
        'slug_hint' => 'Lower-case Latin letters, digits and hyphens: /en/blog/category/this-address/.',
    ],
];
