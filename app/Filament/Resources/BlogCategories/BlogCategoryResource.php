<?php

namespace App\Filament\Resources\BlogCategories;

use App\Content\Cms\Editing\Registry;
use App\Filament\Cms\CmsResource;
use App\Filament\Cms\Forms\CmsForm;
use App\Filament\Cms\Forms\Translatable;
use App\Filament\Cms\Tables\CmsTable;
use App\Filament\Resources\BlogCategories\Pages\CreateBlogCategory;
use App\Filament\Resources\BlogCategories\Pages\EditBlogCategory;
use App\Filament\Resources\BlogCategories\Pages\ListBlogCategories;
use App\Models\Content\BlogCategory;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rule;

/** Blog categories (bc-01 …): name and description per language, the address of its list, the order. */
class BlogCategoryResource extends CmsResource
{
    protected static string $screen = 'blog_categories';

    protected static ?string $model = BlogCategory::class;

    protected static ?string $slug = 'blog-categories';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFolder;

    protected static ?int $navigationSort = 36;

    protected static function labelKey(): string
    {
        return 'cms_blog.categories';
    }

    public static function getNavigationParentItem(): ?string
    {
        return (string) __('cms_blog.posts.plural');
    }

    public static function form(Schema $schema): Schema
    {
        $record = $schema->getRecord();

        return CmsForm::layout($schema, [
            Section::make()->schema([
                TextInput::make('slug')->label((string) __('cms_blog.categories.slug'))->helperText((string) __('cms_blog.categories.slug_hint'))
                    ->required()->maxLength(80)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                    ->rule(fn () => Rule::unique('blog_categories', 'slug')->ignore($record?->getKey(), 'code'))
                    ->extraInputAttributes(['dir' => 'ltr']),
                Translatable::text('name', (string) __('cms_blog.categories.name'), 60),
                Translatable::textarea('description', (string) __('cms_blog.categories.description'), 300, rows: 2),
                CmsForm::position(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return CmsTable::configure($table, [
            TextColumn::make('code')->label((string) __('cms.field.code'))->extraAttributes(['dir' => 'ltr']),
            TextColumn::make('name')->label((string) __('cms_blog.categories.name'))->state(fn (BlogCategory $record) => Registry::label($record)),
            TextColumn::make('slug')->label((string) __('cms_blog.categories.slug'))->extraAttributes(['dir' => 'ltr']),
        ], exportName: 'blog-categories', reorderable: true);
    }

    public static function newRecordAttributes(array $data): array
    {
        $max = 0;
        foreach (BlogCategory::withTrashed()->pluck('code') as $code) {
            if (preg_match('/^bc-(\d+)$/', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        return ['code' => sprintf('bc-%02d', $max + 1)];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBlogCategories::route('/'),
            'create' => CreateBlogCategory::route('/create'),
            'edit' => EditBlogCategory::route('/{record}/edit'),
        ];
    }
}
