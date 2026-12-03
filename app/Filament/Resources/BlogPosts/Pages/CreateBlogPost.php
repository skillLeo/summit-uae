<?php

namespace App\Filament\Resources\BlogPosts\Pages;

use App\Filament\Cms\Concerns\CreatesCmsRecord;
use App\Filament\Resources\BlogPosts\BlogPostResource;
use Filament\Resources\Pages\CreateRecord;

class CreateBlogPost extends CreateRecord
{
    use CreatesCmsRecord;

    protected static string $resource = BlogPostResource::class;
}
