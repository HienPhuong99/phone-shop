<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    public function test_every_error_page_renders_for_customers_without_leaking_details(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->get('/_loi/{code}', function (int $code) {
            if ($code === 500) {
                throw new \RuntimeException('secret-internal-detail');
            }
            abort($code);
        });

        $titles = [
            401 => 'Không mở được trang này', 402 => 'Không mở được trang này', 403 => 'Bạn không có quyền xem trang này',
            404 => 'Không tìm thấy trang', 418 => 'Không mở được trang này', 419 => 'Phiên làm việc đã hết hạn',
            429 => 'Bạn thao tác hơi nhanh', 500 => 'Cửa hàng đang gặp sự cố', 502 => 'Cửa hàng đang gặp sự cố',
            503 => 'Cửa hàng đang bảo trì',
        ];

        foreach ($titles as $code => $title) {
            $this->get("/_loi/{$code}")
                ->assertStatus($code)
                ->assertSee($title)
                ->assertDontSee('secret-internal-detail')
                ->assertDontSee('vendor/laravel');
        }
    }
}
