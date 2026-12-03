<?php

// The blog (client, 2026-12-03): posts and categories written in the admin (never imported from the DOCX files), with
// the CMS fields of every content table (status, draft, schedule, revisions through App\Models\Concerns\HasCmsFields,
// the Trash). Translatable columns are {en, ar, ru} JSON text in longText columns, like the other content tables. One
// sample post and one sample category, both drafts (never on the site), show the client how it works. The permission
// matrix gains the two screens (App\Access\Screens, RoleSync).

use App\Access\RoleSync;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blog_categories', function (Blueprint $t) {
            $t->string('code', 16)->primary();
            $t->string('slug', 80)->unique();
            $t->longText('name')->nullable();
            $t->longText('description')->nullable();
            $t->unsignedSmallInteger('position')->default(0);
            $this->cms($t);
        });

        Schema::create('blog_posts', function (Blueprint $t) {
            $t->string('code', 16)->primary();
            $t->string('slug', 120)->unique();
            $t->string('category', 16)->nullable()->index();
            $t->string('practice_area', 4)->nullable();
            $t->boolean('featured')->default(false);
            $t->date('date')->nullable();
            $t->longText('title')->nullable();
            $t->longText('excerpt')->nullable();
            $t->longText('body')->nullable();
            $t->string('cover_image')->nullable();
            $t->longText('cover_alt')->nullable();
            $t->longText('tags')->nullable();
            $t->longText('seo_title')->nullable();
            $t->longText('meta_description')->nullable();
            $t->string('og_image')->nullable();
            $this->cms($t);
        });

        $now = now();
        $json = fn (array $v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        DB::table('blog_categories')->insert([
            'code' => 'bc-01', 'slug' => 'sample-category', 'position' => 1,
            'name' => $json(['en' => 'Sample category', 'ar' => 'فئة تجريبية', 'ru' => 'Пример рубрики']),
            'description' => null,
            'status' => 'draft', 'copy_source' => 'pending', 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('blog_posts')->insert([
            'code' => 'BP001', 'slug' => 'sample-post-how-the-blog-works', 'category' => 'bc-01', 'practice_area' => null, 'featured' => true,
            'title' => $json([
                'en' => 'Sample post: how the blog works',
                'ar' => 'مقال تجريبي: كيف تعمل المدونة',
                'ru' => 'Пример статьи: как работает блог',
            ]),
            'excerpt' => $json([
                'en' => 'A draft that shows where each field appears. It is never published: replace it with a real post, or move it to the Trash.',
                'ar' => 'مسودة توضّح أين يظهر كل حقل. لا تُنشر أبدًا: استبدلها بمقال حقيقي أو انقلها إلى سلة المحذوفات.',
                'ru' => 'Черновик, который показывает, где отображается каждое поле. Он не публикуется: замените его настоящей статьёй или переместите в корзину.',
            ]),
            'body' => $json([
                'en' => '<p>This is a sample post. Only staff can see it, through Preview in the admin.</p><h2>Writing a post</h2><p>Write the title, a short excerpt for the list and the article itself in English, Arabic and Russian. A language without a title and article stays off the site: the post appears only in the languages it is written in.</p><h2>Before publishing</h2><ul><li>Choose a category and, if it helps, the related practice area.</li><li>Add a cover image from the Media Library and its alternative text in each language.</li><li>Check the SEO title and description.</li><li>Press Preview, then Publish now or Schedule.</li></ul><p>The blog and its menu link appear on the site with the first published post.</p>',
                'ar' => '<p>هذا مقال تجريبي، ولا يراه إلا فريق العمل عبر المعاينة في لوحة الإدارة.</p><h2>كتابة مقال</h2><p>اكتب العنوان وملخصًا قصيرًا للقائمة ونص المقال بالعربية والإنجليزية والروسية. اللغة التي لا يُكتب فيها عنوان ونص لا يظهر فيها المقال على الموقع.</p><h2>قبل النشر</h2><ul><li>اختر الفئة، والمجال القانوني المرتبط إن كان ذلك مفيدًا.</li><li>أضف صورة الغلاف من مكتبة الوسائط ونصها البديل بكل لغة.</li><li>راجع عنوان ووصف محركات البحث.</li><li>اضغط المعاينة، ثم النشر الآن أو الجدولة.</li></ul><p>تظهر المدونة ورابطها في القائمة على الموقع مع أول مقال منشور.</p>',
                'ru' => '<p>Это пример статьи. Её видят только сотрудники — через предпросмотр в панели управления.</p><h2>Как написать статью</h2><p>Напишите заголовок, краткое описание для списка и сам текст на английском, арабском и русском языках. На языке без заголовка и текста статья на сайте не появится.</p><h2>Перед публикацией</h2><ul><li>Выберите рубрику и, если нужно, связанное направление практики.</li><li>Добавьте обложку из медиатеки и её альтернативный текст на каждом языке.</li><li>Проверьте SEO-заголовок и описание.</li><li>Нажмите «Предпросмотр», затем «Опубликовать» или «Запланировать».</li></ul><p>Блог и ссылка на него в меню появятся на сайте вместе с первой опубликованной статьёй.</p>',
            ]),
            'tags' => $json(['en' => ['sample'], 'ar' => ['تجريبي'], 'ru' => ['пример']]),
            'status' => 'draft', 'copy_source' => 'pending', 'created_at' => $now, 'updated_at' => $now,
        ]);

        RoleSync::run();
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_posts');
        Schema::dropIfExists('blog_categories');
    }

    private function cms(Blueprint $t): void
    {
        $t->string('status', 16)->default('draft')->index();
        $t->longText('draft')->nullable();
        $t->timestamp('published_at')->nullable();
        $t->timestamp('publish_at')->nullable();
        $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
        $t->string('copy_source', 16)->default('pending')->index();
        $t->softDeletes();
        $t->timestamps();
    }
};
