<?php

namespace App\Models\Content;

use App\Models\Concerns\HasCmsFields;
use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

/** A blog category (bc-01 …): its slug (the list's ?category= filter), name and description in each language. */
final class BlogCategory extends Model
{
    use HasCmsFields;
    use HasTranslations;

    protected $table = 'blog_categories';

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    public array $translatable = ['name', 'description'];

    protected $casts = [
        'position' => 'integer',
    ];
}
