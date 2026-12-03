<?php

namespace App\Models\Content;

use App\Content\Cms\Status;
use App\Models\Concerns\HasCmsFields;
use App\Support\Blog;
use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

/**
 * A blog post (client, 2026-12-03; App\Support\Blog): written in the admin, never imported. code BP001 …; one slug for
 * every language; title, excerpt, body (rich text), cover_alt, tags (a list per language), seo_title and
 * meta_description are {en, ar, ru}. A post exists in a language that has its title and body. The author is always the
 * organisation. date: the date shown (set on the first publish when empty).
 */
final class BlogPost extends Model
{
    use HasCmsFields;
    use HasTranslations;

    protected $table = 'blog_posts';

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    public array $translatable = ['title', 'excerpt', 'body', 'cover_alt', 'tags', 'seo_title', 'meta_description'];

    protected $casts = [
        'featured' => 'boolean',
    ];

    /** The date shown is set when the post is first published (an editor may change it afterwards). */
    protected static function booted(): void
    {
        self::saving(function (self $post): void {
            if ($post->getAttribute('status') === Status::PUBLISHED && blank($post->getRawOriginal('date')) && blank($post->getAttributes()['date'] ?? null)) {
                $post->setRawAttributes(['date' => now(Blog::TIMEZONE)->toDateString()] + $post->getAttributes());
            }
        });
    }
}
