<?php

namespace App\Filament\Resources\BlogPosts\Pages;

use App\Filament\Cms\Concerns\EditsCmsRecord;
use App\Filament\Resources\BlogPosts\BlogPostResource;
use Filament\Resources\Pages\EditRecord;

class EditBlogPost extends EditRecord
{
    use EditsCmsRecord;

    protected static string $resource = BlogPostResource::class;
}
