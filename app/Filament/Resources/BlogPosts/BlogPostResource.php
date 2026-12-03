<?php

namespace App\Filament\Resources\BlogPosts;

use App\Content\Cms\Editing\Registry;
use App\Content\Cms\Editing\RichText;
use App\Filament\Cms\CmsResource;
use App\Filament\Cms\Forms\CmsForm;
use App\Filament\Cms\Forms\MediaPicker;
use App\Filament\Cms\Forms\Translatable;
use App\Filament\Cms\Tables\CmsTable;
use App\Filament\Resources\BlogPosts\Pages\CreateBlogPost;
use App\Filament\Resources\BlogPosts\Pages\EditBlogPost;
use App\Filament\Resources\BlogPosts\Pages\ListBlogPosts;
use App\Models\Content\BlogCategory;
use App\Models\Content\BlogPost;
use App\Models\Content\Service;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Blog posts (client, 2026-12-03; App\Support\Blog): title, slug, excerpt, cover image with its alternative text per
 * language, the article (rich text), category, tags, related practice area, SEO title and description, social image;
 * draft, publish, schedule and revisions come with the CMS (CmsForm::layout, EditsCmsRecord, Publisher). The author is
 * always the organisation: there is no author field. New posts are BP002, BP003 …; their copy is pending approval.
 */
class BlogPostResource extends CmsResource
{
    protected static string $screen = 'blog_posts';

    protected static ?string $model = BlogPost::class;

    protected static ?string $slug = 'blog-posts';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static ?int $navigationSort = 35;

    protected static function labelKey(): string
    {
        return 'cms_blog.posts';
    }

    public static function form(Schema $schema): Schema
    {
        $record = $schema->getRecord();

        return CmsForm::layout($schema, [
            Section::make((string) __('cms_blog.posts.section_post'))->schema([
                Text::make((string) __('cms_blog.posts.languages').' '.(string) __('cms_blog.posts.author'))->color('gray')->size('sm'),
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    TextInput::make('slug')->label((string) __('cms_blog.posts.slug'))->helperText((string) __('cms_blog.posts.slug_hint'))
                        ->required()->maxLength(120)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')->notIn(['page', 'category', 'feed'])
                        ->rule(fn () => Rule::unique('blog_posts', 'slug')->ignore($record?->getKey(), 'code'))
                        ->extraInputAttributes(['dir' => 'ltr']),
                    DatePicker::make('date')->label((string) __('cms_blog.posts.date'))->helperText((string) __('cms_blog.posts.date_hint'))->native(false),
                    Select::make('category')->label((string) __('cms_blog.posts.category'))
                        ->options(fn () => BlogCategory::query()->orderBy('position')->get()->mapWithKeys(fn ($c) => [$c->code => Registry::label($c)])->all()),
                    Select::make('practice_area')->label((string) __('cms_blog.posts.practice_area'))
                        ->options(fn () => Service::query()->published()->orderBy('position')->get()->mapWithKeys(fn ($s) => [$s->code => Registry::label($s)])->all()),
                ]),
                Toggle::make('featured')->label((string) __('cms_blog.posts.featured'))->helperText((string) __('cms_blog.posts.featured_hint')),
                Translatable::text('title', (string) __('cms_blog.posts.title'), 160),
                Translatable::textarea('excerpt', (string) __('cms_blog.posts.excerpt'), 300, rows: 2),
                Translatable::make('tags', fn (string $locale) => TagsInput::make($locale)->helperText((string) __('cms_blog.posts.tags_hint'))->reorderable(), (string) __('cms_blog.posts.tags')),
            ]),
            Section::make((string) __('cms_blog.posts.section_cover'))->schema([
                MediaPicker::make('cover_image')->label((string) __('cms_blog.posts.cover_image')),
                Translatable::make('cover_alt', fn (string $locale) => TextInput::make($locale)->helperText((string) __('cms_blog.posts.cover_alt_hint')), (string) __('cms_blog.posts.cover_alt'), 200),
            ])->collapsible(),
            Section::make((string) __('cms_blog.posts.section_body'))->schema([
                Translatable::rich('body', (string) __('cms_blog.posts.body')),
            ]),
            CmsForm::seo(),
        ]);
    }

    /** The article is cleaned on save (and again on render); an empty language stays empty. */
    public static function fromFormState(Model $record, array $data): array
    {
        if (isset($data['body']) && is_array($data['body'])) {
            $data['body'] = array_map(fn ($html) => is_string($html) && trim(strip_tags($html)) !== '' ? RichText::clean($html) : null, $data['body']);
        }
        if (isset($data['tags']) && is_array($data['tags'])) {
            $data['tags'] = array_map(fn ($tags) => is_array($tags) && $tags !== [] ? array_values(array_unique(array_filter(array_map('trim', $tags)))) : null, $data['tags']);
        }

        return $data;
    }

    public static function table(Table $table): Table
    {
        return CmsTable::configure($table, [
            TextColumn::make('code')->label((string) __('cms.field.code'))->sortable()->extraAttributes(['dir' => 'ltr']),
            TextColumn::make('title')->label((string) __('cms_blog.posts.title'))
                ->state(fn (BlogPost $record) => Registry::label($record))
                ->description(fn (BlogPost $record) => '/blog/'.$record->slug.'/')
                ->wrap()
                ->searchable(query: fn ($query, string $search) => $query->where(fn ($q) => $q->where('title', 'like', "%{$search}%")->orWhere('slug', 'like', "%{$search}%"))),
            TextColumn::make('category')->label((string) __('cms_blog.posts.category'))
                ->formatStateUsing(fn (?string $state) => $state ? Registry::label(BlogCategory::query()->find($state) ?? new BlogCategory(['code' => $state])) : null)
                ->toggleable(),
            TextColumn::make('date')->label((string) __('cms_blog.posts.date'))->date()->sortable()->toggleable(),
        ], [
            SelectFilter::make('category')->label((string) __('cms_blog.posts.category'))
                ->options(fn () => BlogCategory::query()->orderBy('position')->get()->mapWithKeys(fn ($c) => [$c->code => Registry::label($c)])->all()),
        ], exportName: 'blog-posts');
    }

    /** The next free key (BP002, BP003 …). */
    public static function newRecordAttributes(array $data): array
    {
        $max = 0;
        foreach (BlogPost::withTrashed()->pluck('code') as $code) {
            if (preg_match('/^BP(\d+)$/', (string) $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        return ['code' => sprintf('BP%03d', $max + 1)];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBlogPosts::route('/'),
            'create' => CreateBlogPost::route('/create'),
            'edit' => EditBlogPost::route('/{record}/edit'),
        ];
    }
}
