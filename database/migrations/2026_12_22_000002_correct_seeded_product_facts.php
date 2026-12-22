<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Every model of a series was seeded with the Pro's text, so an iPhone 15
 * promised a titanium frame and an iPhone 14 a 48MP camera. Each swap needs
 * the seeded words to be there unchanged: what the owner rewrote stays.
 */
return new class extends Migration
{
    /** The rear cameras as shown at the top of the page: seeded => true. */
    private const CAMERAS = [
        'iPhone 7 Plus' => ['12 MP', '12 + 12 MP'],
        'iPhone 8 Plus' => ['12 MP', '12 + 12 MP'],
        'iPhone X' => ['12 MP', '12 + 12 MP'],
        'iPhone XS' => ['12 MP', '12 + 12 MP'],
        'iPhone XS Max' => ['12 MP', '12 + 12 MP'],
        'iPhone 11 Pro' => ['12 MP', '12 + 12 + 12 MP'],
        'iPhone 11 Pro Max' => ['12 MP', '12 + 12 + 12 MP'],
        'iPhone 12' => ['12 MP', '12 + 12 MP'],
        'iPhone 12 Pro' => ['12 MP', '12 + 12 + 12 MP'],
        'iPhone 12 Pro Max' => ['12 MP', '12 + 12 + 12 MP'],
        'iPhone 13 mini' => ['12 MP', '12 + 12 MP'],
        'iPhone 13' => ['12 + 12 + 12 MP', '12 + 12 MP'],
        'iPhone 13 Pro' => ['12 MP', '12 + 12 + 12 MP'],
        'iPhone 13 Pro Max' => ['12 MP', '12 + 12 + 12 MP'],
        'iPhone 14' => ['12 MP', '12 + 12 MP'],
        'iPhone 14 Plus' => ['12 MP', '12 + 12 MP'],
        'iPhone 15 Pro Max' => ['48 + 12 MP', '48 + 12 + 12 MP'],
    ];

    public function up(): void
    {
        foreach ($this->texts() as $seededHash => [$names, $text]) {
            foreach (DB::table('products')->whereIn('name', $names)->get(['id', 'description']) as $product) {
                // The first paragraph is each model's own and correct.
                [$lead, $rest] = explode("\n\n", str_replace("\r\n", "\n", trim((string) $product->description)), 2) + [1 => ''];

                if (md5($rest) === $seededHash) {
                    DB::table('products')->where('id', $product->id)->update(['description' => "{$lead}\n\n{$text}"]);
                }
            }
        }

        foreach (self::CAMERAS as $name => [$seeded, $true]) {
            $this->swapInJson('spec_highlights', $name, 'Camera sau', $seeded, $true);
        }

        // Always-On came with the 14 Pro.
        $this->swapInJson('specifications', 'iPhone 13 Pro', 'Màn hình',
            '6.1 inch Super Retina XDR OLED, tần số quét thích ứng 120Hz ProMotion, Always-On, 1.000 nits',
            '6.1 inch Super Retina XDR OLED, tần số quét thích ứng 120Hz ProMotion, 1.000 nits');
    }

    public function down(): void
    {
        // Text fix only; the old words were wrong, nothing to restore.
    }

    private function swapInJson(string $column, string $name, string $label, string $seeded, string $true): void
    {
        foreach (DB::table('products')->where('name', $name)->get(['id', $column]) as $product) {
            $specs = json_decode((string) $product->{$column}, true);

            if (is_array($specs) && ($specs[$label] ?? null) === $seeded) {
                $specs[$label] = $true;
                DB::table('products')->where('id', $product->id)->update([$column => json_encode($specs)]);
            }
        }
    }

    /** @return array<string, array{list<string>, string}>  md5 of the seeded text => [models, their own text] */
    private function texts(): array
    {
        return [
            '5abddce4636b8f8c9adcfd83a5d51ac5' => [['iPhone 7'], <<<'TEXT'
                Kỷ nguyên Kháng nước IP67, Loa kép Stereo & Nút Home Taptic Engine

                Camera chống rung quang học OIS và loa kép Stereo
                iPhone 7 trang bị camera 12MP khẩu độ lớn f/1.8 kèm chống rung quang học OIS, giúp ảnh chụp thiếu sáng rõ và ít nhòe hơn. Hệ thống loa kép Stereo sống động cùng dải màu rộng DCI-P3 làm cho việc xem phim, nghe nhạc trên màn hình 4.7 inch cuốn hút hơn.

                Kháng nước IP67 bền bỉ và nút Home cảm ứng lực Taptic Engine
                Máy đạt chuẩn kháng nước, kháng bụi IP67, yên tâm hơn trước những cơn mưa bất chợt. Phím Home vật lý được thay bằng nút cảm ứng lực phản hồi rung Taptic Engine, hạn chế nguy cơ liệt nút bấm như trước.
                TEXT],
            'd468078dc5803417952396959bc729e4' => [['iPhone 11'], <<<'TEXT'
                Kỷ nguyên Camera Góc siêu rộng, Chế độ Chụp đêm Night Mode & Pin Bền bỉ

                Camera kép góc siêu rộng 120 độ và Chế độ Chụp đêm Night Mode
                iPhone 11 có hai camera 12MP: camera chính chống rung quang học OIS và camera góc siêu rộng 120 độ để lấy trọn phong cảnh hay nhóm bạn đông người. Night Mode tự bật khi thiếu sáng, cho ảnh chụp đêm sáng và nhiều chi tiết hơn.

                Khung nhôm, lưng kính nhiều màu và pin dùng trọn ngày
                Khung nhôm kết hợp mặt lưng kính bóng với sáu màu trẻ trung. Viên pin 3.110 mAh cùng chip A13 Bionic tiết kiệm điện đáp ứng thoải mái một ngày sử dụng.
                TEXT],
            '079dd99113329c18135b5da026133106' => [['iPhone 13 mini', 'iPhone 13'], <<<'TEXT'
                Kỷ nguyên Quay phim Điện ảnh Cinematic, Chống rung Sensor-shift & Pin Bền bỉ

                Màn hình OLED sáng hơn và cụm tai thỏ thu gọn tinh tế
                Tấm nền Super Retina XDR OLED đạt độ sáng 800 nits, dễ nhìn hơn khi dùng ngoài trời. Cụm tai thỏ được thu nhỏ 20% so với thế hệ trước, nhường thêm chỗ cho nội dung hiển thị.

                Chế độ quay Điện ảnh Cinematic xóa phông và chống rung cảm biến
                Cinematic Mode tự chuyển nét giữa các chủ thể và xóa phông khi quay phim ở độ phân giải 1080p. Camera chính 12MP có chống rung dịch chuyển cảm biến Sensor-shift, giúp ảnh đêm và video cầm tay ổn định hơn. Dung lượng pin cũng tăng so với thế hệ trước.
                TEXT],
            'a13e329751aeb777622aba07ed673680' => [['iPhone 14', 'iPhone 14 Plus'], <<<'TEXT'
                Kỷ nguyên Photonic Engine, Camera trước Tự động lấy nét & Phát hiện Va chạm

                Camera kép 12MP với Photonic Engine và chế độ Hành động
                Camera chính 12MP khẩu độ f/1.5 dùng cảm biến lớn hơn, kết hợp thuật toán Photonic Engine để ảnh thiếu sáng rõ và đúng màu hơn. Chế độ Hành động (Action Mode) giữ video ổn định khi bạn vừa chạy vừa quay, còn camera trước lần đầu có tự động lấy nét.

                Chip A15 Bionic 5 nhân đồ họa và tính năng an toàn Phát hiện va chạm
                Chip A15 Bionic bản 5 nhân GPU cùng 6GB RAM xử lý mượt mà cả game lẫn đa nhiệm. Máy có thể phát hiện va chạm xe hơi nghiêm trọng (Crash Detection) và tự gọi khẩn cấp. SOS khẩn cấp qua vệ tinh chỉ dùng được ở những quốc gia Apple hỗ trợ.
                TEXT],
            '3fb4425cea327e3c7ab3b1dbbe7de6fb' => [['iPhone 15', 'iPhone 15 Plus'], <<<'TEXT'
                Kỷ nguyên Dynamic Island, Camera chính 48MP & Cổng USB-C

                Dynamic Island và mặt lưng kính nhám pha màu
                Dynamic Island thay cho tai thỏ, hiện cuộc gọi, chỉ đường, nhạc đang phát ngay trên đỉnh màn hình. Khung nhôm bo cong nhẹ ở các cạnh cho cảm giác cầm êm tay, mặt lưng kính nhám pha màu hạn chế bám mồ hôi và dấu vân tay.

                Camera chính 48MP zoom 2x và cổng USB-C tiện lợi
                Camera chính 48MP chụp chi tiết hơn và cho ảnh zoom 2x sắc nét mà không cần ống kính tele riêng. Cổng USB-C dùng chung cáp sạc với iPad, MacBook và sạc được cho tai nghe AirPods.
                TEXT],
            '6267ed92d6d8320801bc8faa15c26761' => [['iPhone 16', 'iPhone 16 Plus'], <<<'TEXT'
                Kỷ nguyên Trí tuệ Nhân tạo Apple Intelligence & Phím Chụp Camera Control

                Chip A18 và 8GB RAM cho Apple Intelligence
                Chip A18 tiến trình 3nm thế hệ thứ hai cùng 8GB RAM đáp ứng yêu cầu của Apple Intelligence, đồng thời chạy mượt game nặng và tiết kiệm năng lượng hơn.

                Phím Camera Control và nút Action Button
                Phím Camera Control nhận cả lực nhấn lẫn cử chỉ trượt, giúp bạn mở máy ảnh, chỉnh zoom và chụp hình nhanh như trên máy ảnh. Nút Action Button có thể gán cho việc bạn hay dùng như bật đèn pin, ghi âm hay chuyển chế độ im lặng. Camera góc siêu rộng chụp được cả ảnh cận cảnh Macro.
                TEXT],
        ];
    }
};
