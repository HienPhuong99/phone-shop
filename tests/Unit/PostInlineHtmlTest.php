<?php

namespace Tests\Unit;

use App\Models\Post;
use PHPUnit\Framework\TestCase;

class PostInlineHtmlTest extends TestCase
{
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
}
