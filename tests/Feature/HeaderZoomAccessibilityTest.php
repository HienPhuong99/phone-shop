<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HeaderZoomAccessibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_storefront_header_allows_wrapping_at_text_only_200_percent_zoom(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<header\b[^>]*>.*?<\/header>/s', $html);
        preg_match('/<header\b[^>]*>(.*?)<\/header>/s', $html, $matches);
        $header = $matches[1];

        // Flexible height and wrapping prevent clipping/overflow at 200% text-only zoom while keeping 76px single-row at 100%.
        $this->assertStringContainsString('class="flex flex-wrap items-center gap-x-4 sm:gap-x-6 gap-y-2 min-h-[76px] py-2"', $header);
        $this->assertDoesNotMatchRegularExpression('/(?<![a-z-])h-\[76px\]/', $header);

        // Search wrapper keeps min-w-0 for 640px (C2) while reserving a readable min-width at lg+ so the nav wraps before collapsing the input.
        $this->assertStringContainsString('class="flex-1 min-w-0 sm:max-w-xl lg:min-w-[12rem]"', $header);
        $this->assertStringContainsString('class="relative flex-1 min-w-0 sm:max-w-xl"', $header);

        // Desktop nav uses flex-wrap gap instead of rigid space-x so links never overflow horizontally.
        $this->assertStringContainsString('class="hidden lg:flex lg:flex-wrap lg:gap-x-8 lg:gap-y-2 max-w-full shrink-0"', $header);
        $this->assertStringNotContainsString('lg:space-x-8', $header);

        // Cart/auth group stays right-aligned when wrapped onto a second row.
        $this->assertStringContainsString('class="flex items-center gap-4 shrink-0 ms-auto"', $header);
    }

    public function test_authenticated_header_retains_wrappable_layout_and_name_truncation(): void
    {
        $user = User::factory()->create([
            'name' => 'Nguyễn Văn Khách Hàng Có Tên Rất Dài Để Kiểm Tra',
        ]);

        $html = $this->actingAs($user)->get(route('products.index'))->assertOk()->getContent();

        preg_match('/<header\b[^>]*>(.*?)<\/header>/s', $html, $matches);
        $header = $matches[1] ?? '';

        $this->assertNotSame('', $header);
        $this->assertStringContainsString('min-h-[76px] py-2', $header);
        $this->assertStringContainsString('class="flex items-center gap-4 shrink-0 ms-auto"', $header);
        $this->assertStringContainsString('max-w-[10rem] truncate', $header);
    }
}
