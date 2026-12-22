<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Three seeded articles were wrong: iPhone 14 and later have no IMEI on the
 * SIM tray, the shop asks for no proof of income, and the price filter looks
 * at every version. Only the original sentences are swapped, so what the
 * owner has since rewritten stays.
 */
return new class extends Migration
{
    private const SWAPS = [
        'rồi so với số in trên khay SIM và số trong Cài đặt > Cài đặt chung > Giới thiệu. Ba số phải trùng nhau. Lệch một chữ số nghĩa là máy đã bị can thiệp phần cứng.' => 'rồi so với số trong Cài đặt > Cài đặt chung > Giới thiệu và số in trên hộp máy. Cả ba phải trùng nhau; máy hai SIM có hai số IMEI thì so từng số. Lệch một chữ số nghĩa là hộp không đi cùng máy, hoặc máy đã bị can thiệp. Nhiều đời iPhone 13 trở về trước còn khắc số này trên khay SIM; iPhone 14 trở đi thì không, nên không thấy số trên khay là bình thường.',
        'So số này với số in trên khay SIM và số trong Cài đặt > Giới thiệu.' => 'So số này với số trong Cài đặt > Cài đặt chung > Giới thiệu và số in trên hộp máy.',
        'cần căn cước công dân, thường thêm một giấy tờ chứng minh thu nhập, và chờ duyệt khoảng 15 đến 30 phút.' => 'cần căn cước công dân, thường thêm một giấy tờ tuỳ thân thứ hai, và được duyệt trong ngày.',
        'cần trả trước một phần giá máy và chờ duyệt hồ sơ khoảng 15 đến 30 phút.' => 'cần trả trước một phần giá máy và được duyệt hồ sơ trong ngày.',
        'danh sách sẽ chỉ hiện những máy có giá khởi điểm nằm trong khoảng đó:' => 'danh sách sẽ chỉ hiện những máy có ít nhất một phiên bản nằm trong khoảng đó:',
    ];

    public function up(): void
    {
        foreach (DB::table('posts')->whereIn('slug', ['cach-kiem-tra-iphone-chinh-hang', 'mua-iphone-tra-gop-can-giay-to-gi', 'bang-gia-iphone'])->get(['id', 'body', 'faqs']) as $post) {
            $faqs = json_decode((string) $post->faqs, true);

            if (is_array($faqs)) {
                array_walk_recursive($faqs, function (&$text) {
                    $text = is_string($text) ? strtr($text, self::SWAPS) : $text;
                });
            }

            DB::table('posts')->where('id', $post->id)->update([
                'body' => strtr((string) $post->body, self::SWAPS),
                'faqs' => is_array($faqs) ? json_encode($faqs) : $post->faqs,
            ]);
        }
    }

    public function down(): void
    {
        // Text fix only; the old sentences were wrong, nothing to restore.
    }
};
