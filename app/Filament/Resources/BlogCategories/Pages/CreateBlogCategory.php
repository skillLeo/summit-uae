<?php

namespace App\Filament\Resources\BlogCategories\Pages;

use App\Filament\Cms\Concerns\CreatesCmsRecord;
use App\Filament\Resources\BlogCategories\BlogCategoryResource;
use Filament\Resources\Pages\CreateRecord;

class CreateBlogCategory extends CreateRecord
{
    use CreatesCmsRecord;

    protected static string $resource = BlogCategoryResource::class;
}
