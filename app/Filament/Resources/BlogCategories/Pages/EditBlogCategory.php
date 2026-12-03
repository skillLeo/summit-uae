<?php

namespace App\Filament\Resources\BlogCategories\Pages;

use App\Filament\Cms\Concerns\EditsCmsRecord;
use App\Filament\Resources\BlogCategories\BlogCategoryResource;
use Filament\Resources\Pages\EditRecord;

class EditBlogCategory extends EditRecord
{
    use EditsCmsRecord;

    protected static string $resource = BlogCategoryResource::class;
}
