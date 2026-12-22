<?php

namespace Tests\Unit;

use App\Models\Post;
use PHPUnit\Framework\TestCase;

class PostInlineHtmlTest extends TestCase
{
    public function test_blank_seo_fields_fall_back_to_the_title_and_excerpt(): void
    {
        // Imported straight into the database, so the form's trimming never ran.
        $post = (new Post)->forceFill(['title' => 'Tiêu đề', 'excerpt' => 'Tóm tắt.', 'meta_title' => "  \n", 'meta_description' => "\t "]);

        $this->assertSame('Tiêu đề', $post->seo_title);
        $this->assertSame('Tóm tắt.', $post->seo_description);

        $post->forceFill(['meta_title' => 'SEO', 'meta_description' => ' Mô  tả ']);
        $this->assertSame('SEO', $post->seo_title);
        $this->assertSame('Mô tả', $post->seo_description);
    }

    public function test_links_stay_on_this_site_or_use_http(): void
    {
        $this->assertSame('<a href="/so-sanh">so sánh</a>', Post::inlineHtml('[so sánh](/so-sanh)'));
        $this->assertSame('<a href="https://apple.com">Apple</a>', Post::inlineHtml('[Apple](https://apple.com)'));

        // Neither runs code nor quietly leaves the site.
        $this->assertStringNotContainsString('<a', Post::inlineHtml('[x](javascript:alert(1))'));
        $this->assertStringNotContainsString('<a', Post::inlineHtml('[x](//trang-khac.com)'));
        // Browsers read "\\" as "/": "/\\host" is another site too.
        $this->assertStringNotContainsString('<a', Post::inlineHtml('[x](/\\trang-khac.com)'));
        $this->assertStringNotContainsString('<a', Post::inlineHtml('[x](https://apple.com\\@trang-khac.com)'));
        $this->assertSame('&lt;b&gt;x&lt;/b&gt;', Post::inlineHtml('<b>x</b>'));
    }

    public function test_the_article_body_becomes_headings_lists_and_notes_each_heading_with_its_own_anchor(): void
    {
        $post = new Post(['body' => "## Ưu điểm\n\n### Màn hình\nĐoạn một\n- Một\n- Hai\n> Lưu ý\n## Ưu điểm\n## !!!"]);

        $this->assertSame([
            ['type' => 'heading', 'text' => 'Ưu điểm', 'id' => 'uu-diem'],
            ['type' => 'subheading', 'text' => 'Màn hình'],
            ['type' => 'paragraph', 'text' => 'Đoạn một'],
            ['type' => 'list', 'items' => ['Một', 'Hai']],
            ['type' => 'note', 'text' => 'Lưu ý'],
            ['type' => 'heading', 'text' => 'Ưu điểm', 'id' => 'uu-diem-2'],
            ['type' => 'heading', 'text' => '!!!', 'id' => 'muc'],
        ], $post->body_blocks);
    }
}
